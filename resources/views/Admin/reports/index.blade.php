@extends('Admin.layout.master')

@section('title', 'تقارير المبيعات')

@section('content')
@php
    $extractName = static function ($raw, string $fallback = 'غير مصنف'): string {
        if (is_array($raw)) {
            return (string) ($raw['ar'] ?? reset($raw) ?: $fallback);
        }
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) {
            return (string) ($decoded['ar'] ?? reset($decoded) ?: $fallback);
        }
        return trim((string) $raw) !== '' ? (string) $raw : $fallback;
    };
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1">تقارير المبيعات والأداء المالي</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item active">تقارير المبيعات</li>
                </ol>
            </nav>
        </div>
        <span class="badge bg-label-primary px-3 py-2">
            <i class="ti ti-calendar me-1"></i>
            من {{ $from->format('Y-m-d') }} إلى {{ $to->format('Y-m-d') }}
        </span>
    </div>

    <!-- فلترة الفترات -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <!-- اختصارات سريعة -->
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ([
                    'today' => 'اليوم',
                    '7d' => 'آخر 7 أيام',
                    '30d' => 'آخر 30 يوم',
                    'this_month' => 'هذا الشهر',
                    'last_month' => 'الشهر الماضي',
                    'this_year' => 'هذه السنة',
                    'all' => 'كل الوقت',
                ] as $key => $label)
                    <a href="{{ route('admin.reports.index', ['preset' => $key]) }}"
                       class="btn btn-sm {{ $preset === $key ? 'btn-primary' : 'btn-outline-secondary' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <form action="{{ route('admin.reports.index') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="period_type">طريقة تحديد الفترة</label>
                    <select name="period_type" id="period_type" class="form-select" onchange="togglePeriodInputs()">
                        <option value="custom" @selected($periodType === 'custom')>من تاريخ إلى تاريخ</option>
                        <option value="month" @selected($periodType === 'month')>من شهر إلى شهر</option>
                        <option value="year" @selected($periodType === 'year')>من سنة إلى سنة</option>
                    </select>
                </div>

                <!-- من تاريخ إلى تاريخ -->
                <div class="col-md-3 period-group period-custom" style="{{ $periodType === 'custom' ? '' : 'display:none;' }}">
                    <label class="form-label" for="from">من تاريخ</label>
                    <input type="date" id="from" name="from" class="form-control" value="{{ $from->toDateString() }}">
                </div>
                <div class="col-md-3 period-group period-custom" style="{{ $periodType === 'custom' ? '' : 'display:none;' }}">
                    <label class="form-label" for="to">إلى تاريخ</label>
                    <input type="date" id="to" name="to" class="form-control" value="{{ $to->toDateString() }}">
                </div>

                <!-- من شهر إلى شهر -->
                <div class="col-md-3 period-group period-month" style="{{ $periodType === 'month' ? '' : 'display:none;' }}">
                    <label class="form-label" for="from_month">من شهر</label>
                    <input type="month" id="from_month" name="from_month" class="form-control" value="{{ $fromMonth }}">
                </div>
                <div class="col-md-3 period-group period-month" style="{{ $periodType === 'month' ? '' : 'display:none;' }}">
                    <label class="form-label" for="to_month">إلى شهر</label>
                    <input type="month" id="to_month" name="to_month" class="form-control" value="{{ $toMonth }}">
                </div>

                <!-- من سنة إلى سنة -->
                <div class="col-md-3 period-group period-year" style="{{ $periodType === 'year' ? '' : 'display:none;' }}">
                    <label class="form-label" for="from_year">من سنة</label>
                    <select id="from_year" name="from_year" class="form-select">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected($fromYear == $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 period-group period-year" style="{{ $periodType === 'year' ? '' : 'display:none;' }}">
                    <label class="form-label" for="to_year">إلى سنة</label>
                    <select id="to_year" name="to_year" class="form-select">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected($toYear == $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="ti ti-filter me-1"></i> عرض التقرير
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- بطاقات الإحصائيات -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">إجمالي الإيرادات</span>
                    <h4 class="mb-0 text-primary">{{ number_format($stats['revenue'], 2) }} {{ $baseCurrency }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">صافي الإيرادات (بعد الاسترداد)</span>
                    <h4 class="mb-0 text-success">{{ number_format($stats['net_revenue'], 2) }} {{ $baseCurrency }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">الطلبات (المدفوعة / الإجمالي)</span>
                    <h4 class="mb-0">{{ number_format($stats['paid_orders']) }} <small class="text-muted">/ {{ number_format($stats['all_orders']) }}</small></h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">المستردات ({{ $stats['refund_count'] }})</span>
                    <h4 class="mb-0 text-danger">{{ number_format($stats['refund_total'], 2) }} {{ $baseCurrency }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">الطلبات غير المدفوعة</span>
                    <h4 class="mb-0 text-warning">{{ number_format($stats['unpaid_orders']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">العملاء الجدد</span>
                    <h4 class="mb-0">{{ number_format($stats['customers']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">رصيد المحافظ</span>
                    <h4 class="mb-0">{{ number_format($stats['wallet_balance'], 2) }} {{ $baseCurrency }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <span class="text-muted d-block mb-1">استخدامات الكوبونات</span>
                    <h4 class="mb-0">{{ number_format($stats['coupon_uses']) }}</h4>
                </div>
            </div>
        </div>
    </div>

    <!-- منحنى المبيعات -->
    <div class="card shadow-sm mb-4">
        <div class="card-header py-3">
            <h6 class="mb-0 fw-bold"><i class="ti ti-chart-area-line me-1"></i> منحنى الإيرادات خلال الفترة</h6>
        </div>
        <div class="card-body">
            <div id="salesTrendChart" style="min-height: 280px;"></div>
        </div>
    </div>

    <!-- الجداول التفصيلية -->
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold">أفضل المنتجات مبيعاً (الطلبات المدفوعة)</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>المنتج</th>
                                <th>الكمية</th>
                                <th>الإيراد</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topProducts as $p)
                                <tr>
                                    <td>{{ $extractName($p->name) }}</td>
                                    <td>{{ number_format($p->quantity) }}</td>
                                    <td>{{ number_format($p->revenue, 2) }} {{ $baseCurrency }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-4">لا توجد مبيعات مدفوعة في هذه الفترة</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold">أفضل الأقسام مبيعاً</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>القسم</th>
                                <th>الكمية</th>
                                <th>الإيراد</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topCategories as $c)
                                <tr>
                                    <td>{{ $extractName($c->name) }}</td>
                                    <td>{{ number_format($c->quantity) }}</td>
                                    <td>{{ number_format($c->revenue, 2) }} {{ $baseCurrency }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-4">لا توجد بيانات في هذه الفترة</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header py-3">
                    <h6 class="mb-0 fw-bold">بوابات الدفع في هذه الفترة</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>البوابة</th>
                                <th>الحالة</th>
                                <th>عدد المعاملات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($gateways as $g)
                                <tr>
                                    <td>{{ $g->gateway ?: 'غير محدد' }}</td>
                                    <td><span class="badge bg-label-secondary">{{ $g->status }}</span></td>
                                    <td>{{ number_format($g->total) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-4">لا توجد معاملات في هذه الفترة</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
function togglePeriodInputs() {
    const type = document.getElementById('period_type').value;
    document.querySelectorAll('.period-group').forEach(el => {
        el.style.display = el.classList.contains('period-' + type) ? '' : 'none';
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const labels = @json($salesSeries->pluck('period')->values());
    const revenues = @json($salesSeries->pluck('revenue')->map(fn($v) => round((float)$v, 2))->values());
    const chartEl = document.querySelector('#salesTrendChart');

    if (chartEl && labels.length) {
        new ApexCharts(chartEl, {
            series: [{ name: 'الإيرادات ({{ $baseCurrency }})', data: revenues }],
            chart: { height: 280, type: 'area', toolbar: { show: false } },
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            xaxis: { categories: labels },
            colors: ['#7367F0'],
            fill: {
                type: 'gradient',
                gradient: { shadeIntensity: 1, opacityFrom: 0.45, opacityTo: 0.05, stops: [0, 95, 100] }
            }
        }).render();
    } else if (chartEl) {
        chartEl.innerHTML = '<div class="text-center text-muted py-5">لا توجد إيرادات مدفوعة خلال الفترة المحددة</div>';
    }
});
</script>
@endsection
