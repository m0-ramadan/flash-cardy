@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en');
  $ezyOwner = 'u_' . (auth('admin')->id() ?? auth()->id() ?? '0');
@endphp
<!-- EZYAI:COPILOT_WIDGET (Authenticated Dashboard Only — Native Theme & Synced) -->
<div id="ezyai-copilot-root" style="position:fixed;bottom:22px;inset-inline-end:22px;z-index:1080;font-family:inherit">
  <button id="ezyai-copilot-fab" type="button" aria-label="{{ $ezyAr ? 'فتح المساعد الذكي' : 'Open AI Assistant' }}" title="{{ $ezyAr ? 'المساعد الذكي' : 'AI Assistant' }}"
    onclick="const p=document.getElementById('ezyai-copilot-panel');p.style.display=p.style.display==='flex'?'none':'flex';if(p.style.display==='flex')window.ezyaiWidgetSync&&window.ezyaiWidgetSync();"
    style="width:52px;height:52px;border-radius:9999px;background:var(--bs-primary,#7367f0);color:#fff;border:none;cursor:pointer;box-shadow:0 8px 24px rgba(15,23,42,.22);display:inline-flex;align-items:center;justify-content:center">
    <img src="/vendor/ezyai/ezycode-robot.png" alt="AI Copilot" style="width:36px;height:36px;object-fit:contain" />
  </button>
  <div id="ezyai-copilot-panel" style="display:none;flex-direction:column;width:min(380px,calc(100vw - 28px));height:min(500px,calc(100vh - 110px));background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:14px;box-shadow:0 16px 40px rgba(15,23,42,.2);margin-bottom:12px;overflow:hidden">
    <div style="padding:.8rem 1rem;background:var(--bs-primary,#7367f0);color:#fff;display:flex;justify-content:space-between;align-items:center">
      <div style="display:flex;align-items:center;gap:8px"><img src="/vendor/ezyai/ezycode-robot.png" alt="" style="width:24px;height:24px;object-fit:contain" /><strong style="font-size:.95rem">{{ $ezyAr ? 'المساعد الذكي' : 'AI Assistant' }}</strong></div>
      <div style="display:flex;align-items:center;gap:10px">
        <a href="{{ route('ezyai.assistant') }}" style="color:#fff;font-size:.8rem;text-decoration:underline">{{ $ezyAr ? 'توسيع' : 'Expand' }}</a>
        <button type="button" onclick="document.getElementById('ezyai-copilot-panel').style.display='none'" style="background:none;border:none;color:#fff;cursor:pointer;font-size:1rem">✕</button>
      </div>
    </div>
    <div id="ezyai-widget-msgs" style="flex:1;padding:.85rem;overflow-y:auto;font-size:.88rem;display:flex;flex-direction:column;gap:.55rem"></div>
    <div style="padding:.6rem;border-top:1px solid var(--bs-border-color,#e2e8f0);display:flex;align-items:flex-end;gap:.45rem">
      <textarea id="ezyai-widget-input" rows="1" dir="auto" style="flex:1;resize:none;padding:.5rem .7rem;border:1px solid var(--bs-border-color,#cbd5e1);border-radius:8px;font-family:inherit;font-size:.88rem" placeholder="{{ $ezyAr ? 'اسأل عن هذه الصفحة...' : 'Ask about this page...' }}"></textarea>
      <button id="ezyai-widget-send" type="button" title="{{ $ezyAr ? 'إرسال' : 'Send' }}" style="width:38px;height:38px;background:var(--bs-primary,#7367f0);color:#fff;border:none;border-radius:8px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
      </button>
    </div>
  </div>
