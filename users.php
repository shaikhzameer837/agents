<?php
// users.php — admin-only user management: list, add (with role), update, delete.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$myId    = (int) ($_SESSION['user_id'] ?? 0);

// Only admins may manage users.
if (!$isAdmin) {
    header('Location: create_agent.php');
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role     = ((int) ($_POST['role'] ?? 0) === 1) ? 1 : 0;

        if ($email === '' || $password === '') {
            $message = 'Email and password are required.';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Please enter a valid email address.';
            $messageType = 'error';
        } elseif (strlen($password) < 4) {
            $message = 'Password must be at least 4 characters.';
            $messageType = 'error';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $mysqli->prepare('INSERT INTO users (email, password, role) VALUES (?, ?, ?)');
            $stmt->bind_param('ssi', $email, $hash, $role);
            if ($stmt->execute()) {
                $message = 'User "' . htmlspecialchars($email) . '" added.';
                $messageType = 'success';
            } elseif ($mysqli->errno === 1062) {
                $message = 'A user with that email already exists.';
                $messageType = 'error';
            } else {
                $message = 'Could not add user: ' . htmlspecialchars($mysqli->error);
                $messageType = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'update') {
        $uid      = (int) ($_POST['id'] ?? 0);
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role     = ((int) ($_POST['role'] ?? 0) === 1) ? 1 : 0;

        // Guard: you cannot demote your own admin account (avoids locking yourself out).
        if ($uid === $myId) { $role = 1; }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Please enter a valid email address.';
            $messageType = 'error';
        } else {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $mysqli->prepare('UPDATE users SET email = ?, role = ?, password = ? WHERE id = ?');
                $stmt->bind_param('sisi', $email, $role, $hash, $uid);
            } else {
                $stmt = $mysqli->prepare('UPDATE users SET email = ?, role = ? WHERE id = ?');
                $stmt->bind_param('sii', $email, $role, $uid);
            }
            if ($stmt->execute()) {
                // Sync this user's agent assignments.
                $mysqli->query('DELETE FROM user_agents WHERE user_id = ' . (int) $uid);
                $picked = $_POST['agents'] ?? [];
                if (is_array($picked)) {
                    $ins = $mysqli->prepare('INSERT IGNORE INTO user_agents (user_id, agent_id) VALUES (?, ?)');
                    foreach ($picked as $aid) {
                        $aid = (int) $aid;
                        if ($aid > 0) { $ins->bind_param('ii', $uid, $aid); $ins->execute(); }
                    }
                    $ins->close();
                }
                $message = 'User updated.';
                $messageType = 'success';
            } elseif ($mysqli->errno === 1062) {
                $message = 'That email is already used by another user.';
                $messageType = 'error';
            } else {
                $message = 'Could not update user: ' . htmlspecialchars($mysqli->error);
                $messageType = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $uid = (int) ($_POST['id'] ?? 0);
        if ($uid === $myId) {
            $message = 'You cannot delete your own account.';
            $messageType = 'error';
        } else {
            $stmt = $mysqli->prepare('DELETE FROM users WHERE id = ?');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->close();
            $message = 'User deleted.';
            $messageType = 'success';
        }
    }
}

// The user being edited (via ?edit=ID), if any.
$editUser = null;
$editId = (int) ($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $mysqli->prepare('SELECT id, email, role FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// For the edit form: all agents + which ones this user is assigned.
$allAgents = [];
$assignedIds = [];
if ($editUser) {
    $ar = $mysqli->query(
        'SELECT a.id, a.name, d.name AS department, a.position
         FROM agents a JOIN departments d ON a.department_id = d.id ORDER BY a.name'
    );
    while ($row = $ar->fetch_assoc()) { $allAgents[] = $row; }

    $stmt = $mysqli->prepare('SELECT agent_id FROM user_agents WHERE user_id = ?');
    $stmt->bind_param('i', $editUser['id']);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) { $assignedIds[] = (int) $row['agent_id']; }
    $stmt->close();
}

// All users.
$users = [];
$res = $mysqli->query('SELECT id, email, role, created_at FROM users ORDER BY id');
while ($row = $res->fetch_assoc()) { $users[] = $row; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Users</title>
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
    .content { padding:32px 24px; display:flex; gap:24px; flex-wrap:wrap; align-items:flex-start; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:26px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .card.form { flex:1; min-width:300px; max-width:380px; }
    .card.list { flex:2; min-width:340px; }
    .card h2 { font-size:1.25rem; margin-bottom:4px; }
    .card p.sub { color:var(--muted); margin-bottom:18px; font-size:.9rem; }
    .field { margin-bottom:16px; }
    .field label { display:block; font-weight:600; font-size:.875rem; margin-bottom:8px; }
    .field input, .field select { width:100%; padding:11px 12px; font-size:.95rem; border:1px solid var(--border); border-radius:8px; font-family:inherit; }
    .field input:focus, .field select:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px rgba(79,70,229,.15); }
    .btn { background:var(--accent); color:#fff; border:none; padding:11px 20px; font-weight:600; border-radius:8px; cursor:pointer; }
    .btn:hover { background:var(--accent-hover); }
    .btn.ghost { background:#f3f4f6; color:#374151; text-decoration:none; display:inline-block; }
    .alert { padding:13px 16px; border-radius:8px; margin-bottom:18px; font-size:.9rem; }
    .alert.success { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .alert.error { background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; }
    table { width:100%; border-collapse:collapse; font-size:.9rem; }
    th, td { text-align:left; padding:11px 10px; border-bottom:1px solid var(--border); }
    th { color:var(--muted); font-weight:600; }
    td.actions { white-space:nowrap; }
    td.actions form { display:inline; }
    .act { display:inline-block; padding:5px 11px; border-radius:6px; font-size:.78rem; font-weight:600; text-decoration:none; border:none; cursor:pointer; }
    .act.edit { background:#eef2ff; color:#4338ca; }
    .act.del { background:#fee2e2; color:#b91c1c; margin-left:6px; }
    .role { font-size:.75rem; font-weight:600; padding:3px 10px; border-radius:999px; }
    .role.admin { background:#ede9fe; color:#5b21b6; }
    .role.user { background:#f3f4f6; color:#374151; }
    .you { color:var(--muted); font-size:.72rem; }
    .hint { font-size:.78rem; color:var(--muted); margin-top:-8px; margin-bottom:14px; }
    .agent-picker { display:flex; flex-direction:column; gap:8px; max-height:220px; overflow-y:auto; border:1px solid var(--border); border-radius:8px; padding:10px; }
    .agent-item { display:flex; align-items:center; gap:9px; font-size:.88rem; cursor:pointer; }
    .agent-item input { width:16px; height:16px; }
    .agent-item em { color:var(--muted); font-style:normal; font-size:.76rem; }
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
            <a href="users.php" class="active">🔑 Users</a>
            <a href="golden_rules.php">⭐ Golden Rules</a>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($_SESSION['email']) ?> (admin)<br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Users</h1>
        </div>
        <div class="content">
            <div class="card form">
                <?php if ($message): ?><div class="alert <?= $messageType ?>"><?= htmlspecialchars($message) ?></div><?php endif; ?>

                <?php if ($editUser): ?>
                    <h2>Edit User</h2>
                    <p class="sub">Update details. Leave password blank to keep it.</p>
                    <form method="post" action="users.php">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" value="<?= (int) $editUser['id'] ?>">
                        <div class="field">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?= htmlspecialchars($editUser['email']) ?>" required>
                        </div>
                        <div class="field">
                            <label for="password">New password</label>
                            <input type="password" id="password" name="password" placeholder="Leave blank to keep current">
                        </div>
                        <div class="field">
                            <label for="role">Role</label>
                            <select id="role" name="role" <?= ((int) $editUser['id'] === $myId) ? 'disabled' : '' ?>>
                                <option value="0" <?= (int) $editUser['role'] === 0 ? 'selected' : '' ?>>User</option>
                                <option value="1" <?= (int) $editUser['role'] === 1 ? 'selected' : '' ?>>Admin</option>
                            </select>
                        </div>
                        <?php if ((int) $editUser['id'] === $myId): ?>
                            <p class="hint">You can't change your own role.</p>
                        <?php endif; ?>

                        <div class="field">
                            <label>Assigned agents</label>
                            <p class="hint" style="margin-top:0;">
                                <?php if ((int) $editUser['role'] === 1): ?>
                                    Admins can access all agents — assignments below only apply if you make this a User.
                                <?php else: ?>
                                    This user will only be able to see and use the agents you tick here.
                                <?php endif; ?>
                            </p>
                            <div class="agent-picker">
                                <?php if (empty($allAgents)): ?>
                                    <span class="hint">No agents exist yet.</span>
                                <?php else: foreach ($allAgents as $a): ?>
                                    <label class="agent-item">
                                        <input type="checkbox" name="agents[]" value="<?= (int) $a['id'] ?>"
                                            <?= in_array((int) $a['id'], $assignedIds, true) ? 'checked' : '' ?>>
                                        <span><?= htmlspecialchars($a['name']) ?>
                                            <em><?= htmlspecialchars($a['department']) ?></em></span>
                                    </label>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn">Save Changes</button>
                        <a href="users.php" class="act ghost" style="padding:11px 16px; margin-left:6px;">Cancel</a>
                    </form>
                <?php else: ?>
                    <h2>Add User</h2>
                    <p class="sub">Create a login and assign a role.</p>
                    <form method="post" action="users.php">
                        <input type="hidden" name="action" value="add">
                        <div class="field">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" placeholder="person@example.com" required>
                        </div>
                        <div class="field">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" placeholder="At least 4 characters" required>
                        </div>
                        <div class="field">
                            <label for="role">Role</label>
                            <select id="role" name="role">
                                <option value="0">User</option>
                                <option value="1">Admin</option>
                            </select>
                        </div>
                        <button type="submit" class="btn">+ Add User</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="card list">
                <h2>All Users</h2>
                <p class="sub">Everyone who can sign in.</p>
                <table>
                    <thead><tr><th>Email</th><th>Role</th><th>Created</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($u['email']) ?>
                                <?php if ((int) $u['id'] === $myId): ?><span class="you">(you)</span><?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $u['role'] === 1): ?>
                                    <span class="role admin">Admin</span>
                                <?php else: ?>
                                    <span class="role user">User</span>
                                <?php endif; ?>
                            </td>
                            <td style="color:var(--muted); font-size:.82rem;"><?= htmlspecialchars($u['created_at']) ?></td>
                            <td class="actions">
                                <a class="act edit" href="users.php?edit=<?= (int) $u['id'] ?>">Edit</a>
                                <?php if ((int) $u['id'] !== $myId): ?>
                                    <form method="post" onsubmit="return confirm('Delete user &quot;<?= htmlspecialchars(addslashes($u['email'])) ?>&quot;?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                        <button type="submit" class="act del">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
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
