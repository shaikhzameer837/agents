<?php
// create_agent.php — Create Agent dashboard (protected, DB-backed).
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);

// Load departments (id => name) from the DB.
$departments = [];   // id => name
$res = $mysqli->query('SELECT id, name FROM departments ORDER BY name');
while ($row = $res->fetch_assoc()) {
    $departments[(int) $row['id']] = $row['name'];
}

// Positions per department NAME (static map; falls back to a generic set)...
$positionsByName = [
    'Sales'       => ['Sales Representative', 'Account Executive', 'Sales Manager', 'Head of Sales'],
    'Support'     => ['Support Agent', 'Technical Support', 'Support Team Lead', 'Support Manager'],
    'Marketing'   => ['Content Writer', 'SEO Specialist', 'Marketing Manager', 'Brand Strategist'],
    'HR'          => ['Recruiter', 'HR Generalist', 'HR Manager', 'People Operations'],
    'Engineering' => ['Junior Developer', 'Software Engineer', 'Senior Engineer', 'Engineering Manager'],
    'Finance'     => ['Accountant', 'Financial Analyst', 'Controller', 'Finance Manager'],
];
$genericPositions = ['Junior', 'Associate', 'Senior', 'Lead', 'Manager'];
// ...re-keyed by department ID so the client-side dropdown (which submits IDs) can look them up.
$positionsById = [];
foreach ($departments as $did => $dname) {
    $positionsById[$did] = $positionsByName[$dname] ?? $genericPositions;
}

// --- Handle create ---
$message = '';
$messageType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name         = trim($_POST['name'] ?? '');
    $departmentId = (int) ($_POST['department_id'] ?? 0);
    $position     = trim($_POST['position'] ?? '');

    if ($name === '' || $departmentId <= 0 || $position === '' || !isset($departments[$departmentId])) {
        $message = 'Please fill in all fields.';
        $messageType = 'error';
    } else {
        // Uniqueness check
        $stmt = $mysqli->prepare('SELECT id FROM agents WHERE name = ? LIMIT 1');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $message = 'An agent named "' . htmlspecialchars($name) . '" already exists. Choose a unique name.';
            $messageType = 'error';
            $stmt->close();
        } else {
            $stmt->close();
            $ins = $mysqli->prepare('INSERT INTO agents (name, department_id, position) VALUES (?, ?, ?)');
            $ins->bind_param('sis', $name, $departmentId, $position);
            if ($ins->execute()) {
                $message = 'Agent "' . htmlspecialchars($name) . '" created in ' .
                           htmlspecialchars($departments[$departmentId]) . ' (' . htmlspecialchars($position) . ').';
                $messageType = 'success';
            } else {
                $message = 'Could not save agent: ' . htmlspecialchars($mysqli->error);
                $messageType = 'error';
            }
            $ins->close();
        }
    }
}

