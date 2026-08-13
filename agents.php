<?php
// agents.php — list all agents; click one to open its details.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);

$message = '';
$messageType = '';

// Delete an agent (admin only).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!$isAdmin) {
        $message = 'Only admins can delete agents.';
        $messageType = 'error';
    } else {
        $did = (int) ($_POST['id'] ?? 0);
        // Clear this agent as a manager for anyone who reports to it, then delete.
        $mysqli->query('UPDATE agents SET reporting_manager_id = NULL WHERE reporting_manager_id = ' . $did);
        $stmt = $mysqli->prepare('DELETE FROM agents WHERE id = ?');
        $stmt->bind_param('i', $did);
        $stmt->execute();
        $stmt->close();
        $message = 'Agent deleted.';
        $messageType = 'success';
    }
}

$agents = [];
$res = $mysqli->query(
    'SELECT a.id, a.name, a.avatar, d.name AS department, a.position, a.created_at,
            m.name AS manager_name
     FROM agents a
     JOIN departments d ON a.department_id = d.id
     LEFT JOIN agents m ON a.reporting_manager_id = m.id
     WHERE 1=1 ' . agent_access_sql($mysqli) . '
     ORDER BY a.id DESC'
);
while ($row = $res->fetch_assoc()) {
    $agents[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Agent List</title>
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
    .content { padding: 32px 24px; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 28px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .card h2 { font-size: 1.3rem; margin-bottom: 4px; }
    .card p.sub { color: var(--muted); margin-bottom: 20px; font-size: .9rem; }
    table { width: 100%; border-collapse: collapse; font-size: .9rem; }
    th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-weight: 600; }
    tbody tr { cursor: pointer; transition: background .12s; }
    tbody tr:hover { background: #f9fafb; }
    td.name { font-weight: 600; color: var(--accent); }
    .mini-cell { display: flex; align-items: center; gap: 10px; }
    .mini-av { width: 30px; height: 30px; border-radius: 8px; object-fit: cover; flex-shrink: 0; }
    .mini-av.letter { background: linear-gradient(135deg,#6366f1,#a855f7); color: #fff; display: flex; align-items: center; justify-content: center; font-size: .82rem; font-weight: 700; }
    .empty { color: var(--muted); padding: 24px 0; }
    .pill { background: #eef2ff; color: #4338ca; font-size: .78rem; padding: 3px 10px; border-radius: 999px; }
    td.actions { white-space: nowrap; }
    td.actions form { display: inline; }
    .act { display: inline-block; padding: 5px 11px; border-radius: 6px; font-size: .78rem; text-decoration: none; font-weight: 600; border: none; cursor: pointer; }
    .act.edit { background: #eef2ff; color: #4338ca; }
    .act.del { background: #fee2e2; color: #b91c1c; margin-left: 6px; }
    .alert { padding: 13px 16px; border-radius: 8px; margin-bottom: 18px; font-size: .9rem; }
    .alert.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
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
            <h1>Agent List</h1>
        </div>

        <div class="content">
            <div class="card">
                <h2>All Agents</h2>
                <p class="sub">Click an agent to view details, knowledge and training.</p>

                <?php if ($message): ?><div class="alert <?= $messageType ?>"><?= htmlspecialchars($message) ?></div><?php endif; ?>

                <?php if (empty($agents)): ?>
                    <div class="empty">No agents yet. <a href="create_agent.php">Create one</a>.</div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Name</th><th>Department</th><th>Position</th><th>Reporting Manager</th><?php if ($isAdmin): ?><th>Actions</th><?php endif; ?></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($agents as $a): ?>
                            <tr onclick="location.href='agent_view.php?id=<?= (int) $a['id'] ?>'">
                                <td class="name">
                                    <span class="mini-cell">
                                        <?php if (!empty($a['avatar'])): ?>
                                            <img class="mini-av" src="<?= htmlspecialchars($a['avatar']) ?>" alt="">
                                        <?php else: ?>
                                            <span class="mini-av letter"><?= strtoupper(substr($a['name'], 0, 1)) ?></span>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($a['name']) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($a['department']) ?></td>
                                <td><?= htmlspecialchars($a['position']) ?></td>
                                <td>
                                    <?php if ($a['manager_name']): ?>
                                        <span class="pill"><?= htmlspecialchars($a['manager_name']) ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--muted)">—</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isAdmin): ?>
                                    <td class="actions" onclick="event.stopPropagation();">
                                        <a class="act edit" href="agent_view.php?id=<?= (int) $a['id'] ?>">Edit</a>
                                        <form method="post" onsubmit="return confirm('Delete agent &quot;<?= htmlspecialchars(addslashes($a['name'])) ?>&quot;? This cannot be undone.');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                            <button type="submit" class="act del">Delete</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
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
