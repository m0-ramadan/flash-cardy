@extends('Admin.layout.master')

@section('title', 'تفاصيل المقال')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1">تفاصيل المقال</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('admin.articles.index') }}">المقالات</a></li>
                    <li class="breadcrumb-item active">تفاصيل</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.articles.edit', $article->id) }}" class="btn btn-primary">
                <i class="ti ti-edit me-1"></i> تعديل المقال
            </a>
            <a href="{{ route('admin.articles.index') }}" class="btn btn-outline-secondary">
                <i class="ti ti-arrow-right me-1"></i> العودة
            </a>
        </div>
    </div>

    @php
        $titleAr = is_array($article->title) ? ($article->title['ar'] ?? '') : (string) $article->getTranslation('title', 'ar', false);
        $titleEn = is_array($article->title) ? ($article->title['en'] ?? '') : (string) $article->getTranslation('title', 'en', false);
        $excerptAr = is_array($article->excerpt) ? ($article->excerpt['ar'] ?? '') : (string) $article->getTranslation('excerpt', 'ar', false);
        $excerptEn = is_array($article->excerpt) ? ($article->excerpt['en'] ?? '') : (string) $article->getTranslation('excerpt', 'en', false);
        $contentAr = is_array($article->content) ? ($article->content['ar'] ?? '') : (string) $article->getTranslation('content', 'ar', false);
        $contentEn = is_array($article->content) ? ($article->content['en'] ?? '') : (string) $article->getTranslation('content', 'en', false);
    @endphp

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ $titleAr ?: $titleEn ?: 'بدون عنوان' }}</h5>
                    <span class="badge {{ $article->is_active ? 'bg-label-success' : 'bg-label-secondary' }}">
                        {{ $article->is_active ? 'نشط' : 'غير نشط' }}
                    </span>
                </div>
                <div class="card-body pt-4">
                    @if ($article->image)
                        <div class="mb-4 text-center">
                            <img src="{{ asset('storage/' . $article->image) }}" alt="" class="img-fluid rounded border" style="max-height: 320px;">
                        </div>
                    @endif

                    @if ($excerptAr)
                        <div class="mb-3">
                            <h6 class="fw-bold text-muted mb-1">الملخص (عربي)</h6>
                            <p class="mb-0">{{ $excerptAr }}</p>
                        </div>
                    @endif

                    <div class="mb-4">
                        <h6 class="fw-bold text-muted mb-2">المحتوى (عربي)</h6>
                        <div class="p-3 rounded border" style="white-space: pre-wrap;">{!! $contentAr !!}</div>
                    </div>

                    @if ($titleEn || $excerptEn || $contentEn)
                        <hr>
                        @if ($titleEn)
                            <h6 class="fw-bold mb-2" dir="ltr">{{ $titleEn }}</h6>
                        @endif
                        @if ($excerptEn)
                            <p class="text-muted mb-2" dir="ltr">{{ $excerptEn }}</p>
                        @endif
                        @if ($contentEn)
                            <div class="p-3 rounded border" dir="ltr" style="white-space: pre-wrap;">{!! $contentEn !!}</div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header border-bottom">
                    <h5 class="card-title mb-0">بيانات المقال</h5>
                </div>
                <div class="card-body pt-4">
                    <ul class="list-group list-group-flush mb-4">
                        <li class="list-group-item d-flex justify-content-between px-0">
                            <span class="text-muted">القسم</span>
                            <span class="fw-medium">{{ $article->category ? (method_exists($article->category, 'getTranslation') ? $article->category->getTranslation('name', 'ar') : $article->category->name) : '—' }}</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between px-0">
                            <span class="text-muted">الحالة</span>
                            <span class="badge bg-label-info">{{ $article->status === 'published' ? 'منشور' : 'مسودة' }}</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between px-0">
                            <span class="text-muted">مميز</span>
                            <span>{{ $article->is_featured ? 'نعم' : 'لا' }}</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between px-0">
                            <span class="text-muted">المشاهدات</span>
                            <span class="fw-medium">{{ number_format((int) $article->views_count) }}</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between px-0">
                            <span class="text-muted">تاريخ الإنشاء</span>
                            <span dir="ltr">{{ optional($article->created_at)->format('Y-m-d H:i') }}</span>
                        </li>
                    </ul>

                    <div class="d-grid gap-2">
                        <a href="{{ route('admin.articles.edit', $article->id) }}" class="btn btn-primary">
                            <i class="ti ti-edit me-1"></i> تعديل
                        </a>
                        <form action="{{ route('admin.articles.destroy', $article->id) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا المقال؟');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="ti ti-trash me-1"></i> حذف المقال
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
