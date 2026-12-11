@extends('Admin.layout.master')

@section('title', 'الإشعارات')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1">الإشعارات</h4>
            <p class="text-muted mb-0">متابعة تنبيهات الطلبات الجديدة، المدفوعات، ومشاكل التسليم</p>
        </div>
        @if ($stats['unread'] > 0)
            <form action="{{ route('admin.notifications.read-all') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-checks me-1"></i>
                    تحديد الكل كمقروء ({{ $stats['unread'] }})
                </button>
            </form>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted d-block small">الإجمالي</span>
                        <h4 class="mb-0 mt-1">{{ number_format($stats['total']) }}</h4>
                    </div>
                    <span class="avatar-initial rounded bg-label-secondary p-2">
                        <i class="ti ti-bell ti-md"></i>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted d-block small">غير مقروء</span>
                        <h4 class="mb-0 mt-1 text-primary">{{ number_format($stats['unread']) }}</h4>
                    </div>
                    <span class="avatar-initial rounded bg-label-primary p-2">
                        <i class="ti ti-mail ti-md"></i>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted d-block small">طلبات جديدة</span>
                        <h4 class="mb-0 mt-1">{{ number_format($stats['orders']) }}</h4>
                    </div>
                    <span class="avatar-initial rounded bg-label-info p-2">
                        <i class="ti ti-shopping-cart ti-md"></i>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-xl">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted d-block small">مدفوعات</span>
                        <h4 class="mb-0 mt-1 text-success">{{ number_format($stats['payments']) }}</h4>
                    </div>
                    <span class="avatar-initial rounded bg-label-success p-2">
                        <i class="ti ti-credit-card ti-md"></i>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted d-block small">مشاكل وتنبيهات</span>
                        <h4 class="mb-0 mt-1 text-danger">{{ number_format($stats['errors']) }}</h4>
                    </div>
                    <span class="avatar-initial rounded bg-label-danger p-2">
                        <i class="ti ti-alert-triangle ti-md"></i>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom">
            <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('admin.notifications.index', array_filter(['status' => $status])) }}"
                       class="btn btn-sm {{ !$type ? 'btn-primary' : 'btn-label-secondary' }}">الكل</a>
                    <a href="{{ route('admin.notifications.index', array_filter(['type' => 'order', 'status' => $status])) }}"
                       class="btn btn-sm {{ $type === 'order' ? 'btn-primary' : 'btn-label-secondary' }}">الطلبات</a>
                    <a href="{{ route('admin.notifications.index', array_filter(['type' => 'payment', 'status' => $status])) }}"
                       class="btn btn-sm {{ $type === 'payment' ? 'btn-success' : 'btn-label-secondary' }}">المدفوعات</a>
                    <a href="{{ route('admin.notifications.index', array_filter(['type' => 'error', 'status' => $status])) }}"
                       class="btn btn-sm {{ $type === 'error' ? 'btn-danger' : 'btn-label-secondary' }}">المشاكل</a>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.notifications.index', array_filter(['type' => $type])) }}"
                       class="btn btn-sm {{ !$status ? 'btn-outline-primary' : 'btn-outline-secondary' }}">الكل</a>
                    <a href="{{ route('admin.notifications.index', array_filter(['type' => $type, 'status' => 'unread'])) }}"
                       class="btn btn-sm {{ $status === 'unread' ? 'btn-outline-primary' : 'btn-outline-secondary' }}">غير مقروء</a>
                </div>
            </div>
        </div>

        <div class="list-group list-group-flush">
            @forelse ($notifications as $notif)
                @php
                    $meta = match ($notif->type) {
                        'order' => ['icon' => 'ti-shopping-cart', 'badge' => 'bg-label-primary', 'label' => 'طلب جديد'],
                        'payment' => ['icon' => 'ti-credit-card', 'badge' => 'bg-label-success', 'label' => 'دفع'],
                        'error' => ['icon' => 'ti-alert-triangle', 'badge' => 'bg-label-danger', 'label' => 'مشكلة'],
                        default => ['icon' => 'ti-bell', 'badge' => 'bg-label-info', 'label' => 'نظام'],
                    };
                @endphp
                <div class="list-group-item list-group-item-action py-3 {{ !$notif->is_read ? 'border-start border-primary border-3' : '' }}">
                    <div class="d-flex align-items-start gap-3">
                        <div class="avatar flex-shrink-0">
                            <span class="avatar-initial rounded-circle {{ $meta['badge'] }}">
                                <i class="ti {{ $meta['icon'] }}"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <a href="{{ route('admin.notifications.read', $notif->id) }}"
                                   class="text-body text-decoration-none {{ !$notif->is_read ? 'fw-bold' : 'fw-medium' }}">
                                    {{ $notif->title }}
                                </a>
                                <span class="badge {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                                @if (!$notif->is_read)
                                    <span class="badge bg-primary">جديد</span>
                                @endif
                            </div>
                            <p class="mb-1 text-muted">{{ $notif->message }}</p>
                            <small class="text-muted">
                                <i class="ti ti-clock me-1"></i>
                                {{ $notif->created_at?->format('Y-m-d H:i') }} ({{ $notif->created_at?->diffForHumans() }})
                            </small>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                            <a href="{{ route('admin.notifications.read', $notif->id) }}"
                               class="btn btn-sm btn-icon btn-label-primary" title="عرض">
                                <i class="ti ti-eye"></i>
                            </a>
                            <form action="{{ route('admin.notifications.destroy', $notif->id) }}" method="POST"
                                  onsubmit="return confirm('حذف هذا الإشعار؟');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="حذف">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-5 text-muted">
                    <i class="ti ti-bell-off ti-lg d-block mb-2"></i>
                    <p class="mb-0">لا توجد إشعارات مطابقة حالياً</p>
                </div>
            @endforelse
        </div>

        @if ($notifications->hasPages())
            <div class="card-footer d-flex justify-content-center">
                {{ $notifications->onEachSide(1)->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
