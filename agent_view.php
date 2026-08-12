<?php
// agent_view.php — agent details, knowledge, chatbot-style training, reporting manager.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$myEmail = $_SESSION['email'] ?? 'unknown';

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: agents.php'); exit; }

/** Record a training-timeline entry (who, what, when). */
function log_training(mysqli $mysqli, int $agentId, string $agentName, string $email, string $action, string $detail): void {
    $stmt = $mysqli->prepare('INSERT INTO training_log (agent_id, agent_name, user_email, action, detail) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issss', $agentId, $agentName, $email, $action, $detail);
    $stmt->execute();
    $stmt->close();
}

// Load the agent.
function loadAgent($mysqli, $id) {
    $stmt = $mysqli->prepare(
        'SELECT a.*, d.name AS department
         FROM agents a JOIN departments d ON a.department_id = d.id
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $agent = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $agent;
}
$agent = loadAgent($mysqli, $id);
if (!$agent) { header('Location: agents.php'); exit; }
// Access control: non-admins may only open agents assigned to them.
if (!can_access_agent($mysqli, $id)) { header('Location: agents.php'); exit; }

// Departments (id => name) for the editable department dropdown (admins).
$allDepartments = [];
$dres = $mysqli->query('SELECT id, name FROM departments ORDER BY name');
while ($drow = $dres->fetch_assoc()) { $allDepartments[(int) $drow['id']] = $drow['name']; }

$message = '';
$messageType = '';

// Decode training (JSON array of {user, bot}).
$training = json_decode($agent['training'] ?? '[]', true);
if (!is_array($training)) { $training = []; }

// --- Handle actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_details') {
        $knowledge = trim($_POST['knowledge'] ?? '');
        $mgr = ($_POST['reporting_manager_id'] ?? '') === '' ? null : (int) $_POST['reporting_manager_id'];
        // Prevent an agent reporting to itself.
        if ($mgr === $id) { $mgr = null; }
        // Table permissions (only keep real tables in this DB).
        $picked = $_POST['tables'] ?? [];
        $allowed = [];
        if (is_array($picked)) {
            foreach ($picked as $t) {
                $chk = $mysqli->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
                $chk->bind_param('s', $t);
                $chk->execute();
                $chk->store_result();
                if ($chk->num_rows > 0) { $allowed[] = $t; }
                $chk->close();
            }
        }
        $permsJson = json_encode(array_values($allowed));
        // KRAs — list of key result areas (drop empty rows).
        $kras = array_values(array_filter(array_map('trim', $_POST['kra'] ?? []), function ($k) {
            return $k !== '';
        }));
        $kraJson = json_encode($kras, JSON_UNESCAPED_UNICODE);
        // Per-agent rules (drop empty rows).
        $agentRules = array_values(array_filter(array_map('trim', $_POST['rules'] ?? []), function ($x) {
            return $x !== '';
        }));
        $rulesJson = json_encode($agentRules, JSON_UNESCAPED_UNICODE);

        // Admins may also change the agent's name, department and position.
        $identityError = '';
        if ($isAdmin) {
            $newName = trim($_POST['name'] ?? '');
            $newPos  = trim($_POST['position'] ?? '');
            $newDept = (int) ($_POST['department_id'] ?? 0);
            if ($newName === '' || $newPos === '' || !isset($allDepartments[$newDept])) {
                $identityError = 'Name, department and position are all required.';
            } else {
                // Name must stay unique across other agents.
                $u = $mysqli->prepare('SELECT id FROM agents WHERE name = ? AND id <> ? LIMIT 1');
                $u->bind_param('si', $newName, $id);
                $u->execute();
                $u->store_result();
                if ($u->num_rows > 0) { $identityError = 'Another agent already uses the name "' . htmlspecialchars($newName) . '".'; }
                $u->close();
            }
        }

        if ($identityError !== '') {
            $message = $identityError;
            $messageType = 'error';
        } else {
            if ($isAdmin) {
                $stmt = $mysqli->prepare('UPDATE agents SET name = ?, department_id = ?, position = ?, knowledge = ?, reporting_manager_id = ?, table_permissions = ?, kra = ?, rules = ? WHERE id = ?');
                $stmt->bind_param('sississsi', $newName, $newDept, $newPos, $knowledge, $mgr, $permsJson, $kraJson, $rulesJson, $id);
            } else {
                $stmt = $mysqli->prepare('UPDATE agents SET knowledge = ?, reporting_manager_id = ?, table_permissions = ?, kra = ?, rules = ? WHERE id = ?');
                $stmt->bind_param('sisssi', $knowledge, $mgr, $permsJson, $kraJson, $rulesJson, $id);
            }
            $stmt->execute();
            $stmt->close();

            // Reload so the header/tabs reflect any name/department/position change.
            $agent = loadAgent($mysqli, $id);

        // Timeline entry — save WHAT was trained, with WHO + WHEN.
        $detailParts = [];
        if ($knowledge !== '') { $detailParts[] = "Knowledge:\n" . $knowledge; }
        $detailParts[] = count($kras) . ' KRA(s), ' . count($agentRules) . ' rule(s), ' . count($allowed) . ' table permission(s)';
            log_training($mysqli, $id, $agent['name'], $myEmail, 'Updated knowledge & settings', implode("\n\n", $detailParts));

            $message = 'Details, knowledge, KRAs, rules & permissions saved.';
            $messageType = 'success';
        }
    } elseif ($action === 'add_training') {
        $u = trim($_POST['user_msg'] ?? '');
        $b = trim($_POST['bot_msg'] ?? '');
        if ($u !== '' && $b !== '') {
            $training[] = ['user' => $u, 'bot' => $b, 'ts' => date('Y-m-d H:i')];
            $json = json_encode($training, JSON_UNESCAPED_UNICODE);
            $stmt = $mysqli->prepare('UPDATE agents SET training = ? WHERE id = ?');
            $stmt->bind_param('si', $json, $id);
            $stmt->execute();
            $stmt->close();
            log_training($mysqli, $id, $agent['name'], $myEmail, 'Added training example', "User: {$u}\nAI: {$b}");
            $message = 'Training example added.';
            $messageType = 'success';
        } else {
            $message = 'Both the user message and the AI response are required.';
            $messageType = 'error';
        }
    } elseif ($action === 'delete_training') {
        $idx = (int) ($_POST['index'] ?? -1);
        if (isset($training[$idx])) {
            array_splice($training, $idx, 1);
            $json = json_encode($training, JSON_UNESCAPED_UNICODE);
            $stmt = $mysqli->prepare('UPDATE agents SET training = ? WHERE id = ?');
            $stmt->bind_param('si', $json, $id);
            $stmt->execute();
            $stmt->close();
            $message = 'Training example removed.';
            $messageType = 'success';
        }
    } elseif ($action === 'save_access' && $isAdmin) {
        // Grant/revoke which non-admin users can access THIS agent.
        $picked = $_POST['users'] ?? [];
        $mysqli->query('DELETE FROM user_agents WHERE agent_id = ' . (int) $id);
        if (is_array($picked)) {
            $ins = $mysqli->prepare('INSERT IGNORE INTO user_agents (user_id, agent_id) VALUES (?, ?)');
            foreach ($picked as $uidPick) {
                $uidPick = (int) $uidPick;
                // Only allow real, non-admin users.
                $c = $mysqli->prepare('SELECT 1 FROM users WHERE id = ? AND role = 0 LIMIT 1');
                $c->bind_param('i', $uidPick);
                $c->execute();
                $c->store_result();
                $ok = $c->num_rows > 0;
                $c->close();
                if ($ok) { $ins->bind_param('ii', $uidPick, $id); $ins->execute(); }
            }
            $ins->close();
        }
        $message = 'Agent access updated.';
        $messageType = 'success';
    }

    // Reload after any change.
    $agent = loadAgent($mysqli, $id);
    $training = json_decode($agent['training'] ?? '[]', true);
    if (!is_array($training)) { $training = []; }
}

