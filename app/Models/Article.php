<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Article extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'content',
        'excerpt',
        'image',
        'image_alt',
        'category_id',
        'author_id',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'is_active',
        'is_featured',
        'views_count',
        'reading_time',
        'published_at',
        'status'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'title' => 'array',
        'content' => 'array',
        'excerpt' => 'array',
        'meta_title' => 'array',
        'meta_description' => 'array',
        'meta_keywords' => 'array',
    ];

    // Accessor للحصول على العنوان حسب اللغة
    protected function title(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // Accessor للحصول على المحتوى حسب اللغة
    protected function content(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // Accessor للحصول على الملخص حسب اللغة
    protected function excerpt(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // Accessor للحصول على meta_title حسب اللغة
    protected function metaTitle(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // Accessor للحصول على meta_description حسب اللغة
    protected function metaDescription(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // Accessor للحصول على meta_keywords حسب اللغة
    protected function metaKeywords(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $data = json_decode($value, true) ?? [];
                $lang = app()->getLocale();
                return $data[$lang] ?? $data['ar'] ?? '';
            }
        );
    }

    // دالة للحصول على ترجمة محددة
    public function getTranslation($field, $lang = null)
    {
        $lang = $lang ?? app()->getLocale();
        $data = $this->attributes[$field] ?? null;
        if ($data === null || $data === '') {
            return null;
        }

        $decoded = $data;
        $depth = 0;
        while (is_string($decoded) && $depth < 3) {
            $next = json_decode($decoded, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $decoded = $next;
            $depth++;
        }

        if (is_array($decoded)) {
            return $decoded[$lang] ?? $decoded['ar'] ?? $decoded['en'] ?? (reset($decoded) ?: null);
        }

        return is_string($decoded) ? $decoded : null;
    }

    // دالة لتعيين ترجمة
    public function setTranslation($field, $lang, $value)
    {
        $data = $this->attributes[$field] ?? null;
        $decoded = $data;
        $depth = 0;
        while (is_string($decoded) && $depth < 3) {
            $next = json_decode($decoded, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $decoded = $next;
            $depth++;
        }
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $decoded[$lang] = $value;
        $this->attributes[$field] = json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }

    // دالة للحصول على جميع الترجمات لحقل معين
    public function getAllTranslations($field)
    {
        $data = $this->attributes[$field] ?? null;
        if (!$data) return [];
        $decoded = $data;
        $depth = 0;
        while (is_string($decoded) && $depth < 3) {
            $next = json_decode($decoded, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $decoded = $next;
            $depth++;
        }
        return is_array($decoded) ? $decoded : [];
    }

    // العلاقة مع التصنيف
    public function category()
    {
        return $this->belongsTo(ArticleCategory::class, 'category_id');
    }

    // العلاقة مع المؤلف
    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    // العلاقة مع التاغات
    public function tags()
    {
        return $this->belongsToMany(Tag::class);
    }

    // العلاقة مع التعليقات
    public function comments()
    {
        return $this->hasMany(ArticleComment::class);
    }

    // Scope للمقالات النشطة
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // Scope للمقالات المميزة
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    // Scope للمقالات المنشورة
    public function scopePublished($query)
    {
        return $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function scopePopular($query)
    {
        return $query->orderByDesc('views_count');
    }

    public function incrementViews(): void
    {
        $this->increment('views_count');
    }

    // حساب وقت القراءة
    public function calculateReadingTime($content = null)
    {
        $content = $content ?? $this->content;
        $wordCount = str_word_count(strip_tags($content));
        $readingTime = ceil($wordCount / 200);
        return $readingTime > 0 ? $readingTime : 1;
    }

    protected static function booted(): void
    {
        $flush = function () {
            try { cache()->increment('articles_cache_version'); } catch (\Throwable $e) { cache()->forever('articles_cache_version', time()); }
        };
        static::saved($flush);
        static::deleted($flush);
    }
}