<?php

namespace App\Http\Controllers\Api\Website;

use App\Http\Controllers\Controller;
use App\Services\Currency\CurrencyConversionService;
use Illuminate\Http\Request;

class InfoIpController extends Controller
{
    public function getCountryAndCurrency(Request $request, CurrencyConversionService $converter)
    {
        $info = $converter->resolveForRequest($request);

        return response()->json([
            'country' => $info['country'],
            'country_code' => $info['country_code'],
            'currency' => [
                'code' => $info['code'],
                'name' => $info['code'],
                'symbol' => $info['symbol'],
                'rate_from_egp' => $info['rate'],
                'base_currency' => 'EGP',
            ],
        ], 200);
    }
}
