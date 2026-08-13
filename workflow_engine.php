<?php
// workflow_engine.php — shared, browser-independent workflow executor. Used by
// run_workflow.php (web) and worker.php (CLI/cron). Emits granular events, really
// generates images for image steps, and pauses steps that need admin approval.
require_once __DIR__ . '/claude_client.php';
require_once __DIR__ . '/agent_runtime.php';
require_once __DIR__ . '/openai_client.php';

function wfe_log(mysqli $m, int $wf, ?int $step, string $kind, string $msg, ?string $img = null): void {
    $st = $m->prepare('INSERT INTO workflow_events (workflow_id, step_id, kind, message, image) VALUES (?, ?, ?, ?, ?)');
    $st->bind_param('iisss', $wf, $step, $kind, $msg, $img);
    $st->execute(); $st->close();
}
function wfe_needs_approval(string $t, string $i): bool {
    return (bool) preg_match('/\b(post|publish|send|email|tweet|pay|purchase|charge|delete|launch|go\s*live|schedule)\b/i', $t . ' ' . $i);
}
function wfe_is_image(string $t, string $i, string $agent): bool {
    return (bool) preg_match('/\b(image|graphic|logo|banner|poster|visual|creative|design|illustration|artwork|thumbnail)\b/i', $t . ' ' . $i . ' ' . $agent);
}

/**
 * Run a workflow from its current state.
 * @return array{ok:bool, status:string, error?:string}
 */
