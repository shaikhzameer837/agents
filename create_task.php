<?php
// create_task.php — n8n-style canvas: drop agents as movable nodes wired with
// curved arrows. Describe the task; each dropped agent can auto-assign its own
// step from its knowledge & permissions. Runs left-to-right in sequence.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';

// --- Save a new workflow (AJAX) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    header('Content-Type: application/json');
    $name  = trim($_POST['name'] ?? '');
    $goal  = trim($_POST['goal'] ?? '');
    $steps = json_decode($_POST['steps'] ?? '[]', true);
    if ($name === '') { echo json_encode(['ok' => false, 'error' => 'Give the task a name.']); exit; }
    if (!is_array($steps) || !$steps) { echo json_encode(['ok' => false, 'error' => 'Drop at least one agent onto the canvas.']); exit; }

    // When to run: now | background (queued) | schedule (at a time, optional repeat).
    $runWhen = in_array($_POST['run_when'] ?? 'now', ['now', 'background', 'schedule'], true) ? $_POST['run_when'] : 'now';
    $repeat  = in_array($_POST['repeat'] ?? 'none', ['none', 'hourly', 'daily', 'weekly'], true) ? $_POST['repeat'] : 'none';
    $status = 'draft'; $runMode = 'manual'; $schedAt = null; $nextAt = null;
    if ($runWhen === 'background') {
        $status = 'queued'; $runMode = 'queued';
    } elseif ($runWhen === 'schedule') {
        $raw = trim($_POST['scheduled_at'] ?? '');
        $ts = $raw !== '' ? strtotime(str_replace('T', ' ', $raw)) : false;
        if (!$ts) { echo json_encode(['ok' => false, 'error' => 'Pick a valid start date & time.']); exit; }
        $schedAt = date('Y-m-d H:i:s', $ts); $nextAt = $schedAt;
        $status = 'scheduled'; $runMode = 'scheduled';
    }

    $stmt = $mysqli->prepare('INSERT INTO workflows (name, goal, created_by, status, run_mode, scheduled_at, repeat_interval, next_run_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('ssssssss', $name, $goal, $email, $status, $runMode, $schedAt, $repeat, $nextAt);
    $stmt->execute();
    $wfId = (int) $stmt->insert_id;
    $stmt->close();

    $seq = 1;
    foreach ($steps as $s) {
        $aid = (int) ($s['agent_id'] ?? 0);
        if (!can_access_agent($mysqli, $aid)) { continue; }
        $an    = trim($s['agent_name'] ?? '');
        $title = trim($s['title'] ?? '');
        $ins   = trim($s['instruction'] ?? '');
        $stmt = $mysqli->prepare('INSERT INTO workflow_steps (workflow_id, seq, agent_id, agent_name, title, instruction) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iiisss', $wfId, $seq, $aid, $an, $title, $ins);
        $stmt->execute();
        $stmt->close();
        $seq++;
    }
    echo json_encode(['ok' => true, 'id' => $wfId, 'run' => ($runWhen === 'now'), 'mode' => $runWhen]);
    exit;
}

