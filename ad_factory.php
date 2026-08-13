<?php
// ad_factory.php — visual "Ad Factory": a node-graph flow (Create Campaign →
// Brand Info → Objectives → Key visuals → Platforms → Services → AI image + copy
// → Prepare Creatives → Post Ad). Nodes are movable; steps show a green tick and a
// solid line when complete, dotted to the next step. Themed + keeps the sidebar.
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
$isAdmin = (($_SESSION['role'] ?? 0) === 1);
$email   = $_SESSION['email'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ad Factory</title>
<style>
    :root { --bg:#f4f6fb; --sidebar:#1f2937; --sidebar-hover:#374151; --accent:#4f46e5; --accent-hover:#4338ca; --card:#fff; --text:#1f2937; --muted:#6b7280; --border:#e5e7eb; --ok:#10b981; }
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
    .tbtn { margin-left:8px; border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:9px; padding:8px 14px; font-size:.82rem; font-weight:600; cursor:pointer; }
    .tbtn:hover { border-color:var(--accent); color:var(--accent); }
    .tbtn.primary { background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; border:none; }
    .spacer-h { margin-left:auto; }

    .content { flex:1; position:relative; overflow:hidden; }
    #viewport { position:absolute; inset:0; overflow:hidden; }
    #stage { position:absolute; top:0; left:0; width:2400px; height:1400px; transform-origin:0 0; }
    #wires { position:absolute; top:0; left:0; width:2400px; height:1400px; pointer-events:none; overflow:visible; }
    #wires path { fill:none; stroke-width:2.4; }
    #wires path.done { stroke:var(--ok); }
    #wires path.pending { stroke:var(--accent); stroke-dasharray:6 7; opacity:.55; }

    .node { position:absolute; width:250px; background:var(--card); border:1.5px solid var(--border); border-radius:16px; padding:14px 15px; box-shadow:0 10px 30px rgba(0,0,0,.12); cursor:grab; transition:border-color .15s, box-shadow .15s; }
    .node:hover { border-color:var(--accent); }
    .node.dragging { cursor:grabbing; opacity:.9; }
    .node.done { border-color:rgba(16,185,129,.55); }
    .node .nh { display:flex; align-items:center; gap:9px; }
    .node .ico { width:26px; height:26px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:.8rem; flex-shrink:0; color:#fff; background:linear-gradient(135deg,var(--accent),#7c3aed); }
    .node.b .ico { background:linear-gradient(135deg,#6366f1,#3b82f6); }
    .node.c .ico { background:linear-gradient(135deg,#0891b2,#22d3ee); }
    .node .tt { font-weight:700; font-size:.92rem; flex:1; }
    .node .info { color:var(--muted); font-size:.78rem; }
    .node .check { width:20px; height:20px; border-radius:50%; border:1.5px solid var(--border); display:flex; align-items:center; justify-content:center; font-size:.72rem; color:transparent; }
    .node.done .check { border-color:var(--ok); background:var(--ok); color:#fff; }
    .node .desc { color:var(--muted); font-size:.82rem; margin-top:10px; padding-top:10px; border-top:1px solid var(--border); max-height:44px; overflow:hidden; }
    .badge { font-size:.6rem; font-weight:800; background:rgba(251,191,36,.18); color:#d97706; padding:2px 6px; border-radius:5px; letter-spacing:.5px; }

    .group { position:absolute; border:1.5px solid var(--border); border-radius:20px; background:var(--card); padding:52px 20px 20px; box-shadow:0 10px 30px rgba(0,0,0,.10); }
    .group .glabel { position:absolute; top:16px; left:20px; font-size:.86rem; font-weight:700; color:var(--text); cursor:grab; }
    .group .node { position:relative; width:auto; margin-bottom:14px; cursor:default; box-shadow:none; }
    .group .node:last-child { margin-bottom:0; }
    .group .node:hover { border-color:rgba(139,92,246,.4); }

    .bar { height:8px; border-radius:999px; background:var(--bg); border:1px solid var(--border); overflow:hidden; margin-top:10px; }
    .bar .fill { height:100%; width:0; background:linear-gradient(90deg,var(--accent),#22d3ee); border-radius:999px; transition:width .25s; }
    .genbtn { margin-top:10px; width:100%; border:1px solid var(--accent); background:rgba(124,58,237,.10); color:var(--accent); border-radius:9px; padding:7px; font-size:.8rem; font-weight:700; cursor:pointer; }
    .genbtn:hover { background:rgba(124,58,237,.18); }
    .genbtn:disabled { opacity:.5; cursor:not-allowed; }
    .post.node .desc b { color:var(--ok); }

    .zoom { position:absolute; left:18px; bottom:18px; display:flex; flex-direction:column; gap:8px; z-index:10; }
    .zoom button { width:36px; height:36px; border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:10px; cursor:pointer; font-size:1.05rem; }
    .zoom button:hover { border-color:var(--accent); color:var(--accent); }

    /* modal */
    .overlay { position:fixed; inset:0; background:rgba(8,6,20,.55); backdrop-filter:blur(4px); display:none; align-items:center; justify-content:center; z-index:9000; padding:20px; }
    .overlay.show { display:flex; }
    .modal { width:640px; max-width:96vw; max-height:90vh; overflow:auto; background:var(--card); border:1px solid var(--border); border-radius:20px; padding:26px 30px; box-shadow:0 30px 90px rgba(0,0,0,.5); position:relative; }
    .modal.sm { width:520px; }
    .modal .x { position:absolute; top:18px; right:20px; background:none; border:none; color:var(--muted); font-size:1.4rem; cursor:pointer; line-height:1; }
    .modal h3 { font-size:1.35rem; text-align:center; margin-bottom:4px; }
    .modal h3.accent { color:var(--accent); }
    .modal p.sub { color:var(--muted); font-size:.9rem; text-align:center; margin-bottom:20px; }
    .modal .reset { position:absolute; top:52px; right:26px; color:var(--muted); font-size:.82rem; cursor:pointer; }
    .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
    @media (max-width:560px){ .grid2 { grid-template-columns:1fr; } }
    .fld { margin-bottom:14px; }
    .fld label { display:block; font-weight:600; font-size:.82rem; margin-bottom:6px; color:var(--muted); }
    .fld label .req { color:#ef4444; }
    .fld input, .fld textarea, .fld select { width:100%; padding:12px 14px; font-size:.92rem; border:1px solid var(--border); border-radius:12px; background:var(--bg); color:var(--text); font-family:inherit; }
    .fld textarea { min-height:78px; resize:vertical; }
    .sec-h { font-size:1.05rem; font-weight:700; margin:18px 0 12px; }
    .filebtn { display:inline-flex; align-items:center; gap:8px; border:1px solid var(--border); background:var(--bg); color:var(--text); border-radius:12px; padding:12px 16px; cursor:pointer; font-size:.9rem; }
    .logos { display:flex; gap:10px; flex-wrap:wrap; margin-top:12px; }
    .logo { position:relative; width:66px; height:66px; border-radius:12px; overflow:hidden; border:1px solid var(--border); background:var(--bg); }
    .logo img { width:100%; height:100%; object-fit:cover; }
    .logo .rm { position:absolute; top:-7px; right:-7px; width:20px; height:20px; border-radius:50%; background:#ef4444; color:#fff; border:2px solid var(--card); font-size:.7rem; cursor:pointer; display:flex; align-items:center; justify-content:center; }
    /* tag inputs */
    .tagwrap { }
    .tagbox { border:1px solid var(--border); border-radius:12px; background:var(--bg); padding:8px; display:flex; flex-wrap:wrap; gap:7px; align-items:center; min-height:48px; }
    .tag { display:inline-flex; align-items:center; gap:7px; background:rgba(124,58,237,.12); color:var(--accent); border:1px solid rgba(124,58,237,.4); border-radius:999px; padding:5px 12px; font-size:.82rem; font-weight:600; }
    .tag b { cursor:pointer; }
    .taginput { flex:1; min-width:90px; border:none; background:transparent; color:var(--text); font-size:.9rem; padding:5px; outline:none; }
    .suggs { display:flex; flex-wrap:wrap; gap:8px; margin-top:9px; }
    .sugg { border:1px solid var(--border); background:var(--card); color:var(--text); border-radius:999px; padding:7px 14px; font-size:.82rem; cursor:pointer; }
    .sugg:hover { border-color:var(--accent); color:var(--accent); }
    .mrow { display:flex; gap:10px; justify-content:flex-end; margin-top:22px; }
    .mbtn { border:none; border-radius:11px; padding:12px 22px; font-weight:700; font-size:.9rem; cursor:pointer; }
    .mbtn.primary { background:linear-gradient(135deg,var(--accent),var(--accent-hover)); color:#fff; }
    .mbtn.ghost { background:var(--bg); color:var(--text); border:1px solid var(--border); }
    /* creative preview */
    .creative { border:1px solid var(--border); border-radius:14px; overflow:hidden; background:var(--bg); margin-bottom:8px; }
    .creative img { width:100%; display:block; }
    .creative .cbody { padding:13px 15px; }
    .creative .chead { font-weight:800; font-size:1.05rem; }
    .creative .cprim { color:var(--muted); font-size:.86rem; margin:6px 0 10px; }
    .creative .ccta { display:inline-block; background:var(--accent); color:#fff; font-weight:700; font-size:.78rem; padding:6px 14px; border-radius:8px; }
    .plats { display:flex; gap:6px; flex-wrap:wrap; margin-top:6px; }
    .plat { font-size:.72rem; background:var(--bg); border:1px solid var(--border); padding:3px 9px; border-radius:999px; }
    .success { text-align:center; padding:12px 0; }
    .success .big { font-size:2.6rem; }
    .toast { position:fixed; bottom:22px; left:50%; transform:translateX(-50%); background:var(--card); border:1px solid var(--border); color:var(--text); padding:11px 18px; border-radius:12px; font-size:.86rem; z-index:9500; display:none; box-shadow:0 10px 30px rgba(0,0,0,.2); }
    .locked #viewport { filter:blur(2px); opacity:.5; pointer-events:none; }
</style>
</head>
<body class="locked" id="page">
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
            <?php if ($isAdmin): ?><a href="users.php">🔑 Users</a><a href="golden_rules.php">⭐ Golden Rules</a><?php endif; ?>
        </nav>
        <div class="spacer"></div>
        <div class="user"><?= htmlspecialchars($email) ?><?= $isAdmin ? ' (admin)' : '' ?><br><a href="logout.php">Sign out</a></div>
    </aside>

    <div class="main">
        <div class="topbar">
            <button class="hamburger" id="menuToggle" aria-label="Toggle menu"><span></span><span></span><span></span></button>
            <h1 id="factoryTitle">Ad Factory</h1>
            <span class="spacer-h"></span>
            <button class="tbtn primary" id="newCampaign">+ New Campaign</button>
            <button class="tbtn" id="resetBtn">↺ Reset</button>
        </div>
        <div class="content">
            <div id="viewport">
                <div id="stage">
                    <svg id="wires"></svg>
                    <div class="node b" data-node="brand" id="n-brand" style="left:40px; top:120px;">
                        <div class="nh"><span class="ico">ⓘ</span><span class="tt">Brand Info</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Start by creating a creative campaign</div>
                    </div>
                    <div class="node b" data-node="objectives" id="n-objectives" style="left:430px; top:230px;">
                        <div class="nh"><span class="ico">◎</span><span class="tt">Objectives</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Define the key objectives</div>
                    </div>
                    <div class="node c" data-node="visuals" id="n-visuals" style="left:40px; top:380px;">
                        <div class="nh"><span class="ico">🖼</span><span class="tt">Key visuals</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Add visual direction (optional)</div>
                    </div>
                    <div class="node c" data-node="platforms" id="n-platforms" style="left:430px; top:520px;">
                        <div class="nh"><span class="ico">📣</span><span class="tt">Platforms</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Select platforms for your campaign</div>
                    </div>
                    <div class="node c" data-node="services" id="n-services" style="left:40px; top:660px;">
                        <div class="nh"><span class="ico">⚙</span><span class="tt">Services</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Select services for your campaign</div>
                    </div>

                    <div class="group" id="grp" style="left:880px; top:210px; width:600px; height:430px;">
                        <div class="glabel" id="grpHandle">🛠 Manual Fabrication</div>
                        <div class="node" id="n-image">
                            <div class="nh"><span class="ico">🖼</span><span class="tt">Image Generation</span><span class="check">✓</span></div>
                            <div style="margin-top:10px; color:var(--muted); font-size:.82rem;">Generate AI Images</div>
                            <div class="bar"><span class="fill" id="bar-image"></span></div>
                            <button class="genbtn" id="gen-image">Generate images</button>
                        </div>
                        <div class="node" id="n-text">
                            <div class="nh"><span class="ico">✍</span><span class="tt">Text Generation</span><span class="check">✓</span></div>
                            <div style="margin-top:10px; color:var(--muted); font-size:.82rem;">Generate Ad Copy</div>
                            <div class="bar"><span class="fill" id="bar-text"></span></div>
                            <button class="genbtn" id="gen-text">Generate ad copy</button>
                        </div>
                    </div>

                    <div class="node c" data-node="prepare" id="n-prepare" style="left:1180px; top:350px;">
                        <div class="nh"><span class="ico">✦</span><span class="tt">Prepare Creatives</span><span class="check">✓</span></div>
                        <div class="desc" data-desc>Prepare your ad creatives</div>
                    </div>
                    <div class="node post" data-node="post" id="n-post" style="left:1500px; top:350px;">
                        <div class="nh"><span class="ico">🚀</span><span class="tt">Post Ad</span><span class="badge">BETA</span><span class="check">✓</span></div>
                        <div class="desc"><b>Publish Your Ad</b><br><span id="postState">Complete the steps to enable</span></div>
                    </div>
                </div>
            </div>
            <div class="zoom">
                <button id="zIn">+</button><button id="zOut">−</button><button id="zReset" title="Reset zoom">⟲</button>
            </div>
        </div>
    </div>

    <div class="overlay" id="overlay"><div class="modal" id="modal"></div></div>
    <div class="toast" id="toast"></div>

<script>
const state = {
    campaign:'', website:'',
    brand:{ name:'', desc:'', category:'', logos:[], voice:[], tone:'' },
    objectives:{ primary:'', promo:[], cta:[], guidelines:'', coreIdea:'', audience:'' },
    visual:'', services:[], platforms:[],
    image:null, copy:{ headline:'', primary:'', cta:'' }
};
const SERVICES = ['Image Ads','Video Ads','Carousel','Retargeting','Copywriting','A/B Testing'];
const PLATFORMS = ['Facebook','Instagram','Google','LinkedIn','TikTok','X'];
function esc(s){ return (s||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }

const page=document.getElementById('page'), stage=document.getElementById('stage'), wires=document.getElementById('wires');
const overlay=document.getElementById('overlay'), modal=document.getElementById('modal'), toast=document.getElementById('toast');
document.getElementById('menuToggle').addEventListener('click',()=>document.getElementById('sidebar').classList.toggle('collapsed'));
function showToast(t){ toast.textContent=t; toast.style.display='block'; setTimeout(()=>toast.style.display='none',2600); }

/* ---------- completion ---------- */
function done(n){ switch(n){
    case 'brand': return state.brand.name.trim()!=='';
    case 'objectives': return state.objectives.primary.trim()!=='';
    case 'visuals': return true;
    case 'services': return state.services.length>0;
    case 'platforms': return state.platforms.length>0;
    case 'image': return !!state.image;
    case 'text': return state.copy.headline!=='';
    case 'prepare': return !!state.image && state.copy.headline!=='';
    case 'post': return false;
} return false; }

function setDesc(n,html){ const d=document.querySelector('#n-'+n+' [data-desc]'); if(d) d.innerHTML=html; }
function refresh(){
    ['brand','objectives','visuals','services','platforms','image','text','prepare','post'].forEach(n=>{
        const el=document.getElementById('n-'+n); if(el) el.classList.toggle('done',done(n));
    });
    setDesc('brand', state.brand.name ? esc(state.brand.name)+(state.brand.category?' · '+esc(state.brand.category):'') : 'Start by creating a creative campaign');
    setDesc('objectives', state.objectives.primary ? esc(state.objectives.primary) : 'Define the key objectives');
    setDesc('visuals', state.visual ? esc(state.visual) : 'Add visual direction (optional)');
    setDesc('services', state.services.length ? state.services.join(', ') : 'Select services for your campaign');
    setDesc('platforms', state.platforms.length ? state.platforms.join(', ') : 'Select platforms for your campaign');
    const ready=done('prepare') && state.platforms.length>0;
    document.getElementById('postState').innerHTML = ready ? '<span style="color:var(--ok)">Ready to publish →</span>' : 'Complete the steps to enable';
    drawWires();
}

/* ---------- wires: solid green when source done, dotted to next ---------- */
const LINKS = [['n-brand','n-objectives','brand'],['n-objectives','n-visuals','objectives'],
    ['n-visuals','n-platforms','visuals'],['n-platforms','n-services','platforms'],['n-services','grp','services'],
    ['n-image','n-prepare','image'],['n-text','n-prepare','text'],['n-prepare','n-post','prepare']];
function box(el){ const g=document.getElementById('grp'); let x=el.offsetLeft,y=el.offsetTop,w=el.offsetWidth,h=el.offsetHeight;
    if(el.closest('.group') && el.id!=='grp'){ x+=g.offsetLeft; y+=g.offsetTop; } return {x,y,w,h}; }
function drawWires(){
    let dDone='',dPend='';
    LINKS.forEach(([a,b,src])=>{
        const ea=document.getElementById(a),eb=document.getElementById(b); if(!ea||!eb) return;
        const A=box(ea),B=box(eb), x1=A.x+A.w,y1=A.y+A.h/2,x2=B.x,y2=B.y+B.h/2,dx=Math.max(40,(x2-x1)/2);
        const seg=`M ${x1} ${y1} C ${x1+dx} ${y1}, ${x2-dx} ${y2}, ${x2} ${y2} `;
        if(done(src)) dDone+=seg; else dPend+=seg;
    });
    wires.innerHTML=(dPend?`<path class="pending" d="${dPend}"></path>`:'')+(dDone?`<path class="done" d="${dDone}"></path>`:'');
}

/* ---------- modal ---------- */
function openModal(html,sm){ modal.className='modal'+(sm?' sm':''); modal.innerHTML=html; overlay.classList.add('show'); }
function closeModal(){ overlay.classList.remove('show'); }
overlay.addEventListener('click',e=>{ if(e.target===overlay) closeModal(); });

/* tag field helper */
function tagField(id, tags, suggestions, placeholder){
    return `<div class="tagwrap" id="${id}"><div class="tagbox"><div class="tags"></div>`+
        `<input class="taginput" placeholder="${esc(placeholder||'Type and press Enter')}"></div>`+
        (suggestions&&suggestions.length?`<div class="suggs">${suggestions.map(s=>`<span class="sugg" data-v="${esc(s)}">${esc(s)}</span>`).join('')}</div>`:'')+`</div>`;
}
function initTags(id, initial){
    const wrap=document.getElementById(id), tagsEl=wrap.querySelector('.tags'), input=wrap.querySelector('.taginput');
    function add(v){ v=(v||'').trim(); if(!v) return; if([...tagsEl.querySelectorAll('.tag')].some(t=>t.dataset.v===v)) return;
        const c=document.createElement('span'); c.className='tag'; c.dataset.v=v; c.innerHTML=esc(v)+' <b>×</b>';
        c.querySelector('b').onclick=()=>c.remove(); tagsEl.appendChild(c); }
    (initial||[]).forEach(add);
    input.addEventListener('keydown',e=>{ if(e.key==='Enter'){ e.preventDefault(); add(input.value); input.value=''; }});
    wrap.querySelectorAll('.sugg').forEach(s=>s.addEventListener('click',()=>add(s.dataset.v)));
    return { get(){ return [...tagsEl.querySelectorAll('.tag')].map(t=>t.dataset.v); } };
}

/* ---------- editors ---------- */
const editors = {
    brand(){
        openModal(`<button class="x" onclick="closeModal()">✕</button><h3>Brand Information</h3>
            <div class="fld"><label>Brand Name <span class="req">*</span></label><input id="b-name" value="${esc(state.brand.name)}" placeholder="e.g. Divine Talk"></div>
            <div class="fld"><label>Brand Description <span class="req">*</span></label><textarea id="b-desc" placeholder="What does the brand do / stand for?">${esc(state.brand.desc)}</textarea></div>
            <div class="grid2">
                <div class="fld"><label>Brand Logos</label>
                    <button type="button" class="filebtn" id="b-logobtn">⤒ Choose file</button>
                    <input type="file" id="b-logo" accept="image/*" multiple hidden>
                    <div class="logos" id="b-logos"></div>
                </div>
                <div class="fld"><label>Category</label><input id="b-cat" value="${esc(state.brand.category)}" placeholder="e.g. Religion and Spirituality"></div>
            </div>
            <div class="sec-h">Brand Guidelines</div>
            <div class="grid2">
                <div class="fld"><label>Brand Voice <span class="req">*</span></label>${tagField('b-voice', state.brand.voice, ['spiritual','guiding','insightful','bold','friendly','premium'],'Add a voice…')}</div>
                <div class="fld"><label>Tone of Voice</label><input id="b-tone" value="${esc(state.brand.tone)}" placeholder="e.g. Supportive, knowledgeable"><div class="suggs"><span class="sugg" data-tone="Formal">Formal</span><span class="sugg" data-tone="Casual">Casual</span></div></div>
            </div>
            <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="b-save">Save &amp; Continue</button></div>`);
        // logos
        const prev=modal.querySelector('#b-logos');
        function drawLogos(){ prev.innerHTML=state.brand.logos.map((u,i)=>`<div class="logo"><img src="${u}"><span class="rm" data-i="${i}">✕</span></div>`).join('');
            prev.querySelectorAll('.rm').forEach(r=>r.onclick=()=>{ state.brand.logos.splice(+r.dataset.i,1); drawLogos(); }); }
        drawLogos();
        modal.querySelector('#b-logobtn').onclick=()=>modal.querySelector('#b-logo').click();
        modal.querySelector('#b-logo').onchange=function(){ [...this.files].forEach(f=>state.brand.logos.push(URL.createObjectURL(f))); drawLogos(); };
        const voice=initTags('b-voice', state.brand.voice);
        modal.querySelectorAll('.sugg[data-tone]').forEach(s=>s.onclick=()=>{ modal.querySelector('#b-tone').value=s.dataset.tone; });
        modal.querySelector('#b-save').onclick=()=>{
            state.brand.name=modal.querySelector('#b-name').value.trim();
            state.brand.desc=modal.querySelector('#b-desc').value.trim();
            state.brand.category=modal.querySelector('#b-cat').value.trim();
            state.brand.tone=modal.querySelector('#b-tone').value.trim();
            state.brand.voice=voice.get();
            closeModal(); refresh();
        };
    },
    objectives(){
        openModal(`<button class="x" onclick="closeModal()">✕</button><h3>Campaign Objectives</h3>
            <div class="fld"><label>Primary Objective <span class="req">*</span></label><input id="o-prim" value="${esc(state.objectives.primary)}" placeholder="e.g. Drive consultations and bookings"></div>
            <div class="fld"><label>Promotional Details</label>${tagField('o-promo', state.objectives.promo, ['30% off','$50.00','Free shipping','Limited time offer'],'Add a promo…')}</div>
            <div class="fld"><label>Call To Action</label>${tagField('o-cta', state.objectives.cta, ['Shop Now','Learn More','Sign Up','Buy Now','Install Now'],'Add a CTA…')}</div>
            <div class="grid2">
                <div class="fld"><label>Additional Guidelines</label><input id="o-guide" value="${esc(state.objectives.guidelines)}" placeholder="e.g. Should convey trust"></div>
                <div class="fld"><label>Core Idea</label><input id="o-core" value="${esc(state.objectives.coreIdea)}" placeholder="e.g. Empowering with astrology"></div>
            </div>
            <div class="fld"><label>Target Audience <span class="req">*</span></label><input id="o-aud" value="${esc(state.objectives.audience)}" placeholder="e.g. Adults 25-45 interested in spirituality"></div>
            <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="o-save">Save &amp; Continue</button></div>`);
        const promo=initTags('o-promo', state.objectives.promo), cta=initTags('o-cta', state.objectives.cta);
        modal.querySelector('#o-save').onclick=()=>{
            state.objectives.primary=modal.querySelector('#o-prim').value.trim();
            state.objectives.guidelines=modal.querySelector('#o-guide').value.trim();
            state.objectives.coreIdea=modal.querySelector('#o-core').value.trim();
            state.objectives.audience=modal.querySelector('#o-aud').value.trim();
            state.objectives.promo=promo.get(); state.objectives.cta=cta.get();
            closeModal(); refresh();
        };
    },
    visuals(){
        openModal(`<button class="x" onclick="closeModal()">✕</button><h3>Key Visuals</h3><p class="sub">Guide the look of the creative (optional).</p>
            <div class="fld"><label>Visual direction</label><textarea id="v-dir" placeholder="e.g. warm tones, cozy, minimal, product close-up">${esc(state.visual)}</textarea></div>
            <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="v-save">Save &amp; Continue</button></div>`,true);
        modal.querySelector('#v-save').onclick=()=>{ state.visual=modal.querySelector('#v-dir').value.trim(); closeModal(); refresh(); };
    },
    services(){ pickModal('Services','Pick what this campaign includes.',SERVICES,state.services,v=>{state.services=v;}); },
    platforms(){ pickModal('Platforms','Where will this ad run?',PLATFORMS,state.platforms,v=>{state.platforms=v;}); },
    post(){ postPopup(); }
};
function pickModal(title,sub,list,sel,save){
    openModal(`<button class="x" onclick="closeModal()">✕</button><h3>${esc(title)}</h3><p class="sub">${esc(sub)}</p>
        <div class="suggs">${list.map(x=>`<span class="sugg ${sel.includes(x)?'on':''}" data-v="${esc(x)}" style="${sel.includes(x)?'border-color:var(--accent);color:var(--accent);font-weight:700;background:rgba(124,58,237,.10)':''}">${esc(x)}</span>`).join('')}</div>
        <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="p-save">Save &amp; Continue</button></div>`,true);
    modal.querySelectorAll('.sugg').forEach(s=>s.onclick=function(){ const on=this.style.color!==''; if(on){ this.style.cssText=''; } else { this.style.cssText='border-color:var(--accent);color:var(--accent);font-weight:700;background:rgba(124,58,237,.10)'; } });
    modal.querySelector('#p-save').onclick=()=>{ const picked=[...modal.querySelectorAll('.sugg')].filter(s=>s.style.color!=='').map(s=>s.dataset.v); save(picked); closeModal(); refresh(); };
}

/* ---------- start campaign ---------- */
function startModal(){
    openModal(`<button class="x" onclick="closeStart()">✕</button><h3 class="accent">Start — Create Campaign</h3><p class="sub">Give your campaign a name to get started.</p>
        <div class="fld"><label>Campaign Name <span class="req">*</span></label><input id="s-name" value="${esc(state.campaign)}" placeholder="Enter your creative campaign name"></div>
        <div class="fld"><label>Website URL</label><input id="s-url" value="${esc(state.website)}" placeholder="https://example.com (optional)"></div>
        <div class="mrow"><button class="mbtn ghost" onclick="closeStart()">Cancel</button><button class="mbtn primary" id="s-go">Start Campaign</button></div>`,true);
    modal.querySelector('#s-go').onclick=()=>{
        const n=modal.querySelector('#s-name').value.trim();
        if(!n){ showToast('Enter a campaign name.'); return; }
        state.campaign=n; state.website=modal.querySelector('#s-url').value.trim();
        document.getElementById('factoryTitle').textContent='Ad Factory · '+n;
        page.classList.remove('locked'); closeModal(); refresh();
    };
}
function closeStart(){ if(!state.campaign){ showToast('Start a campaign to begin.'); return; } closeModal(); }
document.getElementById('newCampaign').addEventListener('click', startModal);

/* ---------- movable nodes (drag vs click) ---------- */
let zoom=1;
function makeMovable(el, handle){
    const h=handle||el; let sx,sy,ox,oy,drag=false,moved=false;
    h.addEventListener('pointerdown',e=>{
        if(e.target.closest('input,textarea,button,.genbtn,.sugg,.tag')) return;
        drag=true; moved=false; sx=e.clientX; sy=e.clientY; ox=el.offsetLeft; oy=el.offsetTop;
        el.classList.add('dragging'); h.setPointerCapture(e.pointerId);
    });
    h.addEventListener('pointermove',e=>{
        if(!drag) return; const dx=e.clientX-sx, dy=e.clientY-sy;
        if(Math.abs(dx)+Math.abs(dy)>5) moved=true;
        if(moved){ el.style.left=Math.max(0,ox+dx/zoom)+'px'; el.style.top=Math.max(0,oy+dy/zoom)+'px'; drawWires(); }
    });
    h.addEventListener('pointerup',e=>{
        drag=false; el.classList.remove('dragging'); try{h.releasePointerCapture(e.pointerId);}catch(_){}
        if(!moved){ const k=el.dataset.node; if(k&&editors[k]) editors[k](); }
    });
}
document.querySelectorAll('.node[data-node]').forEach(n=>makeMovable(n));
makeMovable(document.getElementById('grp'), document.getElementById('grpHandle'));

/* ---------- generation ---------- */
function brandBundle(){ return {
    brand: state.brand.name || state.campaign,
    objective: [state.objectives.primary, state.objectives.coreIdea, state.objectives.audience].filter(Boolean).join('. '),
    visual: [state.visual, state.brand.voice.length?('Voice: '+state.brand.voice.join(', ')):'', state.brand.tone?('Tone: '+state.brand.tone):''].filter(Boolean).join('. '),
    platforms: state.platforms.join(','), services: state.services.join(',')
}; }
function animateBar(id){ const f=document.getElementById(id); let w=8; f.style.width='8%';
    const t=setInterval(()=>{ w=Math.min(90,w+Math.random()*12); f.style.width=w+'%'; },400); return ()=>{ clearInterval(t); f.style.width='100%'; }; }
document.getElementById('gen-image').addEventListener('click',function(){
    if(!state.brand.name && !state.objectives.primary){ showToast('Fill Brand Info & Objectives first.'); return; }
    this.disabled=true; this.textContent='Generating…'; const stop=animateBar('bar-image'); const b=brandBundle();
    fetch('ad_generate.php',{method:'POST',credentials:'same-origin',body:new URLSearchParams(Object.assign({type:'image'},b))}).then(r=>r.json()).then(d=>{
        this.disabled=false;
        if(!d.ok){ this.textContent='Generate images'; document.getElementById('bar-image').style.width='0'; showToast('⚠ '+(d.error||'Failed')); return; }
        state.image=d.image; stop(); this.textContent='Regenerate image'; refresh();
    }).catch(()=>{ this.disabled=false; this.textContent='Generate images'; showToast('Network error'); });
});
document.getElementById('gen-text').addEventListener('click',function(){
    if(!state.brand.name && !state.objectives.primary){ showToast('Fill Brand Info & Objectives first.'); return; }
    this.disabled=true; this.textContent='Writing…'; const stop=animateBar('bar-text'); const b=brandBundle();
    fetch('ad_generate.php',{method:'POST',credentials:'same-origin',body:new URLSearchParams(Object.assign({type:'copy'},b))}).then(r=>r.json()).then(d=>{
        this.disabled=false;
        if(!d.ok){ this.textContent='Generate ad copy'; document.getElementById('bar-text').style.width='0'; showToast('⚠ '+(d.error||'Failed')); return; }
        state.copy={headline:d.headline,primary:d.primary,cta:d.cta}; stop(); this.textContent='Rewrite ad copy'; refresh();
    }).catch(()=>{ this.disabled=false; this.textContent='Generate ad copy'; showToast('Network error'); });
});

/* ---------- post popup ---------- */
function postPopup(){
    if(!(done('prepare') && state.platforms.length)){ showToast('Generate image, copy and pick platforms first.'); return; }
    const cta=state.objectives.cta[0]||state.copy.cta||'Learn more';
    openModal(`<button class="x" onclick="closeModal()">✕</button><h3>Publish your ad</h3><p class="sub">Review the finished creative, then post it.</p>
        <div class="creative">${state.image?`<img src="${esc(state.image)}">`:''}<div class="cbody">
            <div class="chead">${esc(state.copy.headline)}</div><div class="cprim">${esc(state.copy.primary)}</div>
            <span class="ccta">${esc(cta)}</span></div></div>
        <div class="fld"><label>Posting to</label><div class="plats">${state.platforms.map(p=>`<span class="plat">${esc(p)}</span>`).join('')}</div></div>
        <div class="mrow"><button class="mbtn ghost" onclick="closeModal()">Cancel</button><button class="mbtn primary" id="m-post">🚀 Post ad now</button></div>`,true);
    modal.querySelector('#m-post').onclick=function(){
        this.disabled=true; this.textContent='Publishing…';
        fetch('post_ad.php',{method:'POST',credentials:'same-origin',body:new URLSearchParams({
            brand:state.brand.name||state.campaign, objective:state.objectives.primary, platforms:state.platforms.join(','),
            services:state.services.join(','), image:state.image||'', headline:state.copy.headline, primary:state.copy.primary, cta:cta
        })}).then(r=>r.json()).then(d=>{
            if(!d.ok){ this.disabled=false; this.textContent='🚀 Post ad now'; showToast('⚠ '+(d.error||'Failed')); return; }
            openModal(`<div class="success"><div class="big">🎉</div><h3>Ad published!</h3>
                <p class="sub">Posted to ${esc((d.posted||[]).join(', ')||'your platforms')}. Ad #${d.id} saved.</p>
                <div class="mrow" style="justify-content:center"><button class="mbtn primary" onclick="closeModal()">Done</button></div></div>`,true);
        }).catch(()=>{ this.disabled=false; this.textContent='🚀 Post ad now'; showToast('Network error'); });
    };
}

/* ---------- reset + zoom ---------- */
document.getElementById('resetBtn').addEventListener('click',()=>{
    state.brand={name:'',desc:'',category:'',logos:[],voice:[],tone:''};
    state.objectives={primary:'',promo:[],cta:[],guidelines:'',coreIdea:'',audience:''};
    state.visual=''; state.services=[]; state.platforms=[]; state.image=null; state.copy={headline:'',primary:'',cta:''};
    document.getElementById('bar-image').style.width='0'; document.getElementById('bar-text').style.width='0';
    document.getElementById('gen-image').textContent='Generate images'; document.getElementById('gen-text').textContent='Generate ad copy';
    refresh();
});
function applyZoom(){ stage.style.transform='scale('+zoom+')'; }
function setZoom(z){ zoom=Math.min(1.5,Math.max(0.5,z)); applyZoom(); }
document.getElementById('zIn').onclick=()=>setZoom(zoom+0.1);
document.getElementById('zOut').onclick=()=>setZoom(zoom-0.1);
document.getElementById('zReset').onclick=()=>setZoom(1);
document.getElementById('viewport').addEventListener('wheel',e=>{ if(e.ctrlKey||e.metaKey){ e.preventDefault(); setZoom(zoom+(e.deltaY<0?0.1:-0.1)); } },{passive:false});

refresh();
startModal();   // show "Create Campaign" first
</script>
<?php include __DIR__ . '/chat_widget.php'; ?>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
