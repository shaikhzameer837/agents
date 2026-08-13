<?php
// schedule_action.php — manage a scheduled/queued task: run now, pause, resume, cancel.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

header('Content-Type: application/json');

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';
$id  = (int) ($_POST['id'] ?? 0);
$act = $_POST['act'] ?? '';
if ($id <= 0) { echo json_encode(['ok' => false, 'error' => 'Missing id.']); exit; }

$wf = $mysqli->query('SELECT * FROM workflows WHERE id = ' . $id)->fetch_assoc();
if (!$wf) { echo json_encode(['ok' => false, 'error' => 'Not found.']); exit; }
// Only the creator or an admin may manage it.
if (!$isAdmin && ($wf['created_by'] ?? '') !== $email) { echo json_encode(['ok' => false, 'error' => 'No access.']); exit; }

switch ($act) {
    case 'run':      // client will then hit run_workflow.php to execute immediately
        $mysqli->query("UPDATE workflows SET status='queued' WHERE id=" . $id);
        echo json_encode(['ok' => true, 'run' => true]);
        break;

    case 'pause':
        $mysqli->query("UPDATE workflows SET status='paused' WHERE id=" . $id);
        echo json_encode(['ok' => true]);
        break;

    case 'resume':
        $recurs = ($wf['repeat_interval'] ?? 'none') !== 'none' || !empty($wf['scheduled_at']);
        if ($recurs) {
            $next = $wf['next_run_at'] ?: ($wf['scheduled_at'] ?: date('Y-m-d H:i:s'));
            $stmt = $mysqli->prepare("UPDATE workflows SET status='scheduled', next_run_at=? WHERE id=?");
            $stmt->bind_param('si', $next, $id);
            $stmt->execute(); $stmt->close();
        } else {
            $mysqli->query("UPDATE workflows SET status='queued' WHERE id=" . $id);
        }
        echo json_encode(['ok' => true]);
        break;

    case 'cancel':
        $mysqli->query('DELETE FROM workflow_events WHERE workflow_id=' . $id);
        $mysqli->query('DELETE FROM workflow_steps WHERE workflow_id=' . $id);
        $mysqli->query('DELETE FROM workflows WHERE id=' . $id);
        echo json_encode(['ok' => true]);
        break;

    default:
        echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
}