// Agents this user can use.
$agents = [];
$r = $mysqli->query(
    'SELECT a.id, a.name, a.avatar, a.position, d.name AS department
     FROM agents a JOIN departments d ON a.department_id = d.id
     WHERE 1=1 ' . agent_access_sql($mysqli) . ' ORDER BY a.name'
);
while ($row = $r->fetch_assoc()) { $agents[] = $row; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Task</title>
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
    .content { padding:22px 24px; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:16px; padding:22px 24px; box-shadow:0 1px 3px rgba(0,0,0,.05); margin-bottom:16px; }
    .row { display:flex; gap:16px; flex-wrap:wrap; }
    .fld { flex:1; min-width:220px; }
    .fld label { display:block; font-weight:600; font-size:.82rem; margin-bottom:6px; color:var(--muted); }
    .fld input, .fld textarea { width:100%; padding:11px 13px; font-size:.92rem; border:1.5px solid var(--border); border-radius:10px; background:var(--card); color:var(--text); font-family:inherit; }
    .fld input:focus, .fld textarea:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px rgba(124,58,237,.15); }
    .fld textarea { min-height:46px; resize:vertical; }

    .builder { display:grid; grid-template-columns:250px 1fr; gap:16px; align-items:start; }
    @media (max-width:900px){ .builder { grid-template-columns:1fr; } }
    .palette h3 { font-size:.9rem; margin-bottom:4px; }
    .palette .phint { color:var(--muted); font-size:.76rem; margin-bottom:10px; }
    .agent-chip { display:flex; align-items:center; gap:10px; padding:9px 11px; border:1.5px solid var(--border); border-radius:11px; background:var(--card); margin-bottom:8px; cursor:grab; transition:border-color .12s, box-shadow .12s; }
    .agent-chip:hover { border-color:var(--accent); box-shadow:0 4px 12px rgba(124,58,237,.14); }
    .av { width:32px; height:32px; border-radius:8px; object-fit:cover; background:linear-gradient(135deg,#6366f1,#a855f7); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; flex-shrink:0; font-size:.85rem; }
    .agent-chip .nm { font-weight:600; font-size:.84rem; line-height:1.15; }
    .agent-chip .po { color:var(--muted); font-size:.72rem; }

    .canvas-wrap { min-width:0; }
    .canvas-head { display:flex; align-items:baseline; justify-content:space-between; margin-bottom:8px; }
    .canvas-head .count { font-size:.78rem; color:var(--muted); font-weight:600; }
    .canvas { position:relative; height:540px; border:1.5px dashed var(--border); border-radius:14px; overflow:auto;
              background-color:var(--bg); background-image:radial-gradient(var(--border) 1.1px, transparent 1.1px); background-size:22px 22px; }
    .canvas.drag-over { border-color:var(--accent); }
    .canvas .empty-hint { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); color:var(--muted); text-align:center; font-size:.9rem; pointer-events:none; }
    .stage { position:absolute; top:0; left:0; width:3000px; height:1600px; transform-origin:0 0; }
    .canvas-tools { display:flex; align-items:center; gap:6px; }
    .canvas-tools button { width:26px; height:26px; border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:7px; cursor:pointer; font-size:.95rem; line-height:1; display:flex; align-items:center; justify-content:center; }
    .canvas-tools button:hover { border-color:var(--accent); color:var(--accent); }
    #zoomLbl { font-size:.75rem; color:var(--muted); width:40px; text-align:center; font-variant-numeric:tabular-nums; }
    .canvas-tools .count { margin-left:10px; }
    #wires { position:absolute; top:0; left:0; width:3000px; height:1600px; pointer-events:none; z-index:1; overflow:visible; }
    #wires path { fill:none; stroke:var(--accent); stroke-width:2.5; opacity:.75; }

    .node { position:absolute; width:230px; background:var(--card); border:1.5px solid var(--border); border-radius:12px; z-index:2; box-shadow:0 6px 18px rgba(0,0,0,.10); }
    .node.start { width:150px; border:none; background:linear-gradient(135deg,#10b981,#059669); color:#fff; }
    .node.start .node-head { color:#fff; border:none; }
    .node-head { display:flex; align-items:center; gap:9px; padding:10px 12px; cursor:grab; border-bottom:1px solid var(--border); border-radius:12px 12px 0 0; }
    .node.start .node-head { border-bottom:none; }
    .node-head .nm { font-weight:700; font-size:.86rem; line-height:1.1; flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .node-head .nm small { color:var(--muted); font-weight:400; display:block; font-size:.7rem; }
    .node-head .del { background:none; border:none; color:var(--muted); cursor:pointer; font-size:1.05rem; line-height:1; }
    .node-head .del:hover { color:#dc2626; }
    .node-body { padding:11px 12px; }
    .node-body input, .node-body textarea { width:100%; margin-bottom:7px; padding:7px 9px; font-size:.8rem; border:1px solid var(--border); border-radius:7px; font-family:inherit; background:var(--card); color:var(--text); }
    .node-body textarea { min-height:46px; resize:vertical; margin-bottom:0; }
    .auto-btn { width:100%; margin-top:8px; background:rgba(124,58,237,.10); color:var(--accent); border:1px solid var(--accent); border-radius:8px; padding:7px; font-size:.78rem; font-weight:700; cursor:pointer; }
    .auto-btn:hover { background:rgba(124,58,237,.18); }
    .auto-btn:disabled { opacity:.6; cursor:not-allowed; }
    .port { position:absolute; top:50%; transform:translateY(-50%); width:11px; height:11px; border-radius:50%; background:var(--accent); border:2px solid var(--card); z-index:3; }
    .port.out { right:-6px; } .port.in { left:-6px; }
    .node.start .port.in { display:none; }

    .runbar { display:flex; gap:14px; align-items:center; margin-top:14px; }
    .btn { background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; border:none; padding:13px 26px; font-weight:700; border-radius:10px; cursor:pointer; box-shadow:0 6px 18px rgba(124,58,237,.3); }
    .btn:hover:not(:disabled) { filter:brightness(1.07); }
    .btn:disabled { opacity:.55; cursor:not-allowed; box-shadow:none; }
    .msg { font-size:.85rem; } .msg.err { color:#b91c1c; } .msg.ok { color:#166534; }
    .when-opts { display:flex; gap:10px; flex-wrap:wrap; }
    .wopt { flex:1; min-width:150px; display:flex; flex-direction:column; gap:1px; border:1.5px solid var(--border); border-radius:10px; padding:10px 12px; cursor:pointer; font-size:.85rem; transition:border-color .12s, background .12s; }
    .wopt:hover { border-color:var(--accent); }
    .wopt small { color:var(--muted); font-size:.74rem; }
    .wopt:has(input:checked) { border-color:var(--accent); background:rgba(124,58,237,.08); }
    .wopt input { margin-right:4px; }
    #schedRow { margin-top:12px; }
    #schedRow input, #schedRow select { width:100%; padding:11px 13px; font-size:.92rem; border:1.5px solid var(--border); border-radius:10px; background:var(--card); color:var(--text); }
</style>
</head>
<body>
    <aside class="sidebar" id="sidebar">
        <div class="brand">⚡ AgentHub</div>
        <nav>
            <a href="create_agent.php">➕ Create Agent</a>
            <a href="agents.php">👥 Agent List</a>
            <a href="create_task.php" class="active">🧩 Create Task</a>
            <a href="process.php">🗂 Task</a>
            <a href="departments.php">🏢 Department</a>
            <a href="activity.php">📈 Activity</a>
            <a href="schedule.php">⏰ Scheduled</a>
            <a href="history.php">🗂️ History</a>
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1>Create Task</h1>
        </div>
        <div class="content">
            <div class="card">
                <div class="row">
                    <div class="fld">
                        <label for="taskName">Task name</label>
                        <input type="text" id="taskName" placeholder="e.g. Launch a Facebook event post">
                    </div>
                    <div class="fld">
                        <label for="taskGoal">Goal / outcome</label>
                        <textarea id="taskGoal" placeholder="What does a finished, successful task look like? Agents use this to auto-assign their step."></textarea>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="fld" style="margin-bottom:12px;"><label>When to run</label>
                    <div class="when-opts">
                        <label class="wopt"><input type="radio" name="runwhen" value="now" checked> <b>Run now</b><small>starts immediately</small></label>
                        <label class="wopt"><input type="radio" name="runwhen" value="background"> <b>Run in background</b><small>no browser needed</small></label>
                        <label class="wopt"><input type="radio" name="runwhen" value="schedule"> <b>Schedule</b><small>at a set time</small></label>
                    </div>
                </div>
                <div class="row" id="schedRow" style="display:none;">
                    <div class="fld"><label for="schedAt">Start at</label><input type="datetime-local" id="schedAt"></div>
                    <div class="fld"><label for="repeat">Repeat</label>
                        <select id="repeat">
                            <option value="none">Don't repeat</option>
                            <option value="hourly">Every hour</option>
                            <option value="daily">Every day</option>
                            <option value="weekly">Every week</option>
                        </select>
                    </div>
                </div>
                <p class="phint" id="whenHint" style="margin:2px 0 0; color:var(--muted); font-size:.78rem;">Background &amp; scheduled runs need the worker cron installed (see setup).</p>
            </div>

            <div class="card">
                <div class="builder">
                    <div class="palette">
                        <h3>Agents</h3>
                        <div class="phint">Drag an agent onto the canvas →</div>
                        <?php if (empty($agents)): ?>
                            <div class="phint">No agents yet. <a href="create_agent.php">Create one</a> first.</div>
                        <?php else: foreach ($agents as $a): ?>
                            <div class="agent-chip" draggable="true"
                                 data-id="<?= (int) $a['id'] ?>"
                                 data-name="<?= htmlspecialchars($a['name']) ?>"
                                 data-pos="<?= htmlspecialchars($a['position'] . ' · ' . $a['department']) ?>"
                                 data-avatar="<?= htmlspecialchars($a['avatar'] ?? '') ?>">
                                <?php if (!empty($a['avatar'])): ?><img class="av" src="<?= htmlspecialchars($a['avatar']) ?>" alt="">
                                <?php else: ?><span class="av"><?= strtoupper(substr($a['name'], 0, 1)) ?></span><?php endif; ?>
                                <span><span class="nm"><?= htmlspecialchars($a['name']) ?></span><br>
                                <span class="po"><?= htmlspecialchars($a['position']) ?></span></span>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>

                    <div class="canvas-wrap">
                        <div class="canvas-head">
                            <strong style="font-size:.9rem;">Flow canvas</strong>
                            <div class="canvas-tools">
                                <button type="button" id="zoomOut" title="Zoom out">−</button>
                                <span id="zoomLbl">100%</span>
                                <button type="button" id="zoomIn" title="Zoom in">+</button>
                                <button type="button" id="zoomReset" title="Reset zoom">⟲</button>
                                <span class="count" id="count">0 agents</span>
                            </div>
                        </div>
                        <div class="canvas" id="canvas">
                            <div class="empty-hint" id="emptyHint">Drag agents here.<br>They wire up left → right and run in that order.<br><small>Ctrl/⌘ + scroll to zoom</small></div>
                            <div class="stage" id="stage">
                                <svg id="wires"><defs>
                                    <marker id="arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
                                        <path d="M0,0 L10,5 L0,10 z" fill="var(--accent)"></path>
                                    </marker>
                                </defs></svg>
                                <div class="node start" id="startNode" style="left:24px; top:230px;">
                                    <div class="node-head"><span class="nm">▶ Task<small>start</small></span></div>
                                    <span class="port out"></span>
                                </div>
                            </div>
                        </div>
                        <div class="runbar">
                            <button class="btn" id="runBtn">Create &amp; Run Task →</button>
                            <span class="msg" id="msg"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });

    const canvas = document.getElementById('canvas');
    const stage  = document.getElementById('stage');
    const wires  = document.getElementById('wires');
    const startNode = document.getElementById('startNode');
    const emptyHint = document.getElementById('emptyHint');
    const countEl = document.getElementById('count');
    const msg = document.getElementById('msg');
    let dragAgent = null;
    let zoom = 1;

    function applyZoom(){ stage.style.transform = 'scale(' + zoom + ')'; document.getElementById('zoomLbl').textContent = Math.round(zoom*100) + '%'; }
    function setZoom(z){ zoom = Math.min(1.6, Math.max(0.4, z)); applyZoom(); }
    document.getElementById('zoomIn').addEventListener('click', ()=> setZoom(zoom + 0.1));
    document.getElementById('zoomOut').addEventListener('click', ()=> setZoom(zoom - 0.1));
    document.getElementById('zoomReset').addEventListener('click', ()=> setZoom(1));
    canvas.addEventListener('wheel', function(e){
        if (!e.ctrlKey && !e.metaKey) return;   // only zoom with Ctrl/Cmd held
        e.preventDefault();
        setZoom(zoom + (e.deltaY < 0 ? 0.1 : -0.1));
    }, { passive:false });

    function esc(s){ return (s||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
    function agentNodes(){ return [...canvas.querySelectorAll('.node.agent')]; }

    function centerY(n){ return n.offsetTop + n.offsetHeight/2; }
    function drawWires(){
        // order: start, then agent nodes left→right by center-x
        const ordered = [startNode, ...agentNodes().sort((a,b)=>(a.offsetLeft+a.offsetWidth/2)-(b.offsetLeft+b.offsetWidth/2))];
        let d = '';
        for (let i=0;i<ordered.length-1;i++){
            const a=ordered[i], b=ordered[i+1];
            const x1=a.offsetLeft+a.offsetWidth, y1=centerY(a);
            const x2=b.offsetLeft, y2=centerY(b);
            const dx=Math.max(45,(x2-x1)/2);
            d += `M ${x1} ${y1} C ${x1+dx} ${y1}, ${x2-dx} ${y2}, ${x2} ${y2} `;
        }
        wires.innerHTML = wires.querySelector('defs').outerHTML +
            (d ? `<path d="${d}" marker-end="url(#arrow)"></path>` : '');
        const n = agentNodes().length;
        countEl.textContent = n + (n===1?' agent':' agents');
        emptyHint.style.display = n ? 'none' : 'block';
    }

    // ---- Node dragging (pointer) ----
    function makeDraggable(node){
        const head = node.querySelector('.node-head');
        head.addEventListener('pointerdown', function(e){
            if (e.target.classList.contains('del')) return;
            e.preventDefault();
            head.setPointerCapture(e.pointerId);
            const sx=e.clientX, sy=e.clientY, ox=node.offsetLeft, oy=node.offsetTop;
            function move(ev){
                node.style.left = Math.max(0, ox + (ev.clientX-sx)/zoom) + 'px';
                node.style.top  = Math.max(0, oy + (ev.clientY-sy)/zoom) + 'px';
                drawWires();
            }
            function up(ev){ head.releasePointerCapture(e.pointerId); head.removeEventListener('pointermove',move); head.removeEventListener('pointerup',up); }
            head.addEventListener('pointermove',move);
            head.addEventListener('pointerup',up);
        });
    }
    makeDraggable(startNode);

    function addNode(agent, x, y){
        const node = document.createElement('div');
        node.className = 'node agent';
        node.dataset.id = agent.id; node.dataset.name = agent.name;
        node.style.left = x+'px'; node.style.top = y+'px';
        const av = agent.avatar
            ? '<img class="av" src="'+esc(agent.avatar)+'" alt="">'
            : '<span class="av">'+esc((agent.name||'?')[0].toUpperCase())+'</span>';
        node.innerHTML =
            '<span class="port in"></span><span class="port out"></span>' +
            '<div class="node-head">'+av+
              '<span class="nm">'+esc(agent.name)+'<small>'+esc(agent.pos||'')+'</small></span>' +
              '<button class="del" title="Remove">&times;</button>' +
            '</div>' +
            '<div class="node-body">' +
              '<input type="text" class="st-title" placeholder="Step title">' +
              '<textarea class="st-ins" placeholder="What should this agent do?"></textarea>' +
              '<button type="button" class="auto-btn">✨ Auto-assign from its knowledge</button>' +
            '</div>';
        stage.appendChild(node);
        node.querySelector('.del').addEventListener('click', ()=>{ node.remove(); drawWires(); });
        node.querySelector('.auto-btn').addEventListener('click', ()=> autoAssign(node));
        makeDraggable(node);
        drawWires();
    }

    // ---- Auto-assign a step from the agent's knowledge/permissions ----
    function autoAssign(node){
        const task = (document.getElementById('taskName').value.trim() + ' — ' + document.getElementById('taskGoal').value.trim()).trim();
        if (task.replace(/[—\s]/g,'') === ''){ msg.className='msg err'; msg.textContent='Add a task name/goal first, then auto-assign.'; return; }
        const btn = node.querySelector('.auto-btn'); const orig = btn.textContent;
        btn.disabled = true; btn.textContent = 'Thinking…';
        const body = new URLSearchParams({ agent_id: node.dataset.id, task });
        fetch('suggest_step.php', { method:'POST', credentials:'same-origin', body })
            .then(r=>r.json())
            .then(d=>{
                btn.disabled=false; btn.textContent=orig;
                if (!d.ok){ msg.className='msg err'; msg.textContent=d.error||'Could not auto-assign.'; return; }
                if (d.title) node.querySelector('.st-title').value = d.title;
                if (d.instruction) node.querySelector('.st-ins').value = d.instruction;
                msg.className='msg ok'; msg.textContent='Assigned a step to '+node.dataset.name+'.';
            })
            .catch(()=>{ btn.disabled=false; btn.textContent=orig; msg.className='msg err'; msg.textContent='Network error.'; });
    }

    // ---- Palette → canvas drop ----
    document.querySelectorAll('.agent-chip').forEach(function(chip){
        chip.addEventListener('dragstart', function(){
            dragAgent = { id:chip.dataset.id, name:chip.dataset.name, pos:chip.dataset.pos, avatar:chip.dataset.avatar };
        });
        chip.addEventListener('dragend', function(){ setTimeout(()=>{ dragAgent=null; }, 50); });
    });
    canvas.addEventListener('dragover', function(e){ e.preventDefault(); canvas.classList.add('drag-over'); });
    canvas.addEventListener('dragleave', function(e){ if (e.target===canvas) canvas.classList.remove('drag-over'); });
    canvas.addEventListener('drop', function(e){
        e.preventDefault(); canvas.classList.remove('drag-over');
        if (!dragAgent) return;
        const rect = canvas.getBoundingClientRect();
        const x = (e.clientX - rect.left + canvas.scrollLeft) / zoom - 40;
        const y = (e.clientY - rect.top + canvas.scrollTop) / zoom - 20;
        addNode(dragAgent, Math.max(0,x), Math.max(0,y));
        dragAgent = null;
    });

    // ---- Scheduling: show the date/repeat row only when "Schedule" is picked ----
    const schedRow = document.getElementById('schedRow');
    document.querySelectorAll('input[name="runwhen"]').forEach(function(r){
        r.addEventListener('change', function(){ schedRow.style.display = (this.value === 'schedule' && this.checked) ? 'flex' : 'none'; });
    });
    function runWhen(){ return (document.querySelector('input[name="runwhen"]:checked')||{}).value || 'now'; }

    // ---- Create & run ----
    document.getElementById('runBtn').addEventListener('click', function(){
        const name = document.getElementById('taskName').value.trim();
        const goal = document.getElementById('taskGoal').value.trim();
        const ordered = agentNodes().sort((a,b)=>(a.offsetLeft+a.offsetWidth/2)-(b.offsetLeft+b.offsetWidth/2));
        const steps = ordered.map(n => ({
            agent_id: parseInt(n.dataset.id,10),
            agent_name: n.dataset.name,
            title: n.querySelector('.st-title').value.trim(),
            instruction: n.querySelector('.st-ins').value.trim()
        }));
        if (!name){ msg.className='msg err'; msg.textContent='Give the task a name.'; return; }
        if (!steps.length){ msg.className='msg err'; msg.textContent='Drop at least one agent onto the canvas.'; return; }
        const when = runWhen();
        const schedAt = document.getElementById('schedAt').value;
        const repeat = document.getElementById('repeat').value;
        if (when === 'schedule' && !schedAt){ msg.className='msg err'; msg.textContent='Pick a start date & time.'; return; }

        const btn=this; btn.disabled=true; msg.className='msg'; msg.textContent='Saving…';
        const body = new URLSearchParams({ action:'create', name, goal, steps: JSON.stringify(steps),
            run_when: when, scheduled_at: schedAt, repeat: repeat });
        fetch('create_task.php', { method:'POST', credentials:'same-origin', body })
            .then(r=>r.json())
            .then(d=>{
                if (!d.ok){ btn.disabled=false; msg.className='msg err'; msg.textContent=d.error||'Failed.'; return; }
                if (d.run){
                    fetch('run_workflow.php?id='+d.id, { credentials:'same-origin' });   // start now
                    msg.className='msg ok'; msg.textContent='Started! Opening Activity…';
                } else if (when === 'background'){
                    msg.className='msg ok'; msg.textContent='Queued! The worker will run it shortly. Opening Activity…';
                } else {
                    msg.className='msg ok'; msg.textContent='Scheduled! Opening Activity…';
                }
                setTimeout(()=>{ window.location.href='activity.php'; }, 900);
            })
            .catch(()=>{ btn.disabled=false; msg.className='msg err'; msg.textContent='Network error.'; });
    });

    drawWires();
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
