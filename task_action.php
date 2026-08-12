<?php
// task_action.php — admin approves or denies a task that is awaiting permission.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? 'unknown';

function save_msg2(mysqli $mysqli, string $email, string $body): void {
    $stmt = $mysqli->prepare("INSERT INTO chat_messages (user_email, sender, body) VALUES (?, 'assistant', ?)");
    $stmt->bind_param('ss', $email, $body);
    $stmt->execute();
    $stmt->close();
}

if (!$isAdmin) {
    echo json_encode(['ok' => false, 'error' => 'Only admins can approve or deny tasks.']);
    exit;
}

$taskId = (int) ($_POST['task_id'] ?? 0);
$decision = $_POST['decision'] ?? '';   // 'approve' | 'deny'

// Load the task.
$stmt = $mysqli->prepare("SELECT * FROM tasks WHERE id = ? AND status = 'awaiting_permission' LIMIT 1");
$stmt->bind_param('i', $taskId);
$stmt->execute();
$task = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$task) {
    echo json_encode(['ok' => false, 'error' => 'Task not found or already handled.']);
    exit;
}

if ($decision === 'deny') {
    $mysqli->query("UPDATE tasks SET status = 'denied' WHERE id = " . (int) $task['id']);
    save_msg2($mysqli, $email, "❌ Admin denied access for \"{$task['agent_name']}\" on task: \"{$task['task']}\". It was not run.");
    echo json_encode(['ok' => true]);
    exit;
}

if ($decision === 'approve') {
    $agentId = (int) $task['agent_id'];
    $needed  = json_decode($task['needed_tables'] ?? '[]', true) ?: [];

    // Grant the needed tables to the agent (merge into its permissions).
    $agent = load_agent($mysqli, $agentId);
    if (!$agent) {
        $mysqli->query("UPDATE tasks SET status = 'denied' WHERE id = " . (int) $task['id']);
        save_msg2($mysqli, $email, "⚠️ The agent for this task no longer exists. Task cancelled.");
        echo json_encode(['ok' => true]);
        exit;
    }
    $have = json_decode($agent['table_permissions'] ?? '[]', true) ?: [];
    $merged = array_values(array_unique(array_merge($have, array_filter($needed, fn($t) => table_exists($mysqli, $t)))));
    $permJson = json_encode($merged);
    $up = $mysqli->prepare('UPDATE agents SET table_permissions = ? WHERE id = ?');
    $up->bind_param('si', $permJson, $agentId);
    $up->execute();
    $up->close();

    // Re-load with new permissions and run — with conversation memory + the task.
    $agent = load_agent($mysqli, $agentId);
    $context = history_messages($mysqli);
    $context[] = ['role' => 'user', 'content' => 'Now complete this approved task: ' . $task['task']];
    $run = claude_run(build_system_prompt($mysqli, $agent), $context);
    $result = $run['ok'] ? $run['text'] : ('Error: ' . $run['error']);
    $status = $run['ok'] ? 'completed' : 'failed';

    $up = $mysqli->prepare('UPDATE tasks SET status = ?, result = ? WHERE id = ?');
    $up->bind_param('ssi', $status, $result, $task['id']);
    $up->execute();
    $up->close();

    save_msg2($mysqli, $email,
        "✅ Admin approved access to " . implode(', ', $needed) . " for \"{$task['agent_name']}\".\n\n" .
        "\"{$task['agent_name']}\" then completed the task:\n\n" . $result);
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown decision.']);