// Other agents (for the reporting-manager dropdown).
$others = [];
$stmt = $mysqli->prepare('SELECT id, name, position FROM agents WHERE id <> ? ORDER BY name');
$stmt->bind_param('i', $id);
$stmt->execute();
$r = $stmt->get_result();
while ($row = $r->fetch_assoc()) { $others[] = $row; }
$stmt->close();

// All tables in this database (for the permissions tab).
$allTables = [];
$tr = $mysqli->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name');
while ($row = $tr->fetch_assoc()) { $allTables[] = $row['table_name']; }

// Currently permitted tables for this agent.
$agentTables = json_decode($agent['table_permissions'] ?? '[]', true);
if (!is_array($agentTables)) { $agentTables = []; }

// KRAs for this agent.
$agentKras = json_decode($agent['kra'] ?? '[]', true);
if (!is_array($agentKras)) { $agentKras = []; }

// Per-agent rules.
$agentRules = json_decode($agent['rules'] ?? '[]', true);
if (!is_array($agentRules)) { $agentRules = []; }

// Non-admin users + which of them can access this agent (for the User & Permission tab).
$normalUsers = [];
$accessUserIds = [];
if ($isAdmin) {
    $ur = $mysqli->query('SELECT id, email FROM users WHERE role = 0 ORDER BY email');
    while ($row = $ur->fetch_assoc()) { $normalUsers[] = $row; }
    $ustmt = $mysqli->prepare('SELECT user_id FROM user_agents WHERE agent_id = ?');
    $ustmt->bind_param('i', $id);
    $ustmt->execute();
    $ures = $ustmt->get_result();
    while ($row = $ures->fetch_assoc()) { $accessUserIds[] = (int) $row['user_id']; }
    $ustmt->close();
}