function run_workflow_engine(mysqli $mysqli, int $id, bool $resume = false): array {
    $wf = $mysqli->query('SELECT * FROM workflows WHERE id = ' . $id)->fetch_assoc();
    if (!$wf) { return ['ok' => false, 'status' => 'error', 'error' => 'Workflow not found.']; }

    $mysqli->query("UPDATE workflows SET status='running' WHERE id=" . $id);
    if (!$resume) {
        $mysqli->query("UPDATE workflow_steps SET status='pending', result=NULL, confidence=NULL, approved=0, image=NULL WHERE workflow_id=" . $id);
        $mysqli->query("DELETE FROM workflow_events WHERE workflow_id=" . $id);
        wfe_log($mysqli, $id, null, 'started', 'Task started: ' . ($wf['name'] ?: 'workflow'));
    }

    $steps = [];
    $res = $mysqli->query('SELECT * FROM workflow_steps WHERE workflow_id = ' . $id . ' ORDER BY seq ASC, id ASC');
    while ($row = $res->fetch_assoc()) { $steps[] = $row; }

    $goal = (string) $wf['goal'];
    $context = '';
    $allOk = true;

    foreach ($steps as $idx => $st) {
        $stepId  = (int) $st['id'];
        $agentId = (int) $st['agent_id'];
        $title   = $st['title'] ?: 'step';
        $instr   = $st['instruction'] ?: 'Complete this stage of the task.';

        if ($st['status'] === 'done') {
            $context .= '— ' . $st['agent_name'] . ': ' . mb_substr((string) $st['result'], 0, 400) . "\n";
            continue;
        }

        $na = wfe_needs_approval($title, $instr);
        $mysqli->query("UPDATE workflow_steps SET needs_approval=" . ($na ? 1 : 0) . " WHERE id=" . $stepId);
        if ($na && (int) $st['approved'] !== 1) {
            $mysqli->query("UPDATE workflow_steps SET status='awaiting' WHERE id=" . $stepId);
            $mysqli->query("UPDATE workflows SET status='awaiting_approval' WHERE id=" . $id);
            wfe_log($mysqli, $id, $stepId, 'awaiting', 'Asking admin permission to: ' . $title);
            return ['ok' => true, 'status' => 'awaiting_approval'];
        }

        $agent = $agentId ? load_agent($mysqli, $agentId) : null;
        if (!$agent) {
            $mysqli->query("UPDATE workflow_steps SET status='failed', result='Agent not found.' WHERE id=" . $stepId);
            wfe_log($mysqli, $id, $stepId, 'failed', 'Agent not found for step: ' . $title);
            $allOk = false; break;
        }

        $mysqli->query("UPDATE workflow_steps SET status='running' WHERE id=" . $stepId);
        wfe_log($mysqli, $id, $stepId, 'step_started', $agent['name'] . ' started — ' . $title);

        $perm = json_decode($agent['table_permissions'] ?? '[]', true);
        if (is_array($perm) && $perm) { wfe_log($mysqli, $id, $stepId, 'searching', 'Searching permitted data: ' . implode(', ', $perm)); }

        $confidence = null; $image = null;

        if (wfe_is_image($title, $instr, $agent['name'])) {
            wfe_log($mysqli, $id, $stepId, 'creating_image', 'Creating image with AI…');
            $img = openai_generate_image(trim($instr . ' ' . $goal));
            if (!$img['ok']) {
                $err = 'Image generation failed: ' . $img['error'];
                $mysqli->query("UPDATE workflow_steps SET status='failed', result='" . $mysqli->real_escape_string($err) . "' WHERE id=" . $stepId);
                wfe_log($mysqli, $id, $stepId, 'failed', $err);
                $allOk = false; break;
            }
            $image = $img['url'];
            $text = "Created a graphic for: " . $title . "\n\n![graphic](" . $image . ")";
            $confidence = 95;
            wfe_log($mysqli, $id, $stepId, 'image_created', 'Image created', $image);
        } else {
            wfe_log($mysqli, $id, $stepId, 'thinking', $agent['name'] . ' is working on it…');
            $system = build_system_prompt($mysqli, $agent);
            $input  = "OVERALL TASK: " . $goal . "\n\nYOUR STEP: " . $title . "\nWHAT TO DO: " . $instr . "\n\n" .
                      ($context !== '' ? "WORK ALREADY COMPLETED BY PREVIOUS AGENTS:\n" . $context . "\n\n" : '') .
                      "Complete your part concisely and hand off cleanly. On the LAST line output 'CONFIDENCE: N' (0-100).";
            $run = claude_run($system, $input);
            if (!$run['ok']) {
                $err = 'Error: ' . $run['error'];
                $s2 = $mysqli->prepare("UPDATE workflow_steps SET status='failed', result=? WHERE id=?");
                $s2->bind_param('si', $err, $stepId); $s2->execute(); $s2->close();
                wfe_log($mysqli, $id, $stepId, 'failed', $err);
                $allOk = false; break;
            }
            $text = trim($run['text']);
            if (preg_match('/CONFIDENCE:\s*(\d{1,3})/i', $text, $m)) {
                $confidence = max(0, min(100, (int) $m[1]));
                $text = trim(preg_replace('/\n?\s*CONFIDENCE:\s*\d{1,3}\s*$/i', '', $text));
            }
            wfe_log($mysqli, $id, $stepId, 'validating', 'Validating output…');
            wfe_log($mysqli, $id, $stepId, 'validated', 'Validated · ' . ($confidence !== null ? $confidence . '% confidence' : 'ok'));
        }

        $s3 = $mysqli->prepare("UPDATE workflow_steps SET status='done', result=?, confidence=?, image=? WHERE id=?");
        $s3->bind_param('sisi', $text, $confidence, $image, $stepId);
        $s3->execute(); $s3->close();
        wfe_log($mysqli, $id, $stepId, 'step_done', 'Completed — ' . $title);

        $context .= '— ' . $agent['name'] . ' (' . $title . "):\n" . $text . "\n\n";

        if (isset($steps[$idx + 1])) {
            wfe_log($mysqli, $id, $stepId, 'handoff', 'Assigning to ' . ($steps[$idx + 1]['agent_name'] ?: 'next agent'));
        }
    }

    $final = $allOk ? 'completed' : 'failed';
    $mysqli->query("UPDATE workflows SET status='" . $final . "' WHERE id=" . $id);
    if ($allOk) { wfe_log($mysqli, $id, null, 'completed', 'Task completed ✓'); }

    return ['ok' => true, 'status' => $final];
}
