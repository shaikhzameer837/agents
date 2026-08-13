<?php
// theme.php — shared dark/light theme layer for the whole app.
// Include once, just before the closing body tag on every page.
// Provides: purple/dark-blue gradient dark mode (default), a light-mode toggle
// (top-right), a smaller global font size, and outline icons for the sidebar.
?>
<style id="ah-theme">
  /* ---- Dark theme (default) ---------------------------------------- */
  :root{
    --bg:#0e0b1e;
    --sidebar:rgba(20,16,42,.72);
    --sidebar-hover:rgba(139,92,246,.16);
    --accent:#8b5cf6; --accent-hover:#7c3aed; --link:#a78bfa;
    --card:rgba(28,24,54,.55);
    --text:#e9e7f7; --muted:#a29fc4;
    --border:rgba(139,92,246,.20);
    --hover:rgba(139,92,246,.10);
    --pill-bg:rgba(139,92,246,.18); --pill-text:#c4b5fd;
    --success-bg:rgba(16,185,129,.14); --success-border:rgba(16,185,129,.40); --success-text:#6ee7b7;
    --error-bg:rgba(239,68,68,.14); --error-border:rgba(239,68,68,.40); --error-text:#fca5a5;
    --input-bg:rgba(15,12,32,.60); --input-border:rgba(139,92,246,.28);
    --edit-bg:rgba(139,92,246,.18); --edit-text:#c4b5fd;
    --del-bg:rgba(239,68,68,.16); --del-text:#fca5a5;
    --shadow:0 10px 34px rgba(0,0,0,.38);
    --chat-panel:rgba(24,20,48,.98); --chat-feed:#120f26; --msg-bot-bg:rgba(40,35,72,.92); --code-bg:#0a0716;
    --body-grad:
      radial-gradient(1200px 620px at 12% -12%, rgba(124,58,237,.30), transparent 60%),
      radial-gradient(1000px 520px at 100% 0%, rgba(37,99,235,.22), transparent 55%),
      linear-gradient(160deg,#0b0918 0%,#0e0b20 48%,#160b30 100%);
  }
  /* ---- Light theme (toggled) --------------------------------------- */
  html[data-theme="light"]{
    --bg:#f4f2fb;
    --sidebar:#211a40;                 /* keep sidebar deep so its light nav text stays readable */
    --sidebar-hover:rgba(255,255,255,.10);
    --accent:#7c3aed; --accent-hover:#6d28d9; --link:#6d28d9;
    --card:#ffffff;
    --text:#1f2333; --muted:#6b7280;
    --border:#e7e3f5;
    --hover:#f6f3fe;
    --pill-bg:#efe9ff; --pill-text:#6d28d9;
    --success-bg:#ecfdf5; --success-border:#a7f3d0; --success-text:#065f46;
    --error-bg:#fef2f2; --error-border:#fecaca; --error-text:#b91c1c;
    --input-bg:#ffffff; --input-border:#e2e0ef;
    --edit-bg:#efe9ff; --edit-text:#6d28d9;
    --del-bg:#fee2e2; --del-text:#b91c1c;
    --shadow:0 8px 26px rgba(80,60,160,.10);
    --chat-panel:#ffffff; --chat-feed:#f7f6fc; --msg-bot-bg:#ffffff; --code-bg:#0f172a;
    --body-grad:linear-gradient(150deg,#f7f5fe 0%,#eef1fb 55%,#f3ecfd 100%);
  }

  /* ---- Global type: a touch smaller everywhere --------------------- */
  html{ font-size:14px; }

  /* ---- Base surfaces ----------------------------------------------- */
  body{ background:var(--body-grad) !important; background-attachment:fixed !important; color:var(--text) !important; }

  .sidebar{ background:var(--sidebar) !important; -webkit-backdrop-filter:blur(14px); backdrop-filter:blur(14px); border-right:1px solid var(--border); }
  .sidebar .brand{ color:#fff !important; display:flex; align-items:center; gap:10px; }
  .sidebar nav a{ color:rgba(233,231,247,.72) !important; display:flex !important; align-items:center; gap:11px; }
  .sidebar nav a:hover, .sidebar nav a.active{ background:var(--sidebar-hover) !important; color:#fff !important; border-left-color:var(--accent) !important; }
  .sidebar .user{ color:rgba(233,231,247,.60) !important; border-top-color:rgba(255,255,255,.08) !important; }
  .sidebar .user a{ color:#fca5a5 !important; }
  .ah-ico{ width:30px; height:30px; padding:6px; border-radius:50%; background:rgba(255,255,255,.08); box-sizing:border-box; flex-shrink:0; stroke:currentColor; fill:none; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; transition:background .15s; }
  .sidebar nav a:hover .ah-ico, .sidebar nav a.active .ah-ico{ background:rgba(139,92,246,.30); }
  .sidebar .brand .ah-ico{ background:linear-gradient(135deg,var(--accent),#7c3aed); color:#fff; }

  /* Round every avatar / icon badge into a circle */
  .avatar, .avatar-img, .avatar-wrap .cam, .av, .mini-av, .mini-av.letter, .r-av,
  .conn-badge, .oc-badge, .oc-ava, .pv-avatar, .node .av, .agent-chip .av,
  .agent-head .avatar, .step .av { border-radius:50% !important; }

  .topbar{ background:var(--card) !important; -webkit-backdrop-filter:blur(12px); backdrop-filter:blur(12px); border-bottom:1px solid var(--border) !important; padding-right:66px !important; }
  .topbar h1{ color:var(--text) !important; }
  .hamburger span{ background:var(--text) !important; }
  .hamburger:hover{ background:var(--hover) !important; }

  .card{ background:var(--card) !important; border:1px solid var(--border) !important; box-shadow:var(--shadow) !important; -webkit-backdrop-filter:blur(16px); backdrop-filter:blur(16px); }
  .card h1,.card h2,.card h3{ color:var(--text) !important; }
  .sub,p.sub,.muted{ color:var(--muted) !important; }

  /* ---- Tables ------------------------------------------------------ */
  th{ color:var(--muted) !important; }
  th,td{ border-bottom:1px solid var(--border) !important; }
  tbody tr:hover{ background:var(--hover) !important; }
  td.name{ color:var(--link) !important; }

  /* ---- Chips, badges, alerts -------------------------------------- */
  .pill{ background:var(--pill-bg) !important; color:var(--pill-text) !important; }
  .alert.success{ background:var(--success-bg) !important; border-color:var(--success-border) !important; color:var(--success-text) !important; }
  .alert.error{ background:var(--error-bg) !important; border-color:var(--error-border) !important; color:var(--error-text) !important; }
  .act.edit{ background:var(--edit-bg) !important; color:var(--edit-text) !important; }
  .act.del{ background:var(--del-bg) !important; color:var(--del-text) !important; }

  /* ---- Form controls ---------------------------------------------- */
  input,select,textarea{ background:var(--input-bg) !important; color:var(--text) !important; border-color:var(--input-border) !important; }
  input::placeholder,textarea::placeholder{ color:var(--muted) !important; opacity:.8; }
  select option{ background:#1b1636; color:#fff; }
  html[data-theme="light"] select option{ background:#fff; color:#1f2333; }

  /* ---- Primary buttons -------------------------------------------- */
  .btn{ background:linear-gradient(135deg,var(--accent),var(--accent-hover)) !important; color:#fff !important; border:none !important; box-shadow:0 6px 18px rgba(124,58,237,.35); }
  .btn:hover{ filter:brightness(1.08); }
  .btn:disabled{ filter:grayscale(.4) brightness(.8); box-shadow:none; }

  /* ---- Agent-detail: tabs, permission tiles, timeline, training --- */
  .perm-item{ border-color:var(--border) !important; }
  .perm-item:hover{ background:var(--hover) !important; }
  .perm-item span{ color:var(--text) !important; }
  .btn.ghost{ background:var(--hover) !important; color:var(--text) !important; }
  .tabs{ border-bottom-color:var(--border) !important; }
  .tabs button{ color:var(--muted) !important; }
  .tabs button.active{ color:var(--link) !important; border-bottom-color:var(--link) !important; }
  .field label{ color:var(--text) !important; }
  .timeline-card{ background:var(--card) !important; border-color:var(--border) !important; box-shadow:var(--shadow) !important; }
  .tl-detail{ background:var(--input-bg) !important; color:var(--text) !important; border-color:var(--border) !important; }
  .tl li::before{ border-color:var(--card) !important; }
  .chat{ background:var(--chat-feed) !important; border-color:var(--border) !important; }
  .chat .empty{ color:var(--muted) !important; }
  .bubble.bot{ background:var(--msg-bot-bg) !important; color:var(--text) !important; border-color:var(--border) !important; }
  .bubble.user{ background:var(--pill-bg) !important; color:var(--text) !important; }

  /* ---- Master AI chat widget -------------------------------------- */
  #oc-root{ --oc-accent:#7c3aed !important; --oc-accent2:#a855f7 !important; }
  #oc-root.oc-open #oc-panel{ background:var(--chat-panel) !important; border-color:var(--border) !important; color:var(--text) !important; }
  #oc-feed{ background:var(--chat-feed) !important; }
  .oc-msg.assistant{ background:var(--msg-bot-bg) !important; color:var(--text) !important; border-color:var(--border) !important; }
  .oc-empty{ color:var(--muted) !important; }
  #oc-form{ background:var(--chat-panel) !important; border-top-color:var(--border) !important; }
  #oc-input{ background:var(--input-bg) !important; color:var(--text) !important; border-color:var(--input-border) !important; }
  #oc-mic{ background:var(--input-bg) !important; border-color:var(--input-border) !important; color:var(--muted) !important; }
  #oc-mic:hover{ color:var(--link) !important; border-color:var(--accent) !important; }
  #oc-mic.listening{ color:#fff !important; }
  #oc-mic-hint{ color:var(--muted) !important; }
  .oc-link{ color:var(--link) !important; }
  .oc-code{ background:rgba(139,92,246,.18) !important; color:var(--link) !important; }
  .oc-table th{ background:rgba(139,92,246,.12) !important; }
  .oc-table th, .oc-table td{ border-color:var(--border) !important; }
  .oc-chart{ background:var(--input-bg) !important; border-color:var(--border) !important; }
  .oc-bar-track{ background:rgba(255,255,255,.10) !important; }
  .oc-bar-lb, .oc-bar-val, .oc-chart-t{ color:var(--text) !important; }
  .oc-confirm{ background:var(--chat-panel) !important; border-color:var(--border) !important; }
  .oc-img{ border-color:var(--border) !important; }

  /* ---- Theme toggle (top-right) ----------------------------------- */
  #ah-theme-toggle{
    position:fixed; top:12px; right:16px; z-index:10000;
    width:38px; height:38px; border-radius:11px; cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    color:var(--text);
    background:var(--card); border:1px solid var(--border);
    -webkit-backdrop-filter:blur(12px); backdrop-filter:blur(12px);
    box-shadow:var(--shadow); transition:transform .12s, filter .12s;
  }
  #ah-theme-toggle:hover{ transform:translateY(-1px); filter:brightness(1.1); }
  #ah-theme-toggle svg{ width:19px; height:19px; stroke:currentColor; fill:none; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
  #ah-theme-toggle .ah-moon{ display:none; }
  html[data-theme="light"] #ah-theme-toggle .ah-moon{ display:block; }
  html[data-theme="light"] #ah-theme-toggle .ah-sun{ display:none; }

  /* Login page (no sidebar): make its card glassy too */
  .login-card{ background:var(--card) !important; border:1px solid var(--border); box-shadow:var(--shadow) !important; -webkit-backdrop-filter:blur(16px); backdrop-filter:blur(16px); }
  .login-card h1{ color:var(--text) !important; }
  .login-card .brand{ display:flex; align-items:center; justify-content:center; gap:10px; color:var(--text); }
  .login-card label{ color:var(--muted) !important; }
  .login-card .error{ background:var(--error-bg) !important; border-color:var(--error-border) !important; color:var(--error-text) !important; }
  .login-card button{ background:linear-gradient(135deg,var(--accent),var(--accent-hover)) !important; }
</style>

<button id="ah-theme-toggle" type="button" title="Toggle light / dark" aria-label="Toggle light or dark mode">
  <svg class="ah-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><line x1="12" y1="2" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="22"/><line x1="4.2" y1="4.2" x2="5.6" y2="5.6"/><line x1="18.4" y1="18.4" x2="19.8" y2="19.8"/><line x1="2" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="22" y2="12"/><line x1="4.2" y1="19.8" x2="5.6" y2="18.4"/><line x1="18.4" y1="5.6" x2="19.8" y2="4.2"/></svg>
  <svg class="ah-moon" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
</button>

<script>
(function () {
  var root = document.documentElement;

  /* --- Apply saved theme (default = dark) --- */
  try {
    if (localStorage.getItem('ah-theme') === 'light') root.setAttribute('data-theme', 'light');
  } catch (e) {}

  var toggle = document.getElementById('ah-theme-toggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var light = root.getAttribute('data-theme') === 'light';
      if (light) { root.removeAttribute('data-theme'); safeSet('dark'); }
      else       { root.setAttribute('data-theme', 'light'); safeSet('light'); }
    });
  }
  function safeSet(v) { try { localStorage.setItem('ah-theme', v); } catch (e) {} }

  /* --- Outline icons: replace sidebar emoji with stroke SVGs --- */
  var NS = 'http://www.w3.org/2000/svg';
  function svg(paths) {
    var s = '<svg class="ah-ico" viewBox="0 0 24 24" aria-hidden="true">' + paths + '</svg>';
    return s;
  }
  var ICONS = {
    'create_agent.php': svg('<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>'),
    'agents.php':       svg('<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'),
    'create_task.php':  svg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="12" x2="12" y2="18"/><line x1="9" y1="15" x2="15" y2="15"/>'),
    'ad_factory.php':   svg('<path d="M2 20h20"/><path d="M4 20V9l5 3V9l5 3V5l6 4v11"/>'),
    'process.php':      svg('<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>'),
    'departments.php':  svg('<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><line x1="9" y1="9" x2="9" y2="9.01"/><line x1="15" y1="9" x2="15" y2="9.01"/><line x1="9" y1="13" x2="9" y2="13.01"/><line x1="15" y1="13" x2="15" y2="13.01"/>'),
    'playground.php':   svg('<path d="M9 3h6"/><path d="M10 3v6l-5 9a2 2 0 0 0 1.8 3h10.4a2 2 0 0 0 1.8-3l-5-9V3"/><line x1="7.5" y1="15" x2="16.5" y2="15"/>'),
    'tasks.php':        svg('<rect x="8" y="3" width="8" height="4" rx="1"/><path d="M9 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/>'),
    'activity.php':     svg('<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>'),
    'history.php':      svg('<path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/>'),
    'schedule.php':     svg('<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2"/><path d="M5 3 2 6"/><path d="M22 6l-3-3"/>'),
    'users.php':        svg('<path d="M15 7a4 4 0 1 0-4 4"/><circle cx="11" cy="7" r="0.01"/><path d="M12.5 11.5 21 3"/><path d="M18 6l3 3"/><path d="M15 9l2 2"/>'),
    'golden_rules.php': svg('<polygon points="12 2 15.1 8.6 22 9.3 17 14 18.2 21 12 17.6 5.8 21 7 14 2 9.3 8.9 8.6 12 2"/>')
  };
  var BRAND = svg('<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>');

  document.querySelectorAll('.sidebar nav a').forEach(function (a) {
    var href = (a.getAttribute('href') || '').split('/').pop();
    var ic = ICONS[href];
    if (!ic) return;
    a.innerHTML = a.innerHTML.replace(/^\s*[^\w<]+\s*/, '');  // strip leading emoji
    a.insertAdjacentHTML('afterbegin', ic + ' ');
  });
  document.querySelectorAll('.sidebar .brand, .login-card .brand').forEach(function (b) {
    b.innerHTML = b.innerHTML.replace(/^\s*[^\w<]+\s*/, '');
    b.insertAdjacentHTML('afterbegin', BRAND + ' ');
  });
})();
</script>
