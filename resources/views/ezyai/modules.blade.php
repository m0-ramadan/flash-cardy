@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'إدارة الإضافات' : 'Module Manager')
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
<div id="ezyai-module-manager" dir="{{ $ezyAr ? 'rtl' : 'ltr' }}">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
      <h4 class="mb-1 fw-bold">{{ $ezyAr ? 'إدارة الإضافات' : 'EzyCode AI OS Module Manager' }}</h4>
      <small class="text-muted">{{ $ezyAr ? 'تثبيت وتفعيل وتعطيل الوحدات الاختيارية مع حماية الوحدات الأساسية وبيانات GEO' : 'Install, enable, or disable optional modules while protecting core modules and saved GEO data' }}</small>
    </div>
    <span class="badge bg-label-success bg-success-subtle text-success font-monospace">v{{ $resolvedVersion }}</span>
  </div>

  <div class="row g-3">
    @foreach(($modules ?? []) as $key => $mod)
    <div class="col-md-4">
      <div class="card h-100">
        <div class="card-body d-flex flex-column justify-content-between">
          <div>
            <div class="d-flex justify-content-between align-items-center mb-1">
              <strong class="font-monospace">{{ $mod['name'] ?? $key }}</strong>
              <span class="badge {{ !empty($mod['core']) ? 'bg-secondary' : (!empty($mod['enabled']) ? 'bg-success' : 'bg-warning text-dark') }}">
                {{ !empty($mod['core']) ? ($ezyAr ? 'أساسية' : 'CORE') : (!empty($mod['enabled']) ? ($ezyAr ? 'مُفعّلة' : 'ENABLED') : ($ezyAr ? 'معطّلة' : 'DISABLED')) }}
              </span>
            </div>
            <div class="small text-muted font-monospace mb-2">{{ $key }} · v{{ $mod['version'] ?? $resolvedVersion }}</div>
          </div>
          <div class="d-flex gap-2 mt-2">
            @if(empty($mod['core']))
              <button type="button" data-module="{{ $key }}" class="btn btn-sm {{ !empty($mod['enabled']) ? 'btn-outline-warning' : 'btn-outline-success' }} ezyai-mod-toggle">
                {{ !empty($mod['enabled']) ? ($ezyAr ? 'تعطيل' : 'Disable') : ($ezyAr ? 'تفعيل' : 'Enable') }}
              </button>
            @else
              <span class="small text-muted">{{ $ezyAr ? 'وحدة أساسية محمية' : 'Protected core module' }}</span>
            @endif
          </div>
        </div>
      </div>
    </div>
    @endforeach
  </div>
</div>

</div>
@endsection
