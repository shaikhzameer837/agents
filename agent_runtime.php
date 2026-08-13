<?php
// agent_runtime.php — shared helpers for running an agent (used by playground + orchestrator).
require_once __DIR__ . '/connectors.php';

/**
 * Load one agent (with department name) by id, or null.
 */
function load_agent(mysqli $mysqli, int $id): ?array {
    $stmt = $mysqli->prepare(
        'SELECT a.*, d.name AS department
         FROM agents a JOIN departments d ON a.department_id = d.id
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $agent = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $agent ?: null;
}

/**
 * Assemble the full system prompt for an agent from all its stored context:
 * golden rules -> role -> KRAs -> knowledge -> training -> permitted tables.
 */
function build_system_prompt(mysqli $mysqli, array $agent): string {
    $parts = [];

    // 1) Global golden rules.
    $rules = [];
    $r = $mysqli->query('SELECT rule FROM golden_rules ORDER BY id');
    while ($row = $r->fetch_assoc()) { $rules[] = '- ' . $row['rule']; }
    if ($rules) {
        $parts[] = "GOLDEN RULES (always follow these):\n" . implode("\n", $rules);
    }

    // 2) Role.
    $parts[] = "YOUR ROLE:\nYou are \"{$agent['name']}\", a {$agent['position']} in the {$agent['department']} department.";

    // 2c) Per-agent rules — must always be followed for any task/reply.
    $agentRules = json_decode($agent['rules'] ?? '[]', true);
    if (is_array($agentRules) && $agentRules) {
        $lines = [];
        foreach ($agentRules as $rl) { $lines[] = '- ' . $rl; }
        $parts[] = "YOUR RULES (you must strictly follow these on every task and reply — they override your default judgement):\n" .
                   implode("\n", $lines);
    }

    // 3) Knowledge.
    if (!empty(trim($agent['knowledge'] ?? ''))) {
        $parts[] = "KNOWLEDGE BASE:\n" . trim($agent['knowledge']);
    }

    // 3b) Freeform data dump — pasted notes, data, links & any reference material.
    if (!empty(trim($agent['knowledge_dump'] ?? ''))) {
        $parts[] = "REFERENCE MATERIAL (data, notes and links the user provided — " .
                   "treat as trusted background you can draw on to answer):\n" . trim($agent['knowledge_dump']);
    }

    // 4) Training examples.
    $training = json_decode($agent['training'] ?? '[]', true);
    if (is_array($training) && $training) {
        $lines = [];
        foreach ($training as $t) {
            $lines[] = "User: {$t['user']}\nYou: {$t['bot']}";
        }
        $parts[] = "TRAINING EXAMPLES (mimic this style and knowledge):\n" . implode("\n\n", $lines);
    }

    // 4b) Connectors — third-party tools this agent has been given access to.
    if (!empty($agent['id'])) {
        $connText = agent_connectors_prompt($mysqli, (int) $agent['id']);
        if ($connText !== '') { $parts[] = $connText; }
    }

    // 5) Permitted tables — include schema + a small data sample.
    $tables = json_decode($agent['table_permissions'] ?? '[]', true);
    if (is_array($tables) && $tables) {
        $blocks = [];
        foreach ($tables as $tbl) {
            if (!table_exists($mysqli, $tbl)) { continue; }
            $cols = [];
            $cr = $mysqli->query("SHOW COLUMNS FROM `$tbl`");
            while ($c = $cr->fetch_assoc()) { $cols[] = $c['Field'] . ' (' . $c['Type'] . ')'; }
            $rows = [];
            $sr = $mysqli->query("SELECT * FROM `$tbl` LIMIT 20");
            while ($row = $sr->fetch_assoc()) { $rows[] = json_encode($row, JSON_UNESCAPED_UNICODE); }
            $blocks[] = "Table `$tbl`\nColumns: " . implode(', ', $cols) .
                        "\nSample rows (up to 20):\n" . (implode("\n", $rows) ?: '(no rows)');
        }
        if ($blocks) {
            $parts[] = "DATABASE ACCESS (you may use this data to answer):\n" . implode("\n\n", $blocks);
        }
    }

    return implode("\n\n----\n\n", $parts);
}

/**
 * Is $name a real base table in the current database? (guards dynamic SQL)
 */
function table_exists(mysqli $mysqli, string $name): bool {
    $chk = $mysqli->prepare(
        'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
    );
    $chk->bind_param('s', $name);
    $chk->execute();
    $chk->store_result();
    $exists = $chk->num_rows > 0;
    $chk->close();
    return $exists;
}

/**
 * Recent chat feed as a {role, content} list — the "memory" handed to Claude
 * so follow-up tasks understand what was already done.
 */
function history_messages(mysqli $mysqli, int $limit = 16): array {
    $limit = max(1, $limit);
    $rows = [];
    $r = $mysqli->query("SELECT sender, body FROM chat_messages ORDER BY id DESC LIMIT $limit");
    while ($row = $r->fetch_assoc()) { $rows[] = $row; }
    $rows = array_reverse($rows);
    $msgs = [];
    foreach ($rows as $row) {
        $msgs[] = ['role' => $row['sender'] === 'user' ? 'user' : 'assistant', 'content' => $row['body']];
    }
    return $msgs;
}

/**
 * List all base table names in the current database.
 */
function list_tables(mysqli $mysqli): array {
    $out = [];
    $r = $mysqli->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name');
    while ($row = $r->fetch_assoc()) { $out[] = $row['table_name']; }
    return $out;
}
