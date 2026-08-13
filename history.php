<?php
// history.php — completed task workflows (with per-step outputs) and a gallery of
// every AI-generated image.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';
$mine    = $mysqli->real_escape_string($email);

// Completed / failed workflows.
$wfWhere = $isAdmin ? '' : ' AND created_by = "' . $mine . '"';
$workflows = [];
$wr = $mysqli->query("SELECT * FROM workflows WHERE status IN ('completed','failed')$wfWhere ORDER BY id DESC LIMIT 50");
while ($w = $wr->fetch_assoc()) {
    $wid = (int) $w['id'];
    $steps = [];
    $sr = $mysqli->query('SELECT agent_name, title, status, confidence, result, image FROM workflow_steps WHERE workflow_id = ' . $wid . ' ORDER BY seq ASC, id ASC');
    while ($s = $sr->fetch_assoc()) { $steps[] = $s; }
    $w['steps'] = $steps;
    $workflows[] = $w;
}

// Gallery of generated images.
$imgs = [];
$scope = $isAdmin ? '' : ' WHERE workflow_id IN (SELECT id FROM workflows WHERE created_by = "' . $mine . '")';
$ir = $mysqli->query('SELECT image FROM workflow_steps WHERE image IS NOT NULL' . ($isAdmin ? '' : ' AND workflow_id IN (SELECT id FROM workflows WHERE created_by = "' . $mine . '")'));
while ($x = $ir->fetch_assoc()) { if ($x['image']) { $imgs[$x['image']] = true; } }
$er = $mysqli->query('SELECT image FROM workflow_events WHERE image IS NOT NULL' . ($isAdmin ? '' : ' AND workflow_id IN (SELECT id FROM workflows WHERE created_by = "' . $mine . '")'));
while ($x = $er->fetch_assoc()) { if ($x['image']) { $imgs[$x['image']] = true; } }
if ($isAdmin) { foreach (glob(__DIR__ . '/uploads/img_*.*') as $p) { $imgs['uploads/' . basename($p)] = true; } }
$images = array_keys($imgs);

function hbadge($s) {
    $map = ['completed' => ['#166534', '#dcfce7', 'Completed'], 'failed' => ['#991b1b', '#fee2e2', 'Failed']];
    $c = $map[$s] ?? ['#64748b', '#f1f5f9', ucfirst($s)];
    return "<span style=\"color:{$c[0]};background:{$c[1]};padding:2px 10px;border-radius:999px;font-size:.72rem;font-weight:700;\">{$c[2]}</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>History</title>
<style>
    :root { --bg:#f4f6fb; --sidebar:#1f2937; --sidebar-hover:#374151; --accent:#4f46e5; --card:#fff; --text:#1f2937; --muted:#6b7280; --border:#e5e7eb; }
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
    .content { padding:26px 24px; }
    .sec { font-size:.8rem; text-transform:uppercase; letter-spacing:.5px; color:var(--muted); margin:8px 0 12px; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:18px 20px; margin-bottom:14px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .wf-top { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
    .wf-name { font-weight:700; }
    .wf-goal { color:var(--muted); font-size:.85rem; flex:1; min-width:160px; }
    .wf-when { color:var(--muted); font-size:.76rem; }
    details summary { cursor:pointer; color:var(--accent); font-size:.82rem; font-weight:600; margin-top:10px; }
    .out { font-size:.83rem; padding:9px 0; border-bottom:1px solid var(--border); }
    .out:last-child { border-bottom:none; }
    .out b { color:var(--accent); }
    .out .conf { font-size:.7rem; background:#dcfce7; color:#166534; padding:1px 7px; border-radius:999px; margin-left:4px; }
    .out img { max-width:220px; border-radius:10px; margin-top:6px; border:1px solid var(--border); display:block; }
    .gallery { display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:12px; }
    .gallery a { display:block; border-radius:12px; overflow:hidden; border:1px solid var(--border); background:var(--card); aspect-ratio:1; }
    .gallery img { width:100%; height:100%; object-fit:cover; display:block; }
    .empty { color:var(--muted); padding:22px 0; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
            <a href="create_task.php">🧩 Create Task</a>
            <a href="process.php">🗂 Task</a>
            <a href="departments.php">🏢 Department</a>
            <a href="activity.php">📈 Activity</a>
            <a href="schedule.php">⏰ Scheduled</a>
            <a href="history.php" class="active">🗂️ History</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>History</h1>
        </div>
        <div class="content">
            <div class="sec">Completed tasks</div>
            <?php if (empty($workflows)): ?>
                <div class="card empty">No completed tasks yet. Build one on <a href="create_task.php">Create Task</a>.</div>
            <?php else: foreach ($workflows as $w): ?>
                <div class="card">
                    <div class="wf-top">
                        <span class="wf-name"><?= htmlspecialchars($w['name']) ?></span>
                        <span class="wf-goal"><?= htmlspecialchars($w['goal'] ?? '') ?></span>
                        <?= hbadge($w['status']) ?>
                        <span class="wf-when"><?= htmlspecialchars($w['updated_at'] ?: $w['created_at']) ?></span>
                    </div>
                    <details>
                        <summary>View how it happened (<?= count($w['steps']) ?> steps)</summary>
                        <?php foreach ($w['steps'] as $s): ?>
                            <div class="out">
                                <b><?= htmlspecialchars($s['agent_name']) ?><?= $s['title'] ? ' — ' . htmlspecialchars($s['title']) : '' ?></b>
                                <?php if ($s['confidence'] !== null): ?><span class="conf"><?= (int) $s['confidence'] ?>%</span><?php endif; ?>
                                <?php if (!empty($s['image'])): ?>
                                    <a href="<?= htmlspecialchars($s['image']) ?>" target="_blank"><img src="<?= htmlspecialchars($s['image']) ?>" alt=""></a>
                                <?php endif; ?>
                                <?php $r = trim(preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', (string) $s['result'])); ?>
                                <?php if ($r !== ''): ?><div><?= nl2br(htmlspecialchars($r)) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </details>
                </div>
            <?php endforeach; endif; ?>

            <div class="sec" style="margin-top:26px;">Generated images</div>
            <?php if (empty($images)): ?>
                <div class="card empty">No images generated yet. Ask the 💬 Master AI to create a graphic, or add an image step to a task.</div>
            <?php else: ?>
                <div class="gallery">
                    <?php foreach ($images as $img): ?>
                        <a href="<?= htmlspecialchars($img) ?>" target="_blank"><img src="<?= htmlspecialchars($img) ?>" alt="" loading="lazy"></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
