<?php
// process.php — "Task" builder. A Task is a saved container; open one to build its
// process canvas (draggable boxes, popup forms, assignable agents). Everything is
// persisted to the `flows` table (autosave), so a task resumes after refresh.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';
$mine    = $mysqli->real_escape_string($email);

/* ---------------- JSON API ---------------- */
$action = $_GET['action'] ?? '';
if ($action !== '') {
    header('Content-Type: application/json');
    if ($action === 'new') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') { echo json_encode(['ok' => false, 'error' => 'Give the task a name.']); exit; }
        $data = '{"boxes":[]}';
        $stmt = $mysqli->prepare('INSERT INTO flows (name, created_by, data) VALUES (?, ?, ?)');
        $stmt->bind_param('sss', $name, $email, $data);
        $stmt->execute();
        echo json_encode(['ok' => true, 'id' => (int) $stmt->insert_id]);
        $stmt->close(); exit;
    }
    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $f  = $mysqli->query('SELECT created_by FROM flows WHERE id=' . $id)->fetch_assoc();
        if (!$f || (!$isAdmin && $f['created_by'] !== $email)) { echo json_encode(['ok' => false, 'error' => 'No access']); exit; }
        $name = trim($_POST['name'] ?? '');
        $data = $_POST['data'] ?? '{"boxes":[]}';
        if (json_decode($data) === null) { echo json_encode(['ok' => false, 'error' => 'Bad data']); exit; }
        $stmt = $mysqli->prepare('UPDATE flows SET name=?, data=? WHERE id=?');
        $stmt->bind_param('ssi', $name, $data, $id);
        $stmt->execute(); $stmt->close();
        echo json_encode(['ok' => true]); exit;
    }
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $f  = $mysqli->query('SELECT created_by FROM flows WHERE id=' . $id)->fetch_assoc();
        if ($f && ($isAdmin || $f['created_by'] === $email)) { $mysqli->query('DELETE FROM flows WHERE id=' . $id); }
        echo json_encode(['ok' => true]); exit;
    }
    if ($action === 'run') {
        // Turn the task's boxes into a workflow (each box -> its assigned agent(s)).
        $id = (int) ($_POST['id'] ?? 0);
        $f  = $mysqli->query('SELECT * FROM flows WHERE id=' . $id)->fetch_assoc();
        if (!$f || (!$isAdmin && $f['created_by'] !== $email)) { echo json_encode(['ok' => false, 'error' => 'No access']); exit; }
        $data = json_decode($f['data'] ?? '{}', true);
        $bx = $data['boxes'] ?? [];
        if (!$bx) { echo json_encode(['ok' => false, 'error' => 'Add processes first.']); exit; }

        $nm = $f['name'];
        $st = $mysqli->prepare('INSERT INTO workflows (name, goal, created_by, status) VALUES (?, ?, ?, "draft")');
        $st->bind_param('sss', $nm, $nm, $email);
        $st->execute(); $wfId = (int) $st->insert_id; $st->close();

        $seq = 1; $map = [];
        foreach ($bx as $b) {
            $ids = []; $agents = $b['agents'] ?? [];
            $parts = []; $types = $b['types'] ?? []; $vals = $b['values'] ?? [];
            foreach ($types as $i => $t) {
                $v = $vals[(string) $i] ?? ($vals[$i] ?? '');
                if (is_array($v)) { $v = implode(', ', $v); }
                $v = trim((string) $v);
                if ($v !== '') { $parts[] = ucfirst($t) . ': ' . $v; }
            }
            $instr = 'Do the "' . ($b['name'] ?? 'step') . '" step. ' . ($parts ? ('Inputs — ' . implode('; ', $parts) . '.') : '') . ' Complete your part and hand off to the next agent.';
            $ttl = $b['name'] ?? 'Step';
            foreach ($agents as $ag) {
                $aid = (int) ($ag['id'] ?? 0); $an = $ag['name'] ?? 'Agent';
                $s2 = $mysqli->prepare('INSERT INTO workflow_steps (workflow_id, seq, agent_id, agent_name, title, instruction) VALUES (?, ?, ?, ?, ?, ?)');
                $s2->bind_param('iiisss', $wfId, $seq, $aid, $an, $ttl, $instr);
                $s2->execute(); $ids[] = (int) $s2->insert_id; $s2->close(); $seq++;
            }
            $map[] = $ids;
        }
        echo json_encode(['ok' => true, 'workflow_id' => $wfId, 'map' => $map]); exit;
    }
    if ($action === 'runstatus') {
        $wf = (int) ($_GET['wf'] ?? 0);
        $steps = [];
        $res = $mysqli->query('SELECT id, status FROM workflow_steps WHERE workflow_id=' . $wf . ' ORDER BY seq');
        while ($x = $res->fetch_assoc()) { $steps[(string) $x['id']] = $x['status']; }
        $w = $mysqli->query('SELECT status FROM workflows WHERE id=' . $wf)->fetch_assoc();
        echo json_encode(['ok' => true, 'steps' => $steps, 'workflow' => $w['status'] ?? '']); exit;
    }
    echo json_encode(['ok' => false, 'error' => 'unknown']); exit;
}

/* ---------------- Load a task (builder) or the list ---------------- */
$flowId = (int) ($_GET['id'] ?? 0);
$flow = null;
if ($flowId) {
    $flow = $mysqli->query('SELECT * FROM flows WHERE id=' . $flowId)->fetch_assoc();
    if ($flow && !$isAdmin && $flow['created_by'] !== $email) { $flow = null; }
}

$agents = [];
$r = $mysqli->query('SELECT a.id, a.name, a.avatar, a.position FROM agents a JOIN departments d ON a.department_id=d.id WHERE 1=1 ' . agent_access_sql($mysqli) . ' ORDER BY a.name');
while ($x = $r->fetch_assoc()) { $agents[] = $x; }

