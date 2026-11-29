<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Caches public, read-only API responses (categories, settings, languages,
 * ads, banners, products list/details, ...) for guests.
 *
 * - Only GET requests without an Authorization header / auth cookie are cached,
 *   so per-user data (favourites, cart) is never shared.
 * - The cache key includes the full URL and Accept-Language.
 * - Any save/delete on catalogue models bumps "api_cache_version"
 *   (see AppServiceProvider), so dashboard changes show up immediately.
 */
class CacheApiResponse
{
    public function handle(Request $request, Closure $next, ?string $ttl = null): Response
    {
        if (!$request->isMethod('GET') || $request->bearerToken() || $request->hasHeader('Authorization')) {
            return $next($request);
        }

        $ttl = (int) ($ttl ?: config('cache.api_ttl', 300));
        $version = (int) Cache::get('api_cache_version', 1);
        $lang = (string) $request->header('Accept-Language', app()->getLocale());
        $key = 'api_resp:' . $version . ':' . md5($request->fullUrl() . '|' . $lang);

        if ($cached = Cache::get($key)) {
            return response($cached['body'], 200, [
                'Content-Type' => 'application/json',
                'X-Api-Cache' => 'HIT',
                'Cache-Control' => 'public, max-age=60',
            ]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            Cache::put($key, ['body' => $response->getContent()], $ttl);
            $response->headers->set('X-Api-Cache', 'MISS');
            $response->headers->set('Cache-Control', 'public, max-age=60');
        }

        return $response;
    }
}
