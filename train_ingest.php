<?php
// train_ingest.php — take a raw "data dump" (notes, pasted data and/or links),
// fetch any web links, run it all through Claude to distill clean, structured
// reference knowledge, store THAT (not the raw garbage) on the agent, and report
// back how much useful data was extracted.
//
// POST: id=<agent id>, raw=<pasted text>, [mode=append|replace]
// Returns JSON: { ok, cleaned_block, full_dump, meta, error }
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';

header('Content-Type: application/json');

function out(array $data): void { echo json_encode($data); exit; }

$id  = (int) ($_POST['id'] ?? 0);
$raw = trim($_POST['raw'] ?? '');
$mode = ($_POST['mode'] ?? 'append') === 'replace' ? 'replace' : 'append';

if ($id <= 0)            { out(['ok' => false, 'error' => 'Missing agent id.']); }
if (!can_access_agent($mysqli, $id)) { out(['ok' => false, 'error' => 'You do not have access to this agent.']); }
if ($raw === '')         { out(['ok' => false, 'error' => 'Nothing to process — paste some text or a link first.']); }
if (mb_strlen($raw) > 200000) { out(['ok' => false, 'error' => 'That is too large (200k char limit). Trim it down.']); }

$agent = load_agent($mysqli, $id);
if (!$agent) { out(['ok' => false, 'error' => 'Agent not found.']); }

/* ---------------------------------------------------------------------------
 * 1) Pull out http(s) links and fetch them (SSRF-guarded, capped).
 * ------------------------------------------------------------------------- */
preg_match_all('#https?://[^\s<>"\')]+#i', $raw, $m);
$urls = array_slice(array_values(array_unique($m[0])), 0, 4);   // at most 4 links

/** Reject localhost / private / reserved IPs so this can't be used to poke internal hosts. */
function url_is_public(string $url): bool {
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) { return false; }
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) { return false; }
    return (bool) filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
}

