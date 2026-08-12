<?php
// orchestrate.php — JSON API for the universal agent chat.
//   action=history  -> return the chat feed + pending approvals
//   action=send     -> route a task to the best agent, run it or request permission
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';
require __DIR__ . '/sql_exec.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? 'unknown';

// Master AI is admin-only.
if (!$isAdmin) {
    echo json_encode(['ok' => false, 'error' => 'The Master AI is available to admins only.']);
    exit;
}

function save_msg(mysqli $mysqli, string $email, string $sender, string $body): void {
    $stmt = $mysqli->prepare('INSERT INTO chat_messages (user_email, sender, body) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $email, $sender, $body);
    $stmt->execute();
    $stmt->close();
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
        "You can do THREE kinds of things:\n" .
        "1) assign  — delegate a work task to one of the sub-agents below.\n" .
        "2) sql     — read or change the platform's database directly (create/edit/delete agents, departments, users, rules, etc.).\n" .
        "3) clarify — ask the admin a question, or confirm your understanding, before acting.\n\n" .
        "AVAILABLE AGENTS:\n" . implode("\n", $roster) . "\n\n" .
        "DATABASE SCHEMA (MySQL/MariaDB):\n" . $schema . "\n" .
        "Notes: users.role 1=admin,0=user. agents.department_id references departments.id — when creating an agent, " .
        "look up the department id inline, e.g. INSERT INTO agents (name, department_id, position) " .
        "VALUES ('X', (SELECT id FROM departments WHERE name='Marketing'), 'Content Writer'). " .
        "agents.name is UNIQUE. JSON columns (kra, rules, training, table_permissions) hold JSON arrays.\n\n" .
        "Respond with a JSON object of this exact shape (include only the fields relevant to the action):\n" .
        "{\n" .
        "  \"action\": \"assign\" | \"sql\" | \"clarify\",\n" .
        "  \"agent_id\": <number or null, for assign>,\n" .
        "  \"needs_tables\": [<table names the assigned agent must read; [] if none>],\n" .
        "  \"sql\": \"<a SINGLE SQL statement, for the sql action>\",\n" .
        "  \"kind\": \"read\" | \"write\"  (for sql: read = SELECT/SHOW, write = INSERT/UPDATE/DELETE/DDL),\n" .
        "  \"message\": \"<what to say to the admin: your plan/answer, or a clarifying/confirmation question>\"\n" .
        "}\n" .
        "Rules of behaviour:\n" .
        "- The messages include the earlier conversation; treat the LAST user message as the current request (it may be a follow-up).\n" .
        "- When the admin asks you to CREATE, UPDATE or DELETE data, use action=sql with a single statement. Writes are shown to the admin to confirm before they run — so it is fine to propose them.\n" .
        "- If you are missing information needed to build a correct statement (an ambiguous name, which department, etc.), use action=clarify and ask ONE concise question instead of guessing.\n" .
        "- Use action=sql kind=read to look things up (counts, lists) — reads run immediately.\n" .
        "- Use action=assign for operational work a sub-agent should do (writing content, replying to a customer, etc.), respecting each agent's Rules.\n" .
        "- Never invent columns or tables not in the schema above.";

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
            $rr = run_sql_read($mysqli, $sql);
            $prefix = $decMsg !== '' ? $decMsg . "\n\n" : '';
            save_msg($mysqli, $email, 'assistant', $prefix . "🔎 Query:\n" . $sql . "\n\nResult:\n" . $rr['text']);
        } else {
            // Write — store as a pending op for the admin to confirm.
            $desc = $decMsg !== '' ? $decMsg : 'Database change';
            $stmt = $mysqli->prepare("INSERT INTO sql_ops (user_email, description, query, status) VALUES (?, ?, ?, 'pending')");
            $stmt->bind_param('sss', $email, $desc, $sql);
            $stmt->execute();
            $stmt->close();
            save_msg($mysqli, $email, 'assistant',
                ($decMsg !== '' ? $decMsg . "\n\n" : '') .
                "🛠️ I'd like to run this database change — please review and confirm below.");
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

    // No permission needed — run it now, with the conversation as context.
    $agentFull = load_agent($mysqli, $agentId);
    $run = execute_agent_task($mysqli, $agentFull, history_messages($mysqli));
    $result = $run['ok'] ? $run['text'] : ('Error: ' . $run['error']);
    $status = $run['ok'] ? 'completed' : 'failed';

    $stmt = $mysqli->prepare(
        'INSERT INTO tasks (user_email, agent_id, agent_name, task, status, result) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sissss', $email, $agentId, $chosen['name'], $userMsg, $status, $result);
    $stmt->execute();
    $stmt->close();

    $prefix = ($decMsg !== '' ? $decMsg . "\n\n" : '') . "✅ \"{$chosen['name']}\" handled it:\n\n";
    save_msg($mysqli, $email, 'assistant', $prefix . $result);
    echo json_encode(feed_payload($mysqli, $isAdmin));
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action']);
