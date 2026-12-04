@extends('Admin.layout.master')

@section('title', 'إدارة الخصومات')

@section('content')
@php
    $extractName = static function ($raw): string {
        if (is_array($raw)) return (string) ($raw['ar'] ?? reset($raw) ?: 'منتج');
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? (string) ($decoded['ar'] ?? reset($decoded) ?: 'منتج') : (string) $raw;
    };
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1">إدارة الخصومات (العامة والخاصة بالمنتجات)</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item active">الخصومات</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.coupons.index') }}" class="btn btn-outline-primary">
            <i class="ti ti-ticket me-1"></i> الانتقال إلى الكوبونات
        </a>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <i class="ti ti-check me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="ti ti-alert-circle me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <!-- خصم عام لكل المنتجات -->
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="ti ti-discount-2 me-1 text-primary"></i> خصم عام على جميع المنتجات</h5>
                    @if (!empty($globalDiscount['active']))
                        <span class="badge bg-label-success">
                            مفعّل: {{ $globalDiscount['value'] }} {{ $globalDiscount['type'] === 'percentage' ? '%' : $baseCurrency }}
                        </span>
                    @else
                        <span class="badge bg-label-secondary">غير مفعّل</span>
                    @endif
                </div>
                <div class="card-body pt-3">
                    <form action="{{ route('admin.discounts.global.apply') }}" method="POST" class="row g-3">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label">نوع الخصم</label>
                            <select name="discount_type" class="form-select" required>
                                <option value="percentage" @selected(($globalDiscount['type'] ?? '') === 'percentage')>نسبة مئوية (%)</option>
                                <option value="fixed" @selected(($globalDiscount['type'] ?? '') === 'fixed')>مبلغ ثابت ({{ $baseCurrency }})</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">قيمة الخصم</label>
                            <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control"
                                   value="{{ $globalDiscount['value'] ?: '' }}" placeholder="مثال: 10" required>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" onclick="return confirm('سيتم تطبيق هذا الخصم على جميع المنتجات النشطة. هل تريد المتابعة؟')">
                                <i class="ti ti-check me-1"></i> تطبيق على كل المنتجات
                            </button>
                            <button type="button" class="btn btn-outline-danger" onclick="if(confirm('هل أنت متأكد من إزالة الخصم من جميع المنتجات؟')) document.getElementById('removeGlobalForm').submit();">
                                <i class="ti ti-trash me-1"></i> إلغاء كل الخصومات
                            </button>
                        </div>
                    </form>
                    <form id="removeGlobalForm" action="{{ route('admin.discounts.global.remove') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </div>
            </div>
        </div>

        <!-- خصم لمنتج معين -->
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header border-bottom">
                    <h5 class="mb-0"><i class="ti ti-tag me-1 text-success"></i> خصم لمنتج معين</h5>
                </div>
                <div class="card-body pt-3">
                    <form action="{{ route('admin.discounts.product.store') }}" method="POST" class="row g-3">
                        @csrf
                        <div class="col-12">
                            <label class="form-label">اختر المنتج</label>
                            <select name="product_id" class="form-select" required>
                                <option value="">-- اختر منتج --</option>
                                @foreach ($allProducts as $prod)
                                    <option value="{{ $prod->id }}">
                                        {{ $extractName($prod->name) }} ({{ number_format($prod->price, 2) }} {{ $baseCurrency }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">نوع الخصم</label>
                            <select name="discount_type" class="form-select" required>
                                <option value="percentage">نسبة مئوية (%)</option>
                                <option value="fixed">مبلغ ثابت ({{ $baseCurrency }})</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">قيمة الخصم</label>
                            <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control" placeholder="مثال: 15" required>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-success">
                                <i class="ti ti-plus me-1"></i> تطبيق الخصم على المنتج
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- جدول المنتجات المخفضة حالياً -->
    <div class="card shadow-sm">
        <div class="card-header border-bottom d-flex justify-content-between align-items-center">
            <h5 class="mb-0">المنتجات التي عليها خصم حالياً ({{ number_format($discountedProducts->total()) }})</h5>
        </div>
        <div class="table-responsive text-nowrap">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>المنتج</th>
                        <th>السعر الأصلي</th>
                        <th>الخصم</th>
                        <th>السعر بعد الخصم</th>
                        <th class="text-center">إجراء</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($discountedProducts as $prod)
                        @php
                            $d = $prod->discount;
                            $finalPrice = (float) $prod->price;
                            if ($d) {
                                $finalPrice = $d->discount_type === 'percentage'
                                    ? max(0, $finalPrice - ($finalPrice * ((float) $d->discount_value / 100)))
                                    : max(0, $finalPrice - (float) $d->discount_value);
                            }
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('admin.products.edit', $prod->id) }}" class="fw-semibold text-decoration-none">
                                    {{ $extractName($prod->name) }}
                                </a>
                            </td>
                            <td class="text-muted text-decoration-line-through">{{ number_format($prod->price, 2) }} {{ $baseCurrency }}</td>
                            <td>
                                @if ($d)
                                    <span class="badge bg-label-warning">
                                        {{ $d->discount_value }} {{ $d->discount_type === 'percentage' ? '%' : $baseCurrency }}
                                    </span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="fw-bold text-success">{{ number_format($finalPrice, 2) }} {{ $baseCurrency }}</td>
                            <td class="text-center">
                                <form action="{{ route('admin.discounts.product.destroy', $prod->id) }}" method="POST" class="d-inline" onsubmit="return confirm('إزالة الخصم عن هذا المنتج؟')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="ti ti-trash me-1"></i> إزالة الخصم
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">لا توجد منتجات عليها خصم حالياً</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($discountedProducts->hasPages())
            <div class="card-footer border-top d-flex justify-content-between align-items-center py-3">
                <small class="text-muted">عرض {{ $discountedProducts->firstItem() }} إلى {{ $discountedProducts->lastItem() }} من {{ $discountedProducts->total() }}</small>
                <div>{{ $discountedProducts->links() }}</div>
            </div>
        @endif
    </div>
</div>
@endsection
