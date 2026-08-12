<?php
// chat_widget.php — Master AI orchestrator chat popup (ADMIN ONLY). Include before </body>.
if ((int) ($_SESSION['role'] ?? 0) !== 1) { return; }   // only admins get the Master AI
?>
<div id="oc-root">
  <button id="oc-launch" title="Master AI" aria-label="Open Master AI chat">
    <span class="oc-launch-ico">💬</span>
    <span class="oc-launch-txt">Master&nbsp;AI</span>
  </button>

  <div id="oc-panel" role="dialog" aria-label="Master AI chat">
    <div class="oc-head">
      <div class="oc-head-l">
        <div class="oc-badge">🤖</div>
        <div>
          <div class="oc-title">Master&nbsp;AI</div>
          <div class="oc-sub">I assign the right agent &amp; remember our chat.</div>
        </div>
      </div>
      <div class="oc-head-r">
        <button id="oc-expand" title="Expand / shrink" aria-label="Expand">⤢</button>
        <button id="oc-min" title="Minimize" aria-label="Minimize">—</button>
      </div>
    </div>

    <div id="oc-pending"></div>
    <div id="oc-feed"><div class="oc-empty">👋 Ask me to get something done — I’ll pick the best agent and keep track of what we’ve done.</div></div>

    <form id="oc-form">
      <textarea id="oc-input" rows="1" placeholder="Ask Master AI to do a task…  (Enter to send, Shift+Enter for newline)" required></textarea>
      <button type="submit" id="oc-send" aria-label="Send">➤</button>
    </form>
  </div>
</div>

