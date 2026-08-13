<?php
// tasks.php — log of every task the orchestrator ran, with results & status.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';

// Admins see all tasks; others see only their own.
if ($isAdmin) {
    $res = $mysqli->query('SELECT * FROM tasks ORDER BY id DESC LIMIT 200');
} else {
    $stmt = $mysqli->prepare('SELECT * FROM tasks WHERE user_email = ? ORDER BY id DESC LIMIT 200');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
}
$tasks = [];
while ($row = $res->fetch_assoc()) { $tasks[] = $row; }

function status_badge($s) {
    $map = [
        'completed'           => ['#065f46', '#ecfdf5', '#a7f3d0', 'Completed'],
        'awaiting_permission' => ['#92400e', '#fffbeb', '#fbbf24', 'Awaiting approval'],
        'denied'              => ['#b91c1c', '#fef2f2', '#fecaca', 'Denied'],
        'failed'              => ['#b91c1c', '#fef2f2', '#fecaca', 'Failed'],
    ];
    $c = $map[$s] ?? ['#374151', '#f3f4f6', '#e5e7eb', ucfirst($s)];
    return "<span style=\"color:{$c[0]};background:{$c[1]};border:1px solid {$c[2]};padding:3px 10px;border-radius:999px;font-size:.75rem;font-weight:600;\">{$c[3]}</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Task Logs</title>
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
    .content { padding:32px 24px; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:24px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .card h2 { font-size:1.3rem; margin-bottom:4px; }
    .card p.sub { color:var(--muted); margin-bottom:18px; font-size:.9rem; }
    table { width:100%; border-collapse:collapse; font-size:.86rem; }
    th, td { text-align:left; padding:11px 10px; border-bottom:1px solid var(--border); vertical-align:top; }
    th { color:var(--muted); font-weight:600; }
    td.task { max-width:260px; }
    .result { color:var(--muted); font-size:.82rem; }
    details summary { cursor:pointer; color:var(--accent); font-size:.8rem; }
    details pre { white-space:pre-wrap; word-wrap:break-word; background:#f9fafb; border:1px solid var(--border); border-radius:8px; padding:10px; margin-top:8px; font-size:.82rem; font-family:inherit; max-width:360px; }
    .empty { color:var(--muted); padding:24px 0; }
    .when { color:var(--muted); font-size:.78rem; white-space:nowrap; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
            <a href="create_task.php">🧩 Create Task</a>
            <a href="departments.php">🏢 Department</a>
            <a href="activity.php">📈 Activity</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Task Logs</h1>
        </div>
        <div class="content">
            <div class="card">
                <h2>Orchestrated Tasks</h2>
                <p class="sub">Every task the orchestrator assigned, with the agent, status and result.</p>

                <?php if (empty($tasks)): ?>
                    <div class="empty">No tasks yet. Open the 💬 chat (bottom-right) and ask it to do something.</div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>#</th><th>Agent</th><th>Task</th><th>Status</th><th>Result</th><?php if ($isAdmin): ?><th>By</th><?php endif; ?><th>When</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($tasks as $t): ?>
                            <tr>
                                <td><?= (int) $t['id'] ?></td>
                                <td><?= htmlspecialchars($t['agent_name'] ?? '—') ?></td>
                                <td class="task"><?= htmlspecialchars($t['task']) ?></td>
                                <td><?= status_badge($t['status']) ?></td>
                                <td>
                                    <?php if (!empty($t['result'])): ?>
                                        <details><summary>View result</summary><pre><?= htmlspecialchars($t['result']) ?></pre></details>
                                    <?php elseif ($t['status'] === 'awaiting_permission'): ?>
                                        <span class="result">Needs: <?= htmlspecialchars(implode(', ', json_decode($t['needed_tables'] ?? '[]', true) ?: [])) ?></span>
                                    <?php else: ?>
                                        <span class="result">—</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isAdmin): ?><td class="when"><?= htmlspecialchars($t['user_email']) ?></td><?php endif; ?>
                                <td class="when"><?= htmlspecialchars($t['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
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
