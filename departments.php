<?php
// departments.php — list departments, add more (admins with role = 1).
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);

$message = '';
$messageType = '';

// Add / rename / delete department (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!$isAdmin) {
        $message = 'Only admins can manage departments.';
        $messageType = 'error';
    } elseif ($action === 'add') {
        $name = trim($_POST['dept_name'] ?? '');
        if ($name === '') {
            $message = 'Department name cannot be empty.';
            $messageType = 'error';
        } else {
            $stmt = $mysqli->prepare('INSERT INTO departments (name) VALUES (?)');
            $stmt->bind_param('s', $name);
            if ($stmt->execute()) {
                $message = 'Department "' . htmlspecialchars($name) . '" added.';
                $messageType = 'success';
            } elseif ($mysqli->errno === 1062) {
                $message = 'That department already exists.';
                $messageType = 'error';
            } else {
                $message = 'Could not add department: ' . htmlspecialchars($mysqli->error);
                $messageType = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'rename') {
        $did  = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['dept_name'] ?? '');
        if ($name === '') {
            $message = 'Department name cannot be empty.';
            $messageType = 'error';
        } else {
            $stmt = $mysqli->prepare('UPDATE departments SET name = ? WHERE id = ?');
            $stmt->bind_param('si', $name, $did);
            if ($stmt->execute()) {
                // Safe rename: agents reference department_id, so every agent updates automatically.
                $message = 'Department renamed to "' . htmlspecialchars($name) . '".';
                $messageType = 'success';
            } elseif ($mysqli->errno === 1062) {
                $message = 'Another department already has that name.';
                $messageType = 'error';
            } else {
                $message = 'Could not rename department: ' . htmlspecialchars($mysqli->error);
                $messageType = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $did = (int) ($_POST['id'] ?? 0);
        // Block deletion if agents still belong to it (FK RESTRICT).
        $chk = $mysqli->prepare('SELECT COUNT(*) AS c FROM agents WHERE department_id = ?');
        $chk->bind_param('i', $did);
        $chk->execute();
        $count = (int) ($chk->get_result()->fetch_assoc()['c'] ?? 0);
        $chk->close();
        if ($count > 0) {
            $message = "Can't delete: $count agent(s) still belong to this department. Reassign or delete them first.";
            $messageType = 'error';
        } else {
            $stmt = $mysqli->prepare('DELETE FROM departments WHERE id = ?');
            $stmt->bind_param('i', $did);
            $stmt->execute();
            $stmt->close();
            $message = 'Department deleted.';
            $messageType = 'success';
        }
    }
}

// The department being edited (via ?edit=ID), if any.
$editDept = null;
$editId = (int) ($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $mysqli->prepare('SELECT id, name FROM departments WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editDept = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Load departments with agent counts.
$departments = [];
$res = $mysqli->query(
    'SELECT d.id, d.name, (SELECT COUNT(*) FROM agents a WHERE a.department_id = d.id) AS agent_count
     FROM departments d ORDER BY d.name'
);
while ($row = $res->fetch_assoc()) {
    $departments[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Departments</title>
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

    .content { padding: 32px 24px; display: flex; gap: 24px; flex-wrap: wrap; align-items: flex-start; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 28px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .card.list { flex: 2; min-width: 320px; }
    .card.add { flex: 1; min-width: 280px; }
    .card h2 { font-size: 1.3rem; margin-bottom: 4px; }
    .card p.sub { color: var(--muted); margin-bottom: 20px; font-size: .9rem; }

    ul.depts { list-style: none; }
    ul.depts li { display: flex; justify-content: space-between; align-items: center; padding: 12px 4px; border-bottom: 1px solid var(--border); }
    ul.depts li .dname { font-weight: 600; }
    ul.depts li .count { background: #eef2ff; color: #4338ca; font-size: .78rem; padding: 3px 10px; border-radius: 999px; }
    ul.depts li .right { display: flex; align-items: center; gap: 10px; }
    ul.depts li form { display: inline; margin: 0; }
    .act { display: inline-block; padding: 5px 11px; border-radius: 6px; font-size: .76rem; font-weight: 600; text-decoration: none; border: none; cursor: pointer; }
    .act.edit { background: #eef2ff; color: #4338ca; }
    .act.del { background: #fee2e2; color: #b91c1c; }
    .act.ghost { background: #f3f4f6; color: #374151; }

    .field { margin-bottom: 16px; }
    .field label { display: block; font-weight: 600; font-size: .875rem; margin-bottom: 8px; }
    .field input { width: 100%; padding: 11px 12px; font-size: .95rem; border: 1px solid var(--border); border-radius: 8px; }
    .field input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
    .btn { background: var(--accent); color: #fff; border: none; padding: 11px 20px; font-weight: 600; border-radius: 8px; cursor: pointer; }
    .btn:hover { background: var(--accent-hover); }

    .alert { padding: 14px 16px; border-radius: 8px; margin-bottom: 20px; font-size: .9rem; }
    .alert.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
    .note { color: var(--muted); font-size: .85rem; }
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
            <a href="departments.php" class="active">🏢 Department</a>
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
            <h1>Departments</h1>
        </div>

        <div class="content">
            <div class="card list">
                <h2>Departments</h2>
                <p class="sub">All departments and how many agents belong to each.</p>
                <ul class="depts">
                    <?php foreach ($departments as $d): ?>
                        <li>
                            <span class="dname"><?= htmlspecialchars($d['name']) ?></span>
                            <span class="right">
                                <span class="count"><?= (int) $d['agent_count'] ?> agents</span>
                                <?php if ($isAdmin): ?>
                                    <a class="act edit" href="departments.php?edit=<?= (int) $d['id'] ?>">Edit</a>
                                    <form method="post" onsubmit="return confirm('Delete department &quot;<?= htmlspecialchars(addslashes($d['name'])) ?>&quot;?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                        <button type="submit" class="act del">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="card add">
                <?php if ($message): ?>
                    <div class="alert <?= $messageType ?>"><?= $message ?></div>
                <?php endif; ?>

                <?php if ($isAdmin && $editDept): ?>
                    <h2>Edit Department</h2>
                    <p class="sub">Renaming is safe — every agent updates automatically.</p>
                    <form method="post" action="departments.php">
                        <input type="hidden" name="action" value="rename">
                        <input type="hidden" name="id" value="<?= (int) $editDept['id'] ?>">
                        <div class="field">
                            <label for="dept_name">Department name</label>
                            <input type="text" id="dept_name" name="dept_name" value="<?= htmlspecialchars($editDept['name']) ?>" required>
                        </div>
                        <button type="submit" class="btn">Save</button>
                        <a href="departments.php" class="act ghost" style="padding:11px 16px; margin-left:6px;">Cancel</a>
                    </form>
                <?php elseif ($isAdmin): ?>
                    <h2>Add More</h2>
                    <p class="sub">Create a new department.</p>
                    <form method="post" action="departments.php">
                        <input type="hidden" name="action" value="add">
                        <div class="field">
                            <label for="dept_name">Department name</label>
                            <input type="text" id="dept_name" name="dept_name" placeholder="e.g. Operations" required>
                        </div>
                        <button type="submit" class="btn">+ Add Department</button>
                    </form>
                <?php else: ?>
                    <h2>Add More</h2>
                    <p class="note">You need an admin account (role 1) to add departments.</p>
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