<style>
  #oc-root { --oc-accent:#4f46e5; --oc-accent2:#7c3aed; }

  /* Launch pill */
  #oc-launch {
    position: fixed; right: 24px; bottom: 24px; z-index: 9998;
    display: flex; align-items: center; gap: 10px;
    padding: 12px 20px 12px 16px; border: none; cursor: pointer;
    border-radius: 999px; color: #fff; font-weight: 700; font-size: .95rem;
    font-family: 'Segoe UI', Roboto, Arial, sans-serif;
    background: linear-gradient(135deg, var(--oc-accent), var(--oc-accent2));
    box-shadow: 0 10px 28px rgba(79,70,229,.45); transition: transform .12s;
  }
  #oc-launch:hover { transform: translateY(-2px); }
  .oc-launch-ico { font-size: 1.3rem; }

  /* Panel — hidden by default, shown only when root has .oc-open */
  #oc-panel { display: none; }
  #oc-root.oc-open #oc-panel {
    display: flex; flex-direction: column; overflow: hidden;
    position: fixed; right: 24px; bottom: 24px; z-index: 9999;
    width: 460px; max-width: calc(100vw - 32px);
    height: 680px; max-height: calc(100vh - 48px);
    background: #fff; border: 1px solid #e5e7eb; border-radius: 18px;
    box-shadow: 0 24px 60px rgba(0,0,0,.30);
    font-family: 'Segoe UI', Roboto, Arial, sans-serif;
  }
  #oc-root.oc-open #oc-launch { display: none; }

  /* Expanded (big) mode */
  #oc-root.oc-max.oc-open #oc-panel {
    width: min(960px, calc(100vw - 32px));
    height: calc(100vh - 40px);
    right: 20px; bottom: 20px;
  }

  .oc-head { background: linear-gradient(135deg, var(--oc-accent), var(--oc-accent2)); color:#fff; padding:15px 16px; display:flex; align-items:center; justify-content:space-between; }
  .oc-head-l { display:flex; align-items:center; gap:11px; }
  .oc-badge { width:38px; height:38px; border-radius:50%; background:rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:1.2rem; }
  .oc-title { font-weight:700; font-size:1.05rem; }
  .oc-sub { font-size:.76rem; opacity:.9; margin-top:1px; }
  .oc-head-r { display:flex; gap:4px; }
  .oc-head-r button { background:rgba(255,255,255,.15); border:none; color:#fff; width:32px; height:32px; border-radius:8px; font-size:1rem; cursor:pointer; line-height:1; }
  .oc-head-r button:hover { background:rgba(255,255,255,.3); }

  #oc-pending { padding: 0 14px; }
  .oc-approve-card { background:#fffbeb; border:1px solid #fbbf24; border-radius:12px; padding:12px 14px; margin-top:12px; font-size:.86rem; color:#92400e; }
  .oc-approve-card b { color:#78350f; }
  .oc-approve-card .oc-tables { display:inline-block; background:#fef3c7; border-radius:6px; padding:2px 8px; margin:3px 3px 0 0; font-size:.78rem; }
  .oc-approve-actions { margin-top:10px; display:flex; gap:8px; }
  .oc-btn { border:none; border-radius:8px; padding:7px 15px; font-size:.82rem; font-weight:600; cursor:pointer; }
  .oc-btn.approve { background:#16a34a; color:#fff; }
  .oc-btn.deny { background:#fee2e2; color:#b91c1c; }
  .oc-wait { color:#92400e; font-size:.8rem; margin-top:8px; }
  .oc-approve-card.oc-sql { background:#eef2ff; border-color:#818cf8; color:#3730a3; }
  .oc-sql-code { background:#0f172a; color:#e2e8f0; padding:9px 11px; border-radius:8px; margin:8px 0 0; font-size:.76rem; white-space:pre-wrap; word-break:break-word; max-height:150px; overflow:auto; font-family:ui-monospace,Consolas,monospace; }

  #oc-feed { flex:1; overflow-y:auto; padding:16px 14px; display:flex; flex-direction:column; gap:12px; background:#f9fafb; }
  .oc-empty { color:#9ca3af; font-size:.92rem; text-align:center; margin:auto; max-width:80%; line-height:1.5; }
  .oc-row { display:flex; align-items:flex-end; gap:9px; }
  .oc-row.user { justify-content:flex-end; }
  .oc-ava { width:30px; height:30px; flex-shrink:0; border-radius:50%; background:linear-gradient(135deg,var(--oc-accent),var(--oc-accent2)); color:#fff; display:flex; align-items:center; justify-content:center; font-size:.95rem; }
  .oc-msg { max-width:82%; padding:11px 15px; border-radius:16px; font-size:.94rem; line-height:1.5; white-space:pre-wrap; word-wrap:break-word; box-shadow:0 1px 2px rgba(0,0,0,.05); }
  .oc-msg.user { background:linear-gradient(135deg,var(--oc-accent),var(--oc-accent2)); color:#fff; border-bottom-right-radius:5px; }
  .oc-msg.assistant { background:#fff; color:#1f2937; border:1px solid #e5e7eb; border-bottom-left-radius:5px; }
  .oc-typing { align-self:flex-start; color:#6b7280; font-size:.85rem; font-style:italic; padding-left:40px; }

  #oc-form { display:flex; gap:9px; padding:12px 14px; border-top:1px solid #e5e7eb; background:#fff; }
  #oc-input { flex:1; resize:none; border:1px solid #e5e7eb; border-radius:12px; padding:11px 13px; font-size:.94rem; font-family:inherit; max-height:140px; }
  #oc-input:focus { outline:none; border-color:var(--oc-accent); box-shadow:0 0 0 3px rgba(79,70,229,.15); }
  #oc-send { border:none; background:linear-gradient(135deg,var(--oc-accent),var(--oc-accent2)); color:#fff; width:46px; border-radius:12px; font-size:1.15rem; cursor:pointer; }
  #oc-send:disabled { opacity:.55; cursor:not-allowed; }
</style>

<script>
(function () {
  const root   = document.getElementById('oc-root');
  const launch = document.getElementById('oc-launch');
  const minB   = document.getElementById('oc-min');
  const expB   = document.getElementById('oc-expand');
  const feed   = document.getElementById('oc-feed');
  const pend   = document.getElementById('oc-pending');
  const form   = document.getElementById('oc-form');
  const input  = document.getElementById('oc-input');
  const sendB  = document.getElementById('oc-send');
  let poll = null;

  function esc(s) {
    return (s || '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  }

  function render(data) {
    if (!data || !data.messages || data.messages.length === 0) {
      feed.innerHTML = '<div class="oc-empty">👋 Ask me to get something done — I’ll pick the best agent and keep track of what we’ve done.</div>';
    } else {
      feed.innerHTML = data.messages.map(m => {
        if (m.sender === 'user') {
          return `<div class="oc-row user"><div class="oc-msg user">${esc(m.body)}</div></div>`;
        }
        return `<div class="oc-row assistant"><div class="oc-ava">🤖</div><div class="oc-msg assistant">${esc(m.body)}</div></div>`;
      }).join('');
    }
    feed.scrollTop = feed.scrollHeight;

    let cards = '';
    // Agent table-permission approvals
    if (data && data.pending && data.pending.length) {
      cards += data.pending.map(t => {
        const tables = (t.needed_tables || []).map(x => `<span class="oc-tables">${esc(x)}</span>`).join(' ');
        const actions = data.isAdmin
          ? `<div class="oc-approve-actions">
               <button class="oc-btn approve" data-approve="${t.id}">Approve</button>
               <button class="oc-btn deny" data-deny="${t.id}">Deny</button>
             </div>`
          : `<div class="oc-wait">⏳ Waiting for an admin to approve.</div>`;
        return `<div class="oc-approve-card">
                  🔒 <b>${esc(t.agent_name || 'Agent')}</b> needs access to: ${tables}<br>
                  <span style="opacity:.8">Task: ${esc(t.task)}</span>
                  ${actions}
                </div>`;
      }).join('');
    }
    // Master AI database changes awaiting confirmation
    if (data && data.pendingSql && data.pendingSql.length) {
      cards += data.pendingSql.map(o => {
        return `<div class="oc-approve-card oc-sql">
                  🛠️ <b>Database change</b><br>
                  <span style="opacity:.85">${esc(o.description || '')}</span>
                  <pre class="oc-sql-code">${esc(o.query)}</pre>
                  <div class="oc-approve-actions">
                    <button class="oc-btn approve" data-run="${o.id}">Run</button>
                    <button class="oc-btn deny" data-cancel="${o.id}">Cancel</button>
                  </div>
                </div>`;
      }).join('');
    }
    pend.innerHTML = cards;
  }

  function load() {
    fetch('orchestrate.php?action=history', { credentials: 'same-origin' })
      .then(r => r.json()).then(render).catch(() => {});
  }

  function openPanel() {
    root.classList.add('oc-open');
    load();
    if (!poll) poll = setInterval(load, 6000);
    input.focus();
  }
  function minimizePanel() {
    root.classList.remove('oc-open');
    if (poll) { clearInterval(poll); poll = null; }
  }

  launch.addEventListener('click', openPanel);
  minB.addEventListener('click', minimizePanel);
  expB.addEventListener('click', () => root.classList.toggle('oc-max'));

  input.addEventListener('input', function () {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 140) + 'px';
  });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    const msg = input.value.trim();
    if (!msg) return;
    input.value = ''; input.style.height = 'auto';
    sendB.disabled = true;

    if (feed.querySelector('.oc-empty')) feed.innerHTML = '';
    feed.insertAdjacentHTML('beforeend', `<div class="oc-row user"><div class="oc-msg user">${esc(msg)}</div></div>`);
    feed.insertAdjacentHTML('beforeend', `<div class="oc-typing" id="oc-typing">Master AI is assigning an agent…</div>`);
    feed.scrollTop = feed.scrollHeight;

    const body = new URLSearchParams({ action: 'send', message: msg });
    fetch('orchestrate.php', { method: 'POST', credentials: 'same-origin', body })
      .then(r => r.json())
      .then(data => { render(data); sendB.disabled = false; input.focus(); })
      .catch(() => {
        const t = document.getElementById('oc-typing');
        if (t) t.textContent = 'Something went wrong. Try again.';
        sendB.disabled = false;
      });
  });

  pend.addEventListener('click', function (e) {
    const ap  = e.target.getAttribute('data-approve');
    const dn  = e.target.getAttribute('data-deny');
    const run = e.target.getAttribute('data-run');
    const can = e.target.getAttribute('data-cancel');

    if (ap || dn) {
      e.target.disabled = true;
      const body = new URLSearchParams({ task_id: ap || dn, decision: ap ? 'approve' : 'deny' });
      pend.insertAdjacentHTML('afterbegin', '<div class="oc-wait" style="padding:8px 14px 0">Working…</div>');
      fetch('task_action.php', { method: 'POST', credentials: 'same-origin', body })
        .then(r => r.json()).then(() => load()).catch(() => load());
    } else if (run || can) {
      e.target.disabled = true;
      const body = new URLSearchParams({ op_id: run || can, decision: run ? 'run' : 'cancel' });
      pend.insertAdjacentHTML('afterbegin', '<div class="oc-wait" style="padding:8px 14px 0">' + (run ? 'Running…' : 'Cancelling…') + '</div>');
      fetch('sql_action.php', { method: 'POST', credentials: 'same-origin', body })
        .then(r => r.json()).then(() => load()).catch(() => load());
    }
  });
})();
</script>
