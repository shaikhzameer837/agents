<?php
// worker.php — background runner for queued & scheduled task workflows.
// Run from cron/launchd every minute:
//   /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/agents/worker.php
// It picks up any workflow that is queued, or scheduled and now due, and runs it
// through the shared engine — no browser required. Repeating tasks are re-scheduled.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit("CLI only\n"); }

require __DIR__ . '/db.php';
require __DIR__ . '/workflow_engine.php';

@set_time_limit(0);

function next_run(string $interval): ?string {
    switch ($interval) {
        case 'hourly': return date('Y-m-d H:i:s', strtotime('+1 hour'));
        case 'daily':  return date('Y-m-d H:i:s', strtotime('+1 day'));
        case 'weekly': return date('Y-m-d H:i:s', strtotime('+7 days'));
        default:       return null;
    }
}

$due = [];
$r = $mysqli->query(
    "SELECT id FROM workflows
     WHERE status='queued'
        OR (status='scheduled' AND next_run_at IS NOT NULL AND next_run_at <= NOW())
     ORDER BY id ASC LIMIT 20"
);
while ($x = $r->fetch_assoc()) { $due[] = (int) $x['id']; }

$ran = 0;
foreach ($due as $id) {
    // Atomically claim it so two worker runs can't double-execute.
    $mysqli->query("UPDATE workflows SET status='running' WHERE id=$id AND status IN ('queued','scheduled')");
    if ($mysqli->affected_rows !== 1) { continue; }

    $res = run_workflow_engine($mysqli, $id, false);
    $ran++;

    // Re-schedule repeating tasks after a clean completion.
    $wf = $mysqli->query("SELECT repeat_interval FROM workflows WHERE id=$id")->fetch_assoc();
    if (($res['status'] ?? '') === 'completed' && ($wf['repeat_interval'] ?? 'none') !== 'none') {
        $nr = next_run($wf['repeat_interval']);
        if ($nr) {
            $stmt = $mysqli->prepare("UPDATE workflows SET status='scheduled', next_run_at=?, scheduled_at=? WHERE id=?");
            $stmt->bind_param('ssi', $nr, $nr, $id);
            $stmt->execute(); $stmt->close();
        }
    }
    echo date('c') . " ran workflow #$id -> " . ($res['status'] ?? '?') . "\n";
}

if ($ran === 0) { echo date('c') . " nothing due\n"; }
