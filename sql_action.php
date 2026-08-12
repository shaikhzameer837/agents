<?php
// sql_action.php — admin confirms (runs) or cancels a Master AI database change.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/sql_exec.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? 'unknown';

if (!$isAdmin) {
    echo json_encode(['ok' => false, 'error' => 'Only admins can run database changes.']);
    exit;
}

function save_assistant(mysqli $mysqli, string $email, string $body): void {
    $stmt = $mysqli->prepare("INSERT INTO chat_messages (user_email, sender, body) VALUES (?, 'assistant', ?)");
    $stmt->bind_param('ss', $email, $body);
    $stmt->execute();
    $stmt->close();
}

$opId     = (int) ($_POST['op_id'] ?? 0);
$decision = $_POST['decision'] ?? '';   // 'run' | 'cancel'

// Load the pending op.
$stmt = $mysqli->prepare("SELECT * FROM sql_ops WHERE id = ? AND status = 'pending' LIMIT 1");
$stmt->bind_param('i', $opId);
$stmt->execute();
$op = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$op) {
    echo json_encode(['ok' => false, 'error' => 'Operation not found or already handled.']);
    exit;
}

if ($decision === 'cancel') {
    $mysqli->query("UPDATE sql_ops SET status = 'cancelled' WHERE id = " . (int) $op['id']);
    save_assistant($mysqli, $email, "❌ Cancelled the database change:\n" . $op['query']);
    echo json_encode(['ok' => true]);
    exit;
}

if ($decision === 'run') {
    $r = run_sql_write($mysqli, $op['query']);
    $status = $r['ok'] ? 'done' : 'failed';
    $res    = $r['text'];

    $up = $mysqli->prepare('UPDATE sql_ops SET status = ?, result = ? WHERE id = ?');
    $up->bind_param('ssi', $status, $res, $op['id']);
    $up->execute();
    $up->close();

    $icon = $r['ok'] ? '✅' : '⚠️';
    save_assistant($mysqli, $email,
        "$icon Ran the database change:\n" . $op['query'] . "\n\n" . $res);
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown decision.']);
