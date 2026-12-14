<?php
namespace App\Http\Controllers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class EzyAiSettingsController extends Controller
{
    public function status(): JsonResponse
    {
        $base = rtrim((string) config('ezygeo.base', env('AI_BASE_URL', 'https://ai.ezycode.dev/v1')), '/');
        $key = (string) config('ezygeo.key', env('AI_API_KEY', ''));
        if ($key === '') {
            return response()->json(['connected' => false, 'configured' => false, 'degraded' => true]);
        }
        try {
            $res = Http::withToken($key)->timeout(8)->get($base . '/account/status');
            return response()->json($res->successful() ? $res->json() : ['connected' => false, 'degraded' => true], $res->successful() ? 200 : 503);
        } catch (\Throwable) {
            return response()->json(['connected' => false, 'degraded' => true], 503);
        }
    }
}
