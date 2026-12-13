<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class EzyGeoController extends Controller
{
    private const MAX_REDIRECTS = 5;
    private const QUICK_CRAWL_LIMIT = 10;
    private const COMPLETE_CRAWL_LIMIT = 25;

    private function statePath(): string
    {
        return base_path('.ezyai/geo-state.json');
    }

    private function loadState(): array
    {
        $path = $this->statePath();
        if (!file_exists($path)) {
            return ['domain' => null, 'latest_audit' => null, 'history' => []];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return ['domain' => null, 'latest_audit' => null, 'history' => []];
        }
        $data['history'] = is_array($data['history'] ?? null) ? $data['history'] : [];
        return $data;
    }

    private function saveState(array $state): void
    {
        $path = $this->statePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function validatePublicUrl(string $raw): array
    {
        $url = trim($raw);
        if ($url === '') {
            return ['ok' => false, 'message' => 'رابط الموقع الأمامي مطلوب.'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'message' => 'رابط غير صالح. يُسمح فقط بروابط http/https العامة.'];
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return ['ok' => false, 'message' => 'محظور أمنياً (SSRF): لا يُسمح بالعناوين المحلية أو الداخلية.'];
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['ok' => false, 'message' => 'محظور أمنياً (SSRF): لا يُسمح بعناوين IP الخاصة أو المحجوزة.'];
        }
        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $normalized = $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . rtrim($path, '/') . $query;
        return ['ok' => true, 'url' => $normalized, 'host' => $host, 'ssl' => $scheme === 'https'];
    }

    private function resolveRelativeUrl(string $baseUrl, string $location): string
    {
        $loc = trim($location);
        if (preg_match('#^https?://#i', $loc)) return $loc;
        $p = parse_url($baseUrl);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($loc, '//')) return ($p['scheme'] ?? 'https') . ':' . $loc;
        if (str_starts_with($loc, '/')) return $origin . $loc;
        return $origin . '/' . ltrim($loc, '/');
    }

    private function safeFetchPublicUrl(string $url): array
    {
        $current = $url;
        $chain = [];
        $t0 = microtime(true);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $v = $this->validatePublicUrl($current);
            if (!$v['ok']) throw new \RuntimeException($v['message']);

            $resp = Http::timeout(10)->withoutRedirecting()->withHeaders([
                'User-Agent' => 'EzyCode-GEO-Auditor/2.1',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'ar,en;q=0.8',
            ])->get($v['url']);

            $status = $resp->status();
            $chain[] = ['url' => $v['url'], 'status' => $status];

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $loc = (string) $resp->header('Location');
                if ($loc === '') break;
                $current = $this->resolveRelativeUrl($v['url'], $loc);
                continue;
            }

            $body = (string) $resp->body();
            $framework = 'Custom / HTML';
            if (str_contains($body, '__NEXT_DATA__') || str_contains($body, '/_next/static')) $framework = 'Next.js';
            elseif (str_contains($body, 'wp-content')) $framework = 'WordPress';
            elseif (str_contains($body, 'csrf-token') && str_contains($body, 'laravel')) $framework = 'Laravel';

            return [
                'final_url' => $v['url'],
                'final_host' => $v['host'],
                'http_status' => $status,
                'ssl_status' => $v['ssl'],
                'redirect_chain' => $chain,
                'x_robots_tag' => (string) $resp->header('X-Robots-Tag'),
                'response_ms' => (int) round((microtime(true) - $t0) * 1000),
                'detected_framework' => $framework,
                'connection_status' => ($status >= 200 && $status < 400) ? 'CONNECTED' : 'UNREACHABLE',
                'body' => $body,
            ];
        }
        throw new \RuntimeException('عدد التحويلات (Redirects) تجاوز الحد الآمن.');
    }

    private function sameSiteHost(string $a, string $b): bool
    {
        return preg_replace('/^www\./i', '', strtolower($a)) === preg_replace('/^www\./i', '', strtolower($b));
    }

    private function classifyPageType(string $url, string $html = ''): string
    {
        $p = trim(strtolower((string) parse_url($url, PHP_URL_PATH)), '/');
        if ($p === '' || in_array($p, ['ar', 'en'], true)) return 'home';
        $segs = explode('/', $p);
        if (in_array($p, ['about', 'about-us', 'ar/about', 'en/about'], true)) return 'about';
        if (in_array($p, ['contact', 'contact-us', 'ar/contact', 'en/contact'], true)) return 'contact';
        if (in_array($p, ['product', 'products', 'shop', 'store'], true)) return 'product_listing';
        if (in_array($p, ['category', 'categories', 'collections'], true)) return 'category_listing';
        if (in_array($p, ['blog', 'blogs', 'articles', 'news'], true)) return 'blog_listing';
        if (count($segs) >= 2 && preg_match('/^(product|products|item|card|shop)/', $segs[0])) return 'product_detail';
        if (count($segs) >= 2 && preg_match('/^(category|categories|collection)/', $segs[0])) return 'category_detail';
        if (count($segs) >= 2 && preg_match('/^(blog|blogs|article|articles|post)/', $segs[0])) return 'article';
        if ($html !== '' && str_contains($html, '"@type":"Product"')) return 'product_detail';
        return 'page';
    }

    private function discoverSitePages(string $finalUrl, string $finalHost, string $homeHtml): array
    {
        $originParts = parse_url($finalUrl);
        $origin = ($originParts['scheme'] ?? 'https') . '://' . $finalHost;
        $discovered = [$finalUrl => 'home'];
        $hasRobots = false;
        $robotsTxt = '';
        $hasSitemap = false;
        $sitemapUrls = [$origin . '/sitemap.xml'];
        $internalLinks = [];
        $externalLinks = [];

        try {
            $robots = $this->safeFetchPublicUrl($origin . '/robots.txt');
            if ($robots['http_status'] === 200 && trim($robots['body']) !== '') {
                $hasRobots = true;
                $robotsTxt = mb_substr($robots['body'], 0, 2000);
                if (preg_match_all('/^Sitemap:\s*(\S+)/im', $robots['body'], $sm)) {
                    foreach ($sm[1] as $sUrl) $sitemapUrls[] = trim($sUrl);
                }
            }
        } catch (\Throwable) {}

        foreach (array_unique($sitemapUrls) as $smUrl) {
            try {
                $smResp = $this->safeFetchPublicUrl($smUrl);
                if ($smResp['http_status'] === 200 && str_contains($smResp['body'], '<loc>')) {
                    $hasSitemap = true;
                    if (preg_match_all('/<loc>\s*([^<\s]+)\s*<\/loc>/i', $smResp['body'], $locs)) {
                        foreach ($locs[1] as $loc) {
                            $v = $this->validatePublicUrl(html_entity_decode($loc));
                            if ($v['ok'] && $this->sameSiteHost($v['host'], $finalHost) && !preg_match('/\.(xml|jpg|jpeg|png|webp|svg|pdf|zip)$/i', $v['url'])) {
                                $discovered[$v['url']] = $this->classifyPageType($v['url']);
                                if (count($discovered) >= 50) break;
                            }
                        }
                    }
                }
            } catch (\Throwable) {}
        }

        if (preg_match_all('/<a[^>]+href=["\']([^"\'#]+)["\'][^>]*>(.*?)<\/a>/is', $homeHtml, $links, PREG_SET_ORDER)) {
            foreach ($links as $m) {
                $href = trim($m[1]);
                $anchor = trim(strip_tags($m[2]));
                if (preg_match('/^(mailto:|tel:|javascript:)/i', $href)) continue;
                $abs = $this->resolveRelativeUrl($finalUrl, html_entity_decode($href));
                $v = $this->validatePublicUrl($abs);
                if (!$v['ok']) continue;
                if ($this->sameSiteHost($v['host'], $finalHost)) {
                    if (preg_match('/\.(jpg|jpeg|png|gif|webp|svg|css|js|ico|pdf|zip)$/i', $v['url'])) continue;
                    if (preg_match('#/(login|register|cart|checkout|admin|api)(/|$)#i', $v['url'])) continue;
                    $internalLinks[] = ['source' => $finalUrl, 'target' => $v['url'], 'anchor' => mb_substr($anchor, 0, 60)];
                    if (!isset($discovered[$v['url']]) && count($discovered) < 60) {
                        $discovered[$v['url']] = $this->classifyPageType($v['url']);
                    }
                } else {
                    if (count($externalLinks) < 20) {
                        $externalLinks[] = ['source' => $finalUrl, 'target' => $v['url'], 'anchor' => mb_substr($anchor, 0, 60), 'status' => 'NOT_TESTED'];
                    }
                }
            }
        }

        return [
            'pages' => $discovered,
            'has_robots' => $hasRobots,
            'robots_txt' => $robotsTxt,
            'has_sitemap' => $hasSitemap,
            'internal_links' => array_slice($internalLinks, 0, 30),
            'external_links' => $externalLinks,
        ];
    }

    private function analyzePageHtml(string $url, string $pageType, array $fetched): array
    {
        $html = $fetched['body'];
        $httpStatus = $fetched['http_status'];
        $ssl = $fetched['ssl_status'];
        $resolvedType = $this->classifyPageType($url, $html);

        $title = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
            $title = trim(html_entity_decode(strip_tags($tm[1])));
        }
        $metaDesc = '';
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $dm)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/i', $html, $dm)) {
            $metaDesc = trim(html_entity_decode($dm[1]));
        }
        $canonical = '';
        if (preg_match('/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $cm)) {
            $canonical = trim($cm[1]);
        }
        $hasViewport = (bool) preg_match('/<meta[^>]+name=["\']viewport["\']/i', $html);
        $hasOg = (bool) preg_match('/property=["\']og:title["\']/i', $html);
        $isNoindex = (bool) preg_match('/<meta[^>]+name=["\']robots["\'][^>]+noindex/i', $html) || str_contains(strtolower($fetched['x_robots_tag'] ?? ''), 'noindex');
        $hasH1 = (bool) preg_match('/<h1[^>]*>.*?<\/h1>/is', $html);
        $hasH2 = (bool) preg_match('/<h2[^>]*>/i', $html);
        $hasSemantic = (bool) preg_match('/<(main|article|section|header|nav)[^>]*>/i', $html);
        $hasLang = (bool) preg_match('/<html[^>]+lang=/i', $html);

        // Extract JSON-LD schemas
        $schemaTypes = [];
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $jm)) {
            foreach ($jm[1] as $rawJson) {
                $dec = json_decode(trim($rawJson), true);
                if (is_array($dec) && !empty($dec['@type'])) {
                    $schemaTypes[] = is_array($dec['@type']) ? implode(',', $dec['@type']) : (string) $dec['@type'];
                }
            }
        }
        $hasJsonLd = count($schemaTypes) > 0;

        // Image alt coverage
        preg_match_all('/<img\b[^>]*>/i', $html, $imgs);
        $imgTotal = count($imgs[0]);
        $imgMissingAlt = 0;
        foreach ($imgs[0] as $imgTag) {
            if (!preg_match('/alt=["\'][^"\']+["\']/i', $imgTag)) $imgMissingAlt++;
        }

        $textOnly = trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html)) ?? '');
        $wordCount = $textOnly === '' ? 0 : count(preg_split('/\s+/u', $textOnly));

        $issues = [];
        $seoPoints = 0;
        if ($httpStatus === 200) $seoPoints += 15; else $issues[] = 'HTTP ' . $httpStatus;
        if ($ssl) $seoPoints += 10; else $issues[] = 'No HTTPS';
        if ($title !== '' && mb_strlen($title) >= 15) $seoPoints += 15; else $issues[] = 'Missing/short title';
        if ($metaDesc !== '' && mb_strlen($metaDesc) >= 40) $seoPoints += 15; else $issues[] = 'Missing/short meta description';
        if ($canonical !== '') $seoPoints += 10; else $issues[] = 'Missing canonical';
        if ($hasH1) $seoPoints += 10; else $issues[] = 'Missing H1';
        if ($hasOg) $seoPoints += 10;
        if ($hasViewport) $seoPoints += 5;
        if (!$isNoindex) $seoPoints += 5; else $issues[] = 'noindex';
        if ($imgTotal === 0 || $imgMissingAlt === 0) $seoPoints += 5; else $issues[] = "Images missing alt ({$imgMissingAlt}/{$imgTotal})";

        $geoPoints = 0;
        if ($hasH1) $geoPoints += 20;
        if ($hasH2) $geoPoints += 15;
        if ($hasSemantic) $geoPoints += 15;
        if ($hasJsonLd) $geoPoints += 25; else $issues[] = 'Missing JSON-LD';
        if ($wordCount >= 120) $geoPoints += 15; else $issues[] = "Thin SSR content ({$wordCount} words)";
        if ($hasLang) $geoPoints += 10;

        return [
            'url' => $url,
            'type' => $resolvedType,
            'http_status' => $httpStatus,
            'indexable' => !$isNoindex && $httpStatus === 200,
            'response_ms' => $fetched['response_ms'] ?? 0,
            'title' => mb_substr($title, 0, 90),
            'meta_description' => mb_substr($metaDesc, 0, 160),
            'has_meta_description' => $metaDesc !== '',
            'canonical' => $canonical,
            'has_canonical' => $canonical !== '',
            'has_h1' => $hasH1,
            'has_json_ld' => $hasJsonLd,
            'schema_types' => $schemaTypes,
            'word_count' => $wordCount,
            'issues' => $issues,
            'seo_score' => min(100, $seoPoints),
            'geo_score' => min(100, $geoPoints),
            'analyzed_at' => now()->toIso8601String(),
        ];
    }

    private function resolveAiCredentials(): array
    {
        $settingsPath = base_path('.ezyai/settings.json');
        $settings = file_exists($settingsPath) ? (json_decode((string) file_get_contents($settingsPath), true) ?: []) : [];
        $apiKey = (string) (config('ezygeo.key') ?: env('AI_API_KEY') ?: env('EZYAI_API_KEY') ?: ($settings['api_key'] ?? ''));
        $apiBase = rtrim((string) (config('ezygeo.base') ?: env('AI_BASE_URL') ?: env('EZYAI_BASE_URL') ?: ($settings['base_url'] ?? 'https://ai.ezycode.dev/v1')), '/');
        return ['key' => $apiKey, 'base' => $apiBase];
    }

    private function generateAiAnalysis(string $finalUrl, array $summary, array $pages, string $locale): array
    {
        $creds = $this->resolveAiCredentials();
        $apiKey = $creds['key'];
        $apiBase = $creds['base'];
        if ($apiKey === '') {
            return ['content_quality_score' => null, 'tokens' => 0, 'recommendations' => [], 'ai_summary' => null];
        }
        $lang = $locale === 'ar' ? 'Arabic' : 'English';
        $compact = [
            'site' => $finalUrl,
            'seo_score' => $summary['seo_score'],
            'geo_score' => $summary['geo_score'],
            'duplicate_titles' => $summary['duplicate_titles'],
            'pages_sample' => array_map(fn ($p) => [
                'url' => $p['url'], 'type' => $p['type'], 'title' => $p['title'],
                'word_count' => $p['word_count'], 'has_h1' => $p['has_h1'],
                'has_json_ld' => $p['has_json_ld'], 'issues' => $p['issues'],
            ], array_slice($pages, 0, 8)),
        ];
        try {
            $resp = Http::withToken($apiKey)->acceptJson()->timeout(25)->post($apiBase . '/chat/completions', [
                'model' => 'ai-pro',
                'temperature' => 0.2,
                'max_tokens' => 900,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => "You are EzyCode GEO Intelligence. Return STRICT JSON ONLY in {$lang}: {\"content_quality_score\":0-100,\"ai_summary\":\"...\",\"recommendations\":[{\"priority\":\"high|medium|low\",\"page\":\"url\",\"problem\":\"...\",\"suggested_fix\":\"...\",\"proposed_content\":\"...\"}]}. Base every finding strictly on the provided audit metrics. Never invent prices, ratings, or unverified facts."],
                    ['role' => 'user', 'content' => json_encode($compact, JSON_UNESCAPED_UNICODE)],
                ],
            ]);
            if ($resp->ok()) {
                $content = (string) ($resp->json('choices.0.message.content') ?? '');
                $tokens = (int) ($resp->json('usage.total_tokens') ?? 0);
                if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                    $dec = json_decode($m[0], true);
                    if (is_array($dec)) {
                        return [
                            'content_quality_score' => isset($dec['content_quality_score']) ? max(0, min(100, (int) $dec['content_quality_score'])) : null,
                            'ai_summary' => is_string($dec['ai_summary'] ?? null) ? $dec['ai_summary'] : null,
                            'recommendations' => is_array($dec['recommendations'] ?? null) ? array_slice($dec['recommendations'], 0, 8) : [],
                            'tokens' => $tokens,
                        ];
                    }
                }
            }
        } catch (\Throwable) {}
        return ['content_quality_score' => null, 'tokens' => 0, 'recommendations' => [], 'ai_summary' => null];
    }

    public function __invoke(Request $request)
    {
        $state = $this->loadState();

        if ($request->isMethod('get')) {
            if ($request->query('export') === 'json' && !empty($state['latest_audit'])) {
                return response()->json($state['latest_audit'])->header('Content-Disposition', 'attachment; filename="ezycode-geo-audit.json"');
            }
            if ($request->query('export') === 'pdf' && !empty($state['latest_audit'])) {
                $au = $state['latest_audit'];
                $rows = '';
                foreach (($au['pages'] ?? []) as $p) {
                    $rows .= '<tr><td>' . e($p['url']) . '</td><td>' . e($p['type']) . '</td><td>' . (int)$p['seo_score'] . '</td><td>' . (int)$p['geo_score'] . '</td><td>' . (int)$p['word_count'] . '</td></tr>';
                }
                $html = '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>EzyCode GEO Report</title><style>body{font-family:system-ui;padding:24px;color:#0f172a}table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border:1px solid #cbd5e1;padding:6px 8px;font-size:12px;text-align:right}@media print{button{display:none}}</style></head><body>'
                    . '<button onclick="window.print()">طباعة / حفظ PDF</button>'
                    . '<h2>تقرير جاهزية SEO و GEO — ' . e($au['final_url'] ?? '') . '</h2>'
                    . '<p>SEO: ' . ($au['seo_readiness_score'] ?? '—') . '/100 | GEO: ' . ($au['geo_readiness_score'] ?? '—') . '/100 | جودة المحتوى: ' . ($au['content_quality_score'] ?? 'لم يتم قياسه') . ' | الصفحات: ' . ($au['pages_analyzed'] ?? 0) . '/' . ($au['pages_discovered'] ?? 0) . '</p>'
                    . '<table><thead><tr><th>URL</th><th>النوع</th><th>SEO</th><th>GEO</th><th>الكلمات</th></tr></thead><tbody>' . $rows . '</tbody></table></body></html>';
                return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            }
            if ($request->query('export') === 'csv' && !empty($state['latest_audit']['pages'])) {
                $lines = ["URL,Type,HTTP,SEO_Score,GEO_Score,H1,JSON_LD,Words,Issues"];
                foreach ($state['latest_audit']['pages'] as $p) {
                    $lines[] = sprintf('"%s","%s",%d,%d,%d,%s,%s,%d,"%s"',
                        $p['url'], $p['type'], $p['http_status'], $p['seo_score'], $p['geo_score'],
                        $p['has_h1'] ? 'YES' : 'NO', $p['has_json_ld'] ? 'YES' : 'NO', $p['word_count'],
                        str_replace('"', '""', implode('; ', $p['issues'] ?? []))
                    );
                }
                return response(implode("\n", $lines), 200, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="ezycode-geo-pages.csv"',
                ]);
            }
            return response()->view('ezyai.geo', [
                'frontendDomain' => $state['domain'] ?? null,
                'latestAudit' => $state['latest_audit'] ?? null,
                'auditHistory' => $state['history'] ?? [],
            ])->header('Cache-Control', 'private, no-store');
        }

        $action = (string) $request->input('action', 'analyze');
        $locale = (string) $request->input('locale', 'ar');

        if ($action === 'delete_domain') {
            $this->saveState(['domain' => null, 'latest_audit' => null, 'history' => $state['history'] ?? []]);
            return response()->json(['ok' => true, 'message' => $locale === 'ar' ? 'تم حذف الدومين وإيقاف المراقبة (مع حفظ السجل التاريخي).' : 'Frontend domain deleted (historical records preserved).']);
        }

        if ($action === 'generate_jsonld') {
            $audit = $state['latest_audit'] ?? null;
            if (!$audit || empty($audit['final_url'])) {
                return response()->json(['ok' => false, 'message' => $locale === 'ar' ? 'قم بتحليل الموقع أولاً لتوليد JSON-LD.' : 'Run an audit first to generate grounded JSON-LD.'], 422);
            }
            $home = $audit['pages'][0] ?? [];
            $schema = [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        'url' => $audit['final_url'],
                        'name' => $home['title'] ?: parse_url($audit['final_url'], PHP_URL_HOST),
                    ],
                    [
                        '@type' => 'Organization',
                        'url' => $audit['final_url'],
                        'name' => $home['title'] ?: parse_url($audit['final_url'], PHP_URL_HOST),
                    ],
                ],
            ];
            return response()->json([
                'ok' => true,
                'jsonld' => json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'application_level' => 'LEVEL_1_AUDIT_ONLY',
                'status_label' => $locale === 'ar' ? 'جاهز للنسخ والإضافة في الواجهة الأمامية' : 'Generated — Ready to copy into frontend',
            ]);
        }

        $targetUrl = (string) $request->input('url', $state['domain']['frontend_url'] ?? '');
        $check = $this->validatePublicUrl($targetUrl);
        if (!$check['ok']) {
            return response()->json(['ok' => false, 'message' => $check['message']], 422);
        }

        if ($action === 'test_connection') {
            try {
                $probe = $this->safeFetchPublicUrl($check['url']);
                unset($probe['body']);
                return response()->json(array_merge([
                    'ok' => true, 'url' => $probe['final_url'],
                    'message' => $locale === 'ar' ? 'تم الاتصال بنجاح عبر الوجهة النهائية.' : 'Connection succeeded on final destination.',
                ], $probe));
            } catch (\Throwable $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
            }
        }

        if ($action === 'save_domain') {
            $probe = ['final_url' => $check['url'], 'http_status' => null, 'ssl_status' => $check['ssl'], 'detected_framework' => 'UNKNOWN', 'connection_status' => 'SAVED'];
            try {
                $p = $this->safeFetchPublicUrl($check['url']);
                unset($p['body']);
                $probe = $p;
            } catch (\Throwable) {}
            $prevUrl = $state['domain']['frontend_url'] ?? null;
            $domainRecord = array_merge([
                'frontend_url' => $probe['final_url'] ?? $check['url'],
                'updated_at' => now()->toIso8601String(),
            ], $probe);
            $same = ($prevUrl === $domainRecord['frontend_url']);
            $this->saveState([
                'domain' => $domainRecord,
                'latest_audit' => $same ? ($state['latest_audit'] ?? null) : null,
                'history' => $state['history'] ?? [],
            ]);
            return response()->json([
                'ok' => true, 'domain' => $domainRecord,
                'message' => $locale === 'ar' ? 'تم حفظ دومين الواجهة الأمامية (1/1 نشط).' : 'Frontend domain saved (1/1 active).',
            ]);
        }

        if ($action === 'analyze') {
            $mode = (string) $request->input('mode', 'quick');
            $limit = $mode === 'complete' ? self::COMPLETE_CRAWL_LIMIT : self::QUICK_CRAWL_LIMIT;
            try {
                $home = $this->safeFetchPublicUrl($check['url']);
                $discovery = $this->discoverSitePages($home['final_url'], $home['final_host'], $home['body']);
                $discoveredPages = $discovery['pages'];

                $analyzed = [];
                $failedCount = 0;
                $analyzed[] = $this->analyzePageHtml($home['final_url'], 'home', $home);

                foreach ($discoveredPages as $pUrl => $pType) {
                    if ($pUrl === $home['final_url']) continue;
                    if (count($analyzed) >= $limit) break;
                    try {
                        $fetched = $this->safeFetchPublicUrl($pUrl);
                        $analyzed[] = $this->analyzePageHtml($fetched['final_url'], $pType, $fetched);
                    } catch (\Throwable) {
                        $failedCount++;
                    }
                }

                // Duplicate title penalty for honest SEO scoring
                $titles = array_filter(array_column($analyzed, 'title'));
                $titleCounts = array_count_values($titles);
                $duplicateTitles = count(array_filter($titleCounts, fn ($c) => $c > 1));
                $rawSeo = (int) round(array_sum(array_column($analyzed, 'seo_score')) / max(1, count($analyzed)));
                $avgSeo = max(0, $rawSeo - ($duplicateTitles * 8));
                $avgGeo = (int) round(array_sum(array_column($analyzed, 'geo_score')) / max(1, count($analyzed)));

                $totalIssues = 0;
                foreach ($analyzed as $p) $totalIssues += count($p['issues'] ?? []);
                if ($duplicateTitles > 0) $totalIssues += $duplicateTitles;

                $ai = $this->generateAiAnalysis($home['final_url'], [
                    'seo_score' => $avgSeo, 'geo_score' => $avgGeo, 'duplicate_titles' => $duplicateTitles,
                ], $analyzed, $locale);

                $audit = [
                    'domain' => $home['final_host'],
                    'final_url' => $home['final_url'],
                    'mode' => $mode,
                    'detected_framework' => $home['detected_framework'],
                    'redirect_chain' => $home['redirect_chain'],
                    'seo_readiness_score' => $avgSeo,
                    'geo_readiness_score' => $avgGeo,
                    'content_quality_score' => $ai['content_quality_score'],
                    'ai_summary' => $ai['ai_summary'],
                    'ai_tokens_used' => $ai['tokens'],
                    'pages_discovered' => count($discoveredPages),
                    'pages_analyzed' => count($analyzed),
                    'pages_remaining' => max(0, count($discoveredPages) - count($analyzed)),
                    'pages_failed' => $failedCount,
                    'issues_count' => $totalIssues,
                    'duplicate_titles' => $duplicateTitles,
                    'has_robots' => $discovery['has_robots'],
                    'robots_txt' => $discovery['robots_txt'],
                    'has_sitemap' => $discovery['has_sitemap'],
                    'internal_links' => $discovery['internal_links'],
                    'external_links' => $discovery['external_links'],
                    'pages' => $analyzed,
                    'ai_recommendations' => $ai['recommendations'],
                    'observed_at' => now()->toIso8601String(),
                ];

                $state['latest_audit'] = $audit;
                $history = is_array($state['history'] ?? null) ? $state['history'] : [];
                array_unshift($history, [
                    'domain' => $home['final_host'],
                    'mode' => $mode,
                    'observed_at' => $audit['observed_at'],
                    'seo_score' => $avgSeo,
                    'geo_score' => $avgGeo,
                    'content_quality_score' => $ai['content_quality_score'],
                    'pages_discovered' => $audit['pages_discovered'],
                    'pages_analyzed' => $audit['pages_analyzed'],
                    'issues_count' => $totalIssues,
                    'ai_tokens_used' => $ai['tokens'],
                ]);
                $state['history'] = array_slice($history, 0, 15);
                $this->saveState($state);

                return response()->json([
                    'ok' => true,
                    'audit' => $audit,
                    'history' => $state['history'],
                    'message' => $locale === 'ar'
                        ? 'اكتمل تحليل ' . count($analyzed) . ' صفحة من أصل ' . count($discoveredPages) . ' مكتشفة.'
                        : 'Analyzed ' . count($analyzed) . ' of ' . count($discoveredPages) . ' discovered pages.',
                ]);
            } catch (\Throwable $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
            }
        }

        return response()->json(['ok' => false, 'message' => 'Unsupported GEO action.'], 400);
    }
}
