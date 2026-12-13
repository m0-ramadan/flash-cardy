@extends('Admin.layout.master')
@section('title', ((session('locale') !== 'en' && request('lang') !== 'en')) ? 'التقارير الذكية' : 'AI Reports')
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
@php
  $ezyAr = (session('locale') !== 'en' && request('lang') !== 'en') || session('locale') === 'ar' || true;
@endphp
<div class="row g-3 mb-4" id="ezyai-reports-root">
  <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h4 class="mb-0">{{ $ezyAr ? 'تقارير الذكاء الاصطناعي وإحصائيات التوكنات' : 'AI Sales Reports & Token Analytics' }}</h4>
      <small class="text-muted">{{ $ezyAr ? 'بيانات حية من قاعدة البيانات وإحصائيات استهلاك الذكاء الاصطناعي' : 'Live deterministic database metrics & AI token consumption' }}</small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <a href="/ezyai/copilot/export?format=pdf&lang={{ $ezyAr ? 'ar' : 'en' }}" class="btn btn-primary btn-sm" download>{{ $ezyAr ? 'تحميل PDF' : 'Download PDF' }}</a>
      <a href="/ezyai/copilot/export?format=xlsx" class="btn btn-outline-primary btn-sm" download>{{ $ezyAr ? 'تحميل Excel' : 'Download Excel' }}</a>
      <a href="/ezyai/copilot/export?format=csv" class="btn btn-outline-secondary btn-sm" download>{{ $ezyAr ? 'تحميل CSV' : 'Download CSV' }}</a>
    </div>
  </div>

  <!-- Business KPI Cards -->
  <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><small class="text-muted">{{ $ezyAr ? 'إجمالي الطلبات' : 'Total Orders' }}</small><h4 class="mb-0 mt-1" id="r-orders">...</h4></div></div></div>
  <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><small class="text-muted">{{ $ezyAr ? 'إجمالي المبيعات' : 'Gross Sales' }}</small><h4 class="mb-0 mt-1" id="r-gross">...</h4></div></div></div>
  <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><small class="text-muted">{{ $ezyAr ? 'الإيراد المحصل' : 'Collected Revenue' }}</small><h4 class="mb-0 mt-1" id="r-collected">...</h4></div></div></div>
  <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><small class="text-muted">{{ $ezyAr ? 'أفضل شهر' : 'Best Month' }}</small><h4 class="mb-0 mt-1" id="r-best">...</h4></div></div></div>

  <!-- Monthly Sales Chart -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header"><h6 class="mb-0">{{ $ezyAr ? 'المبيعات الشهرية (EGP)' : 'Monthly Sales (EGP)' }}</h6></div>
      <div class="card-body" id="r-chart-box">{{ $ezyAr ? 'جاري التحميل...' : 'Loading...' }}</div>
    </div>
  </div>

  <!-- Token Consumption Analytics -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><h6 class="mb-0">{{ $ezyAr ? 'استهلاك التوكنات (AI Token Analytics)' : 'AI Token Consumption Analytics' }}</h6></div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-6"><div class="p-2 border rounded"><small class="text-muted">{{ $ezyAr ? 'إجمالي التوكنات' : 'Total Tokens' }}</small><div class="fw-bold fs-5" id="t-total">0</div></div></div>
          <div class="col-6"><div class="p-2 border rounded"><small class="text-muted">{{ $ezyAr ? 'التكلفة التقديرية' : 'Est. Cost (EGP)' }}</small><div class="fw-bold fs-5" id="t-cost">0 EGP</div></div></div>
          <div class="col-6"><div class="p-2 border rounded"><small class="text-muted">{{ $ezyAr ? 'متوسط التوكنات / طلب' : 'Avg Tokens / Req' }}</small><div class="fw-bold" id="t-avg">0</div></div></div>
          <div class="col-6"><div class="p-2 border rounded"><small class="text-muted">{{ $ezyAr ? 'عدد الطلبات الذكية' : 'AI Requests' }}</small><div class="fw-bold" id="t-reqs">0</div></div></div>
        </div>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead><tr><th>{{ $ezyAr ? 'التاريخ' : 'Date' }}</th><th>{{ $ezyAr ? 'الطلبات' : 'Reqs' }}</th><th>{{ $ezyAr ? 'التوكنات' : 'Tokens' }}</th></tr></thead>
            <tbody id="t-daily"><tr><td colspan="3">...</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  fetch('/ezyai/copilot/reports-data', { headers: { 'Accept': 'application/json' } })
    .then(r => r.json())
    .then(d => {
      if (!d.ok) return;
      const m = d.metrics || {};
      const f = m.financials || {};
      const c = m.counts || {};
      document.getElementById('r-orders').textContent = c.orders ?? '-';
      document.getElementById('r-gross').textContent = f.gross_order_value_egp != null ? Number(f.gross_order_value_egp).toLocaleString() + ' EGP' : '-';
      document.getElementById('r-collected').textContent = f.collected_revenue_egp != null ? Number(f.collected_revenue_egp).toLocaleString() + ' EGP' : '-';
      document.getElementById('r-best').textContent = m.best_performing_month ? (m.best_performing_month.month + ' (' + Number(m.best_performing_month.total_egp).toLocaleString() + ')') : '-';

      const monthly = m.monthly_sales || [];
      const maxVal = Math.max(...monthly.map(x => Number(x.total_egp) || 0), 1);
      const bars = monthly.map((x, i) => {
        const h = Math.round(((Number(x.total_egp) || 0) / maxVal) * 110);
        const px = i * 64 + 14;
        return `<g><rect x="${px}" y="${120 - h}" width="40" height="${h}" fill="var(--bs-primary,#7367f0)" rx="4"></rect><text x="${px + 20}" y="138" text-anchor="middle" font-size="10" fill="#64748b">${x.month}</text></g>`;
      }).join('');
      document.getElementById('r-chart-box').innerHTML = monthly.length
        ? `<svg viewBox="0 0 ${monthly.length * 64 + 24} 148" width="100%" height="148">${bars}</svg>`
        : '<div class="text-muted">No data</div>';

      const tk = d.token_stats || {};
      document.getElementById('t-total').textContent = Number(tk.total_tokens || 0).toLocaleString();
      document.getElementById('t-cost').textContent = Number(tk.estimated_cost_egp || 0).toFixed(4) + ' EGP';
      document.getElementById('t-avg').textContent = Number(tk.avg_tokens_per_request || 0).toLocaleString();
      document.getElementById('t-reqs').textContent = Number(tk.ai_requests || 0).toLocaleString();
      const rows = (tk.by_day || []).map(r => `<tr><td>${r.day}</td><td>${r.requests}</td><td>${Number(r.tokens).toLocaleString()}</td></tr>`).join('');
      document.getElementById('t-daily').innerHTML = rows || '<tr><td colspan="3">-</td></tr>';
    });
})();
</script>

</div>
@endsection
