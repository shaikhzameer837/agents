<?php
// orchestrate.php — JSON API for the universal agent chat.
//   action=history  -> return the chat feed + pending approvals
//   action=send     -> route a task to the best agent, run it or request permission
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';
require __DIR__ . '/sql_exec.php';
require __DIR__ . '/openai_client.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? 'unknown';

// Master AI is admin-only.
if (!$isAdmin) {
    echo json_encode(['ok' => false, 'error' => 'The Master AI is available to admins only.']);
    exit;
}

// Release the session lock now — nothing below writes to the session, and holding
// it would block the Activity board's live polling during long agent calls.
session_write_close();

function save_msg(mysqli $mysqli, string $email, string $sender, string $body): void {
    $stmt = $mysqli->prepare('INSERT INTO chat_messages (user_email, sender, body) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $email, $sender, $body);
    $stmt->execute();
    $stmt->close();
}

/**
 * Suggest a "jump to" markdown link based on the write statement just executed,
 * so the admin can click straight through to the affected record/page.
 */
function guess_jump_link(string $sql, int $insertId): string {
    $isInsert = (bool) preg_match('/^\s*insert\s+into\s+`?([a-z_]+)`?/i', $sql, $m1);
    $table = '';
    if ($isInsert) {
        $table = strtolower($m1[1]);
    } elseif (preg_match('/^\s*(?:update|delete)\s+(?:from\s+)?`?([a-z_]+)`?/i', $sql, $m2)) {
        $table = strtolower($m2[1]);
    }

    switch ($table) {
        case 'agents':
            if ($isInsert && $insertId > 0)                     return "[▶ Open the new agent](agent_view.php?id={$insertId})";
            if (preg_match('/where\s+id\s*=\s*(\d+)/i', $sql, $w)) return "[▶ Open this agent](agent_view.php?id={$w[1]})";
            return "[▶ Open the agent list](agents.php)";
        case 'departments':  return "[▶ Open Departments](departments.php)";
        case 'users':        return "[▶ Open Users](users.php)";
        case 'golden_rules': return "[▶ Open Golden Rules](golden_rules.php)";
        case 'tasks':        return "[▶ Open Task Logs](tasks.php)";
        default:             return '';
    }
}

/**
 * Run an agent, passing the conversation so it keeps context/memory.
 * @param string|array $input single task string OR a {role,content} history list.
 */
function execute_agent_task(mysqli $mysqli, array $agent, $input): array {
    $system = build_system_prompt($mysqli, $agent);
    return claude_run($system, $input);
}

/**
 * Build the current chat feed + pending approvals payload.
 */
function feed_payload(mysqli $mysqli, bool $isAdmin): array {
    $messages = [];
    $r = $mysqli->query('SELECT sender, body, created_at FROM chat_messages ORDER BY id ASC LIMIT 200');
    while ($row = $r->fetch_assoc()) { $messages[] = $row; }

    $pending = [];
    $r = $mysqli->query(
        "SELECT id, user_email, agent_name, task, needed_tables, created_at
         FROM tasks WHERE status = 'awaiting_permission' ORDER BY id DESC"
    );
    while ($row = $r->fetch_assoc()) {
        $row['needed_tables'] = json_decode($row['needed_tables'] ?? '[]', true) ?: [];
        $pending[] = $row;
    }

    // Pending SQL operations awaiting the admin's confirmation.
    $pendingSql = [];
    $r = $mysqli->query("SELECT id, description, query, created_at FROM sql_ops WHERE status = 'pending' ORDER BY id DESC");
    while ($row = $r->fetch_assoc()) { $pendingSql[] = $row; }

    return ['ok' => true, 'isAdmin' => $isAdmin, 'messages' => $messages, 'pending' => $pending, 'pendingSql' => $pendingSql];
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'history';

if ($action === 'history') {
    echo json_encode(feed_payload($mysqli, $isAdmin));
    exit;
}

if ($action === 'send') {
    $userMsg = trim($_POST['message'] ?? '');
    if ($userMsg === '') { echo json_encode(feed_payload($mysqli, $isAdmin)); exit; }

    save_msg($mysqli, $email, 'user', $userMsg);

    if (empty($ANTHROPIC_API_KEY)) {
        save_msg($mysqli, $email, 'assistant',
            'No API key configured yet. Open config.php and paste your Anthropic API key so I can route and run tasks.');
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    // Gather agents for routing.
    $agents = [];
    $r = $mysqli->query(
        'SELECT a.id, a.name, a.position, a.kra, a.rules, a.table_permissions, d.name AS department
         FROM agents a JOIN departments d ON a.department_id = d.id
         WHERE 1=1 ' . agent_access_sql($mysqli) . ' ORDER BY a.name'
    );
    while ($row = $r->fetch_assoc()) { $agents[$row['id']] = $row; }

    if (empty($agents)) {
        save_msg($mysqli, $email, 'assistant',
            'There are no agents to assign work to yet. Create one on the Create Agent page first.');
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    // Describe the roster + available tables for the router.
    $roster = [];
    foreach ($agents as $a) {
        $kras = json_decode($a['kra'] ?? '[]', true);
        $kraStr = (is_array($kras) && $kras) ? implode('; ', $kras) : 'none listed';
        $rls = json_decode($a['rules'] ?? '[]', true);
        $rlStr = (is_array($rls) && $rls) ? implode('; ', $rls) : 'none';
        $roster[] = "id={$a['id']} | {$a['name']} | {$a['department']} / {$a['position']} | KRAs: {$kraStr} | Rules: {$rlStr}";
    }
    $allTables = list_tables($mysqli);

    $schema = db_schema_text($mysqli);

    $routerSystem =
        "You are the Master AI — the admin's orchestrator and database operator for this AI-agents platform.\n\n" .
        "You can do FOUR kinds of things:\n" .
        "1) assign  — delegate a work task to one of the sub-agents below.\n" .
        "2) sql     — read or change the platform's database directly (create/edit/delete agents, departments, users, rules, etc.).\n" .
        "3) image   — generate a graphic / image with AI (e.g. a social-media post visual, banner, logo idea).\n" .
        "4) clarify — ask the admin a question, or confirm your understanding, before acting.\n\n" .
        "AVAILABLE AGENTS:\n" . implode("\n", $roster) . "\n\n" .
        "DATABASE SCHEMA (MySQL/MariaDB):\n" . $schema . "\n" .
        "Notes: users.role 1=admin,0=user. agents.department_id references departments.id — when creating an agent, " .
        "look up the department id inline, e.g. INSERT INTO agents (name, department_id, position) " .
        "VALUES ('X', (SELECT id FROM departments WHERE name='Marketing'), 'Content Writer'). " .
        "agents.name is UNIQUE. JSON columns (kra, rules, training, table_permissions) hold JSON arrays.\n\n" .
        "Respond with a JSON object of this exact shape (include only the fields relevant to the action):\n" .
        "{\n" .
        "  \"action\": \"assign\" | \"sql\" | \"image\" | \"clarify\",\n" .
        "  \"agent_id\": <number or null, for assign>,\n" .
        "  \"needs_tables\": [<table names the assigned agent must read; [] if none>],\n" .
        "  \"sql\": \"<a SINGLE SQL statement, for the sql action>\",\n" .
        "  \"kind\": \"read\" | \"write\"  (for sql: read = SELECT/SHOW, write = INSERT/UPDATE/DELETE/DDL),\n" .
        "  \"image_prompt\": \"<for the image action: a detailed visual description of the graphic to create>\",\n" .
        "  \"message\": \"<what to say to the admin: your plan/answer, or a clarifying/confirmation question>\"\n" .
        "}\n" .
        "Rules of behaviour:\n" .
        "- The messages include the earlier conversation; treat the LAST user message as the current request (it may be a follow-up).\n" .
        "- When the admin asks you to CREATE, UPDATE or DELETE data, use action=sql with a single statement. Writes RUN IMMEDIATELY with no confirmation step, so make the statement precise and correct. If the request is destructive or ambiguous (e.g. delete without a clear target), use action=clarify first.\n" .
        "- If you are missing information needed to build a correct statement (an ambiguous name, which department, etc.), use action=clarify and ask ONE concise question instead of guessing.\n" .
        "- Use action=sql kind=read to look things up (counts, lists) — reads run immediately.\n" .
        "- Use action=image when the admin wants a graphic/visual created (social post image, banner, ad creative). Put a rich, detailed visual description in image_prompt (style, subject, colours, mood, any on-image text).\n" .
        "- Use action=assign for operational work a sub-agent should do (writing content, replying to a customer, etc.), respecting each agent's Rules.\n" .
        "- Never invent columns or tables not in the schema above.\n\n" .
        "FORMATTING your \"message\" (it renders as Markdown in the chat):\n" .
        "- Use short paragraphs and **bold** for emphasis. Use a Markdown table when presenting structured data (lists of agents, metrics, a plan with steps).\n" .
        "- To show a simple bar chart, include a fenced block that starts with ```chart and contains JSON like {\"title\":\"Weekly reach\",\"data\":[{\"label\":\"Mon\",\"value\":120},{\"label\":\"Tue\",\"value\":90}]}.\n" .
        "- When you need the admin to confirm or choose an option, include a fenced block that starts with ```confirm and contains JSON like {\"text\":\"Post this to Facebook now?\",\"options\":[{\"label\":\"Yes, post it\",\"send\":\"yes, post it\"},{\"label\":\"Cancel\",\"send\":\"cancel\"}]}. Clicking a button sends that text back to you as the next message.\n" .
        "- Keep formatting clean and purposeful — don't overuse bold or emojis.";

    // Hand the router the recent conversation so it remembers what was already done.
    $history = history_messages($mysqli);
    $decision = claude_json($routerSystem, $history);

    if (empty($decision['ok'])) {
        save_msg($mysqli, $email, 'assistant', 'Sorry, I could not decide how to route that: ' . ($decision['error'] ?? 'unknown error'));
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    $decAction = $decision['action'] ?? 'clarify';
    $decMsg    = trim($decision['message'] ?? '');

    // --- SQL: reads run immediately; writes are queued for admin confirmation. ---
    if ($decAction === 'sql') {
        $sql  = trim($decision['sql'] ?? '');
        $kind = strtolower($decision['kind'] ?? '');
        if ($sql === '') {
            save_msg($mysqli, $email, 'assistant', $decMsg !== '' ? $decMsg : 'I need a SQL statement to do that.');
        } elseif ($kind === 'read' || is_read_query($sql)) {
            // Read runs in the background; show only the result, not the raw query.
            $rr = run_sql_read($mysqli, $sql);
            $prefix = $decMsg !== '' ? $decMsg . "\n\n" : '';
            save_msg($mysqli, $email, 'assistant', $prefix . $rr['text']);
        } else {
            // Write — run it silently in the background; surface only the outcome + link.
            $wr = run_sql_write($mysqli, $sql);
            $insertId = (int) $mysqli->insert_id;
            if ($wr['ok']) {
                $link = guess_jump_link($sql, $insertId);
                save_msg($mysqli, $email, 'assistant',
                    ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                    "✅ Done — " . $wr['text'] .
                    ($link !== '' ? "\n\n" . $link : ''));
            } else {
                save_msg($mysqli, $email, 'assistant',
                    ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                    "⚠️ I couldn't complete that: " . $wr['text']);
            }
        }
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    // --- IMAGE: generate a graphic with OpenAI and post it in chat. ---
    if ($decAction === 'image') {
        $imgPrompt = trim($decision['image_prompt'] ?? '');
        if ($imgPrompt === '') {
            save_msg($mysqli, $email, 'assistant', $decMsg !== '' ? $decMsg : 'Tell me what the graphic should show and I’ll create it.');
        } else {
            $img = openai_generate_image($imgPrompt);
            if ($img['ok']) {
                save_msg($mysqli, $email, 'assistant',
                    ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                    "🎨 Here's the graphic I created:\n\n![AI graphic](" . $img['url'] . ")");
            } else {
                save_msg($mysqli, $email, 'assistant',
                    ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                    "⚠️ I couldn't generate the image: " . $img['error']);
            }
        }
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    if ($decAction !== 'assign') {
        save_msg($mysqli, $email, 'assistant', $decMsg !== '' ? $decMsg : 'Could you give me a bit more detail about the task?');
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    $agentId = (int) ($decision['agent_id'] ?? 0);
    if (!isset($agents[$agentId])) {
        save_msg($mysqli, $email, 'assistant', 'I could not find a suitable agent for that task. Please rephrase or create an agent for it.');
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }
    $chosen = $agents[$agentId];

    // Which requested tables does this agent NOT yet have permission for?
    $needs = $decision['needs_tables'] ?? [];
    if (!is_array($needs)) { $needs = []; }
    $needs = array_values(array_filter($needs, fn($t) => in_array($t, $allTables, true)));
    $have  = json_decode($chosen['table_permissions'] ?? '[]', true) ?: [];
    $missing = array_values(array_diff($needs, $have));

    if ($missing) {
        // Needs admin approval before it can access those tables.
        $needJson = json_encode($missing);
        $stmt = $mysqli->prepare(
            "INSERT INTO tasks (user_email, agent_id, agent_name, task, status, needed_tables)
             VALUES (?, ?, ?, ?, 'awaiting_permission', ?)"
        );
        $stmt->bind_param('sisss', $email, $agentId, $chosen['name'], $userMsg, $needJson);
        $stmt->execute();
        $stmt->close();

        $note = ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                "🔒 \"{$chosen['name']}\" ({$chosen['department']}) needs access to table(s): " .
                implode(', ', $missing) . " to do this. Waiting for an admin to approve.";
        save_msg($mysqli, $email, 'assistant', $note);
        echo json_encode(feed_payload($mysqli, $isAdmin));
        exit;
    }

    // No permission needed — mark it "running" first so the Activity board shows it
    // live, then execute with the conversation as context and update the outcome.
    $insTask = $mysqli->prepare(
        "INSERT INTO tasks (user_email, agent_id, agent_name, task, status) VALUES (?, ?, ?, ?, 'running')"
    );
    $insTask->bind_param('siss', $email, $agentId, $chosen['name'], $userMsg);
    $insTask->execute();
    $taskId = (int) $insTask->insert_id;
    $insTask->close();

    $agentFull = load_agent($mysqli, $agentId);
    $run = execute_agent_task($mysqli, $agentFull, history_messages($mysqli));
    $result = $run['ok'] ? $run['text'] : ('Error: ' . $run['error']);
    $status = $run['ok'] ? 'completed' : 'failed';

    $stmt = $mysqli->prepare('UPDATE tasks SET status = ?, result = ? WHERE id = ?');
    $stmt->bind_param('ssi', $status, $result, $taskId);
    $stmt->execute();
    $stmt->close();

    $prefix = ($decMsg !== '' ? $decMsg . "\n\n" : '') . "✅ \"{$chosen['name']}\" handled it:\n\n";
    save_msg($mysqli, $email, 'assistant', $prefix . $result);
    echo json_encode(feed_payload($mysqli, $isAdmin));
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action']);