$flows = [];
if (!$flow) {
    $fw = $isAdmin ? '' : (' WHERE created_by="' . $mine . '"');
    $fr = $mysqli->query("SELECT id, name, data, updated_at FROM flows$fw ORDER BY updated_at DESC");
    while ($x = $fr->fetch_assoc()) {
        $d = json_decode($x['data'] ?? '{}', true);
        $x['boxcount'] = (is_array($d['boxes'] ?? null)) ? count($d['boxes']) : 0;
        $flows[] = $x;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $flow ? htmlspecialchars($flow['name']) . ' — Task' : 'Tasks' ?></title>
<style>
    :root { --bg:#f4f6fb; --sidebar:#1f2937; --sidebar-hover:#374151; --accent:#4f46e5; --accent-hover:#4338ca; --card:#fff; --text:#1f2937; --muted:#6b7280; --border:#e5e7eb; --ok:#10b981; }
    * { box-sizing:border-box; margin:0; padding:0; }
    body { font-family:'Segoe UI',Roboto,Arial,sans-serif; background:var(--bg); color:var(--text); display:flex; min-height:100vh; }
    .sidebar { width:240px; background:var(--sidebar); color:#e5e7eb; flex-shrink:0; transition:margin-left .25s ease; display:flex; flex-direction:column; }
    .sidebar.collapsed { margin-left:-240px; }
    .sidebar .brand { padding:20px; font-size:1.25rem; font-weight:700; border-bottom:1px solid var(--sidebar-hover); }
    .sidebar nav a { display:block; padding:14px 20px; color:#cbd5e1; text-decoration:none; border-left:3px solid transparent; }
    .sidebar nav a:hover, .sidebar nav a.active { background:var(--sidebar-hover); border-left-color:var(--accent); color:#fff; }
    .sidebar .spacer { flex:1; }
    .sidebar .user { padding:16px 20px; font-size:.8rem; color:#9ca3af; border-top:1px solid var(--sidebar-hover); }
    .sidebar .user a { color:#f87171; text-decoration:none; }
    .main { flex:1; display:flex; flex-direction:column; min-width:0; }
    .topbar { background:var(--card); border-bottom:1px solid var(--border); display:flex; align-items:center; gap:16px; padding:14px 24px; }
    .hamburger { background:none; border:none; cursor:pointer; padding:8px; display:flex; flex-direction:column; gap:5px; border-radius:6px; }
    .hamburger:hover { background:var(--bg); }
    .hamburger span { display:block; width:24px; height:3px; background:var(--text); border-radius:2px; }
    .topbar h1 { font-size:1.15rem; font-weight:600; }
    .topbar .back { color:var(--accent); text-decoration:none; font-size:.85rem; font-weight:600; }
    .savest { font-size:.78rem; color:var(--muted); }
    .addbtn { margin-left:auto; border:none; border-radius:10px; padding:10px 18px; font-weight:700; font-size:.86rem; cursor:pointer; background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; }
    .addbtn:hover { filter:brightness(1.07); }

    /* task list */
    .listwrap { padding:28px 24px; }
    .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:16px; }
    .taskcard { position:relative; display:block; background:var(--card); border:1px solid var(--border); border-radius:16px; padding:20px; text-decoration:none; color:var(--text); box-shadow:0 1px 3px rgba(0,0,0,.05); transition:border-color .12s, transform .08s; }
    .taskcard:hover { border-color:var(--accent); transform:translateY(-2px); }
    .taskcard .tn { font-weight:700; font-size:1.05rem; margin-bottom:4px; }
    .taskcard .tm { color:var(--muted); font-size:.8rem; }
    .taskcard .tdel { position:absolute; top:12px; right:12px; background:none; border:none; color:var(--muted); font-size:1rem; cursor:pointer; }
    .taskcard .tdel:hover { color:#dc2626; }
    .newcard { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px; background:rgba(124,58,237,.06); border:1.5px dashed var(--accent); border-radius:16px; padding:20px; min-height:120px; color:var(--accent); font-weight:700; cursor:pointer; }
    .newcard .plus { width:44px; height:44px; border-radius:50%; background:rgba(124,58,237,.14); display:flex; align-items:center; justify-content:center; font-size:1.6rem; }
    .empty { color:var(--muted); }

    /* builder */
    .content { flex:1; position:relative; overflow:hidden; }
    #viewport { position:absolute; inset:0 0 128px 0; overflow:auto; }
    #stage { position:relative; width:3000px; height:1600px; }
    #wires { position:absolute; top:0; left:0; width:3000px; height:1600px; pointer-events:none; overflow:visible; }
    #wires path { fill:none; stroke-width:2.4; }
    #wires path.done { stroke:var(--ok); }
    #wires path.pending { stroke:var(--accent); stroke-dasharray:6 7; opacity:.5; }
    .blank-hint { position:absolute; top:38%; left:50%; transform:translate(-50%,-50%); text-align:center; color:var(--muted); }
    .blank-hint .big { font-size:2.4rem; opacity:.5; }

    .pbox { position:absolute; width:280px; }
    .pcard { background:var(--card); border:1.5px solid var(--border); border-radius:16px; box-shadow:0 12px 34px rgba(0,0,0,.12); cursor:pointer; }
    .pbox.done .pcard { border-color:rgba(16,185,129,.6); }
    .pbox.drop-hi .pcard { border-color:var(--accent); box-shadow:0 0 0 3px rgba(124,58,237,.35); }
    .pbox.running .pcard { border-color:var(--accent) !important; animation:pboxpulse 1.2s infinite; }
    .pbox.ran .pcard { border-color:var(--ok) !important; box-shadow:0 0 0 2px rgba(16,185,129,.5) !important; }
    .pbox.failed .pcard { border-color:#ef4444 !important; box-shadow:0 0 0 2px rgba(239,68,68,.4) !important; }
    /* agents hanging below the box, connected by a line */
    .pbelow { position:relative; display:flex; flex-direction:column; align-items:center; }
    .pbranchsvg { position:absolute; top:0; left:0; pointer-events:none; overflow:visible; }
    .pbranchsvg path { fill:none; stroke:var(--accent); stroke-width:2; opacity:.55; }
    .panode { position:relative; display:inline-flex; flex-direction:column; align-items:center; gap:6px; background:var(--card); border:1px solid var(--border); border-radius:12px; padding:10px 12px 8px; font-size:.76rem; font-weight:600; box-shadow:0 4px 12px rgba(0,0,0,.08); min-width:80px; cursor:grab; }
    .pchild.dragging .panode { opacity:.5; }
    .pchild.reorder-hi .panode { border-color:var(--accent); box-shadow:0 0 0 2px rgba(124,58,237,.35); }
    .panode .a { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#6366f1,#a855f7); color:#fff; display:flex; align-items:center; justify-content:center; font-size:.95rem; flex-shrink:0; }
    .panode .nm { max-width:100px; text-align:center; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .panode b.rm { position:absolute; top:-7px; right:-7px; width:18px; height:18px; border-radius:50%; background:#ef4444; color:#fff; border:2px solid var(--card); font-size:.6rem; display:flex; align-items:center; justify-content:center; cursor:pointer; }
    .pahint { color:var(--muted); font-size:.74rem; border:1px dashed var(--border); border-radius:10px; padding:8px 12px; width:100%; text-align:center; }
    @keyframes pboxpulse { 0%{box-shadow:0 0 0 0 rgba(124,58,237,.5)} 70%{box-shadow:0 0 0 12px rgba(124,58,237,0)} 100%{box-shadow:0 0 0 0 rgba(124,58,237,0)} }
    .runbar { position:absolute; right:24px; bottom:142px; display:flex; align-items:center; gap:14px; z-index:6; }
    .runmsg { font-size:.82rem; color:var(--muted); } .runmsg a { color:var(--accent); font-weight:600; }
    .runbtn { background:linear-gradient(135deg,var(--ok),#059669); color:#fff; border:none; border-radius:12px; padding:13px 26px; font-weight:800; font-size:.92rem; cursor:pointer; box-shadow:0 10px 26px rgba(16,185,129,.4); }
    .runbtn:hover:not(:disabled) { filter:brightness(1.07); }
    .runbtn:disabled { opacity:.45; cursor:not-allowed; box-shadow:none; }
    .pbox .ph { display:flex; align-items:center; gap:10px; padding:12px 14px; border-bottom:1px solid var(--border); cursor:grab; border-radius:16px 16px 0 0; }
    .pbox.dragging .ph { cursor:grabbing; }
    .pbox .pav { width:26px; height:26px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,var(--accent),#7c3aed); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:.78rem; flex-shrink:0; }
    .pbox .pav.proc { background:linear-gradient(135deg,var(--accent),#7c3aed); }
    .pagents { width:100%; display:flex; flex-direction:column; align-items:center; }
    /* tree/branch: children hang side-by-side, connectors drawn as flexible SVG */
    .pbranch { display:flex; flex-direction:row; justify-content:center; align-items:flex-start; gap:16px; padding-top:26px; }
    .pchild { position:relative; }
    .pbox .pname { font-weight:700; font-size:.92rem; flex:1; }
    .pbox .pcheck { width:20px; height:20px; border-radius:50%; border:1.5px solid var(--border); display:flex; align-items:center; justify-content:center; font-size:.72rem; color:transparent; }
    .pbox.done .pcheck { border-color:var(--ok); background:var(--ok); color:#fff; }
    .pbox .pdel { background:none; border:none; color:var(--muted); cursor:pointer; font-size:1rem; }
    .pbox .pdel:hover { color:#dc2626; }
    .pbody { padding:12px 14px; display:flex; flex-direction:column; gap:10px; }
    .pfields { display:flex; flex-wrap:wrap; gap:6px; }
    .pfield { font-size:.72rem; background:var(--bg); border:1px solid var(--border); border-radius:999px; padding:3px 9px; color:var(--muted); }
    .pmeta { font-size:.76rem; color:var(--muted); }
    .pmeta b { color:var(--accent); }

    .overlay { position:fixed; inset:0; background:rgba(8,6,20,.55); backdrop-filter:blur(4px); display:none; align-items:center; justify-content:center; z-index:9200; padding:20px; }
    .overlay.show { display:flex; }
    .modal { width:520px; max-width:96vw; max-height:88vh; overflow:auto; background:var(--card); border:1px solid var(--border); border-radius:18px; padding:24px 26px; position:relative; box-shadow:0 30px 90px rgba(0,0,0,.5); }
    .modal .x { position:absolute; top:16px; right:18px; background:none; border:none; color:var(--muted); font-size:1.3rem; cursor:pointer; }
    .modal h3 { font-size:1.2rem; }
    .modal p.sub { color:var(--muted); font-size:.86rem; margin-bottom:14px; }
    .mf { margin-bottom:14px; }
    .mf label { display:block; font-weight:600; font-size:.8rem; margin-bottom:6px; color:var(--muted); }
    .mf input, .mf textarea, .mf select { width:100%; padding:11px 13px; font-size:.9rem; border:1px solid var(--border); border-radius:10px; background:var(--bg); color:var(--text); font-family:inherit; }
    .mf textarea { min-height:70px; resize:vertical; }
    .ptags { border:1px solid var(--border); border-radius:9px; background:var(--bg); padding:6px; display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
    .ptag { display:inline-flex; align-items:center; gap:6px; background:rgba(124,58,237,.12); color:var(--accent); border:1px solid rgba(124,58,237,.4); border-radius:999px; padding:3px 9px; font-size:.76rem; font-weight:600; }
    .ptag b { cursor:pointer; }
    .ptaginput { flex:1; min-width:70px; border:none; background:transparent; color:var(--text); font-size:.82rem; outline:none; padding:3px; }
    .mrow { display:flex; gap:10px; justify-content:flex-end; margin-top:18px; }
    .mbtn { border:none; border-radius:10px; padding:11px 20px; font-weight:700; font-size:.88rem; cursor:pointer; }
    .mbtn.primary { background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; }
    .mbtn.ghost { background:var(--bg); color:var(--text); border:1px solid var(--border); }

    .zoom { position:absolute; left:18px; bottom:146px; display:flex; gap:8px; z-index:5; }
    .zoom button { width:34px; height:34px; border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:9px; cursor:pointer; }
    .zoom button:hover { border-color:var(--accent); color:var(--accent); }
    .tray { position:absolute; left:0; right:0; bottom:0; height:120px; background:var(--card); border-top:1px solid var(--border); display:flex; align-items:center; gap:8px; padding:0 12px; }
    .trayarrow { width:34px; height:34px; border:1px solid var(--border); background:var(--bg); color:var(--text); border-radius:50%; cursor:pointer; flex-shrink:0; font-size:1.1rem; }
    .trayarrow:hover { border-color:var(--accent); color:var(--accent); }
    .traylist { flex:1; display:flex; gap:12px; overflow-x:auto; scroll-behavior:smooth; padding:12px 4px; }
    .atile { flex:0 0 auto; width:120px; display:flex; flex-direction:column; align-items:center; gap:7px; padding:10px; border:1px solid var(--border); border-radius:14px; text-decoration:none; color:var(--text); background:var(--bg); }
    .atile:hover { border-color:var(--accent); }
    .atile .av { width:44px; height:44px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#6366f1,#a855f7); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; }
    .atile .an { font-size:.8rem; font-weight:600; text-align:center; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:100%; }
    .atile.plus .av { background:rgba(124,58,237,.12); color:var(--accent); font-size:1.5rem; border:1.5px dashed var(--accent); }
    .atile.plus .an { color:var(--accent); }

    .drawer { position:fixed; top:0; right:0; height:100vh; width:380px; max-width:92vw; background:var(--card); border-left:1px solid var(--border); box-shadow:-14px 0 40px rgba(0,0,0,.25); transform:translateX(100%); transition:transform .25s ease; z-index:9000; display:flex; flex-direction:column; }
    .drawer.open { transform:translateX(0); }
    .dhead { display:flex; align-items:center; padding:18px 20px; border-bottom:1px solid var(--border); font-weight:700; font-size:1.05rem; }
    .dhead button { margin-left:auto; background:none; border:none; color:var(--muted); font-size:1.3rem; cursor:pointer; }
    .dbody { padding:18px 20px; overflow:auto; flex:1; }
    .dbody label { display:block; font-weight:600; font-size:.82rem; margin:14px 0 6px; color:var(--muted); }
    .dbody input, .dbody select { width:100%; padding:11px 13px; font-size:.9rem; border:1px solid var(--border); border-radius:10px; background:var(--bg); color:var(--text); }
    .opts { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:6px; }
    .opt { display:flex; align-items:center; gap:9px; border:1.5px solid var(--border); border-radius:11px; padding:11px 12px; cursor:pointer; font-size:.86rem; user-select:none; }
    .opt:has(input:checked) { border-color:var(--accent); background:rgba(124,58,237,.08); color:var(--accent); font-weight:600; }
    .opt input { width:16px; height:16px; }
    .dfoot { padding:16px 20px; border-top:1px solid var(--border); }
    .dfoot button { width:100%; border:none; border-radius:11px; padding:13px; font-weight:700; font-size:.92rem; cursor:pointer; background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; }
    .toast { position:fixed; bottom:140px; left:50%; transform:translateX(-50%); background:var(--card); border:1px solid var(--border); color:var(--text); padding:11px 18px; border-radius:12px; font-size:.86rem; z-index:9500; display:none; box-shadow:0 10px 30px rgba(0,0,0,.2); }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
            <a href="create_task.php">🧩 Create Task</a>
            <a href="process.php" class="active">🗂 Task</a>
            <a href="departments.php">🏢 Department</a>
            <a href="activity.php">📈 Activity</a>
            <a href="schedule.php">⏰ Scheduled</a>
            <a href="history.php">🗂️ History</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
    <?php if (!$flow): ?>
        <!-- ============ TASK LIST ============ -->
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Tasks</h1>
        </div>
        <div class="listwrap">
            <div class="grid">
                <button class="newcard" id="newTask"><div class="plus">＋</div><div>New task</div></button>
                <?php foreach ($flows as $f): ?>
                    <a class="taskcard" href="process.php?id=<?= (int) $f['id'] ?>">
                        <button class="tdel" data-id="<?= (int) $f['id'] ?>" title="Delete">✕</button>
                        <div class="tn"><?= htmlspecialchars($f['name']) ?></div>
                        <div class="tm"><?= (int) $f['boxcount'] ?> step<?= $f['boxcount'] == 1 ? '' : 's' ?> · updated <?= htmlspecialchars(substr($f['updated_at'], 0, 16)) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (empty($flows)): ?><p class="empty" style="margin-top:16px;">No tasks yet — click <b>New task</b> to create one.</p><?php endif; ?>
        </div>

    <?php else: ?>
        <!-- ============ TASK BUILDER ============ -->
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <a href="process.php" class="back">← Tasks</a>
            <h1><?= htmlspecialchars($flow['name']) ?></h1>
            <span class="savest" id="savest">Saved ✓</span>
            <button class="addbtn" id="addProc">＋ Add Process</button>
        </div>
        <div class="content">
            <div id="viewport"><div id="stage"><svg id="wires"></svg>
                <div class="blank-hint" id="blankHint"><div class="big">🛠</div>Empty task — click <b>＋ Add Process</b> to add your first step.</div>
            </div></div>
            <div class="zoom"><button id="zIn">+</button><button id="zOut">−</button><button id="zReset">⟲</button></div>
            <div class="runbar"><span class="runmsg" id="runmsg"></span><button class="runbtn" id="runBtn" disabled title="Fill every process and assign an agent to run">▶ Run task</button></div>
            <div class="tray">
                <button class="trayarrow" id="trayL">‹</button>
                <div class="traylist" id="tray">
                    <a class="atile plus" href="create_agent.php"><span class="av">＋</span><span class="an">New agent</span></a>
                    <?php foreach ($agents as $a): ?>
                        <a class="atile" href="agent_view.php?id=<?= (int) $a['id'] ?>" title="Drag onto a process to assign · click to open"
                           draggable="true" data-id="<?= (int) $a['id'] ?>" data-name="<?= htmlspecialchars($a['name']) ?>" data-avatar="<?= htmlspecialchars($a['avatar'] ?? '') ?>">
                            <?php if (!empty($a['avatar'])): ?><img class="av" src="<?= htmlspecialchars($a['avatar']) ?>" alt="">
                            <?php else: ?><span class="av"><?= strtoupper(substr($a['name'], 0, 1)) ?></span><?php endif; ?>
                            <span class="an"><?= htmlspecialchars($a['name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <button class="trayarrow" id="trayR">›</button>
            </div>
        </div>

        <div class="drawer" id="drawer">
            <div class="dhead">Add a process <button id="dclose">✕</button></div>
            <div class="dbody">
                <label>Process name <span style="color:#ef4444">*</span></label>
                <input id="p-name" placeholder="e.g. Brief, Design, Review…">
                <label>Assign an agent (optional)</label>
                <select id="p-agent"><option value="">— none —</option>
                    <?php foreach ($agents as $a): ?><option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars($a['name']) ?></option><?php endforeach; ?>
                </select>
                <label>What does this process need?</label>
                <div class="opts">
                    <label class="opt"><input type="checkbox" value="name"> Name</label>
                    <label class="opt"><input type="checkbox" value="textedit"> Text edit</label>
                    <label class="opt"><input type="checkbox" value="upload"> Upload</label>
                    <label class="opt"><input type="checkbox" value="dropdown"> Dropdown</label>
                    <label class="opt"><input type="checkbox" value="tags"> Tags</label>
                    <label class="opt"><input type="checkbox" value="url"> URL</label>
                </div>
                <div id="ddwrap" style="display:none;"><label>Dropdown options (comma separated)</label><input id="p-ddopts" placeholder="Option A, Option B"></div>
            </div>
            <div class="dfoot"><button id="p-add">Add process →</button></div>
        </div>
        <div class="overlay" id="overlay"><div class="modal" id="modalBody"></div></div>
        <div class="toast" id="toast"></div>
    <?php endif; ?>
    </div>

<?php if (!$flow): ?>
<!-- task-list modal for naming a new task -->
<div class="overlay" id="overlay"><div class="modal" id="modalBody"></div></div>
<script>
document.getElementById('menuToggle').addEventListener('click',()=>document.getElementById('sidebar').classList.toggle('collapsed'));
const overlay=document.getElementById('overlay'), modalBody=document.getElementById('modalBody');
function closeModal(){ overlay.classList.remove('show'); }
overlay.addEventListener('click',e=>{ if(e.target===overlay) closeModal(); });
document.getElementById('newTask').addEventListener('click',()=>{
    modalBody.innerHTML=`<button class="x" onclick="closeModal()">✕</button><h3>New task</h3><p class="sub">Name it, then build its process.</p>
        <div class="mf"><label>Task name</label><input id="nt-name" placeholder="e.g. Q3 Ad campaign"></div>
        <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="nt-go">Create &amp; open →</button></div>`;
    overlay.classList.add('show'); modalBody.querySelector('#nt-name').focus();
    modalBody.querySelector('#nt-go').onclick=()=>{
        const n=modalBody.querySelector('#nt-name').value.trim(); if(!n){ modalBody.querySelector('#nt-name').focus(); return; }
        fetch('process.php?action=new',{method:'POST',credentials:'same-origin',body:new URLSearchParams({name:n})})
            .then(r=>r.json()).then(d=>{ if(d.ok) location.href='process.php?id='+d.id; });
    };
});
document.querySelectorAll('.tdel').forEach(b=>b.addEventListener('click',e=>{
    e.preventDefault(); e.stopPropagation();
    if(!confirm('Delete this task?')) return;
    fetch('process.php?action=delete',{method:'POST',credentials:'same-origin',body:new URLSearchParams({id:b.dataset.id})}).then(()=>location.reload());
}));
</script>
<?php else: ?>
<script>
const FLOW_ID=<?= (int) $flowId ?>, FLOW_NAME=<?= json_encode($flow['name']) ?>;
const FLOW_DATA=<?= $flow['data'] ?: '{"boxes":[]}' ?>;
const AGENTS=<?= json_encode($agents) ?>;
function esc(s){ return (s||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
const stage=document.getElementById('stage'), wires=document.getElementById('wires'), blankHint=document.getElementById('blankHint');
const drawer=document.getElementById('drawer'), toast=document.getElementById('toast');
const overlay=document.getElementById('overlay'), modalBody=document.getElementById('modalBody'), savest=document.getElementById('savest');
function closeModal(){ overlay.classList.remove('show'); }
overlay.addEventListener('click',e=>{ if(e.target===overlay) closeModal(); });
document.getElementById('menuToggle').addEventListener('click',()=>document.getElementById('sidebar').classList.toggle('collapsed'));
function showToast(t){ toast.textContent=t; toast.style.display='block'; setTimeout(()=>toast.style.display='none',2400); }

let boxes=[], seq=0, zoom=1, dragAgentTile=null, agentDrag=null;

/* ---- autosave ---- */
let saveT=null;
function scheduleSave(){ savest.textContent='Saving…'; clearTimeout(saveT); saveT=setTimeout(doSave,700); }
function doSave(){
    fetch('process.php?action=save',{method:'POST',credentials:'same-origin',body:new URLSearchParams({id:FLOW_ID,name:FLOW_NAME,data:JSON.stringify(serialize())})})
        .then(r=>r.json()).then(d=>{ savest.textContent=d.ok?'Saved ✓':'Save failed'; }).catch(()=>savest.textContent='Save failed');
}
function serialize(){ return { boxes: boxes.map(b=>({ name:b.cfg.name, agents:b.cfg.agents||[], types:b.cfg.types, ddopts:b.cfg.ddopts||[], values:b.values, x:b.el.offsetLeft, y:b.el.offsetTop })) }; }

/* ---- agent tiles drag ---- */
document.querySelectorAll('.atile[data-id]').forEach(t=>{
    t.addEventListener('dragstart',e=>{ dragAgentTile={id:t.dataset.id,name:t.dataset.name,avatar:t.dataset.avatar}; e.dataTransfer.effectAllowed='copy'; try{e.dataTransfer.setData('text/plain',t.dataset.id);}catch(_){} });
    t.addEventListener('dragend',()=>{ setTimeout(()=>{ dragAgentTile=null; },60); });
});
function renderAgents(box){
    const foot=box.el.querySelector('.pagents'); const list=box.cfg.agents||[];
    if(!list.length){ foot.className='pagents'; foot.innerHTML='<span class="pahint">Drag agents here to connect ↓</span>'; drawBranch(box); return; }
    foot.className='pagents pbranch';
    foot.innerHTML=list.map((a,i)=>{ const av=a.avatar?`<img class="a" src="${esc(a.avatar)}">`:`<span class="a">${esc((a.name||'?')[0].toUpperCase())}</span>`;
        return `<div class="pchild"><div class="panode">${av}<span class="nm">${esc(a.name)}</span><b class="rm" data-i="${i}">×</b></div></div>`; }).join('');
    foot.querySelectorAll('.rm').forEach(r=>r.onclick=(e)=>{ e.stopPropagation(); box.cfg.agents.splice(+r.dataset.i,1); renderAgents(box); scheduleSave(); });
    // agent nodes are draggable: reorder within the box, or move to another box
    [...foot.querySelectorAll('.pchild')].forEach((ch,idx)=>{
        ch.setAttribute('draggable','true');
        ch.addEventListener('dragstart',e=>{ agentDrag={box,index:idx}; ch.classList.add('dragging'); e.dataTransfer.effectAllowed='move'; try{e.dataTransfer.setData('text/plain','move');}catch(_){} e.stopPropagation(); });
        ch.addEventListener('dragend',()=>{ ch.classList.remove('dragging'); setTimeout(()=>{ agentDrag=null; },60); });
        ch.addEventListener('dragover',e=>{ if(agentDrag){ e.preventDefault(); e.stopPropagation(); ch.classList.add('reorder-hi'); } });
        ch.addEventListener('dragleave',()=>ch.classList.remove('reorder-hi'));
        ch.addEventListener('drop',e=>{ e.preventDefault(); e.stopPropagation(); ch.classList.remove('reorder-hi'); if(!agentDrag) return;
            if(agentDrag.box===box){ const from=agentDrag.index; if(from!==idx){ const arr=box.cfg.agents; const [m]=arr.splice(from,1); arr.splice(idx,0,m); renderAgents(box); scheduleSave(); } }
            else { const src=agentDrag.box, ag=src.cfg.agents[agentDrag.index]; if(ag){ src.cfg.agents.splice(agentDrag.index,1); renderAgents(src); if(!box.cfg.agents.some(a=>String(a.id)===String(ag.id))){ box.cfg.agents.splice(idx,0,ag); } renderAgents(box); scheduleSave(); } }
            agentDrag=null;
        });
    });
    drawBranch(box);
}
function drawBranch(box){
    const below=box.el.querySelector('.pbelow'); const svg=below.querySelector('.pbranchsvg'); const kids=[...below.querySelectorAll('.pchild')];
    if(!kids.length){ svg.innerHTML=''; svg.style.height='0'; return; }
    const W=below.offsetWidth||box.el.offsetWidth||280, gap=26, px=W/2;
    let d='';
    kids.forEach(k=>{ const cx=k.offsetLeft + k.offsetWidth/2; d+=`M ${px} 0 C ${px} ${gap*0.55}, ${cx} ${gap*0.45}, ${cx} ${gap} `; });
    svg.setAttribute('width',W); svg.setAttribute('height',gap); svg.style.width=W+'px'; svg.style.height=gap+'px';
    svg.innerHTML=`<path d="${d}"></path>`;
}
function assignAgent(box, agent){
    box.cfg.agents=box.cfg.agents||[];
    if(box.cfg.agents.some(a=>String(a.id)===String(agent.id))){ showToast(agent.name+' already added'); return; }
    box.cfg.agents.push({id:agent.id,name:agent.name,avatar:agent.avatar});
    renderAgents(box); showToast('Added '+agent.name+' → '+box.cfg.name); scheduleSave();
}

/* ---- drawer ---- */
document.getElementById('addProc').addEventListener('click',()=>drawer.classList.add('open'));
document.getElementById('dclose').addEventListener('click',()=>drawer.classList.remove('open'));
drawer.querySelectorAll('.opt input').forEach(c=>c.addEventListener('change',()=>{ document.getElementById('ddwrap').style.display=drawer.querySelector('.opt input[value="dropdown"]').checked?'block':'none'; }));
document.getElementById('p-add').addEventListener('click',()=>{
    const name=document.getElementById('p-name').value.trim(); if(!name){ showToast('Give the process a name.'); return; }
    const types=[...drawer.querySelectorAll('.opt input:checked')].map(c=>c.value); if(!types.length){ showToast('Pick at least one field.'); return; }
    const agentId=document.getElementById('p-agent').value; const a0=AGENTS.find(a=>String(a.id)===String(agentId));
    const agents=a0?[{id:a0.id,name:a0.name,avatar:a0.avatar}]:[];
    const ddopts=document.getElementById('p-ddopts').value.split(',').map(s=>s.trim()).filter(Boolean);
    addBox({ name, agents, types, ddopts });
    document.getElementById('p-name').value=''; document.getElementById('p-agent').value=''; drawer.querySelectorAll('.opt input').forEach(c=>c.checked=false);
    document.getElementById('ddwrap').style.display='none'; document.getElementById('p-ddopts').value=''; drawer.classList.remove('open');
});

/* ---- box ---- */
const FIELD_LABEL={name:'Name',textedit:'Text',upload:'Upload',dropdown:'Dropdown',tags:'Tags',url:'URL'};
function valFilled(type,v){ if(type==='upload') return !!v; if(type==='tags') return Array.isArray(v)&&v.length>0; return !!(v&&String(v).trim()); }
function renderBoxBody(box){
    const total=box.fields.length; let filled=0; box.fields.forEach((f,i)=>{ if(valFilled(f.type,box.values[i])) filled++; });
    box.el.querySelector('.pbody').innerHTML=`<div class="pfields">${box.fields.map(f=>`<span class="pfield">${esc(FIELD_LABEL[f.type]||f.type)}</span>`).join('')}</div><div class="pmeta">${filled}/${total} filled · <b>click to edit</b></div>`;
}
function addBox(cfg, silent){
    cfg.agents=cfg.agents||[];
    const id='box'+(++seq), n=boxes.length;
    const x=(cfg.x!=null)?cfg.x:80+n*330, y=(cfg.y!=null)?cfg.y:120+(n%2)*70;
    const el=document.createElement('div'); el.className='pbox'; el.id=id; el.style.left=x+'px'; el.style.top=y+'px';
    el.innerHTML=`<div class="pcard"><div class="ph"><span class="pav proc">${esc((cfg.name||'?')[0].toUpperCase())}</span><span class="pname">${esc(cfg.name)}</span><span class="pcheck">✓</span><button class="pdel" title="Remove">✕</button></div><div class="pbody"></div></div><div class="pbelow"><svg class="pbranchsvg"></svg><div class="pagents"></div></div>`;
    stage.appendChild(el);
    const box={ id, el, cfg, fields:cfg.types.map(t=>({type:t, options:t==='dropdown'?(cfg.ddopts||[]):null})), values:cfg.values||{} };
    boxes.push(box);
    renderBoxBody(box); renderAgents(box);
    el.querySelector('.pdel').addEventListener('click',e=>{ e.stopPropagation(); el.remove(); boxes=boxes.filter(b=>b!==box); update(); scheduleSave(); });
    el.addEventListener('dragover',e=>{ if(dragAgentTile||agentDrag){ e.preventDefault(); el.classList.add('drop-hi'); } });
    el.addEventListener('dragleave',e=>{ if(e.target===el) el.classList.remove('drop-hi'); });
    el.addEventListener('drop',e=>{ e.preventDefault(); el.classList.remove('drop-hi');
        if(agentDrag){ if(agentDrag.box!==box){ const ag=agentDrag.box.cfg.agents[agentDrag.index]; if(ag){ agentDrag.box.cfg.agents.splice(agentDrag.index,1); renderAgents(agentDrag.box); assignAgent(box, ag); } } agentDrag=null; dragAgentTile=null; return; }
        if(dragAgentTile){ assignAgent(box, dragAgentTile); dragAgentTile=null; } });
    makeMovable(el, el.querySelector('.pcard'), ()=>openBoxModal(box));
    blankHint.style.display='none'; update();
    if(!silent){ document.getElementById('viewport').scrollTo({ left:Math.max(0,x-200), behavior:'smooth' }); scheduleSave(); }
}
function boxFieldHtml(f,i,v){
    switch(f.type){
        case 'name':     return `<div class="mf"><label>Name</label><input data-i="${i}" value="${esc(v||'')}" placeholder="Enter name"></div>`;
        case 'textedit': return `<div class="mf"><label>Text</label><textarea data-i="${i}" placeholder="Write here…">${esc(v||'')}</textarea></div>`;
        case 'upload':   return `<div class="mf"><label>Upload${v?` · <span style="color:var(--ok)">${esc(v)}</span>`:''}</label><input type="file" data-i="${i}"></div>`;
        case 'dropdown': return `<div class="mf"><label>Select</label><select data-i="${i}"><option value="">— choose —</option>${(f.options||[]).map(o=>`<option ${o===v?'selected':''}>${esc(o)}</option>`).join('')}</select></div>`;
        case 'tags':     return `<div class="mf"><label>Tags</label><div class="ptags" data-i="${i}"><input class="ptaginput" placeholder="Type + Enter"></div></div>`;
        case 'url':      return `<div class="mf"><label>URL</label><input type="url" data-i="${i}" value="${esc(v||'')}" placeholder="https://…"></div>`;
    } return '';
}
function openBoxModal(box){
    modalBody.innerHTML=`<button class="x" onclick="closeModal()">✕</button><h3>${esc(box.cfg.name)}</h3><p class="sub">Fill in this process step.</p>`+
        box.fields.map((f,i)=>boxFieldHtml(f,i,box.values[i])).join('')+
        `<div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="box-save">Save</button></div>`;
    overlay.classList.add('show');
    modalBody.querySelectorAll('.ptags').forEach(tb=>{ const i=tb.dataset.i, input=tb.querySelector('.ptaginput');
        function add(val){ val=(val||'').trim(); if(!val) return; const c=document.createElement('span'); c.className='ptag'; c.dataset.v=val; c.innerHTML=esc(val)+' <b>×</b>'; c.querySelector('b').onclick=()=>c.remove(); tb.insertBefore(c,input); }
        (Array.isArray(box.values[i])?box.values[i]:[]).forEach(add);
        input.addEventListener('keydown',e=>{ if(e.key==='Enter'){ e.preventDefault(); add(input.value); input.value=''; }});
    });
    modalBody.querySelector('#box-save').onclick=()=>{
        box.fields.forEach((f,i)=>{ const el=modalBody.querySelector('[data-i="'+i+'"]'); if(!el) return;
            if(f.type==='upload'){ if(el.files&&el.files.length) box.values[i]=el.files[0].name; }
            else if(f.type==='tags'){ box.values[i]=[...el.querySelectorAll('.ptag')].map(t=>t.dataset.v); }
            else { box.values[i]=el.value; } });
        renderBoxBody(box); closeModal(); update(); scheduleSave();
    };
}
function boxFilled(box){ if(!box.fields||!box.fields.length) return false; return box.fields.every((f,i)=>valFilled(f.type,box.values[i])); }
function allReady(){ return boxes.length>0 && boxes.every(b=>boxFilled(b) && (b.cfg.agents||[]).length>0); }
let RUNNING=false;
function update(){
    boxes.forEach(b=>b.el.classList.toggle('done',boxFilled(b)));
    blankHint.style.display=boxes.length?'none':'block';
    const rb=document.getElementById('runBtn'); if(rb) rb.disabled = RUNNING || !allReady();
    drawWires();
}

/* ---- run the task through the agents ---- */
let RUNWF=0, RUNMAP=[], pollT=null;
function saveNow(){ return fetch('process.php?action=save',{method:'POST',credentials:'same-origin',body:new URLSearchParams({id:FLOW_ID,name:FLOW_NAME,data:JSON.stringify(serialize())})}); }
document.getElementById('runBtn').addEventListener('click',function(){
    if(!allReady()) return;
    const rb=this, rm=document.getElementById('runmsg');
    RUNNING=true; rb.disabled=true; rm.textContent='Saving & starting…';
    boxes.forEach(b=>b.el.classList.remove('ran','failed','running'));
    saveNow().then(()=>fetch('process.php?action=run',{method:'POST',credentials:'same-origin',body:new URLSearchParams({id:FLOW_ID})}))
        .then(r=>r.json()).then(d=>{
            if(!d.ok){ RUNNING=false; rb.disabled=false; rm.textContent='⚠ '+(d.error||'Failed'); return; }
            RUNWF=d.workflow_id; RUNMAP=d.map;
            fetch('run_workflow.php?id='+RUNWF,{credentials:'same-origin'});   // execute in background
            rm.innerHTML='Running… <a href="activity.php" target="_blank">View in Activity ↗</a>';
            clearInterval(pollT); pollT=setInterval(pollRun,1500); pollRun();
        }).catch(()=>{ RUNNING=false; rb.disabled=false; rm.textContent='Network error'; });
});
function pollRun(){
    fetch('process.php?action=runstatus&wf='+RUNWF,{credentials:'same-origin'}).then(r=>r.json()).then(d=>{
        if(!d.ok) return; const st=d.steps||{};
        boxes.forEach((b,i)=>{
            const ids=RUNMAP[i]||[]; if(!ids.length) return;
            const sts=ids.map(id=>st[String(id)]||'pending');
            b.el.classList.remove('running','ran','failed');
            if(sts.some(s=>s==='failed')) b.el.classList.add('failed');
            else if(sts.every(s=>s==='done')) b.el.classList.add('ran');
            else if(sts.some(s=>s==='running'||s==='awaiting')) b.el.classList.add('running');
        });
        if(d.workflow==='completed'||d.workflow==='failed'){
            clearInterval(pollT); RUNNING=false; document.getElementById('runBtn').disabled=!allReady();
            document.getElementById('runmsg').innerHTML=(d.workflow==='completed'?'✅ Task completed. ':'⚠ Finished with errors. ')+'<a href="activity.php" target="_blank">View in Activity ↗</a>';
        }
    }).catch(()=>{});
}
function bx(el){ const card=el.querySelector('.pcard')||el; return {x:el.offsetLeft,y:el.offsetTop,w:card.offsetWidth,h:card.offsetHeight}; }
function drawWires(){ let dDone='',dPend='';
    for(let i=0;i<boxes.length-1;i++){ const A=bx(boxes[i].el),B=bx(boxes[i+1].el); const x1=A.x+A.w,y1=A.y+A.h/2,x2=B.x,y2=B.y+B.h/2,dx=Math.max(40,(x2-x1)/2);
        const seg=`M ${x1} ${y1} C ${x1+dx} ${y1}, ${x2-dx} ${y2}, ${x2} ${y2} `; if(boxFilled(boxes[i])) dDone+=seg; else dPend+=seg; }
    wires.innerHTML=(dPend?`<path class="pending" d="${dPend}"></path>`:'')+(dDone?`<path class="done" d="${dDone}"></path>`:'');
}
function makeMovable(el, handle, onTap){ let sx,sy,ox,oy,drag=false,moved=false;
    handle.addEventListener('pointerdown',e=>{ if(e.target.closest('button,.ptag,.pachip,.rm,input,textarea,select,a')) return; drag=true; moved=false; sx=e.clientX; sy=e.clientY; ox=el.offsetLeft; oy=el.offsetTop; el.classList.add('dragging'); handle.setPointerCapture(e.pointerId); });
    handle.addEventListener('pointermove',e=>{ if(!drag) return; const dx=e.clientX-sx,dy=e.clientY-sy; if(Math.abs(dx)+Math.abs(dy)>5) moved=true; if(moved){ el.style.left=Math.max(0,ox+dx/zoom)+'px'; el.style.top=Math.max(0,oy+dy/zoom)+'px'; drawWires(); } });
    handle.addEventListener('pointerup',e=>{ if(!drag) return; drag=false; el.classList.remove('dragging'); try{handle.releasePointerCapture(e.pointerId);}catch(_){} if(!moved && onTap) onTap(); else if(moved) scheduleSave(); });
}
document.getElementById('trayL').onclick=()=>document.getElementById('tray').scrollBy({left:-260,behavior:'smooth'});
document.getElementById('trayR').onclick=()=>document.getElementById('tray').scrollBy({left:260,behavior:'smooth'});
function applyZoom(){ stage.style.transform='scale('+zoom+')'; stage.style.transformOrigin='0 0'; }
function setZoom(z){ zoom=Math.min(1.4,Math.max(0.5,z)); applyZoom(); }
document.getElementById('zIn').onclick=()=>setZoom(zoom+0.1);
document.getElementById('zOut').onclick=()=>setZoom(zoom-0.1);
document.getElementById('zReset').onclick=()=>setZoom(1);

/* ---- restore saved boxes ---- */
(FLOW_DATA.boxes||[]).forEach(b=>addBox({ name:b.name, agents:b.agents||[], types:b.types||[], ddopts:b.ddopts||[], values:b.values||{}, x:b.x, y:b.y }, true));
update();
</script>
<?php endif; ?>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
