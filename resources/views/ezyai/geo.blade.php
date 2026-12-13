@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'تحسين الظهور في إجابات الذكاء الاصطناعي' : 'GEO Intelligence')
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en');
  $savedUrl = is_array($frontendDomain ?? null) ? ($frontendDomain['frontend_url'] ?? '') : ($frontendDomain->frontend_url ?? '');
  $connStatus = is_array($frontendDomain ?? null) ? ($frontendDomain['connection_status'] ?? 'NOT_CONFIGURED') : ($frontendDomain->connection_status ?? 'NOT_CONFIGURED');
  $detectedFw = is_array($frontendDomain ?? null) ? ($frontendDomain['detected_framework'] ?? 'UNKNOWN') : ($frontendDomain->detected_framework ?? 'UNKNOWN');
  $httpStatus = is_array($frontendDomain ?? null) ? ($frontendDomain['http_status'] ?? '—') : ($frontendDomain->http_status ?? '—');
  $sslStatus = is_array($frontendDomain ?? null) ? (!empty($frontendDomain['ssl_status']) ? 'HTTPS' : '—') : (!empty($frontendDomain->ssl_status) ? 'HTTPS' : '—');
  $hasDomain = !empty($savedUrl);
  $a = is_array($latestAudit ?? null) ? $latestAudit : [];
  $hist = is_array($auditHistory ?? null) ? $auditHistory : [];
  $pages = is_array($a['pages'] ?? null) ? $a['pages'] : [];
  $recs = is_array($a['ai_recommendations'] ?? null) ? $a['ai_recommendations'] : [];
  $connLabel = $connStatus === 'CONNECTED' ? ($ezyAr ? 'متصل' : 'Connected') : ($hasDomain ? ($ezyAr ? 'محفوظ' : 'Saved') : ($ezyAr ? 'غير مُعدّ' : 'Not Configured'));

  // Real deterministic analytics aggregations (zero fabricated numbers)
  $discCount = (int) ($a['pages_discovered'] ?? 0);
  $anCount = (int) ($a['pages_analyzed'] ?? 0);
  $passCount = count(array_filter($pages, fn($p) => ($p['seo_score'] ?? 0) >= 80));
  $jsonLdCount = count(array_filter($pages, fn($p) => !empty($p['has_json_ld'])));
  $missingH1Count = count(array_filter($pages, fn($p) => empty($p['has_h1'])));
  $missingMetaCount = count(array_filter($pages, fn($p) => empty($p['has_meta_description'])));
  $thinContentCount = count(array_filter($pages, fn($p) => ($p['word_count'] ?? 0) < 120));
  $missingSchemaCount = max(0, $anCount - $jsonLdCount);
  $dupTitleCount = (int) ($a['duplicate_titles'] ?? 0);

  // Issue distribution categories (real counts)
  $issueDist = [
    ['label' => $ezyAr ? 'البيانات المنظمة' : 'Structured Data', 'count' => $missingSchemaCount, 'color' => '#7367f0'],
    ['label' => $ezyAr ? 'المحتوى' : 'Content', 'count' => $thinContentCount, 'color' => '#00cfe8'],
    ['label' => $ezyAr ? 'الميتا والعناوين' : 'Metadata & H1', 'count' => $missingMetaCount + $missingH1Count + $dupTitleCount, 'color' => '#ff9f43'],
  ];
  $issueDistTotal = max(1, array_sum(array_column($issueDist, 'count')));

  // Severity distribution (real counts)
  $sevCritical = $missingH1Count + ($anCount > 0 && $jsonLdCount === 0 ? 1 : 0);
  $sevHigh = $dupTitleCount + $missingMetaCount;
  $sevMedium = $thinContentCount;
  $sevLow = empty($a['has_sitemap']) ? 1 : 0;

  // Group pages by actual discovered page type
  $byType = [];
  foreach ($pages as $p) {
    $t = (string) ($p['type'] ?? 'page');
    if (!isset($byType[$t])) $byType[$t] = ['ok' => 0, 'warn' => 0, 'fail' => 0];
    if (($p['geo_score'] ?? 0) >= 70) $byType[$t]['ok']++;
    elseif (($p['geo_score'] ?? 0) >= 40) $byType[$t]['warn']++;
    else $byType[$t]['fail']++;
  }

  // Deterministic Priority Findings (only displayed if actually detected)
  $priorityFindings = [];
  if ($missingH1Count > 0) {
    $priorityFindings[] = ['sev' => 'danger', 'sevLabel' => $ezyAr ? 'حرجة' : 'Critical', 'title' => $ezyAr ? "عنوان H1 مفقود في {$missingH1Count} صفحة" : "Missing H1 on {$missingH1Count} page(s)", 'desc' => $ezyAr ? 'وجود عنوان H1 واضح يساعد محركات البحث والذكاء الاصطناعي على فهم موضوع الصفحة.' : 'A clear primary H1 helps search and AI engines identify the page topic.'];
  }
  if ($missingSchemaCount > 0) {
    $priorityFindings[] = ['sev' => 'warning', 'sevLabel' => $ezyAr ? 'متوسطة' : 'Medium', 'title' => $ezyAr ? "لا توجد بيانات منظمة (JSON-LD) في {$missingSchemaCount} صفحة" : "Missing JSON-LD on {$missingSchemaCount} page(s)", 'desc' => $ezyAr ? 'إضافة Schema.org الموثّق يحسّن فهم الكيانات في إجابات الذكاء الاصطناعي.' : 'Grounded Schema.org JSON-LD improves entity recognition in AI answers.'];
  }
  if ($dupTitleCount > 0) {
    $priorityFindings[] = ['sev' => 'warning', 'sevLabel' => $ezyAr ? 'متوسطة' : 'Medium', 'title' => $ezyAr ? "عناوين مكررة ({$dupTitleCount} مجموعات)" : "Duplicate Page Titles ({$dupTitleCount} groups)", 'desc' => $ezyAr ? 'تخصيص عنوان فريد لكل صفحة يمنع تشتت الفهرسة ويحسّن نسبة النقر.' : 'Unique titles per page prevent index cannibalization.'];
  }
  if ($thinContentCount > 0) {
    $priorityFindings[] = ['sev' => 'info', 'sevLabel' => $ezyAr ? 'منخفضة' : 'Low', 'title' => $ezyAr ? "محتوى نصي قصير في {$thinContentCount} صفحة" : "Thin SSR Content on {$thinContentCount} page(s)", 'desc' => $ezyAr ? 'إثراء المحتوى النصي المرئي يساعد محركات الإجابة على استخراج إجابات دقيقة.' : 'Richer visible server-rendered text improves AI answer extraction.'];
  }
