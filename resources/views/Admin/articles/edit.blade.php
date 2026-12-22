@extends('Admin.layout.master')

@section('title', 'تعديل المقال')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1">تعديل المقال</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('admin.articles.index') }}">المقالات</a></li>
                    <li class="breadcrumb-item active">تعديل</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.articles.index') }}" class="btn btn-outline-secondary">
            <i class="ti ti-arrow-right me-1"></i> العودة للمقالات
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger mb-4">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $titleAr = is_array($article->title) ? ($article->title['ar'] ?? '') : (string) $article->getTranslation('title', 'ar', false);
        $titleEn = is_array($article->title) ? ($article->title['en'] ?? '') : (string) $article->getTranslation('title', 'en', false);
        $excerptAr = is_array($article->excerpt) ? ($article->excerpt['ar'] ?? '') : (string) $article->getTranslation('excerpt', 'ar', false);
        $excerptEn = is_array($article->excerpt) ? ($article->excerpt['en'] ?? '') : (string) $article->getTranslation('excerpt', 'en', false);
        $contentAr = is_array($article->content) ? ($article->content['ar'] ?? '') : (string) $article->getTranslation('content', 'ar', false);
        $contentEn = is_array($article->content) ? ($article->content['en'] ?? '') : (string) $article->getTranslation('content', 'en', false);
        $metaTitleAr = is_array($article->meta_title) ? ($article->meta_title['ar'] ?? '') : (string) $article->getTranslation('meta_title', 'ar', false);
        $metaTitleEn = is_array($article->meta_title) ? ($article->meta_title['en'] ?? '') : (string) $article->getTranslation('meta_title', 'en', false);
        $metaDescAr = is_array($article->meta_description) ? ($article->meta_description['ar'] ?? '') : (string) $article->getTranslation('meta_description', 'ar', false);
        $metaDescEn = is_array($article->meta_description) ? ($article->meta_description['en'] ?? '') : (string) $article->getTranslation('meta_description', 'en', false);
        $metaKeyAr = is_array($article->meta_keywords) ? ($article->meta_keywords['ar'] ?? '') : (string) $article->getTranslation('meta_keywords', 'ar', false);
        $metaKeyEn = is_array($article->meta_keywords) ? ($article->meta_keywords['en'] ?? '') : (string) $article->getTranslation('meta_keywords', 'en', false);
    @endphp

    <form action="{{ route('admin.articles.update', $article->id) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0">محتوى المقال</h5>
                    </div>
                    <div class="card-body pt-4">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">العنوان (عربي) <span class="text-danger">*</span></label>
                            <input type="text" name="title[ar]" class="form-control" value="{{ old('title.ar', $titleAr) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">العنوان (English)</label>
                            <input type="text" name="title[en]" class="form-control" dir="ltr" value="{{ old('title.en', $titleEn) }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">ملخص قصير (عربي)</label>
                            <textarea name="excerpt[ar]" class="form-control" rows="2">{{ old('excerpt.ar', $excerptAr) }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">ملخص قصير (English)</label>
                            <textarea name="excerpt[en]" class="form-control" rows="2" dir="ltr">{{ old('excerpt.en', $excerptEn) }}</textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">المحتوى (عربي) <span class="text-danger">*</span></label>
                            <textarea name="content[ar]" class="form-control" rows="8" required>{{ old('content.ar', $contentAr) }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">المحتوى (English)</label>
                            <textarea name="content[en]" class="form-control" rows="8" dir="ltr">{{ old('content.en', $contentEn) }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0"><i class="ti ti-seo me-1"></i> إعدادات SEO</h5>
                    </div>
                    <div class="card-body pt-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">عنوان البحث (عربي)</label>
                                <input type="text" name="meta_title[ar]" class="form-control" value="{{ old('meta_title.ar', $metaTitleAr) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Meta Title (English)</label>
                                <input type="text" name="meta_title[en]" class="form-control" dir="ltr" value="{{ old('meta_title.en', $metaTitleEn) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">وصف البحث (عربي)</label>
                                <textarea name="meta_description[ar]" class="form-control" rows="3">{{ old('meta_description.ar', $metaDescAr) }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Meta Description (English)</label>
                                <textarea name="meta_description[en]" class="form-control" rows="3" dir="ltr">{{ old('meta_description.en', $metaDescEn) }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">الكلمات المفتاحية (عربي)</label>
                                <input type="text" name="meta_keywords[ar]" class="form-control" value="{{ old('meta_keywords.ar', $metaKeyAr) }}" placeholder="بطاقات رقمية، شحن ألعاب">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Keywords (English)</label>
                                <input type="text" name="meta_keywords[en]" class="form-control" dir="ltr" value="{{ old('meta_keywords.en', $metaKeyEn) }}" placeholder="digital cards, gaming topup">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0">إعدادات النشر</h5>
                    </div>
                    <div class="card-body pt-4">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">القسم</label>
                            <select name="category_id" class="form-select">
                                <option value="">بدون قسم</option>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->id }}" @selected(old('category_id', $article->category_id) == $cat->id)>
                                        {{ method_exists($cat, 'getTranslation') ? $cat->getTranslation('name', 'ar') : $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">الرابط (Slug)</label>
                            <input type="text" name="slug" class="form-control" dir="ltr" value="{{ old('slug', $article->slug) }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">الحالة</label>
                            <select name="status" class="form-select">
                                <option value="published" @selected(old('status', $article->status) === 'published')>منشور</option>
                                <option value="draft" @selected(old('status', $article->status) === 'draft')>مسودة</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">تاريخ النشر</label>
                            <input type="datetime-local" name="published_at" class="form-control"
                                value="{{ old('published_at', $article->published_at ? $article->published_at->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i')) }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">صورة المقال</label>
                            @if ($article->image)
                                <div class="mb-2">
                                    <img src="{{ asset('storage/' . $article->image) }}" alt="" class="img-fluid rounded border" style="max-height: 150px;">
                                </div>
                            @endif
                            <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                        </div>

                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="is_active" value="0">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', $article->is_active))>
                            <label class="form-check-label" for="is_active">نشط</label>
                        </div>

                        <div class="form-check form-switch mb-4">
                            <input type="hidden" name="is_featured" value="0">
                            <input class="form-check-input" type="checkbox" name="is_featured" value="1" id="is_featured" @checked(old('is_featured', $article->is_featured))>
                            <label class="form-check-label" for="is_featured">مقال مميز</label>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="ti ti-device-floppy me-1"></i> حفظ التعديلات
                            </button>
                            <a href="{{ route('admin.articles.index') }}" class="btn btn-outline-secondary">إلغاء</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
