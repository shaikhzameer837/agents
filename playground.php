<?php
// playground.php — pick an agent, give it a task. It runs through the agent's
// golden rules -> knowledge -> training -> permitted tables -> Claude.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/agent_runtime.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);

// Agents for the picker.
$agents = [];
$res = $mysqli->query(
    'SELECT a.id, a.name, d.name AS department, a.position
     FROM agents a JOIN departments d ON a.department_id = d.id
     WHERE 1=1 ' . agent_access_sql($mysqli) . ' ORDER BY a.name'
);
while ($row = $res->fetch_assoc()) { $agents[] = $row; }

$result = null;
$errorMsg = '';
$builtPrompt = '';
$selectedId = (int) ($_POST['agent_id'] ?? ($_GET['agent_id'] ?? 0));
$task = trim($_POST['task'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedId > 0 && $task !== '' && !can_access_agent($mysqli, $selectedId)) {
    $errorMsg = 'You do not have access to that agent.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedId > 0 && $task !== '') {
    $stmt = $mysqli->prepare(
        'SELECT a.*, d.name AS department
         FROM agents a JOIN departments d ON a.department_id = d.id
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $selectedId);
    $stmt->execute();
    $agent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($agent) {
        $builtPrompt = build_system_prompt($mysqli, $agent);
        $resp = claude_run($builtPrompt, $task);
        if ($resp['ok']) {
            $result = $resp['text'];
        } else {
            $errorMsg = $resp['error'];
        }
    } else {
        $errorMsg = 'Agent not found.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Playground</title>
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
    .content { padding:28px 24px; display:flex; gap:22px; flex-wrap:wrap; align-items:flex-start; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:26px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .card.form { flex:1; min-width:340px; }
    .card.out { flex:1; min-width:340px; }
    .card h2 { font-size:1.2rem; margin-bottom:4px; }
    .card p.sub { color:var(--muted); margin-bottom:18px; font-size:.88rem; }
    .field { margin-bottom:18px; }
    .field label { display:block; font-weight:600; font-size:.875rem; margin-bottom:8px; }
    .field select, .field textarea { width:100%; padding:11px 12px; font-size:.95rem; border:1px solid var(--border); border-radius:8px; font-family:inherit; }
    .field textarea { min-height:120px; resize:vertical; }
    .field select:focus, .field textarea:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px rgba(79,70,229,.15); }
    .btn { background:var(--accent); color:#fff; border:none; padding:12px 24px; font-weight:600; border-radius:8px; cursor:pointer; }
    .btn:hover { background:var(--accent-hover); }
    .alert { padding:13px 16px; border-radius:8px; margin-bottom:18px; font-size:.9rem; }
    .alert.error { background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; }
    .result { background:#f9fafb; border:1px solid var(--border); border-radius:10px; padding:16px; white-space:pre-wrap; word-wrap:break-word; font-size:.92rem; line-height:1.5; }
    .empty { color:var(--muted); font-size:.9rem; padding:20px 0; }
    details { margin-top:16px; }
    details summary { cursor:pointer; font-size:.82rem; color:var(--muted); }
    details pre { background:#0f172a; color:#e2e8f0; padding:14px; border-radius:8px; overflow:auto; font-size:.78rem; margin-top:10px; max-height:320px; }
    .pipe { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:18px; }
    .pipe span { background:#eef2ff; color:#4338ca; font-size:.72rem; padding:4px 9px; border-radius:999px; }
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
        <div class="user"><?= htmlspecialchars($_SESSION['email']) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Playground</h1>
        </div>
        <div class="content">
            <div class="card form">
                <h2>Run a Task</h2>
                <p class="sub">Pick an agent and give it a task. It answers using its rules, knowledge, training and permitted tables.</p>
                <div class="pipe">
                    <span>⭐ Golden rules</span><span>📖 Knowledge</span><span>💬 Training</span><span>🗄️ Tables</span><span>✨ Claude</span>
                </div>

                <form method="post" action="playground.php">
                    <div class="field">
                        <label for="agent_id">Agent</label>
                        <select id="agent_id" name="agent_id" required>
                            <option value="" disabled <?= $selectedId ? '' : 'selected' ?>>Select an agent</option>
                            <?php foreach ($agents as $a): ?>
                                <option value="<?= (int) $a['id'] ?>" <?= $selectedId === (int) $a['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($a['name']) ?> — <?= htmlspecialchars($a['position']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="task">Task / Question</label>
                        <textarea id="task" name="task" placeholder="e.g. A customer asks what our refund policy is. Reply to them." required><?= htmlspecialchars($task) ?></textarea>
                    </div>
                    <button type="submit" class="btn">Run ▶</button>
                </form>

                <?php if (empty($agents)): ?>
                    <p class="empty">No agents yet. <a href="create_agent.php">Create one first</a>.</p>
                <?php endif; ?>
            </div>

            <div class="card out">
                <h2>Result</h2>
                <p class="sub">The AI's response for this task.</p>

                <?php if ($errorMsg): ?>
                    <div class="alert error"><?= htmlspecialchars($errorMsg) ?></div>
                <?php endif; ?>

                <?php if ($result !== null): ?>
                    <div class="result"><?= htmlspecialchars($result) ?></div>
                    <details>
                        <summary>View the dynamic prompt that was sent</summary>
                        <pre><?= htmlspecialchars($builtPrompt) ?></pre>
                    </details>
                <?php elseif (!$errorMsg): ?>
                    <div class="empty">Run a task to see the result here.</div>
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
