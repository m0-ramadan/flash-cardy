@extends('Admin.layout.master')

@section('title', 'إحصائيات الزيارات')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">إحصائيات الزيارات</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item active">إحصائيات الزيارات</li>
                </ol>
            </nav>
        </div>

        <form action="{{ route('admin.visitors.index') }}" method="GET" class="d-flex align-items-center gap-2">
            <label for="range" class="form-label mb-0 text-muted small">الفترة:</label>
            <select name="range" id="range" class="form-select form-select-sm" style="width: 170px;" onchange="this.form.submit()">
                <option value="7" @selected($range === '7')>آخر 7 أيام</option>
                <option value="30" @selected($range === '30')>آخر 30 يوم</option>
                <option value="90" @selected($range === '90')>آخر 90 يوم</option>
                <option value="365" @selected($range === '365')>آخر سنة</option>
                <option value="all" @selected($range === 'all')>كل الوقت</option>
            </select>
        </form>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">إجمالي الزيارات</span>
                    <h4 class="fw-bold mb-0">{{ number_format($stats['total'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">زيارات اليوم</span>
                    <h4 class="fw-bold mb-0 text-primary">{{ number_format($stats['today'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">آخر 7 أيام</span>
                    <h4 class="fw-bold mb-0 text-info">{{ number_format($stats['week'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">هذا الشهر</span>
                    <h4 class="fw-bold mb-0 text-success">{{ number_format($stats['month'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">زيارات الفترة</span>
                    <h4 class="fw-bold mb-0">{{ number_format($stats['period_total'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">زوار فريدون (الفترة)</span>
                    <h4 class="fw-bold mb-0 text-warning">{{ number_format($stats['unique_visitors'] ?? 0) }}</h4>
                </div>
            </div>
        </div>
    </div>

    <!-- Chart + Devices -->
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-chart-area-line me-1"></i> حركة الزيارات</h6>
                </div>
                <div class="card-body">
                    <div id="visitsTrendChart" style="min-height: 300px;"></div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-devices me-1"></i> توزيع الأجهزة</h6>
                </div>
                <div class="card-body">
                    @foreach ($deviceBreakdown as $key => $device)
                        @php
                            $barClass = match ($key) {
                                'mobile' => 'bg-info',
                                'desktop' => 'bg-success',
                                'tablet' => 'bg-primary',
                                default => 'bg-warning',
                            };
                        @endphp
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-medium">{{ $device['label'] }}</span>
                                <span class="small text-muted">{{ number_format($device['count']) }} ({{ $device['percent'] }}%)</span>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar {{ $barClass }}" role="progressbar" style="width: {{ $device['percent'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- Top Countries + Top Pages -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-world me-1"></i> أكثر الدول زيارة</h6>
                </div>
                <div class="card-body pt-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($topCountries as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span>{{ $item->country }}</span>
                                <span class="badge bg-label-primary">{{ number_format($item->total) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted text-center px-0">لا توجد بيانات</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-file-analytics me-1"></i> أكثر الصفحات زيارة</h6>
                </div>
                <div class="card-body pt-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($topPages as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0 gap-2">
                                <span dir="ltr" class="text-truncate" style="max-width: 75%;" title="{{ $item->path }}">{{ $item->path }}</span>
                                <span class="badge bg-label-info">{{ number_format($item->total) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted text-center px-0">لا توجد بيانات</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Browsers + Top Platforms -->
    <div class="row g-3">
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-browser me-1"></i> أكثر المتصفحات استخداماً</h6>
                </div>
                <div class="card-body pt-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($topBrowsers as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span>{{ $item->browser }}</span>
                                <span class="badge bg-label-secondary">{{ number_format($item->total) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted text-center px-0">لا توجد بيانات</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold"><i class="ti ti-cpu me-1"></i> أكثر أنظمة التشغيل</h6>
                </div>
                <div class="card-body pt-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($topPlatforms as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span>{{ $item->platform }}</span>
                                <span class="badge bg-label-secondary">{{ number_format($item->total) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted text-center px-0">لا توجد بيانات</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const labels = @json($chartLabels);
    const counts = @json($chartCounts);
    const chartEl = document.querySelector('#visitsTrendChart');

    if (chartEl && labels.length) {
        const chart = new ApexCharts(chartEl, {
            series: [{
                name: 'الزيارات',
                data: counts
            }],
            chart: {
                height: 300,
                type: 'area',
                toolbar: { show: false }
            },
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            xaxis: { categories: labels },
            colors: ['#7367F0'],
            fill: {
                type: 'gradient',
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.45,
                    opacityTo: 0.05,
                    stops: [0, 95, 100]
                }
            }
        });
        chart.render();
    } else if (chartEl) {
        chartEl.innerHTML = '<div class="text-center text-muted py-5">لا توجد بيانات كافية لعرض الرسم البياني</div>';
    }
});
</script>
@endsection
