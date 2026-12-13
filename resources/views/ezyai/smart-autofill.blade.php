{{-- EzyCode AI OS — Universal Smart Form Autofill (Native Host-Adaptive Component) --}}
@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en');
@endphp
<div class="ezyai-autofill-bar d-flex flex-wrap align-items-center gap-2 my-3" data-ezyai-autofill="1" dir="{{ $ezyAr ? 'rtl' : 'ltr' }}">
  <button type="button" class="btn btn-primary btn-sm ezyai-autofill-trigger">
    <span>✨</span>
    <span>{{ $ezyAr ? 'ملء باقي الحقول بالذكاء الاصطناعي' : 'Fill Remaining Fields with AI' }}</span>
  </button>
  <button type="button" class="btn btn-outline-danger btn-sm d-none ezyai-autofill-cancel">
    {{ $ezyAr ? 'إلغاء' : 'Cancel' }}
  </button>
  <button type="button" class="btn btn-outline-secondary btn-sm d-none ezyai-autofill-undo">
    {{ $ezyAr ? 'تراجع عن الملء الذكي' : 'Undo AI Autofill' }}
  </button>
  <div class="w-100 d-none ezyai-autofill-progress-wrap mt-2">
    <div class="d-flex justify-content-between small text-muted mb-1">
      <span class="ezyai-autofill-stage">{{ $ezyAr ? 'جارٍ التحضير...' : 'Preparing...' }}</span>
      <span class="ezyai-autofill-pct fw-semibold">0%</span>
    </div>
    <div class="progress" style="height:6px;">
      <div class="progress-bar bg-primary ezyai-autofill-pbar" role="progressbar" style="width:0%"></div>
    </div>
  </div>
  <div class="w-100 alert alert-success small d-none mb-0 mt-2 ezyai-autofill-summary" role="status"></div>
</div>

