<?php
// agent_view.php — agent details, knowledge, chatbot-style training, reporting manager.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require_once __DIR__ . '/connectors.php';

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
        $knowledgeDump = trim($_POST['knowledge_dump'] ?? '');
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
                $stmt = $mysqli->prepare('UPDATE agents SET name = ?, department_id = ?, position = ?, knowledge = ?, knowledge_dump = ?, reporting_manager_id = ?, table_permissions = ?, rules = ? WHERE id = ?');
                $stmt->bind_param('sisssissi', $newName, $newDept, $newPos, $knowledge, $knowledgeDump, $mgr, $permsJson, $rulesJson, $id);
            } else {
                $stmt = $mysqli->prepare('UPDATE agents SET knowledge = ?, knowledge_dump = ?, reporting_manager_id = ?, table_permissions = ?, rules = ? WHERE id = ?');
                $stmt->bind_param('ssissi', $knowledge, $knowledgeDump, $mgr, $permsJson, $rulesJson, $id);
            }
            $stmt->execute();
            $stmt->close();

            // Reload so the header/tabs reflect any name/department/position change.
            $agent = loadAgent($mysqli, $id);

        // Timeline entry — save WHAT was trained, with WHO + WHEN.
        $detailParts = [];
        if ($knowledge !== '') { $detailParts[] = "Knowledge:\n" . $knowledge; }
        if ($knowledgeDump !== '') { $detailParts[] = 'Data dump updated (' . number_format(mb_strlen($knowledgeDump)) . ' chars)'; }
        $detailParts[] = count($agentRules) . ' rule(s), ' . count($allowed) . ' table permission(s)';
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
    } elseif ($action === 'upload_avatar') {
        // Upload an icon / image for this agent.
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $message = 'Image upload failed. Please try again.'; $messageType = 'error';
        } else {
            $f = $_FILES['avatar'];
            $info = @getimagesize($f['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $mime = $info['mime'] ?? '';
            if ($f['size'] > 3 * 1024 * 1024) {
                $message = 'Image is too large (max 3MB).'; $messageType = 'error';
            } elseif (!$info || !isset($allowed[$mime])) {
                $message = 'Please upload a JPG, PNG, GIF or WebP image.'; $messageType = 'error';
            } else {
                $dir = __DIR__ . '/uploads/avatars';
                if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                $fname = 'agent_' . $id . '_' . substr(md5(uniqid('', true)), 0, 8) . '.' . $allowed[$mime];
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                    $old = $agent['avatar'] ?? '';
                    $rel = 'uploads/avatars/' . $fname;
                    $up = $mysqli->prepare('UPDATE agents SET avatar = ? WHERE id = ?');
                    $up->bind_param('si', $rel, $id);
                    $up->execute(); $up->close();
                    if ($old && strpos($old, 'uploads/avatars/') === 0 && is_file(__DIR__ . '/' . $old)) { @unlink(__DIR__ . '/' . $old); }
                    log_training($mysqli, $id, $agent['name'], $myEmail, 'Updated image', 'Uploaded a new agent image');
                    $message = 'Agent image updated.'; $messageType = 'success';
                } else {
                    $message = 'Could not save the image.'; $messageType = 'error';
                }
            }
        }
    } elseif ($action === 'remove_avatar') {
        $old = $agent['avatar'] ?? '';
        $mysqli->query('UPDATE agents SET avatar = NULL WHERE id = ' . $id);
        if ($old && strpos($old, 'uploads/avatars/') === 0 && is_file(__DIR__ . '/' . $old)) { @unlink(__DIR__ . '/' . $old); }
        $message = 'Agent image removed.'; $messageType = 'success';
    } elseif ($action === 'save_connectors' && $isAdmin) {
        // Enable/disable third-party connectors for this agent + store credentials.
        $catalog   = connector_catalog();
        $enabledIn = $_POST['conn_enabled'] ?? [];
        $cfgIn     = $_POST['conn_cfg'] ?? [];
        $connCount = 0;
        foreach ($catalog as $key => $def) {
            $enabled = is_array($enabledIn) && !empty($enabledIn[$key]);
            $fields  = (is_array($cfgIn) && isset($cfgIn[$key]) && is_array($cfgIn[$key])) ? $cfgIn[$key] : [];
            [$status, $clean] = validate_connector($def, $fields);
            if (!$enabled) { $status = 'disabled'; }
            $cfgJson = json_encode($clean, JSON_UNESCAPED_UNICODE);
            $en = $enabled ? 1 : 0;
            $stmt = $mysqli->prepare(
                'INSERT INTO agent_connectors (agent_id, connector_key, enabled, config, status)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), config = VALUES(config), status = VALUES(status)'
            );
            $stmt->bind_param('isiss', $id, $key, $en, $cfgJson, $status);
            $stmt->execute();
            $stmt->close();
            if ($enabled) { $connCount++; }
        }
        log_training($mysqli, $id, $agent['name'], $myEmail, 'Updated connectors', $connCount . ' connector(s) enabled');
        $message = 'Connectors saved.';
        $messageType = 'success';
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

// Per-agent rules.
$agentRules = json_decode($agent['rules'] ?? '[]', true);
if (!is_array($agentRules)) { $agentRules = []; }

// Extraction stats from the last "Training" data-dump ingest (for the right-side card).
$dumpMeta = json_decode($agent['knowledge_dump_meta'] ?? 'null', true);
if (!is_array($dumpMeta)) { $dumpMeta = null; }

// Third-party connectors: catalog + this agent's saved state.
$connectorCatalog = connector_catalog();
$agentConnectors  = agent_connectors_map($mysqli, $id);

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
    .avatar-wrap { position: relative; display: inline-block; cursor: pointer; }
    .avatar-img { width: 54px; height: 54px; border-radius: 12px; object-fit: cover; display: block; }
    .avatar-wrap .cam { position: absolute; right: -6px; bottom: -6px; width: 22px; height: 22px; border-radius: 50%; background: var(--accent); color: #fff; font-size: .68rem; display: flex; align-items: center; justify-content: center; border: 2px solid var(--card); }
    .avatar-actions { margin-top: 6px; display: flex; gap: 12px; }
    .mini-link { background: none; border: none; padding: 0; color: var(--accent); font-size: .78rem; font-weight: 600; cursor: pointer; text-decoration: none; }
    .mini-link:hover { text-decoration: underline; }
    .mini-link.danger { color: #dc2626; }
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

    /* Training ingest — "useful data extracted" card */
    .useful-card .stat { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; padding: 7px 0; border-bottom: 1px dashed var(--border); font-size: .82rem; }
    .useful-card .stat b { font-size: .95rem; }
    .qbadge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .72rem; font-weight: 700; text-transform: uppercase; }
    .qbadge.high { background: #dcfce7; color: #166534; }
    .qbadge.medium { background: #fef9c3; color: #854d0e; }
    .qbadge.low { background: #fee2e2; color: #991b1b; }
    .useful-empty { color: var(--muted); font-size: .85rem; line-height: 1.5; }
    .useful-facts { margin: 8px 0 0; padding-left: 18px; }
    .useful-facts li { font-size: .8rem; margin-bottom: 4px; }
    .link-stat { font-size: .76rem; padding: 5px 8px; border: 1px solid var(--border); border-radius: 6px; margin-top: 6px; word-break: break-all; }
    .mini-spin { display: inline-block; width: 13px; height: 13px; border: 2px solid var(--border); border-top-color: var(--accent); border-radius: 50%; animation: spin .7s linear infinite; vertical-align: -2px; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* Connectors */
    .conn-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(258px, 1fr)); gap: 14px; }
    .conn-card { border: 1px solid var(--border); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; transition: border-color .15s, box-shadow .15s; }
    .conn-card.on { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent); }
    .conn-top { display: flex; align-items: center; gap: 12px; }
    .conn-badge { width: 38px; height: 38px; border-radius: 9px; color: #fff; font-weight: 700; font-size: .82rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0; letter-spacing: .5px; }
    .conn-meta { flex: 1; min-width: 0; }
    .conn-name { font-weight: 600; font-size: .95rem; }
    .conn-cat { color: var(--muted); font-size: .74rem; }
    .conn-desc { color: var(--muted); font-size: .82rem; line-height: 1.45; margin: 0; }
    .conn-fields { display: flex; flex-direction: column; gap: 6px; }
    .conn-flabel { font-size: .74rem; font-weight: 600; color: var(--muted); }
    .conn-fields input { width: 100%; padding: 9px 10px; font-size: .85rem; border: 1px solid var(--border); border-radius: 7px; background: #fff; color: var(--text); }
    .conn-status { align-self: flex-start; font-size: .7rem; font-weight: 700; padding: 2px 9px; border-radius: 999px; text-transform: uppercase; letter-spacing: .3px; }
    .conn-status.ok { background: #dcfce7; color: #166534; }
    .conn-status.err { background: #fee2e2; color: #991b1b; }
    .conn-status.muted { background: #f1f5f9; color: #64748b; }
    .conn-switch { position: relative; display: inline-block; width: 40px; height: 22px; flex-shrink: 0; }
    .conn-switch input { opacity: 0; width: 0; height: 0; }
    .conn-slider { position: absolute; inset: 0; background: #cbd5e1; border-radius: 999px; cursor: pointer; transition: .2s; }
    .conn-slider::before { content: ""; position: absolute; height: 16px; width: 16px; left: 3px; top: 3px; background: #fff; border-radius: 50%; transition: .2s; }
    .conn-switch input:checked + .conn-slider { background: var(--accent); }
    .conn-switch input:checked + .conn-slider::before { transform: translateX(18px); }
    .conn-switch input:disabled + .conn-slider { opacity: .5; cursor: not-allowed; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php" class="active">👥 Agent List</a>
            <a href="create_task.php">🧩 Create Task</a>
            <a href="process.php">🗂 Task</a>
            <a href="departments.php">🏢 Department</a>
            <a href="activity.php">📈 Activity</a>
            <a href="schedule.php">⏰ Scheduled</a>
            <a href="history.php">🗂️ History</a>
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
                    <form method="post" action="?id=<?= $id ?>" enctype="multipart/form-data" id="avatarForm">
                        <input type="hidden" name="action" value="upload_avatar">
                        <label class="avatar-wrap" title="Upload an image for this agent">
                            <?php if (!empty($agent['avatar'])): ?>
                                <img class="avatar-img" src="<?= htmlspecialchars($agent['avatar']) ?>?v=<?= time() ?>" alt="<?= htmlspecialchars($agent['name']) ?>">
                            <?php else: ?>
                                <div class="avatar"><?= strtoupper(substr($agent['name'], 0, 1)) ?></div>
                            <?php endif; ?>
                            <span class="cam" aria-hidden="true">📷</span>
                            <input type="file" name="avatar" accept="image/png,image/jpeg,image/gif,image/webp" id="avatarInput" hidden>
                        </label>
                    </form>
                    <div class="meta">
                        <h1><?= htmlspecialchars($agent['name']) ?></h1>
                        <span><?= htmlspecialchars($agent['position']) ?> · <?= htmlspecialchars($agent['department']) ?></span>
                        <div class="avatar-actions">
                            <label for="avatarInput" class="mini-link">Upload image</label>
                            <?php if (!empty($agent['avatar'])): ?>
                                <form method="post" action="?id=<?= $id ?>" style="display:inline;">
                                    <input type="hidden" name="action" value="remove_avatar">
                                    <button type="submit" class="mini-link danger">Remove</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="tabs">
                    <button class="tab-btn active" data-tab="details">Details</button>
                    <button class="tab-btn" data-tab="dump">Training</button>
                    <button class="tab-btn" data-tab="rules">Rules</button>
                    <button class="tab-btn" data-tab="permissions">Table Access</button>
                    <button class="tab-btn" data-tab="connectors">Connectors</button>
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

                    <div class="tab-pane" data-pane="dump">
                        <h2>Training</h2>
                        <p class="sub">Everything this agent knows. Type facts directly into the knowledge base, or dump raw data / a link below and let Claude clean it into knowledge.</p>

                        <div class="field">
                            <label for="knowledge">Knowledge base — facts the agent should always know</label>
                            <textarea id="knowledge" name="knowledge" style="min-height:150px;"
                                placeholder="e.g. Business hours are 9am–6pm. Refund window is 30 days..."><?= htmlspecialchars($agent['knowledge'] ?? '') ?></textarea>
                        </div>

                        <hr style="border:none; border-top:1px solid var(--border); margin:24px 0;">
                        <h2 style="font-size:1.05rem;">Teach from raw data or a link</h2>
                        <p class="sub">Paste notes, copied data, FAQs or a URL — Claude reads it, throws away the noise, and keeps only what's useful.</p>

                        <div class="field">
                            <label for="dump_raw">Paste data or a link to train on</label>
                            <textarea id="dump_raw" style="min-height:140px;"
                                placeholder="Paste raw notes, copied data, FAQs — or a URL like https://example.com/help ...&#10;Claude will read it, throw away the noise, and keep only what's useful."></textarea>
                        </div>
                        <div style="display:flex; gap:12px; align-items:center; flex-wrap:wrap; margin-bottom:6px;">
                            <button type="button" class="btn" id="btnIngest">Process &amp; Train</button>
                            <label style="font-size:.85rem; display:flex; align-items:center; gap:6px; cursor:pointer;">
                                <input type="checkbox" id="dump_replace" style="width:16px;height:16px;"> Replace existing knowledge
                            </label>
                            <span id="ingestStatus" class="sub" style="margin:0;"></span>
                        </div>

                        <div class="field" style="margin-top:20px;">
                            <label for="knowledge_dump">Stored training knowledge (editable)</label>
                            <textarea id="knowledge_dump" name="knowledge_dump" style="min-height:240px;"
                                placeholder="Processed knowledge appears here after training. You can also edit it directly and click Save changes."><?= htmlspecialchars($agent['knowledge_dump'] ?? '') ?></textarea>
                            <p class="sub" style="margin-top:8px;">
                                <span id="dumpChars"><?= number_format(mb_strlen($agent['knowledge_dump'] ?? '')) ?></span> characters stored ·
                                processing saves automatically; manual edits need <strong>Save changes</strong>.
                            </p>
                        </div>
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

                <!-- CONNECTORS (third-party / MCP-style tools this agent can use) -->
                <div class="tab-pane" data-pane="connectors">
                    <h2>Connectors</h2>
                    <p class="sub"><?= $isAdmin
                        ? 'Give this agent access to third-party tools. Turn one on, add its credentials, and save — the agent can then use it to get work done.'
                        : 'Third-party tools this agent can use. Only admins can change these.' ?></p>
                    <form method="post" action="?id=<?= $id ?>">
                        <input type="hidden" name="action" value="save_connectors">
                        <div class="conn-grid">
                        <?php foreach ($connectorCatalog as $key => $def):
                            $state = $agentConnectors[$key] ?? ['enabled' => false, 'config' => [], 'status' => 'not_configured'];
                            $on = $state['enabled'];
                            $st = $on ? $state['status'] : 'disabled';
                            $badges = [
                                'connected'      => ['Connected', 'ok'],
                                'error'          => ['Check creds', 'err'],
                                'not_configured' => ['Not set', 'muted'],
                                'disabled'       => ['Off', 'muted'],
                            ];
                            $badge = $badges[$st] ?? ['—', 'muted'];
                        ?>
                            <div class="conn-card <?= $on ? 'on' : '' ?>" data-key="<?= htmlspecialchars($key) ?>">
                                <div class="conn-top">
                                    <span class="conn-badge" style="background:<?= htmlspecialchars($def['color']) ?>"><?= htmlspecialchars($def['initials']) ?></span>
                                    <div class="conn-meta">
                                        <div class="conn-name"><?= htmlspecialchars($def['name']) ?></div>
                                        <div class="conn-cat"><?= htmlspecialchars($def['category']) ?></div>
                                    </div>
                                    <label class="conn-switch">
                                        <input type="checkbox" class="conn-toggle" name="conn_enabled[<?= htmlspecialchars($key) ?>]" value="1"
                                            <?= $on ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>
                                        <span class="conn-slider"></span>
                                    </label>
                                </div>
                                <p class="conn-desc"><?= htmlspecialchars($def['desc']) ?></p>
                                <div class="conn-fields" <?= $on ? '' : 'style="display:none;"' ?>>
                                    <?php foreach ($def['fields'] as $f): ?>
                                        <label class="conn-flabel"><?= htmlspecialchars($f['label']) ?></label>
                                        <input type="<?= htmlspecialchars($f['type']) ?>" autocomplete="off"
                                               name="conn_cfg[<?= htmlspecialchars($key) ?>][<?= htmlspecialchars($f['key']) ?>]"
                                               value="<?= htmlspecialchars($state['config'][$f['key']] ?? '') ?>"
                                               placeholder="<?= htmlspecialchars($f['placeholder']) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                                    <?php endforeach; ?>
                                </div>
                                <div class="conn-status <?= $badge[1] ?>"><?= $badge[0] ?></div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                        <?php if ($isAdmin): ?>
                        <div style="border-top:1px solid var(--border); padding-top:16px; margin-top:18px;">
                            <button type="submit" class="btn">Save connectors</button>
                        </div>
                        <?php endif; ?>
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
            <div class="timeline-card useful-card" id="usefulCard" style="margin-bottom:18px;">
                <h3>Useful data extracted</h3>
                <p class="sub">What Claude distilled from your last Training dump.</p>
                <div id="usefulBody"></div>
            </div>

            <div class="timeline-card">
                <h3>Training Timeline</h3>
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

    // Auto-submit the avatar form when an image is chosen.
    const avatarInput = document.getElementById('avatarInput');
    if (avatarInput) {
        avatarInput.addEventListener('change', function () {
            if (this.files && this.files.length) { document.getElementById('avatarForm').submit(); }
        });
    }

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
        // The shared Save bar belongs to the details form only (connectors / users have their own).
        saveBar.style.display = (tab === 'connectors' || tab === 'users') ? 'none' : 'block';
    }
    tabBtns.forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));

    // Connectors: reveal credential fields when a connector is switched on.
    document.querySelectorAll('.conn-toggle').forEach(function (t) {
        t.addEventListener('change', function () {
            const card = t.closest('.conn-card');
            const fields = card.querySelector('.conn-fields');
            card.classList.toggle('on', t.checked);
            if (fields) { fields.style.display = t.checked ? 'flex' : 'none'; }
        });
    });

    // ---- Training: data-dump ingest through Claude ----
    const dumpMeta = <?= $dumpMeta ? json_encode($dumpMeta, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null' ?>;
    const usefulBody   = document.getElementById('usefulBody');
    const btnIngest    = document.getElementById('btnIngest');
    const rawBox       = document.getElementById('dump_raw');
    const storedBox    = document.getElementById('knowledge_dump');
    const dumpChars    = document.getElementById('dumpChars');
    const ingestStatus = document.getElementById('ingestStatus');

    function esc(s) { return (s || '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
    function fmt(n) { return (n || 0).toLocaleString(); }

    function renderUseful(m) {
        if (!m) {
            usefulBody.innerHTML = '<div class="useful-empty">No training dump processed yet. Paste data or a link in the <strong>Training</strong> tab and click <strong>Process &amp; Train</strong>.</div>';
            return;
        }
        let facts = '';
        if (m.facts && m.facts.length) {
            facts = '<div style="margin-top:10px;font-weight:600;font-size:.8rem;">Key facts</div><ul class="useful-facts">' +
                m.facts.slice(0, 8).map(f => `<li>${esc(f)}</li>`).join('') +
                (m.facts_count > 8 ? `<li class="sub">+${m.facts_count - 8} more…</li>` : '') + '</ul>';
        }
        let links = '';
        if (m.links && m.links.length) {
            links = '<div style="margin-top:10px;font-weight:600;font-size:.8rem;">Links processed</div>' +
                m.links.map(l => `<div class="link-stat">${l.fetched ? '✓' : '✕'} ${esc(l.url)}<br><span class="sub">${l.fetched ? fmt(l.chars) + ' chars read' : esc(l.note)}</span></div>`).join('');
        }
        usefulBody.innerHTML =
            `<div class="stat"><span>Quality of source</span><span class="qbadge ${esc(m.quality)}">${esc(m.quality)}</span></div>` +
            `<div class="stat"><span>Facts extracted</span><b>${fmt(m.facts_count)}</b></div>` +
            `<div class="stat"><span>Useful knowledge</span><b>${fmt(m.output_chars)} chars</b></div>` +
            `<div class="stat"><span>From input</span><span>${fmt(m.input_chars)} chars · ${m.ratio}% kept</span></div>` +
            `<div class="stat"><span>Total stored</span><span>${fmt(m.total_chars)} chars</span></div>` +
            (m.summary ? `<p class="sub" style="margin-top:10px;">${esc(m.summary)}</p>` : '') +
            (m.discarded ? `<p class="sub" style="margin-top:4px;opacity:.8;">Ignored noise: ${esc(m.discarded)}</p>` : '') +
            facts + links +
            (m.last_at ? `<p class="sub" style="margin-top:10px;">Last trained: ${esc(m.last_at)}</p>` : '');
    }
    renderUseful(dumpMeta);

    if (btnIngest) {
        btnIngest.addEventListener('click', function () {
            const raw = rawBox.value.trim();
            if (!raw) { ingestStatus.textContent = 'Paste some text or a link first.'; return; }
            btnIngest.disabled = true;
            ingestStatus.innerHTML = '<span class="mini-spin"></span> Sending to Claude — cleaning and structuring…';
            const body = new URLSearchParams({
                id: '<?= $id ?>',
                raw: raw,
                mode: document.getElementById('dump_replace').checked ? 'replace' : 'append'
            });
            fetch('train_ingest.php', { method: 'POST', credentials: 'same-origin', body })
                .then(r => r.json())
                .then(d => {
                    btnIngest.disabled = false;
                    if (!d.ok) { ingestStatus.textContent = '⚠ ' + (d.error || 'Failed.'); return; }
                    storedBox.value = d.full_dump;
                    dumpChars.textContent = fmt((d.full_dump || '').length);
                    rawBox.value = '';
                    renderUseful(d.meta);
                    ingestStatus.textContent = '✓ Trained — ' + d.meta.facts_count + ' fact(s) added, ' + d.meta.output_chars + ' useful chars.';
                })
                .catch(() => { btnIngest.disabled = false; ingestStatus.textContent = '⚠ Network error.'; });
        });
        storedBox.addEventListener('input', () => { dumpChars.textContent = fmt(storedBox.value.length); });
    }
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
