@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'مركز التحديثات' : 'Update Center')
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en');
  $manifestPath = base_path('.ezyai/manifest.json');
  $manifestData = file_exists($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : null;
  $resolvedVersion = is_array($manifestData) && !empty($manifestData['version'])
    ? $manifestData['version']
    : ($installedVersion ?? 'unknown');
@endphp
<div id="ezyai-update-center" dir="{{ $ezyAr ? 'rtl' : 'ltr' }}">
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="mb-1 fw-bold">{{ $ezyAr ? 'مركز التحديثات' : 'EzyCode AI OS Update Center' }}</h4>
        <small class="text-muted">{{ $ezyAr ? 'تحديثات موقّعة رقمياً (Ed25519 + SHA-256) مع نسخ احتياطي واستعادة تلقائية' : 'Cryptographically signed updates (Ed25519 + SHA-256) with automatic backup & rollback' }}</small>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" id="ezyai-btn-check" class="btn btn-outline-primary btn-sm">
          {{ $ezyAr ? 'البحث عن تحديثات' : 'Check for Updates' }}
        </button>
        <button type="button" id="ezyai-btn-update" class="btn btn-success btn-sm d-none">
          {{ $ezyAr ? 'تحديث الآن' : 'Update Now' }}
        </button>
        <button type="button" id="ezyai-btn-rollback" class="btn btn-outline-warning btn-sm d-none">
          {{ $ezyAr ? 'استعادة الإصدار السابق' : 'Restore Previous Version' }}
        </button>
      </div>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-4">
        <div class="col-md-4">
          <div class="p-3 rounded border">
            <div class="small text-muted">{{ $ezyAr ? 'الإصدار المثبت' : 'Installed Version' }}</div>
            <div class="fs-5 fw-bold font-monospace" id="ezyai-installed-ver">{{ $resolvedVersion }}</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded border">
            <div class="small text-muted">{{ $ezyAr ? 'أحدث إصدار متوافق' : 'Latest Compatible Version' }}</div>
            <div class="fs-5 fw-bold font-monospace text-success" id="ezyai-latest-ver">—</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded border">
            <div class="small text-muted">{{ $ezyAr ? 'التوافق والأمان' : 'Compatibility & Security' }}</div>
            <div class="fw-semibold" id="ezyai-compat-status">{{ $ezyAr ? 'جاهز للفحص' : 'Ready to check' }}</div>
          </div>
        </div>
      </div>

      <div id="ezyai-update-progress" class="alert alert-info d-none small"></div>
      <div id="ezyai-release-notes" class="p-3 rounded border small mb-3 d-none"></div>
    </div>
  </div>
</div>

<script>
(function () {
  const isAr = @json($ezyAr);
  const installedVer = @json($resolvedVersion);
  const btnCheck = document.getElementById('ezyai-btn-check');
  const btnUpdate = document.getElementById('ezyai-btn-update');
  const latestEl = document.getElementById('ezyai-latest-ver');
  const statusEl = document.getElementById('ezyai-compat-status');
  const progEl = document.getElementById('ezyai-update-progress');
  const notesEl = document.getElementById('ezyai-release-notes');

  if (!btnCheck) return;

  btnCheck.addEventListener('click', async () => {
    btnCheck.disabled = true;
    statusEl.textContent = isAr ? 'جارٍ الفحص...' : 'Checking...';
    progEl.className = 'alert alert-info small';
    progEl.textContent = isAr ? 'جارٍ الاتصال بخادم التحديثات الموقّعة...' : 'Contacting signed release server...';
    progEl.classList.remove('d-none');

    try {
      const base = @json(rtrim((string) env('AI_BASE_URL', 'https://ai.ezycode.dev/v1'), '/')).replace(/\/v1$/, '');
      const res = await fetch(base + '/api/updates/check?installed_version=' + encodeURIComponent(installedVer), {
        headers: { 'Accept': 'application/json' }
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(data.message || (isAr ? 'تعذر الاتصال بخادم التحديثات' : 'Unable to reach update server'));

      const latest = data.latest_version || data.release?.version || installedVer;
      latestEl.textContent = latest;

      if (latest && latest !== installedVer) {
        statusEl.textContent = isAr ? 'يتوفر تحديث متوافق وموقّع' : 'Signed compatible update available';
        progEl.className = 'alert alert-success small';
        progEl.textContent = isAr
          ? 'يتوفر الإصدار ' + latest + ' جاهز للتثبيت الآمن بضغطة زر.'
          : 'Version ' + latest + ' is available for one-click secure installation.';
        btnUpdate?.classList.remove('d-none');
        if (data.release?.release_notes || data.release_notes) {
          notesEl.textContent = data.release?.release_notes || data.release_notes;
          notesEl.classList.remove('d-none');
        }
      } else {
        statusEl.textContent = isAr ? 'محدّث بالكامل ✓' : 'Up to date ✓';
        progEl.className = 'alert alert-success small';
        progEl.textContent = isAr
          ? 'أنت تستخدم أحدث إصدار متوافق (' + installedVer + ').'
          : 'You are running the latest compatible version (' + installedVer + ').';
        btnUpdate?.classList.add('d-none');
      }
    } catch (e) {
      statusEl.textContent = isAr ? 'تعذر الفحص' : 'Check failed';
      progEl.className = 'alert alert-danger small';
      progEl.textContent = e.message;
    } finally {
      btnCheck.disabled = false;
    }
  });

  const btnRollback = document.getElementById('ezyai-btn-rollback');
  const csrf = @json(csrf_token());

  btnUpdate?.addEventListener('click', async () => {
    btnUpdate.disabled = true;
    progEl.className = 'alert alert-info small';
    progEl.textContent = isAr
      ? 'جارٍ تحميل الحزمة الموقّعة والتحقق من SHA-256 وأخذ نسخة احتياطية وتطبيق التحديث على السيرفر...'
      : 'Downloading signed package, verifying SHA-256, creating backup, and applying update on server...';
    progEl.classList.remove('d-none');
    try {
      const res = await fetch(@json(url('/ezyai/updates/apply')), {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({})
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) throw new Error(data.message || (isAr ? 'فشل التحديث' : 'Update failed'));
      document.getElementById('ezyai-installed-ver').textContent = data.installed_version || latestEl.textContent;
      statusEl.textContent = isAr ? 'تم التحديث بنجاح ✓' : 'Updated successfully ✓';
      progEl.className = 'alert alert-success small';
      progEl.textContent = isAr
        ? 'تم التحديث إلى الإصدار ' + data.installed_version + ' بنجاح مع نسخة احتياطية آمنة (' + data.backup_id + ').'
        : data.message;
      btnUpdate.classList.add('d-none');
      btnRollback?.classList.remove('d-none');
    } catch (e) {
      progEl.className = 'alert alert-danger small';
      progEl.textContent = e.message;
    } finally {
      btnUpdate.disabled = false;
    }
  });

  btnRollback?.addEventListener('click', async () => {
    btnRollback.disabled = true;
    try {
      const res = await fetch(@json(url('/ezyai/updates/rollback')), {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({})
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) throw new Error(data.message || (isAr ? 'فشلت الاستعادة' : 'Rollback failed'));
      document.getElementById('ezyai-installed-ver').textContent = data.restored_version || installedVer;
      progEl.className = 'alert alert-warning small';
      progEl.textContent = isAr ? 'تمت استعادة الإصدار السابق بنجاح.' : data.message;
    } catch (e) {
      progEl.className = 'alert alert-danger small';
      progEl.textContent = e.message;
    } finally {
      btnRollback.disabled = false;
    }
  });
})();
</script>

</div>
@endsection
