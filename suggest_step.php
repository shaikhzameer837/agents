<?php
// suggest_step.php — given the overall task + an agent, use Claude to auto-write
// the step that agent should own, tailored to its role, knowledge and permissions.
// GET/POST: agent_id, task
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';
require_once __DIR__ . '/connectors.php';

header('Content-Type: application/json');

$agentId = (int) ($_POST['agent_id'] ?? $_GET['agent_id'] ?? 0);
$task    = trim($_POST['task'] ?? $_GET['task'] ?? '');
if ($agentId <= 0)               { echo json_encode(['ok' => false, 'error' => 'Missing agent.']); exit; }
if (!can_access_agent($mysqli, $agentId)) { echo json_encode(['ok' => false, 'error' => 'No access to this agent.']); exit; }
if ($task === '')                { echo json_encode(['ok' => false, 'error' => 'Add a task name/goal first.']); exit; }

$agent = load_agent($mysqli, $agentId);
if (!$agent) { echo json_encode(['ok' => false, 'error' => 'Agent not found.']); exit; }

// Summarise what this agent knows and may use.
$knowledge = trim((string) ($agent['knowledge'] ?? '')) . "\n" . trim((string) ($agent['knowledge_dump'] ?? ''));
$knowledge = trim($knowledge);
$rules  = json_decode($agent['rules'] ?? '[]', true);
$tables = json_decode($agent['table_permissions'] ?? '[]', true);
$conns  = [];
$cat = connector_catalog();
foreach (agent_connectors_map($mysqli, $agentId) as $key => $row) {
    if ($row['enabled'] && isset($cat[$key])) { $conns[] = $cat[$key]['name']; }
}

$system =
    "You assign ONE step of a larger task to a specific AI agent, based on what that agent is good at and allowed to use. " .
    "Return ONLY JSON: {\"title\": short label (max 6 words), \"instruction\": 1-2 concise, actionable sentences telling this agent exactly what to do for its part}.";

$user =
    "OVERALL TASK: " . $task . "\n\n" .
    "AGENT: " . $agent['name'] . " — " . $agent['position'] . " in " . $agent['department'] . "\n" .
    (is_array($rules) && $rules ? "AGENT RULES: " . implode('; ', $rules) . "\n" : '') .
    ($knowledge !== '' ? "AGENT KNOWLEDGE (excerpt): " . mb_substr($knowledge, 0, 1200) . "\n" : '') .
    (is_array($tables) && $tables ? "PERMITTED DATA TABLES: " . implode(', ', $tables) . "\n" : '') .
    ($conns ? "CONNECTED TOOLS: " . implode(', ', $conns) . "\n" : '') .
    "\nWrite the single step THIS agent should own, playing to its role, knowledge and permitted tools/data.";

$resp = claude_json($system, $user);
if (empty($resp['ok'])) { echo json_encode(['ok' => false, 'error' => $resp['error'] ?? 'Could not suggest a step.']); exit; }

echo json_encode([
    'ok'          => true,
    'title'       => trim((string) ($resp['title'] ?? '')),
    'instruction' => trim((string) ($resp['instruction'] ?? '')),
]);
