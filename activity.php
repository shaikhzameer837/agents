<?php
// activity.php — live "Agent Activity" board. Shows each task as an n8n-style
// pipeline (Received → Assigned → Working → Done); completed stages are coloured,
// pending stages are grey. Polls a JSON feed so it updates in real time as agents
// finish work in the background.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';

/** Build the 4-stage pipeline for a task status. Each box: [label, state]. */
function task_boxes(string $status): array {
    $labels = ['Received', 'Assigned', 'Working', 'Done'];
    $map = [
        'running'             => [2, 'running'],
        'completed'           => [3, 'done'],
        'failed'              => [2, 'failed'],
        'awaiting_permission' => [2, 'blocked'],
        'denied'              => [2, 'failed'],
    ];
    [$cur, $st] = $map[$status] ?? [0, 'pending'];
    $boxes = [];
    foreach ($labels as $i => $lb) {
        if ($status === 'completed')      { $state = 'done'; }
        elseif ($i < $cur)                { $state = 'done'; }
        elseif ($i === $cur)              { $state = $st; }
        else                              { $state = 'pending'; }
        $boxes[] = ['label' => $lb, 'state' => $state];
    }
    return $boxes;
}

// ---- JSON feed (polled by the board) ----
if (($_GET['action'] ?? '') === 'feed') {
    // Release the session lock immediately so this poll never blocks behind a
    // long-running orchestrator request (which is what makes it feel live).
    session_write_close();
    header('Content-Type: application/json');

    if ($isAdmin) {
        $res = $mysqli->query('SELECT id, agent_name, task, status, needed_tables, result, user_email, created_at, updated_at
                               FROM tasks ORDER BY id DESC LIMIT 40');
    } else {
        $stmt = $mysqli->prepare('SELECT id, agent_name, task, status, needed_tables, result, user_email, created_at, updated_at
                                  FROM tasks WHERE user_email = ? ORDER BY id DESC LIMIT 40');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $res = $stmt->get_result();
    }

    $stateLabels = [
        'running' => 'Working', 'done' => 'Completed', 'blocked' => 'Awaiting approval',
        'failed' => 'Failed', 'pending' => 'Queued',
    ];
    $tasks = [];
    while ($row = $res->fetch_assoc()) {
        $boxes = task_boxes($row['status']);
        // Overall state = the state of the active (non-done, non-pending) box, else done/pending.
        $overall = 'pending';
        foreach ($boxes as $b) {
            if (in_array($b['state'], ['running', 'blocked', 'failed'], true)) { $overall = $b['state']; break; }
        }
        if ($overall === 'pending' && $row['status'] === 'completed') { $overall = 'done'; }

        $result = (string) ($row['result'] ?? '');
        $tasks[] = [
            'id'      => (int) $row['id'],
            'agent'   => $row['agent_name'] ?: '—',
            'task'    => $row['task'],
            'boxes'   => $boxes,
            'overall' => $overall,
            'label'   => $stateLabels[$overall] ?? ucfirst($row['status']),
            'needs'   => json_decode($row['needed_tables'] ?? '[]', true) ?: [],
            'result'  => mb_substr($result, 0, 400),
            'by'      => $row['user_email'],
            'when'    => $row['updated_at'] ?: $row['created_at'],
        ];
    }
    // ---- Task workflows (multi-agent SOP pipelines) ----
    if ($isAdmin) {
        $wres = $mysqli->query('SELECT * FROM workflows ORDER BY id DESC LIMIT 20');
    } else {
        $wstmt = $mysqli->prepare('SELECT * FROM workflows WHERE created_by = ? ORDER BY id DESC LIMIT 20');
        $wstmt->bind_param('s', $email);
        $wstmt->execute();
        $wres = $wstmt->get_result();
    }
    $wfLabels = ['draft' => 'Draft', 'running' => 'Running', 'completed' => 'Completed', 'failed' => 'Failed', 'awaiting_approval' => 'Needs approval', 'queued' => 'Queued', 'scheduled' => 'Scheduled'];
    $workflows = [];
    while ($w = $wres->fetch_assoc()) {
        $wid = (int) $w['id'];
        $sres = $mysqli->query('SELECT id, seq, agent_name, title, status, confidence, result, image FROM workflow_steps WHERE workflow_id = ' . $wid . ' ORDER BY seq ASC, id ASC');
        $sList = []; $done = 0; $total = 0; $awaitingStep = 0;
        while ($s = $sres->fetch_assoc()) {
            $total++;
            if ($s['status'] === 'done') { $done++; }
            if ($s['status'] === 'awaiting') { $awaitingStep = (int) $s['id']; }
            $sList[] = [
                'id'         => (int) $s['id'],
                'seq'        => (int) $s['seq'],
                'agent'      => $s['agent_name'] ?: 'Agent',
                'title'      => $s['title'] ?: '',
                'state'      => $s['status'],
                'confidence' => $s['confidence'] !== null ? (int) $s['confidence'] : null,
                'result'     => mb_substr((string) $s['result'], 0, 600),
                'image'      => $s['image'] ?: null,
            ];
        }
        // Live event timeline.
        $events = [];
        $eres = $mysqli->query('SELECT kind, message, image, created_at FROM workflow_events WHERE workflow_id = ' . $wid . ' ORDER BY id ASC');
        while ($e = $eres->fetch_assoc()) {
            $events[] = ['kind' => $e['kind'], 'message' => $e['message'], 'image' => $e['image'] ?: null,
                         'at' => substr((string) $e['created_at'], 11, 8)];
        }
        $workflows[] = [
            'id'      => $wid,
            'name'    => $w['name'],
            'goal'    => $w['goal'],
            'status'  => $w['status'],
            'label'   => $wfLabels[$w['status']] ?? ucfirst($w['status']),
            'steps'   => $sList,
            'events'  => $events,
            'awaiting'=> $awaitingStep,
            'done'    => $done,
            'total'   => $total,
            'pct'     => $total ? (int) round($done / $total * 100) : 0,
            'when'    => $w['updated_at'] ?: $w['created_at'],
        ];
    }

    echo json_encode(['ok' => true, 'isAdmin' => $isAdmin, 'now' => date('Y-m-d H:i:s'),
                      'workflows' => $workflows, 'tasks' => $tasks]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Agent Activity</title>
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
    .live { margin-left:auto; display:flex; align-items:center; gap:7px; font-size:.8rem; color:var(--muted); }
    .live .pip { width:9px; height:9px; border-radius:50%; background:#10b981; box-shadow:0 0 0 0 rgba(16,185,129,.5); animation:pip 1.4s infinite; }
    @keyframes pip { 0%{box-shadow:0 0 0 0 rgba(16,185,129,.5);} 70%{box-shadow:0 0 0 7px rgba(16,185,129,0);} 100%{box-shadow:0 0 0 0 rgba(16,185,129,0);} }
    .content { padding:28px 24px; }
    .head { margin-bottom:18px; }
    .head h2 { font-size:1.3rem; }
    .head p { color:var(--muted); font-size:.9rem; margin-top:2px; }

    .act-card { border:1px solid var(--border); border-radius:12px; padding:18px 20px; margin-bottom:16px; background:var(--card); box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .act-head { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
    .act-agent { font-weight:700; font-size:1rem; }
    .act-task { color:var(--muted); font-size:.86rem; flex:1; min-width:180px; }
    .act-when { color:var(--muted); font-size:.76rem; white-space:nowrap; }
    .act-badge { font-size:.72rem; font-weight:700; padding:3px 11px; border-radius:999px; text-transform:uppercase; letter-spacing:.3px; }
    .b-done { background:#dcfce7; color:#166534; }
    .b-running { background:#ede9fe; color:#6d28d9; }
    .b-blocked { background:#fef3c7; color:#92400e; }
    .b-failed { background:#fee2e2; color:#991b1b; }
    .b-pending { background:#f1f5f9; color:#64748b; }

    .flow { display:flex; align-items:center; margin-top:16px; flex-wrap:wrap; row-gap:10px; }
    .node { display:flex; align-items:center; gap:8px; padding:9px 14px; border-radius:10px; border:1.5px solid var(--border); background:var(--card); font-size:.82rem; font-weight:600; }
    .node .dot { width:8px; height:8px; border-radius:50%; background:#cbd5e1; flex-shrink:0; }
    .node.st-done { border-color:#10b981; color:#10b981; }
    .node.st-done .dot { background:#10b981; }
    .node.st-running { border-color:var(--accent); color:var(--accent); animation:flow-pulse 1.3s infinite; }
    .node.st-running .dot { background:var(--accent); }
    .node.st-blocked { border-color:#f59e0b; color:#b45309; }
    .node.st-blocked .dot { background:#f59e0b; }
    .node.st-failed { border-color:#ef4444; color:#dc2626; }
    .node.st-failed .dot { background:#ef4444; }
    .node.st-pending { color:var(--muted); opacity:.6; border-style:dashed; }
    .arrow { width:28px; height:2px; background:var(--border); position:relative; flex-shrink:0; }
    .arrow::after { content:''; position:absolute; right:-1px; top:-3px; border-left:6px solid var(--border); border-top:4px solid transparent; border-bottom:4px solid transparent; }
    .arrow.done { background:#10b981; }
    .arrow.done::after { border-left-color:#10b981; }
    @keyframes flow-pulse { 0%{box-shadow:0 0 0 0 rgba(124,58,237,.45);} 70%{box-shadow:0 0 0 8px rgba(124,58,237,0);} 100%{box-shadow:0 0 0 0 rgba(124,58,237,0);} }

    .act-extra { margin-top:12px; font-size:.82rem; color:var(--muted); }
    .act-extra details summary { cursor:pointer; color:var(--accent); font-weight:600; }
    .act-extra pre { white-space:pre-wrap; word-wrap:break-word; background:var(--bg); border:1px solid var(--border); border-radius:8px; padding:10px; margin-top:8px; font-family:inherit; max-height:200px; overflow:auto; }
    .empty { color:var(--muted); padding:40px 0; text-align:center; }
    .sec { font-size:.8rem; text-transform:uppercase; letter-spacing:.5px; color:var(--muted); margin:6px 0 12px; }
    .conf { font-size:.72rem; background:#dcfce7; color:#166534; padding:1px 6px; border-radius:999px; margin-left:2px; }
    .wf-res { font-size:.82rem; color:var(--text); padding:8px 0; border-bottom:1px solid var(--border); }
    .wf-res:last-child { border-bottom:none; }
    .wf-res b { color:var(--accent); }
    .wf-img { max-width:240px; border-radius:12px; margin-top:6px; border:1px solid var(--border); display:block; }
    /* event timeline — card-style rail */
    .tl-events { position:relative; margin:12px 0 4px; padding-left:8px; }
    .tl-events::before { content:''; position:absolute; left:21px; top:8px; bottom:8px; width:2px; background:var(--border); border-radius:2px; }
    .ev { position:relative; display:flex; gap:12px; align-items:flex-start; padding:6px 0; }
    .ev-badge { position:relative; z-index:1; width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:.82rem; flex-shrink:0; background:var(--card); border:2px solid var(--border); box-shadow:0 1px 3px rgba(0,0,0,.06); }
    .ev.ok   .ev-badge { border-color:#10b981; background:#ecfdf5; }
    .ev.warn .ev-badge { border-color:#f59e0b; background:#fffbeb; }
    .ev.bad  .ev-badge { border-color:#ef4444; background:#fef2f2; }
    .ev.img  .ev-badge { border-color:var(--accent); background:rgba(124,58,237,.10); }
    .ev.info .ev-badge { border-color:var(--accent); background:rgba(124,58,237,.06); }
    .ev-c { flex:1; min-width:0; background:var(--bg); border:1px solid var(--border); border-radius:10px; padding:8px 11px; }
    .ev-hd { display:flex; align-items:baseline; justify-content:space-between; gap:10px; }
    .ev-t { font-weight:700; font-size:.82rem; }
    .ev.ok .ev-t { color:#059669; } .ev.warn .ev-t { color:#b45309; } .ev.bad .ev-t { color:#dc2626; } .ev.img .ev-t, .ev.info .ev-t { color:var(--accent); }
    .ev-tm { color:var(--muted); font-size:.7rem; flex-shrink:0; font-variant-numeric:tabular-nums; }
    .ev-msg { color:var(--text); font-size:.82rem; margin-top:2px; }
    .ev-thumb { display:block; max-width:180px; border-radius:8px; margin-top:8px; border:1px solid var(--border); }
    /* step outputs */
    .wf-outs { margin-top:14px; display:flex; flex-direction:column; gap:10px; }
    .wf-outs .wf-res { background:var(--bg); border:1px solid var(--border); border-radius:12px; padding:12px 14px; }
    /* approval bar */
    .approve-bar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-top:12px; background:#fef3c7; border:1px solid #fbbf24; color:#92400e; border-radius:10px; padding:10px 14px; font-size:.85rem; font-weight:600; }
    .ap-btn { border:none; border-radius:8px; padding:7px 16px; font-size:.82rem; font-weight:700; cursor:pointer; }
    .ap-btn.ok { background:#16a34a; color:#fff; } .ap-btn.no { background:#fee2e2; color:#b91c1c; }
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
            <a href="activity.php" class="active">📈 Activity</a>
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
            <h1>Agent Activity</h1>
            <span class="live"><span class="pip"></span><span id="liveText">Live</span></span>
        </div>
        <div class="content">
            <div class="head">
                <h2>What your agents are doing</h2>
                <p>Each task moves through the pipeline in real time. Coloured stages are done or active; grey stages are still pending.</p>
            </div>
            <div id="board"><div class="empty">Loading activity…</div></div>
        </div>
    </div>

<script>
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('collapsed');
    });

    const board = document.getElementById('board');
    const liveText = document.getElementById('liveText');
    let ADMIN = false;
    function esc(s){ return (s||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }

    // Approve / deny a step awaiting permission.
    board.addEventListener('click', function(e){
        const ap = e.target.closest('[data-approve]'), dn = e.target.closest('[data-deny]');
        const raw = ap ? ap.getAttribute('data-approve') : (dn ? dn.getAttribute('data-deny') : null);
        if (!raw) return;
        const [wfId, stepId] = raw.split(':');
        e.target.disabled = true;
        const body = new URLSearchParams({ workflow_id: wfId, step_id: stepId, decision: ap ? 'approve' : 'deny' });
        fetch('approve_step.php', { method:'POST', credentials:'same-origin', body })
            .then(r => r.json())
            .then(d => {
                if (d.ok && d.resume) { fetch('run_workflow.php?id=' + wfId + '&resume=1', { credentials:'same-origin' }); }
                load();
            })
            .catch(() => load());
    });

    function renderFlow(boxes){
        let html = '<div class="flow">';
        boxes.forEach(function(b,i){
            html += '<div class="node st-'+b.state+'"><span class="dot"></span>'+esc(b.label)+'</div>';
            if (i < boxes.length-1){
                const done = b.state === 'done';
                html += '<div class="arrow'+(done?' done':'')+'"></div>';
            }
        });
        return html + '</div>';
    }

    function renderCard(t){
        let extra = '';
        if (t.result){
            extra = '<div class="act-extra"><details data-key="tk-'+t.id+'"><summary>View result</summary><pre>'+esc(t.result)+'</pre></details></div>';
        } else if (t.overall === 'blocked' && t.needs && t.needs.length){
            extra = '<div class="act-extra">🔒 Waiting for approval to access: '+esc(t.needs.join(', '))+'</div>';
        }
        return '<div class="act-card">'+
            '<div class="act-head">'+
                '<span class="act-agent">'+esc(t.agent)+'</span>'+
                '<span class="act-task">'+esc(t.task)+'</span>'+
                '<span class="act-badge b-'+t.overall+'">'+esc(t.label)+'</span>'+
                '<span class="act-when">'+esc(t.when)+'</span>'+
            '</div>'+
            renderFlow(t.boxes)+
            extra+
        '</div>';
    }

    function wfBadge(s){ return s==='completed'?'done':(s==='failed'?'failed':(s==='running'?'running':(s==='awaiting_approval'?'blocked':'pending'))); }
    function stepClass(st){ return st==='awaiting' ? 'blocked' : st; }

    const EV = {
        started:{i:'🚀',t:'Task started'}, step_started:{i:'▶️',t:'Step started'},
        searching:{i:'🔎',t:'Searching data'}, thinking:{i:'⚙️',t:'Working'},
        creating_image:{i:'🎨',t:'Creating image'}, image_created:{i:'🖼️',t:'Image created'},
        validating:{i:'🔍',t:'Validating'}, validated:{i:'✅',t:'Validated'},
        awaiting:{i:'🔒',t:'Asking permission'}, approved:{i:'👍',t:'Approved'}, denied:{i:'⛔',t:'Denied'},
        handoff:{i:'🔗',t:'Handing off'}, step_done:{i:'✔️',t:'Step done'},
        completed:{i:'🏁',t:'Task completed'}, failed:{i:'❌',t:'Failed'}
    };

    function evCat(kind){
        if (['validated','step_done','image_created','completed','approved'].includes(kind)) return 'ok';
        if (kind === 'awaiting') return 'warn';
        if (['failed','denied'].includes(kind)) return 'bad';
        if (['creating_image','image_created'].includes(kind)) return 'img';
        return 'info';
    }
    function renderTimeline(events){
        if (!events || !events.length) return '';
        return '<div class="tl-events">' + events.map(function(e){
            const m = EV[e.kind] || {i:'•',t:e.kind};
            const cat = evCat(e.kind);
            const img = e.image ? '<a href="'+e.image+'" target="_blank"><img class="ev-thumb" src="'+e.image+'"></a>' : '';
            return '<div class="ev '+cat+'">'+
                     '<span class="ev-badge">'+m.i+'</span>'+
                     '<div class="ev-c">'+
                       '<div class="ev-hd"><span class="ev-t">'+esc(m.t)+'</span><span class="ev-tm">'+esc(e.at||'')+'</span></div>'+
                       (e.message ? '<div class="ev-msg">'+esc(e.message)+'</div>' : '')+
                       img+
                     '</div>'+
                   '</div>';
        }).join('') + '</div>';
    }

    function renderWorkflow(w){
        const nodes = w.steps.map(function(s,i){
            const lb = esc(s.agent) + (s.title ? ' · '+esc(s.title) : '');
            const conf = (s.confidence != null && s.state === 'done') ? ' <span class="conf">'+s.confidence+'%</span>' : '';
            let n = '<div class="node st-'+stepClass(s.state)+'"><span class="dot"></span>'+lb+conf+'</div>';
            if (i < w.steps.length-1){ n += '<div class="arrow'+(s.state==='done'?' done':'')+'"></div>'; }
            return n;
        }).join('');

        const outputs = w.steps.filter(s => s.result || s.image).map(s =>
            '<div class="wf-res"><b>'+esc(s.agent)+(s.title?' — '+esc(s.title):'')+':</b> '+
            (s.image ? '<br><a href="'+esc(s.image)+'" target="_blank"><img class="wf-img" src="'+esc(s.image)+'"></a>' : '')+
            (s.result ? '<div>'+esc(s.result).replace(/!\[[^\]]*\]\([^)]*\)/g,'') +'</div>' : '')+'</div>'
        ).join('');

        let extra = '<div class="act-extra"><details data-key="wf-'+w.id+'"><summary>View step outputs &amp; timeline</summary>'+
            renderTimeline(w.events)+
            (outputs ? '<div class="wf-outs">'+outputs+'</div>' : '')+
            '</details></div>';

        // Approve / deny controls when the workflow is waiting on this admin.
        let approve = '';
        if (w.status === 'awaiting_approval' && w.awaiting && ADMIN){
            approve = '<div class="approve-bar">🔒 A step needs your permission to continue.'+
                '<button class="ap-btn ok" data-approve="'+w.id+':'+w.awaiting+'">Approve</button>'+
                '<button class="ap-btn no" data-deny="'+w.id+':'+w.awaiting+'">Deny</button></div>';
        }

        return '<div class="act-card">'+
            '<div class="act-head">'+
                '<span class="act-agent">'+esc(w.name)+'</span>'+
                '<span class="act-task">'+esc(w.goal||'')+'</span>'+
                '<span class="act-badge b-'+wfBadge(w.status)+'">'+esc(w.label)+'</span>'+
                '<span class="act-when">'+w.done+'/'+w.total+' steps · '+w.pct+'%</span>'+
            '</div>'+
            '<div class="flow">'+nodes+'</div>'+
            approve + extra +
        '</div>';
    }

    function load(){
        fetch('activity.php?action=feed', { credentials:'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d.ok) return;
                ADMIN = !!d.isAdmin;
                // Remember which dropdowns are open so the live refresh doesn't close them.
                const openKeys = new Set([...board.querySelectorAll('details[data-key]')].filter(x => x.open).map(x => x.getAttribute('data-key')));
                let html = '';
                if (d.workflows && d.workflows.length){
                    html += '<h3 class="sec">Task workflows (SOP)</h3>' + d.workflows.map(renderWorkflow).join('');
                }
                if (d.tasks && d.tasks.length){
                    html += '<h3 class="sec">Agent tasks</h3>' + d.tasks.map(renderCard).join('');
                }
                board.innerHTML = html || '<div class="empty">No agent activity yet. Build one on <a href="create_task.php">Create Task</a>, or ask the 💬 Master AI to assign a task.</div>';
                openKeys.forEach(k => { const el = board.querySelector('details[data-key="' + k + '"]'); if (el) el.open = true; });
                liveText.textContent = 'Live · updated ' + (d.now || '').split(' ')[1];
            })
            .catch(() => { liveText.textContent = 'Reconnecting…'; });
    }
    load();
    setInterval(load, 2500);
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