// Recent agents for the list (department name resolved via JOIN).
$recent = [];
$res = $mysqli->query(
    'SELECT a.name, d.name AS department, a.position, a.created_at
     FROM agents a JOIN departments d ON a.department_id = d.id
     ORDER BY a.id DESC LIMIT 10'
);
while ($row = $res->fetch_assoc()) {
    $recent[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Agent</title>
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
    .sidebar nav a { display: block; padding: 14px 20px; color: #cbd5e1; text-decoration: none; border-left: 3px solid transparent; transition: background .15s, border-color .15s; }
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
    .card.form { max-width: 480px; flex: 1; min-width: 320px; }
    .card.list { flex: 1; min-width: 320px; }
    .card h2 { font-size: 1.3rem; margin-bottom: 4px; }
    .card p.sub { color: var(--muted); margin-bottom: 24px; font-size: .9rem; }

    .field { margin-bottom: 20px; }
    .field label { display: block; font-weight: 600; font-size: .875rem; margin-bottom: 8px; }
    .field input, .field select { width: 100%; padding: 11px 12px; font-size: .95rem; border: 1px solid var(--border); border-radius: 8px; background: #fff; color: var(--text); }
    .field input:focus, .field select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
    .hint { font-size: .8rem; margin-top: 6px; min-height: 16px; }
    .hint.ok { color: #059669; }
    .hint.bad { color: #dc2626; }

    .btn { background: var(--accent); color: #fff; border: none; padding: 12px 24px; font-size: .95rem; font-weight: 600; border-radius: 8px; cursor: pointer; transition: background .15s; }
    .btn:hover { background: var(--accent-hover); }
    .btn:disabled { background: #a5b4fc; cursor: not-allowed; }

    .alert { padding: 14px 16px; border-radius: 8px; margin-bottom: 24px; font-size: .9rem; }
    .alert.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }

    table { width: 100%; border-collapse: collapse; font-size: .88rem; }
    th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-weight: 600; }
    .empty { color: var(--muted); font-size: .9rem; padding: 20px 0; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php" class="active">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
            <a href="departments.php">🏢 Department</a>
            <a href="playground.php">🧪 Playground</a>
            <a href="tasks.php">📋 Task Logs</a>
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
            <h1>Create Agent</h1>
        </div>

        <div class="content">
            <div class="card form">
                <?php if ($message): ?>
                    <div class="alert <?= $messageType ?>"><?= $message ?></div>
                <?php endif; ?>

                <h2>New Agent</h2>
                <p class="sub">Add a new agent to the system.</p>

                <form method="post" action="" id="agentForm">
                    <div class="field">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" placeholder="e.g. support-bot-01"
                               autocomplete="off" required>
                        <div class="hint" id="nameHint"></div>
                    </div>

                    <div class="field">
                        <label for="department">Department</label>
                        <select id="department" name="department_id" required>
                            <option value="" disabled selected>Select department</option>
                            <?php foreach ($departments as $did => $dname): ?>
                                <option value="<?= (int) $did ?>"><?= htmlspecialchars($dname) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="position">Position</label>
                        <select id="position" name="position" required disabled>
                            <option value="" disabled selected>Select department first</option>
                        </select>
                    </div>

                    <button type="submit" class="btn" id="submitBtn">Create Agent</button>
                </form>
            </div>

            <div class="card list">
                <h2>Recent Agents</h2>
                <p class="sub">Latest agents saved in the database.</p>
                <?php if (empty($recent)): ?>
                    <div class="empty">No agents yet.</div>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Name</th><th>Department</th><th>Position</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent as $a): ?>
                            <tr>
                                <td><?= htmlspecialchars($a['name']) ?></td>
                                <td><?= htmlspecialchars($a['department']) ?></td>
                                <td><?= htmlspecialchars($a['position']) ?></td>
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

    const positionsByDept = <?= json_encode($positionsById) ?>;
    const deptSelect = document.getElementById('department');
    const posSelect  = document.getElementById('position');

    deptSelect.addEventListener('change', function () {
        const list = positionsByDept[this.value] || [];
        posSelect.innerHTML = '';
        posSelect.disabled = list.length === 0;
        const ph = document.createElement('option');
        ph.value = ''; ph.disabled = true; ph.selected = true;
        ph.textContent = list.length ? 'Select position' : 'Select department first';
        posSelect.appendChild(ph);
        list.forEach(function (p) {
            const o = document.createElement('option');
            o.value = p; o.textContent = p; posSelect.appendChild(o);
        });
    });

    // Realtime unique-name check
    const nameInput = document.getElementById('name');
    const nameHint  = document.getElementById('nameHint');
    const submitBtn = document.getElementById('submitBtn');
    let timer = null;

    nameInput.addEventListener('input', function () {
        const val = this.value.trim();
        nameHint.textContent = '';
        nameHint.className = 'hint';
        clearTimeout(timer);
        if (val === '') { submitBtn.disabled = false; return; }
        timer = setTimeout(function () {
            fetch('check_name.php?name=' + encodeURIComponent(val))
                .then(r => r.json())
                .then(d => {
                    if (d.available) {
                        nameHint.textContent = '✓ Name is available';
                        nameHint.className = 'hint ok';
                        submitBtn.disabled = false;
                    } else {
                        nameHint.textContent = '✗ Name already taken';
                        nameHint.className = 'hint bad';
                        submitBtn.disabled = true;
                    }
                })
                .catch(() => {});
        }, 350);
    });
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
</body>
</html>
