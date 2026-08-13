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
      <button type="button" id="oc-mic" aria-label="Speak your command" title="Click and speak your command">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0"/><line x1="12" y1="18" x2="12" y2="21"/><line x1="8.5" y1="21" x2="15.5" y2="21"/></svg>
      </button>
      <button type="submit" id="oc-send" aria-label="Send">➤</button>
    </form>
    <div id="oc-mic-hint"></div>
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
  .oc-link { color:var(--oc-accent); font-weight:600; text-decoration:underline; }
  .oc-link:hover { opacity:.85; }
  .oc-img { max-width:100%; border-radius:12px; margin-top:8px; display:block; border:1px solid #e5e7eb; }
  .oc-msg.assistant { white-space:normal; }
  .oc-msg.assistant .oc-h { font-weight:700; font-size:.95rem; margin:8px 0 4px; }
  .oc-msg.assistant strong { font-weight:700; }
  .oc-code { background:#eef2ff; color:#3730a3; padding:1px 5px; border-radius:5px; font-family:ui-monospace,Consolas,monospace; font-size:.86em; }
  .oc-pre { background:#0f172a; color:#e2e8f0; padding:10px 12px; border-radius:8px; overflow:auto; font-size:.8rem; margin-top:8px; }
  .oc-ul, .oc-ol { margin:6px 0 6px 20px; }
  .oc-ul li, .oc-ol li { margin:2px 0; }
  /* tables */
  .oc-table-wrap { overflow-x:auto; margin:8px 0; }
  .oc-table { border-collapse:collapse; width:100%; font-size:.82rem; }
  .oc-table th, .oc-table td { border:1px solid #e5e7eb; padding:6px 9px; text-align:left; }
  .oc-table th { background:#f1f5f9; font-weight:700; }
  /* mini bar chart */
  .oc-chart { margin:10px 0; background:#f9fafb; border:1px solid #e5e7eb; border-radius:10px; padding:12px; }
  .oc-chart-t { font-weight:700; font-size:.85rem; margin-bottom:8px; }
  .oc-bar-row { display:flex; align-items:center; gap:8px; margin:5px 0; font-size:.78rem; }
  .oc-bar-lb { width:34%; flex-shrink:0; color:#374151; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .oc-bar-track { flex:1; background:#e5e7eb; border-radius:999px; height:12px; overflow:hidden; }
  .oc-bar-fill { display:block; height:100%; background:linear-gradient(90deg,var(--oc-accent),var(--oc-accent2)); border-radius:999px; }
  .oc-bar-val { width:44px; text-align:right; font-weight:600; color:#374151; }
  /* confirm popup */
  .oc-confirm { margin:10px 0; background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:14px; box-shadow:0 4px 14px rgba(0,0,0,.08); }
  .oc-confirm-t { font-size:.88rem; margin-bottom:10px; }
  .oc-confirm-actions { display:flex; gap:8px; flex-wrap:wrap; }
  .oc-cbtn { border:none; border-radius:8px; padding:8px 16px; font-size:.83rem; font-weight:600; cursor:pointer; background:linear-gradient(135deg,var(--oc-accent),var(--oc-accent2)); color:#fff; }
  .oc-cbtn:hover { filter:brightness(1.07); }
  .oc-typing { align-self:flex-start; color:#6b7280; font-size:.85rem; font-style:italic; padding-left:40px; }

  #oc-form { display:flex; gap:9px; padding:12px 14px; border-top:1px solid #e5e7eb; background:#fff; }
  #oc-input { flex:1; resize:none; border:1px solid #e5e7eb; border-radius:12px; padding:11px 13px; font-size:.94rem; font-family:inherit; max-height:140px; }
  #oc-input:focus { outline:none; border-color:var(--oc-accent); box-shadow:0 0 0 3px rgba(79,70,229,.15); }
  #oc-send { border:none; background:linear-gradient(135deg,var(--oc-accent),var(--oc-accent2)); color:#fff; width:46px; border-radius:12px; font-size:1.15rem; cursor:pointer; }
  #oc-send:disabled { opacity:.55; cursor:not-allowed; }

  /* Mic (voice input) */
  #oc-mic { border:1px solid #e5e7eb; background:#fff; color:#6b7280; width:46px; border-radius:12px; cursor:pointer; display:flex; align-items:center; justify-content:center; flex-shrink:0; transition:background .15s, color .15s, border-color .15s; }
  #oc-mic:hover { border-color:var(--oc-accent); color:var(--oc-accent); }
  #oc-mic svg { width:20px; height:20px; stroke:currentColor; fill:none; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
  #oc-mic.listening { background:#ef4444; border-color:#ef4444; color:#fff; box-shadow:0 0 0 0 rgba(239,68,68,.5); animation:oc-pulse 1.3s infinite; }
  @keyframes oc-pulse { 0%{ box-shadow:0 0 0 0 rgba(239,68,68,.5); } 70%{ box-shadow:0 0 0 12px rgba(239,68,68,0); } 100%{ box-shadow:0 0 0 0 rgba(239,68,68,0); } }
  #oc-mic-hint { padding:0 14px 10px; font-size:.76rem; color:#6b7280; min-height:0; }
  #oc-mic-hint.show { min-height:18px; }
  #oc-mic-hint b { color:var(--oc-accent); }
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

  // ---- Rich renderer: markdown (bold/italic/code/headings/lists/tables/links/
  //      images) plus special ```chart and ```confirm blocks. ----
  function splitRow(l){ return l.trim().replace(/^\|/,'').replace(/\|$/,'').split('|').map(s => s.trim()); }

  function renderTables(t){
    const lines = t.split('\n'); const out = []; let i = 0;
    while (i < lines.length){
      if (/^\s*\|.*\|\s*$/.test(lines[i]) && i+1 < lines.length &&
          /^\s*\|?[\s:|-]*-[\s:|-]*\|?\s*$/.test(lines[i+1])){
        const head = splitRow(lines[i]); i += 2; const rows = [];
        while (i < lines.length && /\|/.test(lines[i]) && lines[i].trim() !== ''){ rows.push(splitRow(lines[i])); i++; }
        let h = '<div class="oc-table-wrap"><table class="oc-table"><thead><tr>' +
          head.map(c => '<th>'+c+'</th>').join('') + '</tr></thead><tbody>' +
          rows.map(r => '<tr>'+r.map(c => '<td>'+c+'</td>').join('')+'</tr>').join('') +
          '</tbody></table></div>';
        out.push(h);
      } else { out.push(lines[i]); i++; }
    }
    return out.join('\n');
  }

  function renderLists(t){
    const lines = t.split('\n'); const out = []; let i = 0;
    while (i < lines.length){
      if (/^\s*[-*]\s+/.test(lines[i])){
        const items = [];
        while (i < lines.length && /^\s*[-*]\s+/.test(lines[i])){ items.push(lines[i].replace(/^\s*[-*]\s+/,'')); i++; }
        out.push('<ul class="oc-ul">'+items.map(x => '<li>'+x+'</li>').join('')+'</ul>');
      } else if (/^\s*\d+\.\s+/.test(lines[i])){
        const items = [];
        while (i < lines.length && /^\s*\d+\.\s+/.test(lines[i])){ items.push(lines[i].replace(/^\s*\d+\.\s+/,'')); i++; }
        out.push('<ol class="oc-ol">'+items.map(x => '<li>'+x+'</li>').join('')+'</ol>');
      } else { out.push(lines[i]); i++; }
    }
    return out.join('\n');
  }

  function renderChart(o){
    const data = (o.data || []).filter(d => typeof d.value === 'number');
    if (!data.length) return '';
    const max = Math.max.apply(null, data.map(d => d.value)) || 1;
    const rows = data.map(d => {
      const pct = Math.max(2, Math.round(d.value / max * 100));
      return '<div class="oc-bar-row"><span class="oc-bar-lb">'+esc(String(d.label))+'</span>'+
        '<span class="oc-bar-track"><span class="oc-bar-fill" style="width:'+pct+'%"></span></span>'+
        '<span class="oc-bar-val">'+esc(String(d.value))+'</span></div>';
    }).join('');
    return '<div class="oc-chart">'+(o.title ? '<div class="oc-chart-t">'+esc(o.title)+'</div>' : '')+rows+'</div>';
  }

  function renderConfirm(o){
    const opts = (o.options || []).map(op => {
      const send = esc(op.send || op.label || '');
      return '<button type="button" class="oc-cbtn" data-send="'+send+'">'+esc(op.label || op.send || 'OK')+'</button>';
    }).join('');
    return '<div class="oc-confirm">'+(o.text ? '<div class="oc-confirm-t">'+esc(o.text)+'</div>' : '')+
      '<div class="oc-confirm-actions">'+opts+'</div></div>';
  }

  function renderBlock(b){
    if (b.lang === 'chart')   { try { return renderChart(JSON.parse(b.body)); }   catch(e){ return '<pre class="oc-pre">'+esc(b.body)+'</pre>'; } }
    if (b.lang === 'confirm') { try { return renderConfirm(JSON.parse(b.body)); } catch(e){ return '<pre class="oc-pre">'+esc(b.body)+'</pre>'; } }
    return '<pre class="oc-pre"><code>'+esc(b.body)+'</code></pre>';
  }

  function renderMarkdown(src){
    const blocks = [];
    // 1) pull fenced ``` blocks out first (chart/confirm/code)
    src = (src || '').replace(/```(\w+)?\n?([\s\S]*?)```/g, function(_, lang, body){
      blocks.push({ lang:(lang||'').toLowerCase(), body:body.replace(/\n$/,'') });
      return ' B'+(blocks.length-1)+' ';
    });
    // 2) escape the rest
    let t = esc(src);
    // images then links
    t = t.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, function(_, alt, url){
      if (!/^(https?:\/\/\S+|uploads\/[\w./\-]+)$/i.test(url)) return esc(alt);
      return '<img class="oc-img" src="'+url+'" alt="'+esc(alt)+'" loading="lazy">';
    });
    t = t.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function(_, label, url){
      if (!/^(https?:\/\/\S+|[\w./-]+\.php(\?\S*)?)$/i.test(url)) return label;
      const ext = /^https?:/i.test(url);
      return '<a class="oc-link" href="'+url+'"'+(ext ? ' target="_blank" rel="noopener"' : '')+'>'+label+'</a>';
    });
    // tables, headings, emphasis, lists
    t = renderTables(t);
    t = t.replace(/^###\s+(.*)$/gm,'<div class="oc-h">$1</div>')
         .replace(/^##\s+(.*)$/gm,'<div class="oc-h">$1</div>')
         .replace(/^#\s+(.*)$/gm,'<div class="oc-h">$1</div>');
    t = t.replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>')
         .replace(/`([^`]+)`/g,'<code class="oc-code">$1</code>');
    t = renderLists(t);
    // newlines -> <br>, then tidy breaks around block elements
    t = t.replace(/\n/g,'<br>');
    t = t.replace(/<br>\s*(<(?:ul|ol|div class="oc-(?:table-wrap|chart|confirm|h)))/g,'$1')
         .replace(/(<\/(?:ul|ol|table|div)>)\s*<br>/g,'$1');
    // 3) reinsert blocks
    t = t.replace(/ B(\d+) /g, function(_, i){ return renderBlock(blocks[+i]); });
    return t;
  }

  function render(data) {
    if (!data || !data.messages || data.messages.length === 0) {
      feed.innerHTML = '<div class="oc-empty">👋 Ask me to get something done — I’ll pick the best agent and keep track of what we’ve done.</div>';
    } else {
      feed.innerHTML = data.messages.map(m => {
        if (m.sender === 'user') {
          return `<div class="oc-row user"><div class="oc-msg user">${esc(m.body)}</div></div>`;
        }
        return `<div class="oc-row assistant"><div class="oc-ava">🤖</div><div class="oc-msg assistant">${renderMarkdown(m.body)}</div></div>`;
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

  // Rich "confirm" popups: clicking a button sends its text back to Master AI.
  feed.addEventListener('click', function (e) {
    const b = e.target.closest('.oc-cbtn');
    if (!b) return;
    const msg = b.getAttribute('data-send');
    if (!msg) return;
    input.value = msg;
    form.requestSubmit();
  });

  // ---- Voice input (mic) via the Web Speech API ----
  const micB = document.getElementById('oc-mic');
  const hint = document.getElementById('oc-mic-hint');
  const SR   = window.SpeechRecognition || window.webkitSpeechRecognition;

  function setHint(html) { hint.innerHTML = html || ''; hint.classList.toggle('show', !!html); }

  if (micB && !SR) {
    // Unsupported browser (e.g. Firefox) — keep the button but explain.
    micB.title = 'Voice input needs Chrome, Edge or Safari';
    micB.addEventListener('click', () => setHint('Voice input isn’t supported here. Try <b>Chrome</b>, <b>Edge</b> or <b>Safari</b>.'));
  } else if (micB) {
    const rec = new SR();
    rec.lang = 'en-US';          // language — change for other languages/accents
    rec.interimResults = true;   // show words as they’re spoken
    rec.continuous = true;       // keep the session open across pauses
    rec.maxAlternatives = 1;

    let wantListen = false, baseText = '';

    micB.addEventListener('click', function () {
      if (wantListen) {
        // User clicks the (red) mic to stop.
        wantListen = false;
        try { rec.stop(); } catch (e) {}
      } else {
        wantListen = true;
        baseText = input.value.trim() ? input.value.trim() + ' ' : '';
        try { rec.start(); } catch (e) {}
      }
    });

    rec.onstart = function () {
      micB.classList.add('listening');
      micB.title = 'Listening — click to stop';
      setHint('🎙️ Listening… speak freely. Click the mic to stop.');
    };
    rec.onend = function () {
      // The engine ends on its own after silence — restart it so we keep
      // listening until the user actually clicks stop.
      if (wantListen) { try { rec.start(); } catch (e) {} return; }
      micB.classList.remove('listening');
      micB.title = 'Click and speak your command';
      setHint(input.value.trim() ? 'Stopped. Review your text, then click <b>send</b> (or press Enter).' : '');
    };
    rec.onerror = function (e) {
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') {
        wantListen = false; micB.classList.remove('listening');
        setHint('Microphone blocked. Allow mic access from your browser’s address bar, then try again.');
      } else if (e.error === 'audio-capture') {
        wantListen = false; micB.classList.remove('listening');
        setHint('No microphone found. Plug one in and reload.');
      }
      // 'no-speech' / 'aborted': ignore — onend restarts while wantListen is true.
    };
    rec.onresult = function (e) {
      let interim = '', finalT = '';
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const t = e.results[i][0].transcript;
        if (e.results[i].isFinal) finalT += t; else interim += t;
      }
      input.value = (baseText + finalT + interim).replace(/\s+/g, ' ').trimStart();
      input.dispatchEvent(new Event('input'));   // trigger auto-resize
      if (finalT) { baseText = input.value.trim() + ' '; }
    };
  }
})();
</script>
