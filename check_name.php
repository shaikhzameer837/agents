<?php
// check_name.php — AJAX endpoint: is an agent name available?
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
header('Content-Type: application/json');

$name = trim($_GET['name'] ?? '');
if ($name === '') {
    echo json_encode(['available' => false, 'reason' => 'empty']);
    exit;
}

$stmt = $mysqli->prepare('SELECT id FROM agents WHERE name = ? LIMIT 1');
$stmt->bind_param('s', $name);
$stmt->execute();
$stmt->store_result();
$taken = $stmt->num_rows > 0;
$stmt->close();

echo json_encode(['available' => !$taken]);
