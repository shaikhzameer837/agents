<?php
// golden_rules.php — global golden rules that apply to EVERY agent. Admin (role 1) manages them.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        $message = 'Only admins can manage golden rules.';
        $messageType = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add') {
            $rule = trim($_POST['rule'] ?? '');
            if ($rule === '') {
                $message = 'Rule cannot be empty.';
                $messageType = 'error';
            } else {
                $stmt = $mysqli->prepare('INSERT INTO golden_rules (rule) VALUES (?)');
                $stmt->bind_param('s', $rule);
                $stmt->execute();
                $stmt->close();
                $message = 'Golden rule added.';
                $messageType = 'success';
            }
        } elseif ($action === 'delete') {
            $rid = (int) ($_POST['id'] ?? 0);
            $stmt = $mysqli->prepare('DELETE FROM golden_rules WHERE id = ?');
            $stmt->bind_param('i', $rid);
            $stmt->execute();
            $stmt->close();
            $message = 'Golden rule removed.';
            $messageType = 'success';
        }
    }
}

$rules = [];
$res = $mysqli->query('SELECT id, rule FROM golden_rules ORDER BY id');
while ($row = $res->fetch_assoc()) { $rules[] = $row; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Golden Rules</title>
<style>
    :root { --bg:#f4f6fb; --sidebar:#1f2937; --sidebar-hover:#374151; --accent:#4f46e5; --accent-hover:#4338ca; --card:#fff; --text:#1f2937; --muted:#6b7280; --border:#e5e7eb; }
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
    .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:28px; max-width:720px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .card h2 { font-size:1.3rem; margin-bottom:4px; }
    .card p.sub { color:var(--muted); margin-bottom:20px; font-size:.9rem; }
    ul.rules { list-style:none; margin-bottom:22px; }
    ul.rules li { display:flex; align-items:flex-start; gap:12px; padding:12px 4px; border-bottom:1px solid var(--border); }
    ul.rules li .num { width:26px; height:26px; flex-shrink:0; background:#fef3c7; color:#92400e; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:.8rem; font-weight:700; }
    ul.rules li .txt { flex:1; }
    .del { background:#fee2e2; color:#b91c1c; border:none; padding:5px 10px; border-radius:6px; cursor:pointer; font-size:.78rem; }
    .field { margin-bottom:16px; }
    .field label { display:block; font-weight:600; font-size:.875rem; margin-bottom:8px; }
    .field textarea { width:100%; padding:11px 12px; font-size:.95rem; border:1px solid var(--border); border-radius:8px; font-family:inherit; min-height:70px; }
    .field textarea:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px rgba(79,70,229,.15); }
    .btn { background:var(--accent); color:#fff; border:none; padding:11px 20px; font-weight:600; border-radius:8px; cursor:pointer; }
    .btn:hover { background:var(--accent-hover); }
    .alert { padding:13px 16px; border-radius:8px; margin-bottom:20px; font-size:.9rem; }
    .alert.success { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .alert.error { background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; }
    .note { color:var(--muted); font-size:.85rem; }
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
            <a href="history.php">🗂️ History</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php" class="active">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($_SESSION['email']) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Golden Rules</h1>
        </div>
        <div class="content">
            <div class="card">
                <h2>Global Golden Rules</h2>
                <p class="sub">These rules are prepended to <strong>every</strong> agent's instructions when it runs a task.</p>

                <?php if ($message): ?><div class="alert <?= $messageType ?>"><?= htmlspecialchars($message) ?></div><?php endif; ?>

                <?php if (empty($rules)): ?>
                    <p class="note" style="margin-bottom:22px;">No golden rules yet.</p>
                <?php else: ?>
                    <ul class="rules">
                        <?php foreach ($rules as $i => $r): ?>
                            <li>
                                <span class="num"><?= $i + 1 ?></span>
                                <span class="txt"><?= htmlspecialchars($r['rule']) ?></span>
                                <?php if ($isAdmin): ?>
                                    <form method="post" onsubmit="return confirm('Delete this rule?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                        <button class="del" type="submit">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($isAdmin): ?>
                    <form method="post">
                        <input type="hidden" name="action" value="add">
                        <div class="field">
                            <label for="rule">Add a golden rule</label>
                            <textarea id="rule" name="rule" placeholder="e.g. Never share internal pricing with customers." required></textarea>
                        </div>
                        <button type="submit" class="btn">+ Add Rule</button>
                    </form>
                <?php else: ?>
                    <p class="note">You need an admin account (role 1) to manage golden rules.</p>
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
