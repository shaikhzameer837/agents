<?php
// run_workflow.php — web entry point that runs a workflow via the shared engine.
// Keeps running even if the browser closes (ignore_user_abort). Cron/worker use
// worker.php with the same engine, so tasks can also run with no browser at all.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/workflow_engine.php';

ignore_user_abort(true);
@set_time_limit(0);
session_write_close();
header('Content-Type: application/json');

$id     = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$resume = isset($_GET['resume']) || isset($_POST['resume']);
if ($id <= 0) { echo json_encode(['ok' => false, 'error' => 'Missing workflow id.']); exit; }

$wf = $mysqli->query('SELECT status FROM workflows WHERE id = ' . $id)->fetch_assoc();
if (!$wf) { echo json_encode(['ok' => false, 'error' => 'Workflow not found.']); exit; }
if ($wf['status'] === 'running' && !$resume) { echo json_encode(['ok' => false, 'error' => 'Already running.']); exit; }

$r = run_workflow_engine($mysqli, $id, $resume);
echo json_encode($r);
