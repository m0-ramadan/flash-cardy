<?php

namespace App\Http\Controllers\Api\Website;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class InfoIpController extends Controller
{
    public function getCountryAndCurrency(Request $request)
    {
        $ip = $request->ip();

        // Same visitor IP -> same answer: cache it for a day instead of calling
        // two external APIs on every page load (was ~1-1.5 s per request).
        $cacheKey = 'ip_country:' . md5((string) $ip);
        if ($cached = Cache::get($cacheKey)) {
            return response()->json($cached, 200);
        }

        $client = new Client(['timeout' => 4]);

        try {

            $ipApiUrl = "http://ip-api.com/json/{$ip}";
            $ipResponse = $client->get($ipApiUrl);
            $ipData = json_decode($ipResponse->getBody(), true);

            if (($ipData['status'] ?? null) !== 'success') {
                return response()->json(['error' => 'Unable to detect country from IP'], 400);
            }

            $countryName = $ipData['country'] ?? null;
            if (!$countryName) {
                return response()->json(['error' => 'Country not found in IP response'], 404);
            }

            $countryResponse = $client->get(
                'https://api.restcountries.com/countries/v5',
                [
                    'query' => [
                        'q' => $countryName,
                    ],
                    'headers' => [
                        'Authorization' => 'Bearer ' . config('services.restcountries.key'),
                        'Accept' => 'application/json',
                    ],
                ]
            );
            $countryData = json_decode($countryResponse->getBody(), true);

            $country = $countryData['data']['objects'][0] ?? null;
            if (!is_array($country)) {
                return response()->json(['error' => 'Country not found'], 404);
            }

            $currencyData = $country['currencies'][0] ?? [];
            if (!is_array($currencyData)) {
                $currencyData = [];
            }

            $currencyCode = $currencyData['code'] ?? null;
            $currencyName = $currencyData['name'] ?? 'Unknown';
            $currencySymbol = $currencyData['symbol'] ?? '';

            $response = [

                'country' => $countryName,
                'currency' => [
                    'code' => $currencyCode,
                    'name' => $currencyName,
                    'symbol' => $currencySymbol,
                ],
            ];

            Cache::put($cacheKey, $response, now()->addDay());

            return response()->json($response, 200);
        } catch (RequestException $e) {
            return response()->json(['error' => 'Failed to fetch data: ' . $e->getMessage()], 500);
        }
    }
}