<script>
(function () {
  if (window.__ezyaiSmartAutofillInit) return;
  window.__ezyaiSmartAutofillInit = true;

  const isAr = @json($ezyAr);
  const csrf = @json(csrf_token());
  const endpoint = @json(url('/ezyai/forms/autofill'));
  const EXCLUDED_TYPES = new Set(['hidden', 'password', 'file', 'submit', 'button', 'reset', 'image']);
  const EXCLUDED_NAMES = /(_token|csrf|password|secret|api_key|access_token|remember)/i;

  function detectLocale(el) {
    const idName = ((el.name || '') + ' ' + (el.id || '')).toLowerCase();
    if (/(\[en\]|_en$|-en$|english)/.test(idName)) return 'en';
    if (/(\[ar\]|_ar$|-ar$|arabic)/.test(idName)) return 'ar';
    return isAr ? 'ar' : 'en';
  }

  function findLabel(form, el) {
    if (el.id) {
      const lbl = form.querySelector('label[for="' + CSS.escape(el.id) + '"]');
      if (lbl) return lbl.textContent.trim();
    }
    const parentLbl = el.closest('label');
    if (parentLbl) return parentLbl.textContent.trim();
    return el.getAttribute('placeholder') || el.name || el.id || '';
  }

  function readFieldValue(el) {
    if (window.CKEDITOR && el.id && window.CKEDITOR.instances[el.id]) {
      return window.CKEDITOR.instances[el.id].getData();
    }
    if (window.tinymce && el.id && window.tinymce.get(el.id)) {
      return window.tinymce.get(el.id).getContent();
    }
    if (el.type === 'checkbox') return el.checked ? (el.value || '1') : '';
    if (el.type === 'radio') return el.checked ? el.value : '';
    if (el.tagName === 'SELECT' && el.multiple) {
      return Array.from(el.selectedOptions).map(o => o.value).filter(Boolean);
    }
    return el.value || '';
  }

  function applyFieldValue(el, value) {
    // Rich text editors
    if (window.CKEDITOR && el.id && window.CKEDITOR.instances[el.id]) {
      window.CKEDITOR.instances[el.id].setData(String(value));
      return true;
    }
    if (window.tinymce && el.id && window.tinymce.get(el.id)) {
      window.tinymce.get(el.id).setContent(String(value));
      return true;
    }
    // Select2 & Native Select
    if (el.tagName === 'SELECT') {
      const vals = Array.isArray(value) ? value.map(String) : [String(value)];
      let matched = false;
      Array.from(el.options).forEach(opt => {
        if (vals.includes(String(opt.value))) {
          opt.selected = true;
          matched = true;
        }
      });
      if (!matched) return false;
      el.dispatchEvent(new Event('change', { bubbles: true }));
      if (window.jQuery && window.jQuery(el).data('select2')) {
        window.jQuery(el).val(Array.isArray(value) ? vals : vals[0]).trigger('change');
      }
      return true;
    }
    // React / Vue controlled input support via native prototype setter
    const proto = el.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;
    const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;
    if (setter) setter.call(el, String(value));
    else el.value = String(value);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    return true;
  }

  function discoverForm(form) {
    const els = Array.from(form.querySelectorAll('input, textarea, select'));
    const fields = [];
    const elMap = new Map();
    let primaryName = '';

    for (const el of els) {
      const type = (el.type || el.tagName).toLowerCase();
      if (EXCLUDED_TYPES.has(type) || el.disabled || el.readOnly) continue;
      const fid = el.name || el.id;
      if (!fid || EXCLUDED_NAMES.test(fid)) continue;
      if (elMap.has(fid)) continue;

      const val = readFieldValue(el);
      if (!primaryName && /(name|title)/i.test(fid) && typeof val === 'string' && val.trim().length > 0) {
        primaryName = val.trim();
      }

      const desc = {
        field_id: fid,
        field_type: el.tagName === 'SELECT' ? 'select' : (el.tagName === 'TEXTAREA' ? 'textarea' : type),
        label: findLabel(form, el),
        locale: detectLocale(el),
        current_value: val,
        max_length: el.maxLength > 0 ? el.maxLength : undefined,
        required: !!el.required,
      };
      if (el.tagName === 'SELECT') {
        desc.options = Array.from(el.options)
          .filter(o => o.value !== '')
          .slice(0, 60)
          .map(o => ({ value: o.value, label: (o.textContent || '').trim() }));
      }
      fields.push(desc);
      elMap.set(fid, el);
    }
    return { primaryName, fields, elMap };
  }

  document.querySelectorAll('.ezyai-autofill-bar').forEach(bar => {
    const form = bar.closest('form');
    if (!form) return;
    const btnRun = bar.querySelector('.ezyai-autofill-trigger');
    const btnCancel = bar.querySelector('.ezyai-autofill-cancel');
    const btnUndo = bar.querySelector('.ezyai-autofill-undo');
    const progWrap = bar.querySelector('.ezyai-autofill-progress-wrap');
    const stageEl = bar.querySelector('.ezyai-autofill-stage');
    const pctEl = bar.querySelector('.ezyai-autofill-pct');
    const pbar = bar.querySelector('.ezyai-autofill-pbar');
    const summaryEl = bar.querySelector('.ezyai-autofill-summary');

    let controller = null;
    let undoSnapshot = [];

    function setProgress(pct, label) {
      progWrap.classList.remove('d-none');
      pctEl.textContent = pct + '%';
      pbar.style.width = pct + '%';
      stageEl.textContent = label;
    }

    btnCancel.addEventListener('click', () => {
      if (controller) controller.abort();
      btnCancel.classList.add('d-none');
      btnRun.disabled = false;
      setProgress(0, isAr ? 'تم إلغاء العملية' : 'Cancelled');
    });

    btnUndo.addEventListener('click', () => {
      for (const item of undoSnapshot) {
        applyFieldValue(item.el, item.prevValue);
        item.el.classList.remove('is-valid');
      }
      undoSnapshot = [];
      btnUndo.classList.add('d-none');
      summaryEl.className = 'w-100 alert alert-warning small mb-0 mt-2 ezyai-autofill-summary';
      summaryEl.textContent = isAr ? 'تم التراجع عن الحقول المملوءة بالذكاء الاصطناعي فقط.' : 'Reverted AI-applied fields only.';
      summaryEl.classList.remove('d-none');
    });

    btnRun.addEventListener('click', async () => {
      if (btnRun.disabled) return;
      btnRun.disabled = true;
      btnCancel.classList.remove('d-none');
      summaryEl.classList.add('d-none');

      try {
        setProgress(10, isAr ? 'اكتشاف الحقول...' : 'Discovering fields...');
        const { primaryName, fields, elMap } = discoverForm(form);
        if (!primaryName) {
          throw new Error(isAr ? 'أدخل الاسم الرئيسي أولاً ثم اضغط ملء باقي الحقول.' : 'Enter the primary name first before running Smart Autofill.');
        }

        // Snapshot current values to detect concurrent manual edits while AI runs
        const preSnapshot = new Map();
        elMap.forEach((el, fid) => preSnapshot.set(fid, JSON.stringify(readFieldValue(el))));

        setProgress(35, isAr ? 'توليد المحتوى والتحقق من الخيارات...' : 'Generating field-aware content...');
        controller = new AbortController();
        const idemKey = 'af_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);

        const res = await fetch(endpoint, {
          method: 'POST',
          signal: controller.signal,
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({
            entity: { type: 'record', name: primaryName },
            mode: 'fill_empty',
            idempotency_key: idemKey,
            fields,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || (isAr ? 'تعذر إكمال الملء الذكي' : 'Autofill request failed'));

        setProgress(85, isAr ? 'تطبيق القيم المعتمدة...' : 'Applying validated values...');
        undoSnapshot = [];
        let appliedCount = 0;

        for (const f of (data.fields || [])) {
          if (f.status !== 'ready') continue;
          const el = elMap.get(f.field_id);
          if (!el) continue;
          // Concurrent manual edit protection
          if (JSON.stringify(readFieldValue(el)) !== preSnapshot.get(f.field_id)) continue;
          const prevVal = readFieldValue(el);
          if (applyFieldValue(el, f.value)) {
            undoSnapshot.push({ el, prevValue: prevVal });
            el.classList.add('is-valid');
            appliedCount++;
          }
        }

        setProgress(100, isAr ? 'اكتملت المعالجة' : 'Completed');
        const s = data.summary || {};
        summaryEl.className = 'w-100 alert alert-success small mb-0 mt-2 ezyai-autofill-summary';
        summaryEl.textContent = isAr
          ? `تم اكتشاف ${s.discovered ?? fields.length} حقلاً · تم ملء ${appliedCount} حقلاً بالذكاء الاصطناعي · تم الاحتفاظ بـ ${s.preserved ?? 0} حقول موجودة · ${s.requires_review ?? 0} حقول تحتاج إلى مراجعة.`
          : `Discovered ${s.discovered ?? fields.length} fields · Filled ${appliedCount} with AI · Preserved ${s.preserved ?? 0} existing · ${s.requires_review ?? 0} require review.`;
        summaryEl.classList.remove('d-none');
        if (undoSnapshot.length > 0) btnUndo.classList.remove('d-none');
      } catch (e) {
        if (e.name !== 'AbortError') {
          summaryEl.className = 'w-100 alert alert-danger small mb-0 mt-2 ezyai-autofill-summary';
          summaryEl.textContent = e.message;
          summaryEl.classList.remove('d-none');
        }
      } finally {
        btnRun.disabled = false;
        btnCancel.classList.add('d-none');
        controller = null;
      }
    });
  });
})();
</script>