@endphp

<div id="ezyai-geo-dashboard" dir="{{ $ezyAr ? 'rtl' : 'ltr' }}">
  {{-- A. PAGE HEADER --}}
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <h4 class="mb-1 fw-bold">{{ $ezyAr ? 'تحسين الظهور في محركات البحث والذكاء الاصطناعي' : 'SEO & GEO Intelligence' }}</h4>
      <small class="text-muted">{{ $ezyAr ? 'تحليل شامل لأداء موقعك في محركات البحث وإجابات الذكاء الاصطناعي، مع توصيات عملية لتحسين المحتوى والظهور.' : 'Comprehensive SEO & GEO analytics with multi-page auditing, structured data, and actionable recommendations.' }}</small>
    </div>
    <div class="d-flex align-items-center flex-wrap gap-2">
      <span class="badge bg-label-primary bg-primary-subtle text-primary" id="ezyai-domain-counter">
        {{ $ezyAr ? 'دومين الواجهة الأمامية:' : 'Frontend Domains:' }} {{ $hasDomain ? '1/1' : '0/1' }}
      </span>
      <button type="button" id="ezyai-btn-quick-audit" class="btn btn-outline-primary btn-sm" {{ $hasDomain ? '' : 'disabled' }}>{{ $ezyAr ? 'فحص سريع' : 'Quick Audit' }}</button>
      <button type="button" id="ezyai-btn-run-audit" class="btn btn-primary btn-sm" {{ $hasDomain ? '' : 'disabled' }}>{{ $ezyAr ? 'فحص شامل للموقع' : 'Complete Audit' }}</button>
    </div>
  </div>

  {{-- B. COMPACT SINGLE FRONTEND DOMAIN CONFIGURATION --}}
  <div class="card mb-3">
    <div class="card-body py-3">
      <div class="row g-2 align-items-end">
        <div class="col-md-6">
          <label for="ezyai-frontend-url" class="form-label small fw-semibold mb-1">{{ $ezyAr ? 'إعدادات دومين الواجهة الأساسية (1 نشط فقط)' : 'Frontend Domain Configuration (Max 1 Active)' }}</label>
          <input type="url" dir="ltr" id="ezyai-frontend-url" class="form-control form-control-sm" placeholder="https://example.com" value="{{ $savedUrl }}" autocomplete="off" />
        </div>
        <div class="col-md-6 d-flex flex-wrap gap-2">
          <button type="button" id="ezyai-btn-test-domain" class="btn btn-outline-info btn-sm">{{ $ezyAr ? 'اختبار الاتصال' : 'Test Connection' }}</button>
          <button type="button" id="ezyai-btn-save-domain" class="btn btn-success btn-sm">{{ $hasDomain ? ($ezyAr ? 'تحديث الدومين' : 'Update Domain') : ($ezyAr ? 'حفظ الدومين' : 'Save Domain') }}</button>
          <button type="button" id="ezyai-btn-delete-domain" class="btn btn-outline-danger btn-sm {{ $hasDomain ? '' : 'd-none' }}">{{ $ezyAr ? 'حذف الدومين' : 'Delete Domain' }}</button>
          <span class="badge align-self-center {{ $hasDomain ? 'bg-label-success bg-success-subtle text-success' : 'bg-label-secondary bg-secondary-subtle text-secondary' }}" id="ezyai-conn-badge">{{ $connLabel }}</span>
        </div>
      </div>
      <div id="ezyai-geo-progress-wrap" class="mt-2 d-none">
        <div class="d-flex justify-content-between small text-muted mb-1"><span id="ezyai-geo-stage">...</span><span id="ezyai-geo-pct">0%</span></div>
        <div class="progress" style="height:5px;"><div id="ezyai-geo-pbar" class="progress-bar bg-primary" style="width:0%"></div></div>
      </div>
      <div id="ezyai-geo-alert" class="alert d-none mt-2 mb-0 py-2 small" role="status"></div>
      <div class="d-flex flex-wrap gap-4 mt-2 small text-muted">
        <span>{{ $ezyAr ? 'إطار العمل:' : 'Framework:' }} <strong id="ezyai-framework">{{ $detectedFw }}</strong></span>
        <span>HTTP / SSL: <strong id="ezyai-http-ssl">{{ $httpStatus }} / {{ $sslStatus }}</strong></span>
        <span>{{ $ezyAr ? 'الصفحات:' : 'Pages:' }} <strong>{{ $anCount }} / {{ $discCount }}</strong></span>
        <span>{{ $ezyAr ? 'التوكنات:' : 'AI Tokens:' }} <strong id="ezyai-geo-tokens">{{ $a['ai_tokens_used'] ?? 0 }}</strong></span>
        @if(!empty($a['observed_at']))<span>{{ $ezyAr ? 'آخر فحص:' : 'Last Audit:' }} <strong dir="ltr">{{ substr($a['observed_at'], 0, 16) }}</strong></span>@endif
      </div>
    </div>
  </div>

  {{-- C. SIX ANALYTICS KPI CARDS --}}
  <div class="row g-3 mb-3" id="ezyai-geo-6-cards">
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'جاهزية SEO التقني' : 'Technical SEO' }}</div>
      <div class="fs-4 fw-bold text-info mt-1" id="ezyai-seo-score">{{ isset($a['seo_readiness_score']) ? $a['seo_readiness_score'].'/100' : '—' }}</div>
    </div></div></div>
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'جاهزية GEO' : 'GEO Readiness' }}</div>
      <div class="fs-4 fw-bold text-success mt-1" id="ezyai-geo-score">{{ isset($a['geo_readiness_score']) ? $a['geo_readiness_score'].'/100' : '—' }}</div>
    </div></div></div>
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'جودة المحتوى' : 'Content Quality' }}</div>
      <div class="fs-5 fw-bold text-primary mt-1" id="ezyai-content-score">{{ isset($a['content_quality_score']) && $a['content_quality_score'] !== null ? $a['content_quality_score'].'/100' : ($ezyAr ? 'لم يتم قياسه' : 'Not Measured') }}</div>
    </div></div></div>
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'الصفحات المكتشفة / المحللة' : 'Discovered / Analyzed' }}</div>
      <div class="fs-4 fw-bold mt-1" id="ezyai-geo-pages">{{ $discCount }} / {{ $anCount }}</div>
    </div></div></div>
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'المشاكل المكتشفة' : 'Detected Issues' }}</div>
      <div class="fs-4 fw-bold text-warning mt-1" id="ezyai-geo-issues">{{ $a['issues_count'] ?? '—' }}</div>
    </div></div></div>
    <div class="col-xl-2 col-md-4 col-6"><div class="card h-100"><div class="card-body p-3">
      <div class="small text-muted">{{ $ezyAr ? 'التحسينات المتاحة' : 'Improvements' }}</div>
      <div class="fs-4 fw-bold text-success mt-1" id="ezyai-geo-recs-count">{{ count($recs) + count($priorityFindings) }}</div>
    </div></div></div>
  </div>

  {{-- D. MAIN ANALYTICS CHARTS GRID (4 OVERVIEW CHARTS) --}}
  <div class="row g-3 mb-3" id="ezyai-geo-charts-overview">
    {{-- CHART 1: SEO & GEO Performance Over Time --}}
    <div class="col-xl-3 col-md-6">
      <div class="card h-100"><div class="card-body p-3">
        <div class="fw-semibold small mb-2">{{ $ezyAr ? 'تطور جاهزية SEO و GEO' : 'SEO & GEO Trend' }}</div>
        @php $pts = array_reverse(array_slice($hist, 0, 6)); @endphp
        @if(count($pts) > 0)
          <svg viewBox="0 0 220 95" class="w-100" aria-label="SEO GEO Trend">
            <line x1="15" y1="15" x2="210" y2="15" stroke="currentColor" stroke-opacity=".12" />
            <line x1="15" y1="50" x2="210" y2="50" stroke="currentColor" stroke-opacity=".12" />
            <line x1="15" y1="85" x2="210" y2="85" stroke="currentColor" stroke-opacity=".12" />
            @php
              $n = count($pts); $seoPoly = []; $geoPoly = [];
              foreach ($pts as $idx => $pt) {
                $x = $n === 1 ? 110 : (20 + ($idx * (180 / max(1, $n - 1))));
                $ySeo = 85 - (((int)($pt['seo_score'] ?? 0)) * 0.7);
                $yGeo = 85 - (((int)($pt['geo_score'] ?? 0)) * 0.7);
                $seoPoly[] = round($x,1).','.round($ySeo,1);
                $geoPoly[] = round($x,1).','.round($yGeo,1);
              }
            @endphp
            @if($n > 1)
              <polyline fill="none" stroke="#7367f0" stroke-width="2.5" points="{{ implode(' ', $seoPoly) }}" />
              <polyline fill="none" stroke="#00cfe8" stroke-width="2.5" points="{{ implode(' ', $geoPoly) }}" />
            @endif
            @foreach($seoPoly as $sp) @php [$cx,$cy]=explode(',',$sp); @endphp <circle cx="{{ $cx }}" cy="{{ $cy }}" r="3.5" fill="#7367f0" /> @endforeach
            @foreach($geoPoly as $gp) @php [$cx,$cy]=explode(',',$gp); @endphp <circle cx="{{ $cx }}" cy="{{ $cy }}" r="3.5" fill="#00cfe8" /> @endforeach
          </svg>
          <div class="d-flex justify-content-between small text-muted mt-1">
            <span><span style="color:#7367f0">●</span> SEO</span>
            <span><span style="color:#00cfe8">●</span> GEO</span>
            <span>{{ $n === 1 ? ($ezyAr ? 'فحص واحد' : '1 audit') : $n . ' ' . ($ezyAr ? 'فحوصات' : 'audits') }}</span>
          </div>
        @else
          <div class="small text-muted py-4 text-center">{{ $ezyAr ? 'شغّل الفحص لعرض التطور التاريخي.' : 'Run an audit to track progress.' }}</div>
        @endif
      </div></div>
    </div>

    {{-- CHART 2: Issue Distribution Donut --}}
    <div class="col-xl-3 col-md-6">
      <div class="card h-100"><div class="card-body p-3">
        <div class="fw-semibold small mb-2">{{ $ezyAr ? 'توزيع المشاكل حسب النوع' : 'Issue Distribution' }}</div>
        <div class="d-flex align-items-center gap-3">
          <svg viewBox="0 0 90 90" width="84" height="84" aria-label="Issue Distribution">
            <circle cx="45" cy="45" r="34" fill="none" stroke="currentColor" stroke-opacity=".12" stroke-width="11" />
            @php $offset = 0; $circ = 213.6; @endphp
            @foreach($issueDist as $seg)
              @php $len = ($seg['count'] / $issueDistTotal) * $circ; @endphp
              @if($seg['count'] > 0)
                <circle cx="45" cy="45" r="34" fill="none" stroke="{{ $seg['color'] }}" stroke-width="11" stroke-dasharray="{{ round($len,1) }} {{ $circ }}" stroke-dashoffset="{{ round(-$offset,1) }}" transform="rotate(-90 45 45)" />
                @php $offset += $len; @endphp
              @endif
            @endforeach
            <text x="45" y="49" text-anchor="middle" font-size="14" font-weight="700" fill="currentColor">{{ $a['issues_count'] ?? 0 }}</text>
          </svg>
          <div class="small flex-grow-1">
            @foreach($issueDist as $seg)
              <div class="d-flex justify-content-between"><span><span style="color:{{ $seg['color'] }}">●</span> {{ $seg['label'] }}</span><strong>{{ $seg['count'] }}</strong></div>
            @endforeach
          </div>
        </div>
      </div></div>
    </div>

    {{-- CHART 3: Page Performance Comparison --}}
    <div class="col-xl-3 col-md-6">
      <div class="card h-100"><div class="card-body p-3">
        <div class="fw-semibold small mb-2">{{ $ezyAr ? 'مقارنة أداء الصفحات (GEO)' : 'Page Performance (GEO)' }}</div>
        @forelse(array_slice($pages, 0, 4) as $pg)
          @php $shortPath = parse_url($pg['url'], PHP_URL_PATH) ?: '/'; @endphp
          <div class="mb-2">
            <div class="d-flex justify-content-between small"><span dir="ltr" class="text-truncate" style="max-width:140px">{{ $shortPath }}</span><strong>{{ $pg['geo_score'] }}%</strong></div>
            <div class="progress" style="height:6px;"><div class="progress-bar bg-primary" style="width:{{ $pg['geo_score'] }}%"></div></div>
          </div>
        @empty
          <div class="small text-muted py-4 text-center">—</div>
        @endforelse
      </div></div>
    </div>

    {{-- CHART 4: Website Crawl Funnel --}}
    <div class="col-xl-3 col-md-6">
      <div class="card h-100"><div class="card-body p-3">
        <div class="fw-semibold small mb-2">{{ $ezyAr ? 'مراحل الزحف والتحليل' : 'Crawl Funnel' }}</div>
        @php
          $funnel = [
            ['l' => $ezyAr ? 'المكتشفة' : 'Discovered', 'v' => $discCount, 'w' => 100, 'c' => '#7367f0'],
            ['l' => $ezyAr ? 'المحللة' : 'Analyzed', 'v' => $anCount, 'w' => $discCount ? max(25, round(($anCount/$discCount)*100)) : 0, 'c' => '#00cfe8'],
            ['l' => $ezyAr ? 'الناجحة (SEO≥80)' : 'Passing', 'v' => $passCount, 'w' => $discCount ? max(20, round(($passCount/$discCount)*100)) : 0, 'c' => '#28c76f'],
          ];
        @endphp
        <div class="d-flex flex-column align-items-center gap-2 mt-2">
          @foreach($funnel as $f)
            <div class="text-center text-white small fw-semibold rounded py-1" style="width:{{ max(35, $f['w']) }}%;background:{{ $f['c'] }};font-size:11px;">
              {{ $f['l'] }}: {{ $f['v'] }}
            </div>
          @endforeach
        </div>
      </div></div>
    </div>
  </div>

  {{-- E & F. TWO-COLUMN WORKSPACE: PRIORITY RECOMMENDATIONS + 7 ACCORDION SECTIONS (WITH CHARTS 5-9) --}}
  <div class="row g-3">
    {{-- Priority Recommendations Sidebar --}}
    <div class="col-xl-4">
      <div class="card h-100">
        <div class="card-header py-3">
          <h6 class="card-title mb-0 fw-bold">{{ $ezyAr ? 'أهم التوصيات والأولويات' : 'Priority Recommendations' }}</h6>
          <small class="text-muted">{{ $ezyAr ? 'إجراءات ذات أولوية عالية بناءً على نتائج الفحص الفعلي' : 'Actionable findings derived from actual audit results' }}</small>
        </div>
        <div class="card-body pt-0">
          @forelse($priorityFindings as $pf)
            <div class="p-2 mb-2 rounded border">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <strong class="small">{{ $pf['title'] }}</strong>
                <span class="badge bg-{{ $pf['sev'] }}">{{ $pf['sevLabel'] }}</span>
              </div>
              <div class="small text-muted">{{ $pf['desc'] }}</div>
            </div>
          @empty
            <div class="small text-muted">{{ $ezyAr ? 'لا توجد مشاكل حرجة مكتشفة بعد.' : 'No critical findings detected yet.' }}</div>
          @endforelse
        </div>
      </div>
    </div>

    {{-- 7 Functional Accordion Sections --}}
    <div class="col-xl-8">
      <div class="accordion" id="ezyai-geo-7-sections">
        {{-- SECTION 1: Website Pages + CHART 8 (Health by Page Type) --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-1">
            <div><strong>1. {{ $ezyAr ? 'تحليل جميع صفحات الموقع' : 'Website Pages Analysis' }}</strong><div class="small text-muted">{{ $ezyAr ? 'جدول الصفحات وصحة الموقع حسب نوع الصفحة' : 'Page-level scores & health by page type' }}</div></div>
          </button></h2>
          <div id="geo-sec-1" class="accordion-collapse collapse show"><div class="accordion-body">
            @if(!empty($byType))
              <div class="mb-3 p-2 rounded border small" data-chart="page-type-health">
                <div class="fw-semibold mb-2">{{ $ezyAr ? 'صحة الصفحات حسب النوع' : 'Health by Page Type' }}</div>
                @foreach($byType as $type => $counts)
                  @php $tot = max(1, $counts['ok'] + $counts['warn'] + $counts['fail']); @endphp
                  <div class="d-flex align-items-center gap-2 mb-1">
                    <span style="min-width:110px">{{ $type }} ({{ $tot }})</span>
                    <div class="progress flex-grow-1" style="height:8px;">
                      <div class="progress-bar bg-success" style="width:{{ round(($counts['ok']/$tot)*100) }}%"></div>
                      <div class="progress-bar bg-warning" style="width:{{ round(($counts['warn']/$tot)*100) }}%"></div>
                      <div class="progress-bar bg-danger" style="width:{{ round(($counts['fail']/$tot)*100) }}%"></div>
                    </div>
                  </div>
                @endforeach
              </div>
            @endif
            @if(!empty($pages))
              <div class="table-responsive"><table class="table table-sm mb-0">
                <thead><tr><th>URL</th><th>{{ $ezyAr ? 'النوع' : 'Type' }}</th><th>HTTP</th><th>SEO</th><th>GEO</th><th>H1</th><th>JSON-LD</th><th>{{ $ezyAr ? 'الكلمات' : 'Words' }}</th></tr></thead>
                <tbody>@foreach($pages as $p)<tr><td dir="ltr" class="small">{{ $p['url'] }}</td><td>{{ $p['type'] }}</td><td>{{ $p['http_status'] }}</td><td>{{ $p['seo_score'] }}</td><td>{{ $p['geo_score'] }}</td><td>{{ $p['has_h1'] ? '✓' : '✗' }}</td><td>{{ $p['has_json_ld'] ? '✓' : '✗' }}</td><td>{{ $p['word_count'] }}</td></tr>@endforeach</tbody>
              </table></div>
            @else
              <div class="small text-muted">{{ $ezyAr ? 'اضغط فحص شامل لعرض الصفحات.' : 'Run an audit to view pages.' }}</div>
            @endif
          </div></div>
        </div>

        {{-- SECTION 2: AI Content Analysis + CHART 7 (Content Quality) --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-2">
            <div><strong>2. {{ $ezyAr ? 'تحليل المحتوى بالذكاء الاصطناعي' : 'AI Content Analysis' }}</strong><div class="small text-muted">{{ $ezyAr ? 'الدقة والجودة وفهم الكيانات عبر ai-pro' : 'Semantic quality & entity clarity via ai-pro' }}</div></div>
          </button></h2>
          <div id="geo-sec-2" class="accordion-collapse collapse"><div class="accordion-body small" data-chart="content-quality">
            {{ $a['ai_summary'] ?? ($ezyAr ? 'لم يتم قياس جودة المحتوى بالذكاء الاصطناعي بعد (لم يتم تشغيل التحليل الدلالي).' : 'AI semantic content quality: Not Measured yet.') }}
          </div></div>
        </div>

        {{-- SECTION 3: Structured Data Intelligence + CHART 6 (Structured Data Coverage) --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-3">
            <div><strong>3. {{ $ezyAr ? 'البيانات المنظمة (Schema و JSON-LD)' : 'Structured Data Intelligence' }}</strong><div class="small text-muted">{{ $ezyAr ? 'نسبة تغطية JSON-LD وتوليد Schema موثّق' : 'JSON-LD coverage & grounded Schema generation' }}</div></div>
          </button></h2>
          <div id="geo-sec-3" class="accordion-collapse collapse"><div class="accordion-body">
            @php $schemaPct = $anCount > 0 ? round(($jsonLdCount / $anCount) * 100) : 0; @endphp
            <div class="mb-3 small" data-chart="schema-coverage">
              <div class="d-flex justify-content-between mb-1"><span>{{ $ezyAr ? 'تغطية JSON-LD' : 'JSON-LD Coverage' }}</span><strong>{{ $jsonLdCount }}/{{ $anCount }} ({{ $schemaPct }}%)</strong></div>
              <div class="progress" style="height:8px;"><div class="progress-bar bg-info" style="width:{{ $schemaPct }}%"></div></div>
            </div>
            <div class="d-flex gap-2 mb-3">
              <button type="button" id="ezyai-btn-gen-jsonld" class="btn btn-outline-primary btn-sm">{{ $ezyAr ? 'توليد JSON-LD موثّق' : 'Generate Grounded JSON-LD' }}</button>
              <button type="button" id="ezyai-btn-copy-jsonld" class="btn btn-outline-secondary btn-sm d-none">{{ $ezyAr ? 'نسخ الكود' : 'Copy JSON-LD' }}</button>
            </div>
            <pre id="ezyai-jsonld-preview" dir="ltr" class="p-3 rounded border small d-none mb-0"></pre>
          </div></div>
        </div>

        {{-- SECTION 4: AI Search & Crawler Analysis --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-4">
            <div><strong>4. {{ $ezyAr ? 'تحليل محركات البحث والذكاء الاصطناعي' : 'AI Search & Crawler Analysis' }}</strong><div class="small text-muted">{{ $ezyAr ? 'robots.txt، خريطة الموقع، وجاهزية الزحف' : 'robots.txt, sitemap, and crawler signals' }}</div></div>
          </button></h2>
          <div id="geo-sec-4" class="accordion-collapse collapse"><div class="accordion-body small">
            <ul class="list-unstyled mb-0">
              <li>robots.txt: <strong>{{ !empty($a['has_robots']) ? ($ezyAr ? 'ناجح' : 'PASS') : ($ezyAr ? 'يحتاج تحسينًا' : 'WARNING') }}</strong></li>
              <li>sitemap.xml: <strong>{{ !empty($a['has_sitemap']) ? ($ezyAr ? 'ناجح' : 'PASS') : ($ezyAr ? 'يحتاج تحسينًا' : 'WARNING') }}</strong></li>
              <li>{{ $ezyAr ? 'الظهور الفعلي في إجابات الذكاء الاصطناعي:' : 'External AI Citations:' }} <strong>{{ $ezyAr ? 'غير متاح' : 'Not Available' }}</strong></li>
            </ul>
          </div></div>
        </div>

        {{-- SECTION 5: Internal & External Links --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-5">
            <div><strong>5. {{ $ezyAr ? 'الروابط الداخلية والخارجية' : 'Internal & External Links' }}</strong><div class="small text-muted">{{ $ezyAr ? 'الروابط المكتشفة وسلاسل التحويل' : 'Discovered internal/external links & redirects' }}</div></div>
          </button></h2>
          <div id="geo-sec-5" class="accordion-collapse collapse"><div class="accordion-body small">
            {{ $ezyAr ? 'الروابط الداخلية:' : 'Internal Links:' }} <strong>{{ count($a['internal_links'] ?? []) }}</strong> ·
            {{ $ezyAr ? 'الروابط الخارجية (غير مفحوصة):' : 'External Links (untested):' }} <strong>{{ count($a['external_links'] ?? []) }}</strong>
          </div></div>
        </div>

        {{-- SECTION 6: Smart Improvements + CHART 3b (Severity) & CHART 9 (Improvement Progress) --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-6">
            <div><strong>6. {{ $ezyAr ? 'الإصلاحات والتحسينات الذكية' : 'AI Smart Improvements' }}</strong><div class="small text-muted">{{ $ezyAr ? 'خطورة المشاكل ومتابعة تنفيذ التحسينات' : 'Issue severity & improvement pipeline' }}</div></div>
          </button></h2>
          <div id="geo-sec-6" class="accordion-collapse collapse"><div class="accordion-body small">
            <div class="d-flex flex-wrap gap-2 mb-3" data-chart="severity-and-progress">
              <span class="badge bg-danger">{{ $ezyAr ? 'حرجة:' : 'Critical:' }} {{ $sevCritical }}</span>
              <span class="badge bg-warning text-dark">{{ $ezyAr ? 'مرتفعة:' : 'High:' }} {{ $sevHigh }}</span>
              <span class="badge bg-info">{{ $ezyAr ? 'متوسطة:' : 'Medium:' }} {{ $sevMedium }}</span>
              <span class="badge bg-secondary">{{ $ezyAr ? 'منخفضة:' : 'Low:' }} {{ $sevLow }}</span>
            </div>
            @forelse($recs as $rec)
              <div class="p-2 mb-2 rounded border">
                <div class="fw-bold">{{ $rec['problem'] ?? $rec['title'] ?? '' }}</div>
                <div class="text-muted" dir="ltr">{{ $rec['page'] ?? '' }}</div>
                <div class="mt-1">{{ $rec['suggested_fix'] ?? $rec['action'] ?? '' }}</div>
              </div>
            @empty
              <div class="text-muted">{{ $ezyAr ? 'ستظهر توصيات الذكاء الاصطناعي التفصيلية عند توفر مفتاح ai-pro.' : 'AI recommendations appear when connected to ai-pro.' }}</div>
            @endforelse
          </div></div>
        </div>

        {{-- SECTION 7: Audit History & Exports --}}
        <div class="accordion-item card mb-2">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#geo-sec-7">
            <div><strong>7. {{ $ezyAr ? 'سجل التحليلات والمقارنات والتصدير' : 'Audit History, Comparison & Export' }}</strong><div class="small text-muted">{{ $ezyAr ? 'تصدير PDF / JSON / CSV ومقارنة الفحوصات' : 'PDF/JSON/CSV exports & historical comparisons' }}</div></div>
          </button></h2>
          <div id="geo-sec-7" class="accordion-collapse collapse"><div class="accordion-body small">
            <div class="d-flex gap-2 mb-3">
              <a href="{{ route('ezyai.geo', ['export' => 'pdf']) }}" target="_blank" class="btn btn-outline-danger btn-sm">{{ $ezyAr ? 'تصدير PDF' : 'Export PDF' }}</a>
              <a href="{{ route('ezyai.geo', ['export' => 'json']) }}" class="btn btn-outline-primary btn-sm">{{ $ezyAr ? 'تصدير JSON' : 'Export JSON' }}</a>
              <a href="{{ route('ezyai.geo', ['export' => 'csv']) }}" class="btn btn-outline-secondary btn-sm">{{ $ezyAr ? 'تصدير CSV' : 'Export CSV' }}</a>
            </div>
            @if(!empty($hist))
              <table class="table table-sm mb-0">
                <thead><tr><th>{{ $ezyAr ? 'التاريخ' : 'Date' }}</th><th>{{ $ezyAr ? 'الدومين' : 'Domain' }}</th><th>SEO</th><th>GEO</th><th>{{ $ezyAr ? 'الصفحات' : 'Pages' }}</th></tr></thead>
                <tbody>@foreach($hist as $h)<tr><td dir="ltr">{{ substr($h['observed_at'] ?? '', 0, 16) }}</td><td dir="ltr">{{ $h['domain'] ?? '' }}</td><td>{{ $h['seo_score'] ?? '—' }}</td><td>{{ $h['geo_score'] ?? '—' }}</td><td>{{ $h['pages_analyzed'] ?? 0 }}</td></tr>@endforeach</tbody>
              </table>
            @else
              <span class="text-muted">{{ $ezyAr ? 'لا يوجد سجل سابق.' : 'No previous audits.' }}</span>
            @endif
          </div></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const endpoint = @json(route('ezyai.geo'));
  const csrf = @json(csrf_token());
  const isAr = @json($ezyAr);
  const urlInput = document.getElementById('ezyai-frontend-url');
  const alertBox = document.getElementById('ezyai-geo-alert');
  const progWrap = document.getElementById('ezyai-geo-progress-wrap');
  const pbar = document.getElementById('ezyai-geo-pbar');
  const pctEl = document.getElementById('ezyai-geo-pct');
  const stageEl = document.getElementById('ezyai-geo-stage');

  function showAlert(msg, type) {
    alertBox.className = 'alert alert-' + type + ' mt-2 mb-0 py-2 small';
    alertBox.textContent = msg;
    alertBox.classList.remove('d-none');
  }
  function setProg(p, txt) {
    progWrap.classList.remove('d-none');
    pbar.style.width = p + '%';
    pctEl.textContent = p + '%';
    stageEl.textContent = txt;
  }
  async function callGeo(action, extra) {
    const res = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(Object.assign({ action, locale: isAr ? 'ar' : 'en', url: (urlInput.value || '').trim() }, extra || {}))
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || (isAr ? 'تعذر تنفيذ العملية' : 'Operation failed'));
    return data;
  }

  document.getElementById('ezyai-btn-test-domain')?.addEventListener('click', async () => {
    try {
      showAlert(isAr ? 'جارٍ اختبار الاتصال...' : 'Testing connection...', 'info');
      const d = await callGeo('test_connection');
      document.getElementById('ezyai-framework').textContent = d.detected_framework || 'UNKNOWN';
      document.getElementById('ezyai-http-ssl').textContent = (d.http_status || '—') + ' / ' + (d.ssl_status ? 'HTTPS' : 'HTTP');
      showAlert(d.message, 'success');
    } catch (e) { showAlert(e.message, 'danger'); }
  });
  document.getElementById('ezyai-btn-save-domain')?.addEventListener('click', async () => {
    try {
      const d = await callGeo('save_domain');
      document.getElementById('ezyai-domain-counter').textContent = (isAr ? 'دومين الواجهة الأمامية: ' : 'Frontend Domains: ') + '1/1';
      document.getElementById('ezyai-btn-delete-domain')?.classList.remove('d-none');
      document.getElementById('ezyai-btn-quick-audit').disabled = false;
      document.getElementById('ezyai-btn-run-audit').disabled = false;
      showAlert(d.message, 'success');
    } catch (e) { showAlert(e.message, 'danger'); }
  });
  document.getElementById('ezyai-btn-delete-domain')?.addEventListener('click', async () => {
    try {
      const d = await callGeo('delete_domain');
      urlInput.value = '';
      document.getElementById('ezyai-domain-counter').textContent = (isAr ? 'دومين الواجهة الأمامية: ' : 'Frontend Domains: ') + '0/1';
      document.getElementById('ezyai-btn-delete-domain')?.classList.add('d-none');
      document.getElementById('ezyai-btn-quick-audit').disabled = true;
      document.getElementById('ezyai-btn-run-audit').disabled = true;
      showAlert(d.message, 'warning');
    } catch (e) { showAlert(e.message, 'danger'); }
  });
  async function runAudit(mode) {
    try {
      setProg(25, isAr ? 'جارٍ اكتشاف الصفحات وتحليل SEO و GEO...' : 'Discovering pages & analyzing...');
      const d = await callGeo('analyze', { mode });
      setProg(100, isAr ? 'اكتمل الفحص بنجاح' : 'Audit completed');
      showAlert(d.message, 'success');
      setTimeout(() => window.location.reload(), 350);
    } catch (e) { showAlert(e.message, 'danger'); }
  }
  document.getElementById('ezyai-btn-quick-audit')?.addEventListener('click', () => runAudit('quick'));
  document.getElementById('ezyai-btn-run-audit')?.addEventListener('click', () => runAudit('complete'));
  document.getElementById('ezyai-btn-gen-jsonld')?.addEventListener('click', async () => {
    try {
      const d = await callGeo('generate_jsonld');
      const pre = document.getElementById('ezyai-jsonld-preview');
      pre.textContent = d.jsonld;
      pre.classList.remove('d-none');
      document.getElementById('ezyai-btn-copy-jsonld')?.classList.remove('d-none');
    } catch (e) { showAlert(e.message, 'danger'); }
  });
  document.getElementById('ezyai-btn-copy-jsonld')?.addEventListener('click', () => {
    navigator.clipboard?.writeText(document.getElementById('ezyai-jsonld-preview').textContent || '');
    showAlert(isAr ? 'تم نسخ كود JSON-LD.' : 'JSON-LD copied.', 'success');
  });
})();
</script>

</div>
@endsection
