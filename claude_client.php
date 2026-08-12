<?php
// claude_client.php — minimal Anthropic Messages API client (raw cURL, no Composer needed).
require_once __DIR__ . '/config.php';

/**
 * Turn a raw list of {role, content} into a valid Anthropic messages array:
 * merges consecutive same-role turns, drops empties, and trims any leading
 * assistant turn (the API requires the first message to be from the user).
 */
function normalize_messages(array $msgs): array {
    $out = [];
    foreach ($msgs as $m) {
        $role    = (($m['role'] ?? 'user') === 'assistant') ? 'assistant' : 'user';
        $content = trim((string) ($m['content'] ?? ''));
        if ($content === '') { continue; }
        if ($out && $out[count($out) - 1]['role'] === $role) {
            $out[count($out) - 1]['content'] .= "\n\n" . $content;
        } else {
            $out[] = ['role' => $role, 'content' => $content];
        }
    }
    while ($out && $out[0]['role'] === 'assistant') { array_shift($out); }
    return $out;
}

/**
 * Send a prompt to Claude and return the text response.
 *
 * @param string       $system The assembled system prompt.
 * @param string|array $input  Either a single user string, OR a list of
 *                             {role, content} turns to preserve conversation memory.
 * @return array{ok:bool, text:string, error:string}
 */
function claude_run($system, $input) {
    global $ANTHROPIC_API_KEY, $ANTHROPIC_MODEL;

    if (empty($ANTHROPIC_API_KEY)) {
        return ['ok' => false, 'text' => '', 'error' =>
            'No API key configured. Open config.php and paste your Anthropic API key into $ANTHROPIC_API_KEY.'];
    }

    if (is_array($input)) {
        $messages = normalize_messages($input);
        if (empty($messages)) { $messages = [['role' => 'user', 'content' => '(no message)']]; }
    } else {
        $messages = [['role' => 'user', 'content' => (string) $input]];
    }

    $payload = [
        'model'      => $ANTHROPIC_MODEL,
        'max_tokens' => 2048,
        'system'     => $system,
        'messages'   => $messages,
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $ANTHROPIC_API_KEY,
            'anthropic-version: 2023-06-01',
            'content-type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 120,
    ]);

    $raw  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'text' => '', 'error' => 'Connection error: ' . $err];
    }

    $data = json_decode($raw, true);

    if ($code !== 200) {
        $msg = $data['error']['message'] ?? ('HTTP ' . $code);
        return ['ok' => false, 'text' => '', 'error' => 'API error: ' . $msg];
    }

    // Collect all text blocks (skip thinking / tool blocks).
    $text = '';
    foreach ($data['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text .= $block['text'];
        }
    }

    return ['ok' => true, 'text' => $text, 'error' => ''];
}

/**
 * Ask Claude for a JSON object and decode it. Returns the decoded array or
 * ['ok'=>false, 'error'=>...] on failure.
 */
function claude_json($system, $userTask) {
    $resp = claude_run($system . "\n\nReturn ONLY a single JSON object. No prose, no markdown fences.", $userTask);
    if (!$resp['ok']) {
        return ['ok' => false, 'error' => $resp['error']];
    }
    $text = trim($resp['text']);
    // Strip ```json fences if present.
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
    // Grab the outermost {...} if there is surrounding text.
    if (preg_match('/\{.*\}/s', $text, $m)) { $text = $m[0]; }
    $data = json_decode($text, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Could not parse orchestrator response.'];
    }
    $data['ok'] = true;
    return $data;
}
