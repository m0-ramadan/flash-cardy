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
        // All prices on the store are in Egyptian pounds and every payment is
        // charged in EGP, so the currency shown in the header is always EGP.
        // (The old version called ip-api + restcountries on every visit; the
        // restcountries key is missing, so it returned 500 and the site showed
        // "Currency: N/A".) The country is still looked up when possible.
        $ip = (string) $request->ip();
        $country = Cache::remember('ip_country_name:' . md5($ip), now()->addDay(), function () use ($ip) {
            try {
                $client = new Client(['timeout' => 3]);
                $data = json_decode($client->get("http://ip-api.com/json/{$ip}?fields=status,country")->getBody(), true);
                return ($data['status'] ?? null) === 'success' ? ($data['country'] ?? null) : null;
            } catch (\Throwable $e) {
                return null;
            }
        });

        return response()->json([
            'country' => $country ?: 'Egypt',
            'currency' => [
                'code' => 'EGP',
                'name' => 'Egyptian Pound',
                'symbol' => 'ج.م',
            ],
        ], 200);
    }
}
