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
                $newId = (int) $ins->insert_id;
                // Optional agent image uploaded with the form.
                if (!empty($_FILES['avatar']['name']) && ($_FILES['avatar']['error'] ?? 1) === UPLOAD_ERR_OK) {
                    $f = $_FILES['avatar'];
                    $info = @getimagesize($f['tmp_name']);
                    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
                    $mime = $info['mime'] ?? '';
                    if ($f['size'] <= 3 * 1024 * 1024 && $info && isset($allowed[$mime])) {
                        $dir = __DIR__ . '/uploads/avatars';
                        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                        $fname = 'agent_' . $newId . '_' . substr(md5(uniqid('', true)), 0, 8) . '.' . $allowed[$mime];
                        if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                            $rel = 'uploads/avatars/' . $fname;
                            $u = $mysqli->prepare('UPDATE agents SET avatar = ? WHERE id = ?');
                            $u->bind_param('si', $rel, $newId);
                            $u->execute(); $u->close();
                        }
                    }
                }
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

    .content { padding: 28px 24px; display: grid; grid-template-columns: 1.5fr 1fr; gap: 22px; align-items: start; }
    @media (max-width: 900px) { .content { grid-template-columns: 1fr; } }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 26px 28px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .card h2 { font-size: 1.25rem; margin-bottom: 4px; }
    .card p.sub { color: var(--muted); margin-bottom: 22px; font-size: .9rem; }

    /* Stepped form */
    .step { margin-bottom: 26px; }
    .step:last-of-type { margin-bottom: 20px; }
    .step-h { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
    .step-n { width: 24px; height: 24px; border-radius: 50%; background: var(--accent); color: #fff; font-size: .78rem; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .step-h label { font-weight: 700; font-size: .95rem; }
    .step-h .opt { color: var(--muted); font-weight: 400; font-size: .8rem; }

    .input-wrap { position: relative; }
    .input-wrap input { width: 100%; padding: 12px 40px 12px 14px; font-size: .95rem; border: 1.5px solid var(--border); border-radius: 10px; background: var(--card); color: var(--text); transition: border-color .15s, box-shadow .15s; }
    .input-wrap input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(124,58,237,.15); }
    .input-icon { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 1rem; }
    .hint { font-size: .8rem; margin-top: 7px; min-height: 16px; }
    .hint.ok { color: #059669; } .hint.bad { color: #dc2626; }

    .chips { display: flex; flex-wrap: wrap; gap: 9px; }
    .chip { border: 1.5px solid var(--border); background: var(--card); color: var(--text); border-radius: 999px; padding: 9px 16px; font-size: .86rem; font-weight: 500; cursor: pointer; transition: all .14s; user-select: none; }
    .chip:hover { border-color: var(--accent); }
    .chip.sel { border-color: var(--accent); color: var(--accent); font-weight: 700; background: rgba(124,58,237,.10); box-shadow: 0 0 0 1px var(--accent) inset; }
    .chips-empty { color: var(--muted); font-size: .85rem; padding: 4px 0; }

    .btn { width: 100%; background: linear-gradient(135deg, var(--accent), var(--accent-hover)); color: #fff; border: none; padding: 14px 24px; font-size: .95rem; font-weight: 700; border-radius: 10px; cursor: pointer; transition: filter .15s, transform .08s; box-shadow: 0 6px 18px rgba(124,58,237,.3); }
    .btn:hover:not(:disabled) { filter: brightness(1.07); }
    .btn:active:not(:disabled) { transform: translateY(1px); }
    .btn:disabled { opacity: .5; cursor: not-allowed; box-shadow: none; }

    .alert { padding: 13px 16px; border-radius: 10px; margin-bottom: 22px; font-size: .9rem; display: flex; align-items: center; gap: 9px; }
    .alert.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }

    /* Live preview card */
    .preview { position: sticky; top: 20px; text-align: center; }
    .pv-badge { display: inline-block; font-size: .7rem; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; }
    .pv-avatar { width: 84px; height: 84px; border-radius: 22px; margin: 0 auto 16px; display: flex; align-items: center; justify-content: center; font-size: 2.2rem; font-weight: 800; color: #fff; background: linear-gradient(135deg, #6366f1, #a855f7); box-shadow: 0 10px 26px rgba(124,58,237,.35); transition: transform .2s; background-size: cover; background-position: center; }
    .pv-avatar-wrap { position: relative; display: inline-block; cursor: pointer; }
    .pv-cam { position: absolute; right: 4px; bottom: 18px; width: 24px; height: 24px; border-radius: 50%; background: var(--accent); color: #fff; font-size: .7rem; display: flex; align-items: center; justify-content: center; border: 2px solid var(--card); }
    .mini-upload { display: inline-block; color: var(--accent); font-size: .78rem; font-weight: 600; cursor: pointer; }
    .mini-upload:hover { text-decoration: underline; }
    .pv-name { font-size: 1.25rem; font-weight: 700; margin-bottom: 4px; word-break: break-word; }
    .pv-name.placeholder { color: var(--muted); font-weight: 500; }
    .pv-role { color: var(--muted); font-size: .9rem; min-height: 20px; }
    .pv-check { margin-top: 18px; display: flex; flex-direction: column; gap: 8px; text-align: left; }
    .pv-item { display: flex; align-items: center; gap: 9px; font-size: .85rem; color: var(--muted); }
    .pv-item .tick { width: 20px; height: 20px; border-radius: 50%; border: 1.5px solid var(--border); display: flex; align-items: center; justify-content: center; font-size: .7rem; flex-shrink: 0; }
    .pv-item.done { color: var(--text); }
    .pv-item.done .tick { background: #10b981; border-color: #10b981; color: #fff; }

    /* Recent agents */
    .recent { margin-top: 22px; }
    .r-item { display: flex; align-items: center; gap: 12px; padding: 11px 0; border-bottom: 1px solid var(--border); }
    .r-item:last-child { border-bottom: none; }
    .r-av { width: 38px; height: 38px; border-radius: 10px; background: linear-gradient(135deg, #6366f1, #a855f7); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
    .r-meta { min-width: 0; }
    .r-name { font-weight: 600; font-size: .9rem; }
    .r-sub { color: var(--muted); font-size: .78rem; }
    .empty { color: var(--muted); font-size: .9rem; padding: 16px 0; }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php" class="active">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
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
            <h1>Create Agent</h1>
        </div>

        <div class="content">
            <!-- FORM -->
            <div class="card">
                <?php if ($message): ?>
                    <div class="alert <?= $messageType ?>"><span><?= $messageType === 'success' ? '✅' : '⚠️' ?></span><span><?= $message ?></span></div>
                <?php endif; ?>

                <h2>Build a new agent</h2>
                <p class="sub">Give it a name, a home department and a role. You can add its knowledge, rules and connectors right after.</p>

                <form method="post" action="" id="agentForm" enctype="multipart/form-data">
                    <input type="hidden" name="department_id" id="deptInput" value="">
                    <input type="hidden" name="position" id="posInput" value="">
                    <input type="file" name="avatar" id="agentImg" accept="image/png,image/jpeg,image/gif,image/webp" hidden>

                    <div class="step">
                        <div class="step-h"><span class="step-n">1</span><label for="name">Name your agent</label></div>
                        <div class="input-wrap">
                            <input type="text" id="name" name="name" placeholder="e.g. support-bot-01" autocomplete="off" required>
                            <span class="input-icon" id="nameIcon"></span>
                        </div>
                        <div class="hint" id="nameHint">Must be unique. Lowercase and dashes work well.</div>
                    </div>

                    <div class="step">
                        <div class="step-h"><span class="step-n">2</span><label>Choose a department</label></div>
                        <div class="chips" id="deptChips">
                            <?php foreach ($departments as $did => $dname): ?>
                                <button type="button" class="chip" data-id="<?= (int) $did ?>"><?= htmlspecialchars($dname) ?></button>
                            <?php endforeach; ?>
                            <?php if (empty($departments)): ?>
                                <div class="chips-empty">No departments yet. <a href="departments.php">Add one first</a>.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="step">
                        <div class="step-h"><span class="step-n">3</span><label>Pick a position</label></div>
                        <div class="chips" id="posChips"><div class="chips-empty">Select a department first.</div></div>
                    </div>

                    <button type="submit" class="btn" id="submitBtn">Create Agent</button>
                </form>
            </div>

            <!-- LIVE PREVIEW + RECENT -->
            <div>
                <div class="card preview">
                    <div class="pv-badge">Live preview</div>
                    <label for="agentImg" class="pv-avatar-wrap" title="Upload an image for this agent">
                        <div class="pv-avatar" id="pvAvatar">?</div>
                        <span class="pv-cam">📷</span>
                    </label>
                    <div class="pv-name placeholder" id="pvName">Your agent</div>
                    <div class="pv-role" id="pvRole">Name it to get started</div>
                    <label for="agentImg" class="mini-upload" id="uploadLbl">Upload image (optional)</label>
                    <div class="pv-check">
                        <div class="pv-item" id="ck-name"><span class="tick">✓</span><span>Named &amp; available</span></div>
                        <div class="pv-item" id="ck-dept"><span class="tick">✓</span><span>Department chosen</span></div>
                        <div class="pv-item" id="ck-pos"><span class="tick">✓</span><span>Position chosen</span></div>
                    </div>
                </div>

                <div class="card recent">
                    <h2 style="font-size:1.05rem;">Recent agents</h2>
                    <p class="sub" style="margin-bottom:12px;">Latest saved in the system.</p>
                    <?php if (empty($recent)): ?>
                        <div class="empty">No agents yet — yours will show here.</div>
                    <?php else: foreach ($recent as $a): ?>
                        <div class="r-item">
                            <div class="r-av"><?= strtoupper(substr($a['name'], 0, 1)) ?></div>
                            <div class="r-meta">
                                <div class="r-name"><?= htmlspecialchars($a['name']) ?></div>
                                <div class="r-sub"><?= htmlspecialchars($a['position']) ?> · <?= htmlspecialchars($a['department']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>
    </div>

<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });

    const positionsByDept = <?= json_encode($positionsById) ?>;
    const deptInput = document.getElementById('deptInput');
    const posInput  = document.getElementById('posInput');
    const posChips  = document.getElementById('posChips');
    const nameInput = document.getElementById('name');
    const nameHint  = document.getElementById('nameHint');
    const nameIcon  = document.getElementById('nameIcon');
    const submitBtn = document.getElementById('submitBtn');

    // Preview elements
    const pvAvatar = document.getElementById('pvAvatar');
    const pvName   = document.getElementById('pvName');
    const pvRole   = document.getElementById('pvRole');
    const ckName = document.getElementById('ck-name');
    const ckDept = document.getElementById('ck-dept');
    const ckPos  = document.getElementById('ck-pos');

    let nameOk = false;

    function deptName(){
        const chip = document.querySelector('#deptChips .chip.sel');
        return chip ? chip.textContent.trim() : '';
    }
    let avatarUrl = null;
    function updatePreview(){
        const n = nameInput.value.trim();
        if (avatarUrl){
            pvAvatar.style.backgroundImage = 'url(' + avatarUrl + ')';
            pvAvatar.textContent = '';
        } else {
            pvAvatar.style.backgroundImage = '';
            pvAvatar.textContent = n ? n[0].toUpperCase() : '?';
        }
        pvName.textContent = n || 'Your agent';
        pvName.classList.toggle('placeholder', !n);
        const dn = deptName(), po = posInput.value;
        pvRole.textContent = (po && dn) ? (po + ' · ' + dn) : (dn ? dn : (n ? 'Choose a department' : 'Name it to get started'));
        ckName.classList.toggle('done', !!n && nameOk);
        ckDept.classList.toggle('done', !!deptInput.value);
        ckPos.classList.toggle('done', !!posInput.value);
        pvAvatar.style.transform = n ? 'scale(1.03)' : 'scale(1)';
    }

    // Agent image: preview the chosen file in the live avatar
    const agentImg = document.getElementById('agentImg');
    agentImg.addEventListener('change', function () {
        if (this.files && this.files[0]) {
            if (avatarUrl) { URL.revokeObjectURL(avatarUrl); }
            avatarUrl = URL.createObjectURL(this.files[0]);
            document.getElementById('uploadLbl').textContent = 'Change image';
            updatePreview();
        }
    });

    // Department chips
    document.querySelectorAll('#deptChips .chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.querySelectorAll('#deptChips .chip').forEach(c => c.classList.remove('sel'));
            chip.classList.add('sel');
            deptInput.value = chip.dataset.id;
            posInput.value = '';
            // rebuild position chips
            const list = positionsByDept[chip.dataset.id] || [];
            posChips.innerHTML = '';
            if (!list.length) { posChips.innerHTML = '<div class="chips-empty">No positions for this department.</div>'; }
            list.forEach(function (p) {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'chip'; b.textContent = p;
                b.addEventListener('click', function () {
                    posChips.querySelectorAll('.chip').forEach(c => c.classList.remove('sel'));
                    b.classList.add('sel');
                    posInput.value = p;
                    updatePreview();
                });
                posChips.appendChild(b);
            });
            updatePreview();
        });
    });

    // Realtime unique-name check
    let timer = null;
    nameInput.addEventListener('input', function () {
        const val = this.value.trim();
        nameIcon.textContent = ''; nameOk = false;
        nameHint.textContent = 'Must be unique. Lowercase and dashes work well.';
        nameHint.className = 'hint';
        clearTimeout(timer);
        updatePreview();
        if (val === '') return;
        nameIcon.textContent = '⏳';
        timer = setTimeout(function () {
            fetch('check_name.php?name=' + encodeURIComponent(val))
                .then(r => r.json())
                .then(d => {
                    if (d.available) {
                        nameOk = true;
                        nameHint.textContent = '✓ “' + val + '” is available';
                        nameHint.className = 'hint ok';
                        nameIcon.textContent = '✅';
                    } else {
                        nameOk = false;
                        nameHint.textContent = '✗ That name is already taken';
                        nameHint.className = 'hint bad';
                        nameIcon.textContent = '❌';
                    }
                    updatePreview();
                })
                .catch(() => { nameIcon.textContent = ''; });
        }, 350);
    });

    // Guard submit
    document.getElementById('agentForm').addEventListener('submit', function (e) {
        if (!nameInput.value.trim() || !deptInput.value || !posInput.value) {
            e.preventDefault();
            nameHint.textContent = 'Please complete all three steps first.';
            nameHint.className = 'hint bad';
        }
    });

    updatePreview();
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