// Training timeline for this agent (who trained it, what, when).
$timeline = [];
$tstmt = $mysqli->prepare('SELECT user_email, action, detail, created_at FROM training_log WHERE agent_id = ? ORDER BY id DESC LIMIT 50');
$tstmt->bind_param('i', $id);
$tstmt->execute();
$tr = $tstmt->get_result();
while ($row = $tr->fetch_assoc()) { $timeline[] = $row; }
$tstmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($agent['name']) ?> — Agent</title>
<style>
    :root {
        --bg: #f4f6fb; --sidebar: #1f2937; --sidebar-hover: #374151;
        --accent: #4f46e5; --accent-hover: #4338ca; --card: #ffffff;
        --text: #1f2937; --muted: #6b7280; --border: #e5e7eb;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: var(--bg); color: var(--text); display: flex; min-height: 100vh; }
    .sidebar { width: 240px; background: var(--sidebar); color: #e5e7eb; flex-shrink: 0; transition: margin-left .25s ease; display: flex; flex-direction: column; }
    .sidebar.collapsed { margin-left: -240px; }
    .sidebar .brand { padding: 20px; font-size: 1.25rem; font-weight: 700; border-bottom: 1px solid var(--sidebar-hover); }
    .sidebar nav a { display: block; padding: 14px 20px; color: #cbd5e1; text-decoration: none; border-left: 3px solid transparent; }
    .sidebar nav a:hover, .sidebar nav a.active { background: var(--sidebar-hover); border-left-color: var(--accent); color: #fff; }
    .sidebar .spacer { flex: 1; }
    .sidebar .user { padding: 16px 20px; font-size: .8rem; color: #9ca3af; border-top: 1px solid var(--sidebar-hover); }
    .sidebar .user a { color: #f87171; text-decoration: none; }
    .main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
    .topbar { background: var(--card); border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 16px; padding: 14px 24px; }
    .hamburger { background: none; border: none; cursor: pointer; padding: 8px; display: flex; flex-direction: column; gap: 5px; border-radius: 6px; }
    .hamburger:hover { background: var(--bg); }
    .hamburger span { display: block; width: 24px; height: 3px; background: var(--text); border-radius: 2px; }
    .topbar h1 { font-size: 1.15rem; font-weight: 600; }
    .topbar .back { margin-left: auto; font-size: .85rem; color: var(--accent); text-decoration: none; }

    .content { padding: 28px 24px; display: flex; gap: 22px; align-items: flex-start; flex-wrap: wrap; }
    .col-main { flex: 3; min-width: 340px; }
    .col-side { flex: 1; min-width: 280px; position: sticky; top: 20px; }
    .timeline-card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .timeline-card h3 { font-size: 1.05rem; margin-bottom: 4px; }
    .timeline-card .sub { color: var(--muted); font-size: .82rem; margin-bottom: 16px; }
    .tl { list-style: none; position: relative; padding-left: 20px; }
    .tl::before { content: ''; position: absolute; left: 6px; top: 4px; bottom: 4px; width: 2px; background: var(--border); }
    .tl li { position: relative; padding: 0 0 16px 10px; }
    .tl li::before { content: ''; position: absolute; left: -18px; top: 3px; width: 10px; height: 10px; border-radius: 50%; background: var(--accent); border: 2px solid #fff; box-shadow: 0 0 0 2px var(--border); }
    .tl .tl-act { font-weight: 600; font-size: .88rem; }
    .tl .tl-meta { color: var(--muted); font-size: .74rem; margin: 2px 0 5px; }
    .tl .tl-detail { font-size: .8rem; color: #374151; white-space: pre-wrap; word-wrap: break-word; background: #f9fafb; border: 1px solid var(--border); border-radius: 7px; padding: 8px 10px; max-height: 130px; overflow: auto; }
    .tl-empty { color: var(--muted); font-size: .85rem; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 26px; box-shadow: 0 1px 3px rgba(0,0,0,.05); margin-bottom: 22px; }
    .card h2 { font-size: 1.15rem; margin-bottom: 4px; }
    .card p.sub { color: var(--muted); margin-bottom: 18px; font-size: .88rem; }

    .agent-head { display: flex; align-items: center; gap: 16px; margin-bottom: 8px; }
    .avatar { width: 54px; height: 54px; border-radius: 12px; background: linear-gradient(135deg,#4f46e5,#7c3aed); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.5rem; font-weight:700; }
    .agent-head .meta h1 { font-size: 1.4rem; }
    .agent-head .meta span { color: var(--muted); font-size: .9rem; }

    .tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--border); margin-bottom: 22px; }
    .tabs button { background: none; border: none; padding: 12px 18px; cursor: pointer; font-size: .92rem; font-weight: 600; color: var(--muted); border-bottom: 2px solid transparent; }
    .tabs button.active { color: var(--accent); border-bottom-color: var(--accent); }
    .tab-pane { display: none; }
    .tab-pane.active { display: block; }

    .field { margin-bottom: 18px; }
    .field label { display: block; font-weight: 600; font-size: .875rem; margin-bottom: 8px; }
    .field input, .field select, .field textarea { width: 100%; padding: 11px 12px; font-size: .95rem; border: 1px solid var(--border); border-radius: 8px; background: #fff; color: var(--text); font-family: inherit; }
    .field textarea { min-height: 150px; resize: vertical; }
    .field input:focus, .field select:focus, .field textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
    .btn { background: var(--accent); color: #fff; border: none; padding: 11px 22px; font-weight: 600; border-radius: 8px; cursor: pointer; }
    .btn:hover { background: var(--accent-hover); }
    .btn.sm { padding: 6px 12px; font-size: .8rem; }
    .btn.ghost { background: #f3f4f6; color: #374151; }

    .alert { padding: 13px 16px; border-radius: 8px; margin-bottom: 20px; font-size: .9rem; }
    .alert.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }

    /* chatbot training */
    .chat { background: #f9fafb; border: 1px solid var(--border); border-radius: 12px; padding: 18px; max-height: 420px; overflow-y: auto; margin-bottom: 20px; }
    .chat .empty { color: var(--muted); text-align: center; padding: 30px 0; font-size: .9rem; }
    .pair { margin-bottom: 18px; }
    .bubble { max-width: 78%; padding: 10px 14px; border-radius: 14px; font-size: .9rem; line-height: 1.4; margin-bottom: 6px; white-space: pre-wrap; word-wrap: break-word; }
    .bubble.user { background: #e0e7ff; color: #1e1b4b; margin-left: auto; border-bottom-right-radius: 4px; }
    .bubble.bot { background: #fff; border: 1px solid var(--border); border-bottom-left-radius: 4px; }
    .pair .row { display: flex; align-items: center; gap: 8px; }
    .pair .ts { font-size: .72rem; color: var(--muted); }
    .del { background: none; border: none; color: #dc2626; cursor: pointer; font-size: .78rem; }
    .train-form { display: grid; grid-template-columns: 1fr 1fr auto; gap: 10px; align-items: start; }
    .train-form textarea { min-height: 60px; }
    @media (max-width: 760px) { .train-form { grid-template-columns: 1fr; } }

    .perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px; }
    .perm-item { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 8px; cursor: pointer; font-size: .9rem; }
    .perm-item:hover { background: #f9fafb; }
    .perm-item input { width: 16px; height: 16px; }

    .kra-row { display: flex; gap: 8px; margin-bottom: 10px; align-items: center; }
    .kra-row .kra-num { width: 26px; height: 26px; flex-shrink: 0; background: #dcfce7; color: #166534; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 700; }
    .kra-row input { flex: 1; }
    .kra-remove { background: #fee2e2; color: #b91c1c; border: none; width: 34px; height: 34px; border-radius: 8px; cursor: pointer; font-size: 1.1rem; line-height: 1; flex-shrink: 0; }
    .kra-remove:hover { background: #fecaca; }
    .add-kra { background: #f0fdf4; color: #166534; border: 1px dashed #4ade80; padding: 9px 16px; border-radius: 8px; cursor: pointer; font-size: .875rem; font-weight: 600; margin-top: 4px; }
    .add-kra:hover { background: #dcfce7; }

    .rule-row { display: flex; gap: 8px; margin-bottom: 10px; align-items: center; }
    .rule-row .rule-num { width: 26px; height: 26px; flex-shrink: 0; background: #e0e7ff; color: #3730a3; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 700; }
    .rule-row input { flex: 1; }
    .rule-remove { background: #fee2e2; color: #b91c1c; border: none; width: 34px; height: 34px; border-radius: 8px; cursor: pointer; font-size: 1.1rem; line-height: 1; flex-shrink: 0; }
    .rule-remove:hover { background: #fecaca; }
    .add-rule { background: #eef2ff; color: #3730a3; border: 1px dashed #818cf8; padding: 9px 16px; border-radius: 8px; cursor: pointer; font-size: .875rem; font-weight: 600; margin-top: 4px; }
    .add-rule:hover { background: #e0e7ff; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php" class="active">👥 Agent List</a>
            <a href="departments.php">🏢 Department</a>
            <a href="playground.php">🧪 Playground</a>
            <a href="tasks.php">📋 Task Logs</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user">
            <?= htmlspecialchars($_SESSION['email']) ?><?= $isAdmin ? ' (admin)' : '' ?><br>
            <a href="logout.php">Sign out</a>
        </div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Agent Details</h1>
            <a href="agents.php" class="back">← Back to list</a>
        </div>

        <div class="content">
          <div class="col-main">
            <?php if ($message): ?>
                <div class="alert <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="card">
                <div class="agent-head">
                    <div class="avatar"><?= strtoupper(substr($agent['name'], 0, 1)) ?></div>
                    <div class="meta">
                        <h1><?= htmlspecialchars($agent['name']) ?></h1>
                        <span><?= htmlspecialchars($agent['position']) ?> · <?= htmlspecialchars($agent['department']) ?></span>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="tabs">
                    <button class="tab-btn active" data-tab="details">Details</button>
                    <button class="tab-btn" data-tab="knowledge">Knowledge</button>
                    <button class="tab-btn" data-tab="kra">KRA</button>
                    <button class="tab-btn" data-tab="rules">Rules</button>
                    <button class="tab-btn" data-tab="permissions">Table Access</button>
                    <button class="tab-btn" data-tab="training">Training <span style="opacity:.6">(<?= count($training) ?>)</span></button>
                    <?php if ($isAdmin): ?><button class="tab-btn" data-tab="users">User &amp; Permission</button><?php endif; ?>
                </div>

                <!-- DETAILS + KNOWLEDGE + REPORTING MANAGER (saved together) -->
                <form method="post" action="?id=<?= $id ?>">
                    <input type="hidden" name="action" value="save_details">

                    <div class="tab-pane active" data-pane="details">
                        <h2>General</h2>
                        <p class="sub">Basic information and who this agent reports to.</p>
                        <div class="field">
                            <label for="name">Name</label>
                            <input type="text" id="name" name="name" value="<?= htmlspecialchars($agent['name']) ?>"
                                   <?= $isAdmin ? 'required' : 'disabled' ?>>
                        </div>
                        <div class="row" style="display:flex; gap:16px; flex-wrap:wrap;">
                            <div class="field" style="flex:1; min-width:180px;">
                                <label for="department_id">Department</label>
                                <?php if ($isAdmin): ?>
                                    <select id="department_id" name="department_id" required>
                                        <?php foreach ($allDepartments as $did => $dname): ?>
                                            <option value="<?= (int) $did ?>" <?= ((int) $agent['department_id'] === (int) $did) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dname) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="text" value="<?= htmlspecialchars($agent['department']) ?>" disabled>
                                <?php endif; ?>
                            </div>
                            <div class="field" style="flex:1; min-width:180px;">
                                <label for="position">Position</label>
                                <input type="text" id="position" name="position" value="<?= htmlspecialchars($agent['position']) ?>"
                                       <?= $isAdmin ? 'required' : 'disabled' ?>>
                            </div>
                        </div>
                        <div class="field">
                            <label for="reporting_manager_id">Reporting Manager (another AI agent)</label>
                            <select id="reporting_manager_id" name="reporting_manager_id">
                                <option value="">— None —</option>
                                <?php foreach ($others as $o): ?>
                                    <option value="<?= (int) $o['id'] ?>"
                                        <?= ((int) $agent['reporting_manager_id'] === (int) $o['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($o['name']) ?> (<?= htmlspecialchars($o['position']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="tab-pane" data-pane="knowledge">
                        <h2>Knowledge Base</h2>
                        <p class="sub">Facts, policies and context the AI should always know.</p>
                        <div class="field">
                            <label for="knowledge">Knowledge</label>
                            <textarea id="knowledge" name="knowledge"
                                placeholder="e.g. Business hours are 9am–6pm. Refund window is 30 days..."><?= htmlspecialchars($agent['knowledge'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="tab-pane" data-pane="kra">
                        <h2>KRA — Key Result Areas</h2>
                        <p class="sub">The agent's responsibilities and objectives. It uses these to know what to do and what else it should be doing.</p>
                        <div id="kraWrap">
                            <?php
                            $kraList = $agentKras ?: [''];
                            foreach ($kraList as $i => $k): ?>
                                <div class="kra-row">
                                    <span class="kra-num"><?= $i + 1 ?></span>
                                    <input type="text" name="kra[]" value="<?= htmlspecialchars($k) ?>"
                                           placeholder="e.g. Respond to every customer within 2 minutes">
                                    <button type="button" class="kra-remove" title="Remove">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-kra" id="addKra">+ Add KRA</button>
                    </div>

                    <div class="tab-pane" data-pane="rules">
                        <h2>Rules</h2>
                        <p class="sub">Rules this agent must always follow when doing a task or replying (e.g. tone, do's & don'ts, escalation).</p>
                        <div id="ruleWrap">
                            <?php
                            $ruleList = $agentRules ?: [''];
                            foreach ($ruleList as $i => $rl): ?>
                                <div class="rule-row">
                                    <span class="rule-num"><?= $i + 1 ?></span>
                                    <input type="text" name="rules[]" value="<?= htmlspecialchars($rl) ?>"
                                           placeholder="e.g. Never promise a discount above 10% without manager approval">
                                    <button type="button" class="rule-remove" title="Remove">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-rule" id="addRule">+ Add Rule</button>
                    </div>

                    <div class="tab-pane" data-pane="permissions">
                        <h2>Table Access (Training Data)</h2>
                        <p class="sub">Pick which database tables this agent may read when running a task in the playground.</p>
                        <div class="perm-grid">
                            <?php foreach ($allTables as $tbl): ?>
                                <label class="perm-item">
                                    <input type="checkbox" name="tables[]" value="<?= htmlspecialchars($tbl) ?>"
                                        <?= in_array($tbl, $agentTables, true) ? 'checked' : '' ?>>
                                    <span><?= htmlspecialchars($tbl) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div style="border-top:1px solid var(--border); padding-top:16px;" class="save-details-bar" id="saveDetailsBar">
                        <button type="submit" class="btn">Save changes</button>
                    </div>
                </form>

                <!-- TRAINING (chatbot style) -->
                <div class="tab-pane" data-pane="training">
                    <h2>Training</h2>
                    <p class="sub">Teach the AI by adding example conversations. Stored with this agent.</p>

                    <div class="chat">
                        <?php if (empty($training)): ?>
                            <div class="empty">No training examples yet. Add your first one below.</div>
                        <?php else: ?>
                            <?php foreach ($training as $i => $t): ?>
                                <div class="pair">
                                    <div class="bubble user"><?= htmlspecialchars($t['user']) ?></div>
                                    <div class="bubble bot"><?= htmlspecialchars($t['bot']) ?></div>
                                    <div class="row">
                                        <span class="ts"><?= htmlspecialchars($t['ts'] ?? '') ?></span>
                                        <form method="post" action="?id=<?= $id ?>" onsubmit="return confirm('Remove this training example?');" style="margin-left:auto;">
                                            <input type="hidden" name="action" value="delete_training">
                                            <input type="hidden" name="index" value="<?= $i ?>">
                                            <button class="del" type="submit">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="?id=<?= $id ?>">
                        <input type="hidden" name="action" value="add_training">
                        <div class="train-form">
                            <div class="field" style="margin:0;">
                                <label for="user_msg">User says</label>
                                <textarea id="user_msg" name="user_msg" placeholder="What's your refund policy?" required></textarea>
                            </div>
                            <div class="field" style="margin:0;">
                                <label for="bot_msg">AI should reply</label>
                                <textarea id="bot_msg" name="bot_msg" placeholder="We offer full refunds within 30 days." required></textarea>
                            </div>
                            <div class="field" style="margin:0; align-self:end;">
                                <label>&nbsp;</label>
                                <button type="submit" class="btn">Train</button>
                            </div>
                        </div>
                    </form>
                </div>

                <?php if ($isAdmin): ?>
                <!-- USER & PERMISSION (which non-admin users can access this agent) -->
                <div class="tab-pane" data-pane="users">
                    <h2>User &amp; Permission</h2>
                    <p class="sub">Non-admin users you tick here can see and use <strong><?= htmlspecialchars($agent['name']) ?></strong> when they log in. Others won't see it at all.</p>
                    <form method="post" action="?id=<?= $id ?>">
                        <input type="hidden" name="action" value="save_access">
                        <?php if (empty($normalUsers)): ?>
                            <p class="sub">No non-admin users exist yet. Create some on the <a href="users.php">Users</a> page.</p>
                        <?php else: ?>
                            <div class="perm-grid">
                                <?php foreach ($normalUsers as $nu): ?>
                                    <label class="perm-item">
                                        <input type="checkbox" name="users[]" value="<?= (int) $nu['id'] ?>"
                                            <?= in_array((int) $nu['id'], $accessUserIds, true) ? 'checked' : '' ?>>
                                        <span><?= htmlspecialchars($nu['email']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div style="border-top:1px solid var(--border); padding-top:16px; margin-top:16px;">
                                <button type="submit" class="btn">Save Access</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
                <?php endif; ?>
            </div>
          </div><!-- /col-main -->

          <div class="col-side">
            <div class="timeline-card">
                <h3>🕒 Training Timeline</h3>
                <p class="sub">What has been trained on this agent, by whom.</p>
                <?php if (empty($timeline)): ?>
                    <div class="tl-empty">No training activity yet. Save knowledge or add a training example to start the timeline.</div>
                <?php else: ?>
                    <ul class="tl">
                        <?php foreach ($timeline as $ev): ?>
                            <li>
                                <div class="tl-act"><?= htmlspecialchars($ev['action']) ?></div>
                                <div class="tl-meta"><?= htmlspecialchars($ev['user_email']) ?> · <?= htmlspecialchars($ev['created_at']) ?></div>
                                <?php if (!empty(trim($ev['detail'] ?? ''))): ?>
                                    <div class="tl-detail"><?= htmlspecialchars($ev['detail']) ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
          </div><!-- /col-side -->
        </div>
    </div>

<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });

    // KRA rows: add / remove
    const kraWrap = document.getElementById('kraWrap');
    function renumberKra() {
        kraWrap.querySelectorAll('.kra-row').forEach(function (row, i) {
            row.querySelector('.kra-num').textContent = i + 1;
        });
    }
    document.getElementById('addKra').addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'kra-row';
        row.innerHTML =
            '<span class="kra-num"></span>' +
            '<input type="text" name="kra[]" placeholder="Add another responsibility">' +
            '<button type="button" class="kra-remove" title="Remove">&times;</button>';
        kraWrap.appendChild(row);
        renumberKra();
        row.querySelector('input').focus();
    });
    kraWrap.addEventListener('click', function (e) {
        if (e.target.classList.contains('kra-remove')) {
            const rows = kraWrap.querySelectorAll('.kra-row');
            if (rows.length > 1) {
                e.target.closest('.kra-row').remove();
            } else {
                e.target.closest('.kra-row').querySelector('input').value = '';
            }
            renumberKra();
        }
    });

    // Rule rows: add / remove
    const ruleWrap = document.getElementById('ruleWrap');
    function renumberRules() {
        ruleWrap.querySelectorAll('.rule-row').forEach(function (row, i) {
            row.querySelector('.rule-num').textContent = i + 1;
        });
    }
    document.getElementById('addRule').addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'rule-row';
        row.innerHTML =
            '<span class="rule-num"></span>' +
            '<input type="text" name="rules[]" placeholder="Add another rule">' +
            '<button type="button" class="rule-remove" title="Remove">&times;</button>';
        ruleWrap.appendChild(row);
        renumberRules();
        row.querySelector('input').focus();
    });
    ruleWrap.addEventListener('click', function (e) {
        if (e.target.classList.contains('rule-remove')) {
            const rows = ruleWrap.querySelectorAll('.rule-row');
            if (rows.length > 1) {
                e.target.closest('.rule-row').remove();
            } else {
                e.target.closest('.rule-row').querySelector('input').value = '';
            }
            renumberRules();
        }
    });

    const tabBtns = document.querySelectorAll('.tab-btn');
    const panes = document.querySelectorAll('.tab-pane');
    const saveBar = document.getElementById('saveDetailsBar');

    function showTab(tab) {
        tabBtns.forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        panes.forEach(p => p.classList.toggle('active', p.dataset.pane === tab));
        // The shared Save bar belongs to the details form only (not training / users).
        saveBar.style.display = (tab === 'training' || tab === 'users') ? 'none' : 'block';
    }
    tabBtns.forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));

    // If the last action was a training change, reopen the training tab.
    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['add_training','delete_training'], true)): ?>
        showTab('training');
    <?php endif; ?>
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
</body>
</html>
