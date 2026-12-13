@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'المساعد الذكي' : 'AI Assistant')
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en');
  $ezyOwner = 'u_' . (auth('admin')->id() ?? auth()->id() ?? '0');
@endphp
<style>
  .ezyai-shell{display:flex;height:calc(100vh - 140px);min-height:540px;background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:12px;overflow:hidden;font-family:inherit;color:var(--bs-body-color,#0f172a)}
  .ezyai-aside{width:270px;border-inline-end:1px solid var(--bs-border-color,#e2e8f0);padding:1rem;display:flex;flex-direction:column;gap:.65rem;background:var(--bs-body-bg,#f8fafc);flex-shrink:0}
  .ezyai-main{flex:1;display:flex;flex-direction:column;min-width:0;background:var(--bs-card-bg,#fff)}
  .ezyai-hdr{padding:.85rem 1.25rem;border-bottom:1px solid var(--bs-border-color,#e2e8f0);display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap}
  .ezyai-msgs{flex:1;overflow-y:auto;padding:1.15rem;display:flex;flex-direction:column;gap:.9rem}
  .ezyai-msg-wrap{display:flex;flex-direction:column;max-width:84%}
  .ezyai-msg-wrap.user{align-self:flex-end;align-items:flex-end}
  .ezyai-msg-wrap.ai{align-self:flex-start;align-items:flex-start}
  .ezyai-bubble{padding:.75rem 1rem;border-radius:12px;line-height:1.65;font-size:.93rem;word-break:break-word;unicode-bidi:plaintext}
  .ezyai-msg-wrap.user .ezyai-bubble{background:var(--bs-primary,#7367f0);color:#fff;border-end-end-radius:4px}
  .ezyai-msg-wrap.ai .ezyai-bubble{background:var(--bs-body-bg,#f1f5f9);color:var(--bs-body-color,#0f172a);border:1px solid var(--bs-border-color,#e2e8f0);border-end-start-radius:4px}
  .ezyai-meta{display:flex;align-items:center;gap:.5rem;margin-top:.25rem;font-size:.73rem;color:#64748b}
  .ezyai-copy-btn{background:none;border:none;color:#64748b;cursor:pointer;padding:0 4px;font-size:.73rem}
  .ezyai-copy-btn:hover{color:var(--bs-primary,#7367f0)}
  .ezyai-composer{padding:.75rem 1rem;border-top:1px solid var(--bs-border-color,#e2e8f0);display:flex;align-items:flex-end;gap:.5rem;background:var(--bs-card-bg,#fff)}
  .ezyai-textarea{flex:1;resize:none;min-height:42px;max-height:130px;padding:.6rem .85rem;border-radius:10px;border:1px solid var(--bs-border-color,#cbd5e1);font-family:inherit;font-size:.93rem;line-height:1.45;background:var(--bs-body-bg,#fff);color:inherit}
  .ezyai-textarea:focus{outline:2px solid var(--bs-primary,#7367f0);outline-offset:-1px}
  .ezyai-icon-btn{width:42px;height:42px;border-radius:10px;border:none;background:var(--bs-primary,#7367f0);color:#fff;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0}
  .ezyai-icon-btn:disabled{opacity:.5;cursor:not-allowed}
  .ezyai-icon-btn.sec{background:#e2e8f0;color:#0f172a}
  .ezyai-conv-item{display:flex;justify-content:space-between;align-items:center;padding:.5rem .65rem;border-radius:8px;cursor:pointer;font-size:.85rem;border:1px solid transparent}
  .ezyai-conv-item.active{background:var(--bs-card-bg,#fff);border-color:var(--bs-border-color,#cbd5e1);font-weight:600}
  .ezyai-kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:.5rem;margin-top:.75rem}
  .ezyai-kpi{background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:8px;padding:.55rem .7rem;font-size:.78rem}
  .ezyai-kpi strong{display:block;font-size:.98rem;margin-top:2px}
  .ezyai-tbl-wrap{overflow-x:auto;margin-top:.7rem;border:1px solid var(--bs-border-color,#e2e8f0);border-radius:8px;background:var(--bs-card-bg,#fff)}
  .ezyai-tbl{width:100%;border-collapse:collapse;font-size:.83rem}
  .ezyai-tbl th{background:var(--bs-body-bg,#f8fafc);padding:.5rem .65rem;text-align:start;font-weight:600;border-bottom:1px solid var(--bs-border-color,#e2e8f0)}
  .ezyai-tbl td{padding:.48rem .65rem;border-bottom:1px solid var(--bs-border-color,#f1f5f9)}
  .ezyai-exports{display:flex;gap:.45rem;margin-top:.65rem;flex-wrap:wrap}
  .ezyai-exports a{padding:.35rem .7rem;border-radius:6px;background:var(--bs-primary,#7367f0);color:#fff;text-decoration:none;font-size:.78rem}
  .ezyai-proposal{margin-top:.7rem;border:1px solid #f59e0b;background:#fffbeb;color:#0f172a;padding:.75rem;border-radius:8px;font-size:.85rem}
  .ezyai-typing{display:inline-flex;align-items:center;gap:5px;padding:.2rem 0}
  .ezyai-dot{width:7px;height:7px;border-radius:50%;background:var(--bs-primary,#7367f0);animation:ezyaiBounce 1.2s infinite ease-in-out}
  .ezyai-dot:nth-child(2){animation-delay:.15s}
  .ezyai-dot:nth-child(3){animation-delay:.30s}
  .ezyai-status-lbl{font-size:.78rem;color:#64748b;margin-top:3px}
  @keyframes ezyaiBounce{0%,80%,100%{opacity:.3;transform:translateY(0)}40%{opacity:1;transform:translateY(-4px)}}
  @media (prefers-reduced-motion:reduce){.ezyai-dot{animation:none;opacity:.7}}
  @media (max-width:900px){.ezyai-aside{display:none}.ezyai-shell{height:calc(100vh - 110px)}}
</style>

<div class="ezyai-shell" id="ezyai-assistant-shell" data-locale="{{ $ezyAr ? 'ar' : 'en' }}" data-owner="{{ $ezyOwner }}">
  <aside class="ezyai-aside" id="ezyai-conv-sidebar">
    <div style="display:flex;justify-content:space-between;align-items:center">
      <strong>{{ $ezyAr ? 'المحادثات' : 'Conversations' }}</strong>
      <a href="{{ route('ezyai.settings') }}" style="font-size:.8rem">{{ $ezyAr ? 'الإعدادات' : 'Settings' }}</a>
    </div>
    <button id="ezyai-new-chat" type="button" class="btn btn-primary btn-sm" style="width:100%">
      {{ $ezyAr ? '+ محادثة جديدة' : '+ New Conversation' }}
    </button>
    <input id="ezyai-conv-search" class="form-control form-control-sm" placeholder="{{ $ezyAr ? 'ابحث في المحادثات...' : 'Search conversations...' }}" />
    <select id="ezyai-perm-mode" class="form-select form-select-sm" aria-label="{{ $ezyAr ? 'وضع الصلاحيات' : 'Permission Mode' }}">
      <option value="READ_ONLY">{{ $ezyAr ? 'للقراءة فقط' : 'Read Only' }}</option>
      <option value="APPROVAL_REQUIRED">{{ $ezyAr ? 'يتطلب موافقة' : 'Approval Required' }}</option>
      <option value="CONTROLLED_AUTOMATION">{{ $ezyAr ? 'أتمتة محكومة' : 'Controlled Automation' }}</option>
    </select>
    <div id="ezyai-conv-list" style="flex:1;overflow-y:auto;display:flex;flex-direction:column;gap:.3rem"></div>
  </aside>

  <section class="ezyai-main">
    <div class="ezyai-hdr">
      <div style="display:flex;align-items:center;gap:.5rem">
        <strong style="font-size:1.05rem">{{ $ezyAr ? 'المساعد الذكي' : 'AI Assistant' }}</strong>
      </div>
      <span id="ezyai-token-badge" style="font-size:.78rem;color:#64748b">ai-pro</span>
    </div>

    <div class="ezyai-msgs" id="messages"></div>

    <form id="ezyai-chat-form" class="ezyai-composer">
      <textarea id="ezyai-chat-input" class="ezyai-textarea" rows="1" dir="auto"
        placeholder="{{ $ezyAr ? 'اكتب رسالتك هنا... (Enter للإرسال، Shift+Enter لسطر جديد)' : 'Type your message... (Enter to send, Shift+Enter for new line)' }}"></textarea>
      <button id="ezyai-stop-btn" type="button" class="ezyai-icon-btn sec" style="display:none" title="{{ $ezyAr ? 'إيقاف' : 'Stop' }}" aria-label="{{ $ezyAr ? 'إيقاف' : 'Stop' }}">■</button>
      <button id="ezyai-retry-btn" type="button" class="ezyai-icon-btn sec" style="display:none" title="{{ $ezyAr ? 'إعادة المحاولة' : 'Retry' }}" aria-label="{{ $ezyAr ? 'إعادة المحاولة' : 'Retry' }}">↻</button>
      <button id="ezyai-send-btn" type="submit" class="ezyai-icon-btn" title="{{ $ezyAr ? 'إرسال' : 'Send' }}" aria-label="{{ $ezyAr ? 'إرسال' : 'Send' }}">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
      </button>
    </form>
  </section>
</div>

<script>
(function(){
  const CSRF = '{{ csrf_token() }}';
  const IS_AR = {{ $ezyAr ? 'true' : 'false' }};
  const OWNER_KEY = 'ezyai_active_conv_{{ $ezyOwner }}';
  const T = {
    welcome: IS_AR ? 'مرحباً! أنا المساعد الذكي الخاص بلوحة التحكم. اسألني عن أي شيء في نظامك أو اطلب تقريراً.' : 'Welcome! I am your native dashboard AI Assistant. Ask me anything or request a report.',
    processing: IS_AR ? 'جاري فهم طلبك وصياغة الرد...' : 'Understanding your request...',
    copied: IS_AR ? 'تم النسخ' : 'Copied',
    copy: IS_AR ? 'نسخ' : 'Copy',
    stopped: IS_AR ? 'تم إيقاف التوليد.' : 'Generation stopped.',
    orders: IS_AR ? 'الطلبات' : 'Orders',
    gross: IS_AR ? 'إجمالي الطلبات' : 'Gross Value',
    collected: IS_AR ? 'الإيراد المحصل' : 'Collected Rev',
    bestMonth: IS_AR ? 'أفضل شهر' : 'Best Month',
    chartTitle: IS_AR ? 'المبيعات الشهرية (EGP)' : 'Monthly Sales (EGP)',
    dlCsv: IS_AR ? 'تحميل CSV' : 'Download CSV',
    dlXlsx: IS_AR ? 'تحميل Excel' : 'Download Excel',
    dlPdf: IS_AR ? 'تحميل PDF' : 'Download PDF',
    confirm: IS_AR ? 'تأكيد التنفيذ' : 'Confirm',
    cancel: IS_AR ? 'إلغاء' : 'Cancel',
    confirmedOk: IS_AR ? 'تم التأكيد والتنفيذ بنجاح.' : 'Confirmed & executed.',
    cancelledOk: IS_AR ? 'تم إلغاء العملية بأمان.' : 'Cancelled safely.',
  };

  const form = document.getElementById('ezyai-chat-form');
  const inp = document.getElementById('ezyai-chat-input');
  const msgs = document.getElementById('messages');
  const modeSel = document.getElementById('ezyai-perm-mode');
  const badge = document.getElementById('ezyai-token-badge');
  const convList = document.getElementById('ezyai-conv-list');
  const convSearch = document.getElementById('ezyai-conv-search');
  const stopBtn = document.getElementById('ezyai-stop-btn');
  const retryBtn = document.getElementById('ezyai-retry-btn');
  const sendBtn = document.getElementById('ezyai-send-btn');
  const syncChannel = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('ezyai_copilot_sync_{{ $ezyOwner }}') : null;

  let activeConvId = localStorage.getItem(OWNER_KEY) || '';
  let activeAbort = null;
  let lastPrompt = '';
  let isSending = false;

  function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // XSS-safe allowlist Markdown renderer (headings, bold, italic, lists, hr, inline code, tables)
  function renderMarkdown(raw) {
    const lines = esc(raw).split('\n');
    let html = '', inUl = false, inTable = false;
    const closeLists = () => { if (inUl) { html += '</ul>'; inUl = false; } };
    const closeTable = () => { if (inTable) { html += '</tbody></table></div>'; inTable = false; } };

    for (let i = 0; i < lines.length; i++) {
      let ln = lines[i].trim();
      if (!ln) { closeLists(); closeTable(); continue; }
      if (/^---+$/.test(ln)) { closeLists(); closeTable(); html += '<hr style="margin:.6rem 0;opacity:.25">'; continue; }
      if (ln.startsWith('|') && ln.endsWith('|')) {
        closeLists();
        const cells = ln.slice(1,-1).split('|').map(c => c.trim());
        if (cells.every(c => /^[-:]+$/.test(c))) continue;
        if (!inTable) {
          inTable = true;
          html += '<div class="ezyai-tbl-wrap"><table class="ezyai-tbl"><thead><tr>' + cells.map(c => `<th>${inlineMd(c)}</th>`).join('') + '</tr></thead><tbody>';
        } else {
          html += '<tr>' + cells.map(c => `<td>${inlineMd(c)}</td>`).join('') + '</tr>';
        }
        continue;
      }
      closeTable();
      if (/^#{1,3}\s+/.test(ln)) {
        closeLists();
        const lvl = ln.match(/^#+/)[0].length;
        html += `<h${lvl + 2} style="margin:.5rem 0 .25rem;font-size:${1.12 - lvl * 0.06}rem">${inlineMd(ln.replace(/^#+\s+/, ''))}</h${lvl + 2}>`;
      } else if (/^[-*•]\s+/.test(ln)) {
        if (!inUl) { html += '<ul style="margin:.35rem 0;padding-inline-start:1.25rem">'; inUl = true; }
        html += `<li>${inlineMd(ln.replace(/^[-*•]\s+/, ''))}</li>`;
      } else {
        closeLists();
        html += `<p style="margin:.3rem 0">${inlineMd(ln)}</p>`;
      }
    }
    closeLists(); closeTable();
    return html || '<p></p>';
  }

  function inlineMd(s) {
    return s
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/\*(.+?)\*/g, '<em>$1</em>')
      .replace(/`([^`]+)`/g, '<code style="background:rgba(15,23,42,.08);padding:1px 5px;border-radius:4px">$1</code>');
  }

  function fmtTime(iso) {
    try {
      const d = iso ? new Date(iso) : new Date();
      return new Intl.DateTimeFormat(IS_AR ? 'ar-EG' : 'en-US', { dateStyle: 'medium', timeStyle: 'short' }).format(d);
    } catch { return ''; }
  }

  function renderChart(monthly) {
    if (!Array.isArray(monthly) || !monthly.length) return '';
    const maxVal = Math.max(...monthly.map(r => Number(r.total_egp) || 0), 1);
    const bars = monthly.map((r, i) => {
      const h = Math.round(((Number(r.total_egp) || 0) / maxVal) * 86);
      const x = i * 62 + 12;
      return `<g><rect x="${x}" y="${96 - h}" width="38" height="${h}" fill="var(--bs-primary,#7367f0)" rx="4"></rect><text x="${x + 19}" y="112" text-anchor="middle" font-size="10" fill="#64748b">${esc(r.month)}</text></g>`;
    }).join('');
    return `<div style="margin-top:.7rem;background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:8px;padding:.6rem"><div style="font-size:.8rem;font-weight:600;margin-bottom:.3rem">${T.chartTitle}</div><svg class="ezyai-svg-chart" viewBox="0 0 ${monthly.length * 62 + 20} 120" width="100%" height="120">${bars}</svg></div>`;
  }

  function renderStructuredTable(tbl) {
    if (!tbl || !Array.isArray(tbl.rows) || !tbl.rows.length) return '';
    const cols = Object.keys(tbl.rows[0]);
    const head = cols.map(c => `<th>${esc(c)}</th>`).join('');
    const body = tbl.rows.map(r => '<tr>' + cols.map(c => `<td>${esc(r[c])}</td>`).join('') + '</tr>').join('');
    return `<div class="ezyai-tbl-wrap"><table class="ezyai-tbl"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></div>`;
  }

  function appendMessage(role, content, structured, timestamp) {
    const wrap = document.createElement('div');
    wrap.className = 'ezyai-msg-wrap ' + (role === 'user' ? 'user' : 'ai');

    const bubble = document.createElement('div');
    bubble.className = 'ezyai-bubble';
    bubble.setAttribute('dir', 'auto');
    if (role === 'user') {
      bubble.textContent = content;
    } else {
      bubble.innerHTML = renderMarkdown(content);
    }

    if (structured && structured.table) {
      const tw = document.createElement('div');
      tw.innerHTML = renderStructuredTable(structured.table);
      bubble.appendChild(tw);
    }

    if (structured && structured.metrics) {
      const f = structured.metrics.financials || {};
      const c = structured.metrics.counts || {};
      const best = structured.metrics.best_performing_month;
      const kpi = document.createElement('div');
      kpi.className = 'ezyai-kpi-grid';
      kpi.innerHTML = `
        <div class="ezyai-kpi">${T.orders}<strong>${c.orders ?? '-'}</strong></div>
        <div class="ezyai-kpi">${T.gross}<strong>${f.gross_order_value_egp != null ? Number(f.gross_order_value_egp).toLocaleString() + ' EGP' : '-'}</strong></div>
        <div class="ezyai-kpi">${T.collected}<strong>${f.collected_revenue_egp != null ? Number(f.collected_revenue_egp).toLocaleString() + ' EGP' : '-'}</strong></div>
        <div class="ezyai-kpi">${T.bestMonth}<strong>${best ? esc(best.month) + ' (' + Number(best.total_egp).toLocaleString() + ')' : '-'}</strong></div>
      `;
      bubble.appendChild(kpi);
      if (structured.metrics.monthly_sales && structured.metrics.monthly_sales.length) {
        const cw = document.createElement('div');
        cw.innerHTML = renderChart(structured.metrics.monthly_sales);
        bubble.appendChild(cw);
      }
      if (structured.metrics.top_products && structured.metrics.top_products.length) {
        const tp = document.createElement('div');
        tp.innerHTML = renderStructuredTable({ title: IS_AR ? 'أفضل المنتجات' : 'Top Products', rows: structured.metrics.top_products });
        bubble.appendChild(tp);
      }
    }

    if (structured && structured.exports) {
      const ex = document.createElement('div');
      ex.className = 'ezyai-exports';
      ex.innerHTML = `
        <a href="${structured.exports.pdf}" class="ezyai-dl-pdf" download>${T.dlPdf}</a>
        <a href="${structured.exports.xlsx}" class="ezyai-dl-xlsx" download>${T.dlXlsx}</a>
        <a href="${structured.exports.csv}" class="ezyai-dl-csv" download>${T.dlCsv}</a>
      `;
      bubble.appendChild(ex);
    }

    if (structured && structured.proposal && structured.proposal.approval_token) {
      const p = structured.proposal;
      const box = document.createElement('div');
      box.className = 'ezyai-proposal';
      box.innerHTML = `
        <strong>${esc(p.action_type)}</strong>
        <div style="margin:.35rem 0">${esc(p.consequences)}</div>
        <div style="display:flex;gap:.5rem;margin-top:.5rem">
          <button type="button" class="btn btn-primary btn-sm ezyai-confirm-action" data-token="${esc(p.approval_token)}">${T.confirm}</button>
          <button type="button" class="btn btn-outline-secondary btn-sm ezyai-reject-action" data-token="${esc(p.approval_token)}">${T.cancel}</button>
        </div>
        <div class="ezyai-action-result" style="margin-top:.4rem;font-weight:600"></div>
      `;
      box.querySelector('.ezyai-confirm-action').onclick = () => decideAction(p.approval_token, 'confirm', box);
      box.querySelector('.ezyai-reject-action').onclick = () => decideAction(p.approval_token, 'reject', box);
      bubble.appendChild(box);
    }

    const meta = document.createElement('div');
    meta.className = 'ezyai-meta';
    meta.innerHTML = `<span class="ezyai-ts">${fmtTime(timestamp)}</span>`;
    if (role !== 'user') {
      const cp = document.createElement('button');
      cp.type = 'button';
      cp.className = 'ezyai-copy-btn';
      cp.textContent = T.copy;
      cp.onclick = async () => {
        await navigator.clipboard.writeText(content);
        cp.textContent = T.copied;
        setTimeout(() => cp.textContent = T.copy, 1500);
      };
      meta.appendChild(cp);
    }

    wrap.appendChild(bubble);
    wrap.appendChild(meta);
    msgs.appendChild(wrap);
    msgs.scrollTop = msgs.scrollHeight;
    return wrap;
  }

  function appendTyping() {
    const wrap = document.createElement('div');
    wrap.className = 'ezyai-msg-wrap ai ezyai-typing-wrap';
    wrap.innerHTML = `<div class="ezyai-bubble"><div class="ezyai-typing"><span class="ezyai-dot"></span><span class="ezyai-dot"></span><span class="ezyai-dot"></span></div><div class="ezyai-status-lbl">${T.processing} <span class="ezyai-elapsed">0.0s</span></div></div>`;
    msgs.appendChild(wrap);
    msgs.scrollTop = msgs.scrollHeight;
    const t0 = performance.now();
    const timer = setInterval(() => {
      const el = wrap.querySelector('.ezyai-elapsed');
      if (el) el.textContent = ((performance.now() - t0) / 1000).toFixed(1) + 's';
    }, 100);
    wrap._stopTimer = () => clearInterval(timer);
    return wrap;
  }

  async function decideAction(token, decision, box) {
    const resEl = box.querySelector('.ezyai-action-result');
    const res = await fetch('/ezyai/copilot/confirm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify({ approval_token: token, decision }),
    });
    const data = await res.json();
    resEl.textContent = data.ok ? (data.executed ? T.confirmedOk : T.cancelledOk) : (data.error || 'Error');
  }

  async function loadConversations(q = '') {
    const res = await fetch('/ezyai/copilot/conversations?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
    const data = await res.json();
    convList.innerHTML = '';
    (data.conversations || []).forEach(c => {
      const el = document.createElement('div');
      el.className = 'ezyai-conv-item' + (c.id === activeConvId ? ' active' : '');
      el.innerHTML = `<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1">${esc(c.title)}</span><button type="button" style="border:none;background:none;cursor:pointer;color:#64748b">✕</button>`;
      el.querySelector('span').onclick = () => selectConversation(c.id);
      el.querySelector('button').onclick = async (e) => {
        e.stopPropagation();
        await fetch('/ezyai/copilot/conversations/' + c.id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' } });
        if (activeConvId === c.id) { activeConvId = ''; localStorage.removeItem(OWNER_KEY); msgs.innerHTML = ''; }
        loadConversations(convSearch.value);
      };
      convList.appendChild(el);
    });
  }

  async function selectConversation(id) {
    activeConvId = id;
    localStorage.setItem(OWNER_KEY, id);
    const res = await fetch('/ezyai/copilot/conversations/' + id + '/messages', { headers: { 'Accept': 'application/json' } });
    if (!res.ok) return;
    const data = await res.json();
    msgs.innerHTML = '';
    (data.messages || []).forEach(m => appendMessage(m.role, m.content, m.structured, m.created_at));
    loadConversations(convSearch.value);
  }

  document.getElementById('ezyai-new-chat').onclick = async () => {
    const res = await fetch('/ezyai/copilot/conversations', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify({ title: IS_AR ? 'محادثة جديدة' : 'New Conversation' }),
    });
    const data = await res.json();
    if (data.ok) {
      activeConvId = data.id;
      localStorage.setItem(OWNER_KEY, data.id);
      msgs.innerHTML = '';
      appendMessage('ai', T.welcome);
      loadConversations();
    }
  };

  convSearch.addEventListener('input', () => loadConversations(convSearch.value));

  async function sendPrompt(text) {
    if (isSending) return;
    isSending = true;
    sendBtn.disabled = true;
    lastPrompt = text;
    appendMessage('user', text, null, new Date().toISOString());
    const typingEl = appendTyping();
    activeAbort = new AbortController();
    stopBtn.style.display = 'inline-flex';
    retryBtn.style.display = 'none';
    try {
      const res = await fetch('/ezyai/copilot/chat', {
        method: 'POST',
        signal: activeAbort.signal,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({
          message: text,
          conversation_id: activeConvId || null,
          permission_mode: modeSel.value,
          page_context: { route: window.location.pathname },
        }),
      });
      const data = await res.json();
      typingEl.remove();
      if (data.ok) {
        activeConvId = data.conversation_id;
        localStorage.setItem(OWNER_KEY, activeConvId);
        const msgWrap = appendMessage('ai', data.reply, data.structured, data.timestamp);
        if (data.usage && data.usage.total_tokens) badge.textContent = 'ai-pro · ' + data.usage.total_tokens + ' tok';
        loadConversations(convSearch.value);
        if (syncChannel) syncChannel.postMessage({ type: 'sync', conversation_id: activeConvId });

        // Async optional AI commentary for deterministic reports (non-blocking)
        if (data.commentary_pending && data.message_id) {
          const noteEl = document.createElement('div');
          noteEl.className = 'ezyai-status-lbl';
          noteEl.textContent = IS_AR ? 'جاري صياغة التحليل التنفيذي...' : 'Generating executive commentary...';
          msgWrap.querySelector('.ezyai-bubble').prepend(noteEl);
          fetch('/ezyai/copilot/chat', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ message: text, conversation_id: activeConvId, permission_mode: modeSel.value, phase: 'commentary', message_id: data.message_id }),
          }).then(r => r.json()).then(cd => {
            noteEl.remove();
            if (cd.ok && cd.reply && !cd.degraded_ai) {
              const cDiv = document.createElement('div');
              cDiv.setAttribute('dir', 'auto');
              cDiv.style.marginBottom = '.5rem';
              cDiv.innerHTML = renderMarkdown(cd.reply);
              msgWrap.querySelector('.ezyai-bubble').prepend(cDiv);
              if (cd.usage && cd.usage.total_tokens) badge.textContent = 'ai-pro · ' + cd.usage.total_tokens + ' tok';
            }
          }).catch(() => { noteEl.remove(); });
        }
      } else {
        appendMessage('ai', data.error || data.message || (IS_AR ? 'الخدمة مشغولة مؤقتًا. يمكنك إعادة المحاولة.' : 'Service temporarily busy. Please retry.'));
        retryBtn.style.display = 'inline-flex';
      }
    } catch (err) {
      typingEl.remove();
      appendMessage('ai', err.name === 'AbortError' ? T.stopped : (IS_AR ? 'تعذر الاتصال بالخدمة. يمكنك إعادة المحاولة.' : 'Connection error. Please retry.'));
      retryBtn.style.display = 'inline-flex';
    } finally {
      stopBtn.style.display = 'none';
      sendBtn.disabled = false;
      isSending = false;
      activeAbort = null;
    }
  }

  stopBtn.onclick = () => { if (activeAbort) activeAbort.abort(); };
  retryBtn.onclick = () => { if (lastPrompt) sendPrompt(lastPrompt); };

  // Enter sends, Shift+Enter adds newline, auto-resize textarea
  inp.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      const text = inp.value.trim();
      if (!text || isSending) return;
      inp.value = '';
      inp.style.height = 'auto';
      sendPrompt(text);
    }
  });
  inp.addEventListener('input', () => {
    inp.style.height = 'auto';
    inp.style.height = Math.min(inp.scrollHeight, 130) + 'px';
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const text = inp.value.trim();
    if (!text || isSending) return;
    inp.value = '';
    inp.style.height = 'auto';
    sendPrompt(text);
  });

  if (syncChannel) {
    syncChannel.onmessage = (ev) => {
      if (ev.data && ev.data.conversation_id) selectConversation(ev.data.conversation_id);
    };
  }

  (async () => {
    await loadConversations();
    if (activeConvId) {
      await selectConversation(activeConvId);
    } else {
      appendMessage('ai', T.welcome);
    }
  })();
})();
</script>

</div>
@endsection
