<?php
// approve_step.php — admin approves or denies a workflow step that is waiting for
// permission. Approving marks it approved + pending so the client can resume the run.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
if (!$isAdmin) { echo json_encode(['ok' => false, 'error' => 'Only admins can approve.']); exit; }

$wfId     = (int) ($_POST['workflow_id'] ?? 0);
$stepId   = (int) ($_POST['step_id'] ?? 0);
$decision = ($_POST['decision'] ?? '') === 'approve' ? 'approve' : 'deny';
if ($wfId <= 0 || $stepId <= 0) { echo json_encode(['ok' => false, 'error' => 'Missing ids.']); exit; }

$step = $mysqli->query('SELECT * FROM workflow_steps WHERE id = ' . $stepId . ' AND workflow_id = ' . $wfId)->fetch_assoc();
if (!$step) { echo json_encode(['ok' => false, 'error' => 'Step not found.']); exit; }

function ev(mysqli $m, int $wf, int $step, string $kind, string $msg): void {
    $s = $m->prepare('INSERT INTO workflow_events (workflow_id, step_id, kind, message) VALUES (?, ?, ?, ?)');
    $s->bind_param('iiss', $wf, $step, $kind, $msg);
    $s->execute(); $s->close();
}

if ($decision === 'approve') {
    $mysqli->query("UPDATE workflow_steps SET approved=1, status='pending' WHERE id=" . $stepId);
    $mysqli->query("UPDATE workflows SET status='running' WHERE id=" . $wfId);
    ev($mysqli, $wfId, $stepId, 'approved', 'Admin approved: ' . ($step['title'] ?: 'step'));
    echo json_encode(['ok' => true, 'resume' => true]);   // client should hit run_workflow?resume=1
} else {
    $mysqli->query("UPDATE workflow_steps SET status='failed', result='Denied by admin.' WHERE id=" . $stepId);
    $mysqli->query("UPDATE workflows SET status='failed' WHERE id=" . $wfId);
    ev($mysqli, $wfId, $stepId, 'denied', 'Admin denied: ' . ($step['title'] ?: 'step'));
    echo json_encode(['ok' => true, 'resume' => false]);
}