</div>
<script>
(function(){
  const CSRF = '{{ csrf_token() }}';
  const IS_AR = {{ $ezyAr ? 'true' : 'false' }};
  const OWNER_KEY = 'ezyai_active_conv_{{ $ezyOwner }}';
  const box = document.getElementById('ezyai-widget-msgs');
  const inp = document.getElementById('ezyai-widget-input');
  const btn = document.getElementById('ezyai-widget-send');
  const ch = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('ezyai_copilot_sync_{{ $ezyOwner }}') : null;

  function fmtWTime(iso) {
    try {
      return new Intl.DateTimeFormat(IS_AR ? 'ar-EG' : 'en-US', { hour: '2-digit', minute: '2-digit' }).format(iso ? new Date(iso) : new Date());
    } catch { return ''; }
  }

  function wEsc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function appendWidgetMsg(role, content, iso, structured) {
    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;max-width:94%;' + (role === 'user' ? 'align-self:flex-end;align-items:flex-end' : 'align-self:flex-start;align-items:flex-start');
    const d = document.createElement('div');
    d.setAttribute('dir', 'auto');
    d.style.cssText = 'padding:.55rem .75rem;border-radius:10px;white-space:pre-wrap;line-height:1.5;width:100%;' + (role === 'user' ? 'background:var(--bs-primary,#7367f0);color:#fff' : 'background:var(--bs-body-bg,#f1f5f9);color:inherit;border:1px solid var(--bs-border-color,#e2e8f0)');
    d.textContent = content;

    if (structured && structured.metrics) {
      const m = structured.metrics;
      const f = m.financials || {};
      const c = m.counts || {};
      const best = m.best_performing_month;
      const kpi = document.createElement('div');
      kpi.className = 'ezyai-w-kpi';
      kpi.style.cssText = 'display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:8px;font-size:.76rem';
      kpi.innerHTML = `
        <div style="background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px"><div>${IS_AR ? 'الطلبات' : 'Orders'}</div><strong>${c.orders ?? '-'}</strong></div>
        <div style="background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px"><div>${IS_AR ? 'إجمالي المبيعات' : 'Gross Sales'}</div><strong>${f.gross_order_value_egp != null ? Number(f.gross_order_value_egp).toLocaleString() + ' EGP' : '-'}</strong></div>
        <div style="background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px"><div>${IS_AR ? 'الإيراد المحصل' : 'Collected Rev'}</div><strong>${f.collected_revenue_egp != null ? Number(f.collected_revenue_egp).toLocaleString() + ' EGP' : '-'}</strong></div>
        <div style="background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px"><div>${IS_AR ? 'أفضل شهر' : 'Best Month'}</div><strong>${best ? wEsc(best.month) : '-'}</strong></div>
      `;
      d.appendChild(kpi);

      if (Array.isArray(m.monthly_sales) && m.monthly_sales.length) {
        const maxV = Math.max(...m.monthly_sales.map(x => Number(x.total_egp) || 0), 1);
        const bars = m.monthly_sales.map((x, i) => {
          const h = Math.round(((Number(x.total_egp) || 0) / maxV) * 56);
          const px = i * 44 + 8;
          return `<rect x="${px}" y="${62 - h}" width="28" height="${h}" fill="var(--bs-primary,#7367f0)" rx="3"></rect><text x="${px + 14}" y="74" text-anchor="middle" font-size="8" fill="#64748b">${wEsc(x.month.slice(5))}</text>`;
        }).join('');
        const chWrap = document.createElement('div');
        chWrap.className = 'ezyai-w-chart';
        chWrap.style.cssText = 'margin-top:8px;background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px';
        chWrap.innerHTML = `<svg viewBox="0 0 ${m.monthly_sales.length * 44 + 16} 80" width="100%" height="80">${bars}</svg>`;
        d.appendChild(chWrap);
      }

      if (Array.isArray(m.top_products) && m.top_products.length) {
        const rows = m.top_products.slice(0, 4).map(p => `<tr><td style="padding:3px 5px;border-bottom:1px solid #e2e8f0">${wEsc(p.name)}</td><td style="padding:3px 5px;border-bottom:1px solid #e2e8f0">${p.units_sold}</td><td style="padding:3px 5px;border-bottom:1px solid #e2e8f0">${Number(p.revenue_egp).toLocaleString()}</td></tr>`).join('');
        const tWrap = document.createElement('div');
        tWrap.className = 'ezyai-w-tbl';
        tWrap.style.cssText = 'margin-top:8px;overflow-x:auto;background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px';
        tWrap.innerHTML = `<table style="width:100%;border-collapse:collapse;font-size:.73rem"><thead><tr><th style="padding:4px 5px;text-align:start">${IS_AR ? 'أفضل المنتجات' : 'Top Products'}</th><th style="padding:4px 5px">${IS_AR ? 'الكمية' : 'Qty'}</th><th style="padding:4px 5px">EGP</th></tr></thead><tbody>${rows}</tbody></table>`;
        d.appendChild(tWrap);
      }
    }

    if (structured && structured.table && Array.isArray(structured.table.rows) && structured.table.rows.length) {
      const cols = Object.keys(structured.table.rows[0]);
      const head = cols.map(c => `<th style="padding:4px 5px;text-align:start">${wEsc(c)}</th>`).join('');
      const body = structured.table.rows.slice(0, 5).map(r => '<tr>' + cols.map(c => `<td style="padding:3px 5px;border-bottom:1px solid #e2e8f0">${wEsc(r[c])}</td>`).join('') + '</tr>').join('');
      const tw = document.createElement('div');
      tw.className = 'ezyai-w-tbl';
      tw.style.cssText = 'margin-top:8px;overflow-x:auto;background:var(--bs-card-bg,#fff);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px';
      tw.innerHTML = `<table style="width:100%;border-collapse:collapse;font-size:.73rem"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>`;
      d.appendChild(tw);
    }

    if (structured && structured.exports) {
      const ex = document.createElement('div');
      ex.className = 'ezyai-w-exports';
      ex.style.cssText = 'display:flex;gap:5px;flex-wrap:wrap;margin-top:8px';
      ex.innerHTML = `
        <a href="${structured.exports.pdf}" download style="padding:3px 7px;border-radius:5px;background:var(--bs-primary,#7367f0);color:#fff;text-decoration:none;font-size:.72rem">PDF</a>
        <a href="${structured.exports.xlsx}" download style="padding:3px 7px;border-radius:5px;background:var(--bs-primary,#7367f0);color:#fff;text-decoration:none;font-size:.72rem">Excel</a>
        <a href="${structured.exports.csv}" download style="padding:3px 7px;border-radius:5px;background:var(--bs-primary,#7367f0);color:#fff;text-decoration:none;font-size:.72rem">CSV</a>
        <a href="{{ route('ezyai.assistant') }}" style="padding:3px 7px;border-radius:5px;border:1px solid var(--bs-primary,#7367f0);color:var(--bs-primary,#7367f0);text-decoration:none;font-size:.72rem">${IS_AR ? 'عرض التقرير بالتفصيل' : 'View full report'}</a>
      `;
      d.appendChild(ex);
    }

    const ts = document.createElement('div');
    ts.className = 'ezyai-w-ts';
    ts.style.cssText = 'font-size:.72rem;color:#475569;margin-top:2px';
    ts.textContent = fmtWTime(iso);
    wrap.appendChild(d);
    wrap.appendChild(ts);
    box.appendChild(wrap);
    box.scrollTop = box.scrollHeight;
    return wrap;
  }

  async function loadActive() {
    const cid = localStorage.getItem(OWNER_KEY);
    if (!cid) { box.innerHTML = `<div style="color:#64748b">${IS_AR ? 'المساعد الذكي جاهز لمساعدتك.' : 'AI Assistant ready.'}</div>`; return; }
    const res = await fetch('/ezyai/copilot/conversations/' + cid + '/messages', { headers: { 'Accept': 'application/json' } });
    if (!res.ok) return;
    const data = await res.json();
    box.innerHTML = '';
    (data.messages || []).forEach(m => appendWidgetMsg(m.role, m.content, m.created_at, m.structured));
  }
  window.ezyaiWidgetSync = loadActive;

  async function submitWidget() {
    const text = inp.value.trim();
    if (!text) return;
    inp.value = '';
    // 1. Optimistic user message displayed IMMEDIATELY before network call
    appendWidgetMsg('user', text, new Date().toISOString());
    // 2. Independent assistant processing bubble with robot avatar, 3 animated dots & live elapsed time
    const wait = document.createElement('div');
    wait.className = 'ezyai-w-typing';
    wait.style.cssText = 'align-self:flex-start;background:var(--bs-body-bg,#f1f5f9);border:1px solid var(--bs-border-color,#e2e8f0);padding:.55rem .75rem;border-radius:10px;display:flex;align-items:center;gap:8px;font-size:.8rem;color:#475569';
    wait.innerHTML = `<img src="/vendor/ezyai/ezycode-robot.png" style="width:20px;height:20px;object-fit:contain" /><span>${IS_AR ? 'جاري فهم طلبك...' : 'Understanding your request...'} <strong class="ezyai-w-el">0.0s</strong></span>`;
    box.appendChild(wait);
    box.scrollTop = box.scrollHeight;
    const t0 = performance.now();
    const timer = setInterval(() => { const el = wait.querySelector('.ezyai-w-el'); if (el) el.textContent = ((performance.now() - t0) / 1000).toFixed(1) + 's'; }, 100);
    try {
      const res = await fetch('/ezyai/copilot/chat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ message: text, conversation_id: localStorage.getItem(OWNER_KEY) || null, page_context: { route: window.location.pathname } }),
      });
      clearInterval(timer);
      wait.remove();
      const data = await res.json();
      if (data.ok && data.conversation_id) {
        localStorage.setItem(OWNER_KEY, data.conversation_id);
        appendWidgetMsg('assistant', data.reply || '', data.timestamp, data.structured);
        if (ch) ch.postMessage({ type: 'sync', conversation_id: data.conversation_id });
      } else {
        appendWidgetMsg('assistant', data.error || (IS_AR ? 'الخدمة مشغولة مؤقتًا. يمكنك إعادة المحاولة.' : 'Service temporarily busy. Please retry.'));
      }
    } catch {
      clearInterval(timer);
      wait.remove();
      appendWidgetMsg('assistant', IS_AR ? 'تعذر الاتصال بالخدمة. يمكنك إعادة المحاولة.' : 'Connection error. Please retry.');
    }
  }
  btn.onclick = submitWidget;
  inp.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); submitWidget(); } });
  if (ch) ch.onmessage = () => loadActive();

  // Native AI Field Writing Assistant for eligible non-sensitive admin form fields
  const ELIGIBLE_RE = /(name|title|subtitle|desc|content|body|meta_|keyword|terms|instruction|summary|question|answer)/i;
  const SENSITIVE_RE = /(password|email|phone|price|stock|qty|quantity|token|secret|sku|slug|_method|^id$)/i;
  let activeTarget = null;

  const modal = document.createElement('div');
  modal.id = 'ezyai-writer-modal';
  modal.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:1090;align-items:center;justify-content:center;padding:16px';
  modal.innerHTML = `<div style="background:var(--bs-card-bg,#fff);color:var(--bs-body-color,#0f172a);border-radius:12px;max-width:560px;width:100%;padding:18px;box-shadow:0 16px 40px rgba(0,0,0,.25)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <div style="display:flex;align-items:center;gap:8px"><img src="/vendor/ezyai/ezycode-robot.png" style="width:24px;height:24px" /><strong>${IS_AR ? 'مساعد الكتابة بالذكاء الاصطناعي' : 'AI Writing Assistant'}</strong></div>
      <button type="button" id="ezyai-w-close" style="border:none;background:none;font-size:18px;cursor:pointer">✕</button>
    </div>
    <div style="margin-bottom:8px">
      <label style="font-size:.78rem;color:#64748b">${IS_AR ? 'النص الأصلي في الحقل:' : 'Original Field Content:'}</label>
      <div id="ezyai-w-original" dir="auto" style="background:var(--bs-body-bg,#f8fafc);border:1px solid var(--bs-border-color,#e2e8f0);border-radius:6px;padding:6px 8px;font-size:.82rem;max-height:70px;overflow:auto;color:#475569"></div>
    </div>
    <div style="display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap">
      <select id="ezyai-w-action" class="form-select form-select-sm" style="flex:1">
        <option value="generate">${IS_AR ? 'توليد محتوى جديد' : 'Generate New Content'}</option>
        <option value="improve">${IS_AR ? 'تحسين النص' : 'Improve'}</option>
        <option value="rewrite">${IS_AR ? 'إعادة صياغة' : 'Rewrite'}</option>
        <option value="translate">${IS_AR ? 'ترجمة' : 'Translate'}</option>
        <option value="shorten">${IS_AR ? 'اختصار' : 'Shorten'}</option>
        <option value="expand">${IS_AR ? 'توسيع' : 'Expand'}</option>
        <option value="grammar">${IS_AR ? 'تصحيح إملائي ونحوي' : 'Fix Grammar'}</option>
        <option value="seo">${IS_AR ? 'تحسين SEO' : 'SEO Optimize'}</option>
      </select>
      <select id="ezyai-w-lang" class="form-select form-select-sm" style="width:110px">
        <option value="ar" ${IS_AR ? 'selected' : ''}>العربية</option>
        <option value="en" ${!IS_AR ? 'selected' : ''}>English</option>
      </select>
      <button type="button" id="ezyai-w-run" class="btn btn-primary btn-sm">${IS_AR ? 'توليد' : 'Generate'}</button>
    </div>
    <input id="ezyai-w-custom" class="form-control form-control-sm" dir="auto" style="margin-bottom:8px" placeholder="${IS_AR ? 'تعليمات إضافية اختيارية...' : 'Optional custom instructions...'}" />
    <label style="font-size:.78rem;color:#64748b">${IS_AR ? 'المعاينة المُولَّدة (قابلة للتعديل):' : 'Generated Editable Preview:'}</label>
    <textarea id="ezyai-w-preview" class="form-control form-control-sm" rows="4" dir="auto" placeholder="${IS_AR ? 'اضغط توليد لعرض النتيجة هنا...' : 'Click Generate to preview result here...'}"></textarea>
    <div id="ezyai-w-status" style="font-size:.78rem;color:#64748b;margin-top:6px"></div>
    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px">
      <button type="button" id="ezyai-w-cancel" class="btn btn-outline-secondary btn-sm">${IS_AR ? 'إلغاء' : 'Cancel'}</button>
      <button type="button" id="ezyai-w-apply" class="btn btn-primary btn-sm" disabled>${IS_AR ? 'تطبيق في الحقل' : 'Apply to Field'}</button>
    </div>
  </div>`;
  document.body.appendChild(modal);

  document.getElementById('ezyai-w-close').onclick = () => { modal.style.display = 'none'; };
  document.getElementById('ezyai-w-cancel').onclick = () => { modal.style.display = 'none'; };
  document.getElementById('ezyai-w-apply').onclick = () => {
    if (activeTarget) {
      activeTarget.value = document.getElementById('ezyai-w-preview').value;
      activeTarget.dispatchEvent(new Event('input', { bubbles: true }));
      activeTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }
    modal.style.display = 'none';
  };
  document.getElementById('ezyai-w-run').onclick = async () => {
    if (!activeTarget) return;
    const st = document.getElementById('ezyai-w-status');
    const prev = document.getElementById('ezyai-w-preview');
    const applyBtn = document.getElementById('ezyai-w-apply');
    const runBtn = document.getElementById('ezyai-w-run');
    prev.value = '';
    applyBtn.disabled = true;
    runBtn.disabled = true;
    const t0 = performance.now();
    const timer = setInterval(() => { st.textContent = (IS_AR ? 'جاري التوليد... ' : 'Generating... ') + ((performance.now() - t0) / 1000).toFixed(1) + 's'; }, 100);
    const ctx = {};
    const frm = activeTarget.closest('form');
    if (frm) {
      frm.querySelectorAll('input[name],textarea[name]').forEach(el => {
        if (el.name && !SENSITIVE_RE.test(el.name) && el.value) ctx[el.name] = el.value.slice(0, 200);
      });
    }
    try {
      const r = await fetch('/ezyai/copilot/write', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({
          field_name: activeTarget.name || 'content',
          field_label: (activeTarget.id && document.querySelector(`label[for="${activeTarget.id}"]`)?.textContent?.trim()) || activeTarget.closest('.mb-3,.form-group')?.querySelector('label')?.textContent?.trim() || '',
          action: document.getElementById('ezyai-w-action').value,
          current_value: activeTarget.value || '',
          form_context: ctx,
          target_lang: document.getElementById('ezyai-w-lang').value,
          custom_instruction: document.getElementById('ezyai-w-custom').value.trim() || null,
        }),
      });
      clearInterval(timer);
      const d = await r.json();
      if (d.ok && d.generated_text) {
        prev.value = d.generated_text;
        applyBtn.disabled = false;
        const warn = (d.warnings || []).includes('unchanged_output') ? (IS_AR ? ' — تنبيه: النتيجة مطابقة للأصل' : ' — Note: output unchanged') : '';
        st.textContent = (IS_AR ? 'تم التوليد' : 'Generated') + (d.total_tokens ? ` (${d.total_tokens} tok)` : '') + warn;
      } else {
        st.textContent = d.error || 'Error';
      }
    } catch (e) { clearInterval(timer); st.textContent = e.message; }
    finally { runBtn.disabled = false; }
  };

  function attachFieldButtons() {
    document.querySelectorAll('form input[type="text"][name], form textarea[name]').forEach(el => {
      if (el.dataset.ezyaiBound || el.closest('#ezyai-copilot-root') || el.closest('#ezyai-writer-modal') || el.closest('#ezyai-assistant-shell')) return;
      const n = el.name || '';
      if (!ELIGIBLE_RE.test(n) || SENSITIVE_RE.test(n)) return;
      el.dataset.ezyaiBound = '1';
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'ezyai-field-btn btn btn-xs btn-outline-primary';
      b.style.cssText = 'margin-top:4px;padding:2px 8px;font-size:12px;display:inline-flex;align-items:center;gap:4px';
      b.innerHTML = `<img src="/vendor/ezyai/ezycode-robot.png" style="width:14px;height:14px" /><span>${IS_AR ? 'كتابة بالذكاء الاصطناعي' : 'AI Write'}</span>`;
      b.onclick = () => {
        activeTarget = el;
        document.getElementById('ezyai-w-original').textContent = el.value || (IS_AR ? '(فارغ)' : '(empty)');
        document.getElementById('ezyai-w-preview').value = '';
        document.getElementById('ezyai-w-apply').disabled = true;
        document.getElementById('ezyai-w-status').textContent = '';
        modal.style.display = 'flex';
      };
      el.insertAdjacentElement('afterend', b);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', attachFieldButtons);
  else attachFieldButtons();
})();
</script>
