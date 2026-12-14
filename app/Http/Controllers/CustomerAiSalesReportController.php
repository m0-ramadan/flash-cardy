<?php
namespace App\Http\Controllers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

// Customer-side controller: computes sanitized aggregates from the customer's own DB
// and sends ONLY aggregate metrics (never raw customer DB rows) to EzyCode AI Gateway.
class CustomerAiSalesReportController
{
    public function generate(Request $request): JsonResponse
    {
        $metrics = $request->validate(['metrics' => ['required', 'array']])['metrics'];
        $base = rtrim((string) config('ezygeo.base', env('AI_BASE_URL', 'https://ai.ezycode.dev/v1')), '/');
        $key = (string) config('ezygeo.key', env('AI_API_KEY', ''));
        if ($key === '') return response()->json(['degraded' => true, 'metrics' => $metrics], 503);
        try {
            $res = Http::withToken($key)->timeout(30)->post($base . '/chat/completions', [
                'model' => env('AI_MODEL', 'ai-pro'),
                'messages' => [
                    ['role' => 'system', 'content' => 'Analyze ONLY the provided aggregate metrics. Never invent numbers or profit when null.'],
                    ['role' => 'user', 'content' => json_encode($metrics)],
                ],
                'max_tokens' => 256,
            ]);
            return response()->json(['metrics' => $metrics, 'ai_summary' => $res->json('choices.0.message.content'), 'usage' => $res->json('usage')]);
        } catch (\Throwable) {
            return response()->json(['degraded' => true, 'metrics' => $metrics], 503);
        }
    }
}