/** Fetch a URL and return roughly-plain text (tags/scripts stripped), capped. */
function fetch_readable(string $url): array {
    if (!url_is_public($url)) {
        return ['ok' => false, 'chars' => 0, 'text' => '', 'note' => 'blocked (not a public URL)'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'AgentHub-Ingest/1.0',
        CURLOPT_HTTPHEADER     => ['Accept: text/html,text/plain,application/xhtml+xml'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($body === false || $code >= 400) {
        return ['ok' => false, 'chars' => 0, 'text' => '', 'note' => 'fetch failed (HTTP ' . $code . ')'];
    }
    if (stripos($ctype, 'html') === false && stripos($ctype, 'text') === false && $ctype !== '') {
        return ['ok' => false, 'chars' => 0, 'text' => '', 'note' => 'skipped (not text/html)'];
    }
    // Strip script/style/noscript, then all tags, then squeeze whitespace.
    $body = preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $body);
    $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    $text = mb_substr($text, 0, 40000);   // cap each page
    return ['ok' => true, 'chars' => mb_strlen($text), 'text' => $text, 'note' => 'ok'];
}

$sources   = [];   // labelled source blocks handed to Claude
$linkStats = [];   // per-link report for the UI
if ($urls) {
    foreach ($urls as $u) {
        $f = fetch_readable($u);
        $linkStats[] = ['url' => $u, 'fetched' => $f['ok'], 'chars' => $f['chars'], 'note' => $f['note']];
        if ($f['ok'] && $f['chars'] > 0) {
            $sources[] = "SOURCE (web page: $u):\n" . $f['text'];
        }
    }
}
// The user's own pasted notes are always a source too.
$sources[] = "SOURCE (pasted notes):\n" . $raw;
$combined = implode("\n\n=====\n\n", $sources);

/* ---------------------------------------------------------------------------
 * 2) Ask Claude to distill it into clean, structured reference knowledge.
 * ------------------------------------------------------------------------- */
$system =
    "You are a knowledge-base curator for an AI support agent named \"{$agent['name']}\" " .
    "({$agent['position']} in {$agent['department']}).\n" .
    "You receive raw material: pasted notes and/or the text of fetched web pages. It is noisy — " .
    "it may contain navigation, ads, menus, cookie banners, duplication and irrelevant filler.\n" .
    "Extract ONLY the durable, genuinely useful facts and reference information this agent would " .
    "need to do its job. Discard boilerplate and noise. Rewrite what remains into clean, " .
    "well-organised markdown (short headings and bullet points). Do not invent anything that is not " .
    "supported by the source. If almost nothing useful is present, say so honestly.\n\n" .
    "Return a JSON object with EXACTLY these keys:\n" .
    "  \"title\": a short label (max 6 words) for this batch of knowledge,\n" .
    "  \"cleaned\": the cleaned reference knowledge as a markdown string,\n" .
    "  \"facts\": an array of short atomic fact strings extracted (may be empty),\n" .
    "  \"quality\": one of \"high\", \"medium\", \"low\" — how useful the source was,\n" .
    "  \"summary\": one sentence describing what was extracted,\n" .
    "  \"discarded\": one short sentence on what noise you ignored.";

$resp = claude_json($system, "Raw material to curate:\n\n" . $combined);
if (empty($resp['ok'])) {
    out(['ok' => false, 'error' => $resp['error'] ?? 'Claude could not process this. Check the API key in config.php.']);
}

$title     = trim((string) ($resp['title'] ?? 'Ingested knowledge'));
$cleaned   = trim((string) ($resp['cleaned'] ?? ''));
$facts     = is_array($resp['facts'] ?? null) ? array_values(array_filter(array_map('strval', $resp['facts']))) : [];
$quality   = in_array(($resp['quality'] ?? ''), ['high', 'medium', 'low'], true) ? $resp['quality'] : 'medium';
$summary   = trim((string) ($resp['summary'] ?? ''));
$discarded = trim((string) ($resp['discarded'] ?? ''));

if ($cleaned === '' && !$facts) {
    out(['ok' => false, 'error' => 'No useful information could be extracted from that. Try a different source.']);
}

/* ---------------------------------------------------------------------------
 * 3) Store the CLEANED knowledge (append or replace) + save extraction stats.
 * ------------------------------------------------------------------------- */
$stamp = date('Y-m-d H:i');
$block = "## " . ($title !== '' ? $title : 'Ingested knowledge') . "  \n_(added " . $stamp . ")_\n\n" . $cleaned;

$existing = trim($agent['knowledge_dump'] ?? '');
$fullDump = ($mode === 'append' && $existing !== '')
    ? $existing . "\n\n---\n\n" . $block
    : $block;

$inputChars  = mb_strlen($raw) + array_sum(array_map(fn ($l) => $l['chars'], $linkStats));
$outputChars = mb_strlen($cleaned);
$ratio       = $inputChars > 0 ? round(($outputChars / $inputChars) * 100) : 0;

$meta = [
    'last_at'      => $stamp,
    'title'        => $title,
    'summary'      => $summary,
    'discarded'    => $discarded,
    'quality'      => $quality,
    'facts_count'  => count($facts),
    'facts'        => array_slice($facts, 0, 40),
    'input_chars'  => $inputChars,
    'output_chars' => $outputChars,
    'ratio'        => $ratio,
    'links'        => $linkStats,
    'total_chars'  => mb_strlen($fullDump),
];
$metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE);

$stmt = $mysqli->prepare('UPDATE agents SET knowledge_dump = ?, knowledge_dump_meta = ? WHERE id = ?');
$stmt->bind_param('ssi', $fullDump, $metaJson, $id);
$stmt->execute();
$stmt->close();

// Timeline entry (insert directly — log_training() lives in agent_view.php).
$logDetail = ($summary !== '' ? $summary . "\n" : '') .
             count($facts) . ' fact(s) · quality: ' . $quality .
             ($linkStats ? ' · ' . count($linkStats) . ' link(s)' : '');
$act = 'Ingested data dump';
$email = $_SESSION['email'] ?? 'unknown';
$ls = $mysqli->prepare('INSERT INTO training_log (agent_id, agent_name, user_email, action, detail) VALUES (?, ?, ?, ?, ?)');
$ls->bind_param('issss', $id, $agent['name'], $email, $act, $logDetail);
$ls->execute();
$ls->close();

out([
    'ok'           => true,
    'cleaned_block'=> $block,
    'full_dump'    => $fullDump,
    'meta'         => $meta,
]);
