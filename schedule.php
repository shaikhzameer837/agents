<?php
// schedule.php — manage queued / scheduled / paused task workflows: see upcoming
// runs, run now, pause, resume or cancel.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';
$mine    = $mysqli->real_escape_string($email);

$where = "status IN ('queued','scheduled','paused')" . ($isAdmin ? '' : ' AND created_by = "' . $mine . '"');
$rows = [];
$r = $mysqli->query("SELECT * FROM workflows WHERE $where ORDER BY (next_run_at IS NULL), next_run_at ASC, id DESC");
while ($w = $r->fetch_assoc()) {
    $w['steps'] = (int) ($mysqli->query('SELECT COUNT(*) c FROM workflow_steps WHERE workflow_id=' . (int) $w['id'])->fetch_assoc()['c'] ?? 0);
    $rows[] = $w;
}

$repeatLabel = ['none' => 'Once', 'hourly' => 'Every hour', 'daily' => 'Every day', 'weekly' => 'Every week'];
function sbadge($s) {
    $m = ['queued' => ['#3730a3', '#eef2ff', 'Queued'], 'scheduled' => ['#155e75', '#cffafe', 'Scheduled'], 'paused' => ['#92400e', '#fef3c7', 'Paused']];
    $c = $m[$s] ?? ['#64748b', '#f1f5f9', ucfirst($s)];
    return "<span style=\"color:{$c[0]};background:{$c[1]};padding:2px 10px;border-radius:999px;font-size:.72rem;font-weight:700;\">{$c[2]}</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Scheduled Tasks</title>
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
    .card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:16px 18px; margin-bottom:12px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .st-top { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
    .st-name { font-weight:700; }
    .st-goal { color:var(--muted); font-size:.84rem; flex:1; min-width:160px; }
    .st-meta { display:flex; gap:18px; flex-wrap:wrap; margin-top:8px; font-size:.8rem; color:var(--muted); }
    .st-meta b { color:var(--text); font-weight:600; }
    .st-actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:12px; }
    .sbtn { border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:8px; padding:7px 14px; font-size:.8rem; font-weight:600; cursor:pointer; }
    .sbtn:hover { border-color:var(--accent); color:var(--accent); }
    .sbtn.run { background:linear-gradient(135deg,#4f46e5,#7c3aed); color:#fff; border:none; }
    .sbtn.danger:hover { border-color:#dc2626; color:#dc2626; }
    .empty { color:var(--muted); padding:22px 18px; }
    .worker-note { font-size:.8rem; color:var(--muted); background:var(--card); border:1px solid var(--border); border-radius:10px; padding:11px 14px; margin-bottom:16px; }
    .worker-note code { background:var(--bg); padding:2px 6px; border-radius:5px; font-size:.86em; }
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
            <a href="schedule.php" class="active">⏰ Scheduled</a>
            <a href="history.php">🗂️ History</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Scheduled Tasks</h1>
        </div>
        <div class="content">
            <div class="worker-note">These run automatically once the background worker is installed. Test it now with <code>/Applications/XAMPP/xamppfiles/bin/php <?= __DIR__ ?>/worker.php</code></div>

            <?php if (empty($rows)): ?>
                <div class="card empty">Nothing queued or scheduled. Create a task and choose <b>Run in background</b> or <b>Schedule</b>.</div>
            <?php else: foreach ($rows as $w): ?>
                <div class="card" data-id="<?= (int) $w['id'] ?>">
                    <div class="st-top">
                        <span class="st-name"><?= htmlspecialchars($w['name']) ?></span>
                        <span class="st-goal"><?= htmlspecialchars($w['goal'] ?? '') ?></span>
                        <?= sbadge($w['status']) ?>
                    </div>
                    <div class="st-meta">
                        <span>Next run: <b><?= $w['status'] === 'queued' ? 'As soon as possible' : ($w['next_run_at'] ? htmlspecialchars($w['next_run_at']) : '—') ?></b></span>
                        <span>Repeat: <b><?= $repeatLabel[$w['repeat_interval']] ?? htmlspecialchars($w['repeat_interval']) ?></b></span>
                        <span>Steps: <b><?= (int) $w['steps'] ?></b></span>
                    </div>
                    <div class="st-actions">
                        <button class="sbtn run" data-act="run">Run now</button>
                        <?php if ($w['status'] === 'paused'): ?>
                            <button class="sbtn" data-act="resume">Resume</button>
                        <?php else: ?>
                            <button class="sbtn" data-act="pause">Pause</button>
                        <?php endif; ?>
                        <button class="sbtn danger" data-act="cancel">Cancel</button>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });

    document.querySelectorAll('.card[data-id] .sbtn').forEach(function(btn){
        btn.addEventListener('click', function(){
            const card = btn.closest('.card');
            const id = card.dataset.id;
            const act = btn.dataset.act;
            if (act === 'cancel' && !confirm('Cancel and delete this scheduled task?')) return;
            card.style.opacity = '.5';
            const body = new URLSearchParams({ id, act });
            fetch('schedule_action.php', { method:'POST', credentials:'same-origin', body })
                .then(r => r.json())
                .then(d => {
                    if (!d.ok){ card.style.opacity='1'; alert(d.error || 'Failed.'); return; }
                    if (d.run){ fetch('run_workflow.php?id=' + id, { credentials:'same-origin' }); window.location.href = 'activity.php'; return; }
                    window.location.reload();
                })
                .catch(() => { card.style.opacity='1'; alert('Network error.'); });
        });
    });
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
