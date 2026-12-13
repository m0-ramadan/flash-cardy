@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'إعدادات الذكاء الاصطناعي' : 'AI Settings')
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
@php $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en'); @endphp
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h5 class="mb-0">{{ $ezyAr ? 'إعدادات المساعد الذكي' : 'AI Assistant Settings' }}</h5>
    <a href="{{ route('ezyai.assistant') }}" class="btn btn-sm btn-outline-primary">{{ $ezyAr ? 'فتح المساعد الذكي' : 'Open AI Assistant' }}</a>
  </div>
  <div class="card-body">
    <form id="ezyai-settings-form" class="row g-3">
      <div class="col-md-6 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-enabled"><label class="form-check-label" for="s-enabled">{{ $ezyAr ? 'تفعيل المساعد الذكي' : 'Enable AI Assistant' }}</label></div>
      <div class="col-md-6 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-floating"><label class="form-check-label" for="s-floating">{{ $ezyAr ? 'إظهار أيقونة المحادثة العائمة' : 'Show Floating Chat Widget' }}</label></div>
      <div class="col-md-6 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-fullpage"><label class="form-check-label" for="s-fullpage">{{ $ezyAr ? 'تفعيل صفحة المساعد الكاملة' : 'Enable Full-Page Assistant' }}</label></div>
      <div class="col-md-6 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-exports"><label class="form-check-label" for="s-exports">{{ $ezyAr ? 'السماح بتصدير تقارير PDF و Excel و CSV' : 'Allow PDF / Excel / CSV Exports' }}</label></div>
      <div class="col-md-4">
        <label class="form-label">{{ $ezyAr ? 'وضع الصلاحيات' : 'Permission Mode' }}</label>
        <select id="s-mode" class="form-select">
          <option value="READ_ONLY">{{ $ezyAr ? 'للقراءة فقط (افتراضي آمن)' : 'Read Only (Safe Default)' }}</option>
          <option value="APPROVAL_REQUIRED">{{ $ezyAr ? 'يتطلب موافقة بشرية' : 'Approval Required' }}</option>
          <option value="CONTROLLED_AUTOMATION">{{ $ezyAr ? 'أتمتة محكومة' : 'Controlled Automation' }}</option>
        </select>
      </div>
      <div class="col-md-4"><label class="form-label">{{ $ezyAr ? 'الميزانية اليومية (توكن)' : 'Daily Token Budget' }}</label><input type="number" id="s-budget" class="form-control"></div>
      <div class="col-md-4"><label class="form-label">{{ $ezyAr ? 'حد الطلبات / دقيقة' : 'Rate Limit (req/min)' }}</label><input type="number" id="s-rate" class="form-control"></div>
      <div class="col-md-4 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-create"><label class="form-check-label" for="s-create">{{ $ezyAr ? 'السماح بإنشاء السجلات (بموافقة)' : 'Allow Record Creation (with approval)' }}</label></div>
      <div class="col-md-4 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-update"><label class="form-check-label" for="s-update">{{ $ezyAr ? 'السماح بتعديل السجلات (بموافقة)' : 'Allow Record Updates (with approval)' }}</label></div>
      <div class="col-md-4 form-check form-switch"><input class="form-check-input" type="checkbox" id="s-delete"><label class="form-check-label" for="s-delete">{{ $ezyAr ? 'السماح بالحذف المحكوم (موافقة إلزامية)' : 'Allow Controlled Deletion (confirmation required)' }}</label></div>
      <div class="col-12 d-flex align-items-center gap-3">
        <button class="btn btn-primary" type="submit">{{ $ezyAr ? 'حفظ الإعدادات' : 'Save Settings' }}</button>
        <span id="s-status" class="text-success small"></span>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><h5 class="mb-0">{{ $ezyAr ? 'سجل التدقيق والعمليات' : 'Copilot Action Audit Log' }}</h5></div>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>{{ $ezyAr ? 'الوقت' : 'Time' }}</th><th>{{ $ezyAr ? 'العملية' : 'Action' }}</th><th>{{ $ezyAr ? 'الكيان' : 'Entity' }}</th><th>{{ $ezyAr ? 'السجل' : 'Record' }}</th><th>{{ $ezyAr ? 'الحالة' : 'Status' }}</th></tr></thead>
      <tbody id="ezyai-audit-body"><tr><td colspan="5">{{ $ezyAr ? 'جاري التحميل...' : 'Loading...' }}</td></tr></tbody>
    </table>
  </div>
</div>

<script>
(function(){
  const CSRF = '{{ csrf_token() }}';
  const IS_AR = {{ $ezyAr ? 'true' : 'false' }};
  async function load() {
    const r = await fetch('/ezyai/copilot/settings', { headers: { 'Accept': 'application/json' } });
    const d = await r.json();
    if (d.ok) {
      const s = d.settings;
      document.getElementById('s-enabled').checked = !!s.enabled;
      document.getElementById('s-floating').checked = !!s.floating_widget;
      document.getElementById('s-fullpage').checked = !!s.full_page;
      document.getElementById('s-mode').value = s.permission_mode || 'READ_ONLY';
      document.getElementById('s-create').checked = !!s.allow_create;
      document.getElementById('s-update').checked = !!s.allow_update;
      document.getElementById('s-delete').checked = !!s.allow_delete;
      document.getElementById('s-exports').checked = !!s.allow_exports;
      document.getElementById('s-budget').value = s.token_budget_daily || 100000;
      document.getElementById('s-rate').value = s.rate_limit_per_min || 30;
    }
    const ar = await fetch('/ezyai/copilot/audit', { headers: { 'Accept': 'application/json' } });
    const ad = await ar.json();
    const tbody = document.getElementById('ezyai-audit-body');
    tbody.innerHTML = (ad.logs || []).length
      ? ad.logs.map(l => `<tr><td>${l.created_at}</td><td>${l.action}</td><td>${l.entity}</td><td>${l.record_id || '-'}</td><td>${l.status}</td></tr>`).join('')
      : `<tr><td colspan="5">${IS_AR ? 'لا توجد عمليات مسجلة بعد.' : 'No actions logged yet.'}</td></tr>`;
  }
  document.getElementById('ezyai-settings-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('/ezyai/copilot/settings', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify({
        enabled: document.getElementById('s-enabled').checked,
        floating_widget: document.getElementById('s-floating').checked,
        full_page: document.getElementById('s-fullpage').checked,
        permission_mode: document.getElementById('s-mode').value,
        allow_create: document.getElementById('s-create').checked,
        allow_update: document.getElementById('s-update').checked,
        allow_delete: document.getElementById('s-delete').checked,
        allow_exports: document.getElementById('s-exports').checked,
        token_budget_daily: Number(document.getElementById('s-budget').value) || 100000,
        rate_limit_per_min: Number(document.getElementById('s-rate').value) || 30,
      }),
    });
    const d = await res.json();
    document.getElementById('s-status').textContent = d.ok ? (IS_AR ? 'تم الحفظ والتفعيل على الخادم.' : 'Saved & enforced server-side.') : 'Error';
  });
  load();
})();
</script>

</div>
@endsection
