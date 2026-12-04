<?php

namespace App\Services\Currency;

use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CurrencyConversionService
{
    private const SYMBOLS = [
        'EGP' => 'EGP',
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'SAR' => 'SAR',
        'AED' => 'AED',
        'KWD' => 'KWD',
        'QAR' => 'QAR',
        'BHD' => 'BHD',
        'OMR' => 'OMR',
        'JOD' => 'JOD',
        'TRY' => '₺',
        'CAD' => 'CAD',
        'AUD' => 'AUD',
    ];

    private const FALLBACK_RATES_FROM_EGP = [
        'EGP' => 1.0,
        'USD' => 0.02,
        'EUR' => 0.0185,
        'GBP' => 0.0158,
        'SAR' => 0.075,
        'AED' => 0.0735,
        'KWD' => 0.0061,
        'QAR' => 0.073,
        'BHD' => 0.0075,
        'OMR' => 0.0077,
        'JOD' => 0.0142,
        'TRY' => 0.70,
        'CAD' => 0.028,
        'AUD' => 0.031,
    ];

    public function resolveForRequest(?Request $request = null): array
    {
        $request = $request ?: request();
        $ip = $this->extractIp($request);

        $geo = $this->lookupIpGeo($ip);
        $country = $geo['country'] ?? 'Egypt';
        $countryCode = $geo['countryCode'] ?? 'EG';

        $override = strtoupper(trim((string) ($request->header('X-Currency') ?: $request->query('currency', ''))));
        $code = ($override !== '' && preg_match('/^[A-Z]{3}$/', $override))
            ? $override
            : strtoupper((string) ($geo['currency'] ?? 'EGP'));

        if ($code === '' || $code === 'EGP') {
            return [
                'country' => $country,
                'country_code' => $countryCode,
                'code' => 'EGP',
                'symbol' => 'EGP',
                'rate' => 1.0,
            ];
        }

        $rates = $this->getRatesFromEgp();
        $rate = isset($rates[$code]) && is_numeric($rates[$code]) && (float) $rates[$code] > 0
            ? (float) $rates[$code]
            : (self::FALLBACK_RATES_FROM_EGP[$code] ?? null);

        if ($rate === null) {
            return [
                'country' => $country,
                'country_code' => $countryCode,
                'code' => 'EGP',
                'symbol' => 'EGP',
                'rate' => 1.0,
            ];
        }

        return [
            'country' => $country,
            'country_code' => $countryCode,
            'code' => $code,
            'symbol' => self::SYMBOLS[$code] ?? $code,
            'rate' => $rate,
        ];
    }

    public function convert(float $egpAmount, array $currency): float
    {
        $rate = (float) ($currency['rate'] ?? 1.0);
        if ($rate <= 0 || ($currency['code'] ?? 'EGP') === 'EGP') {
            return round($egpAmount, 2);
        }

        return round($egpAmount * $rate, 2);
    }

    public function format(float $convertedAmount, array $currency): string
    {
        $amount = rtrim(rtrim(number_format($convertedAmount, 2, '.', ''), '0'), '.');
        $code = (string) ($currency['code'] ?? 'EGP');

        return $amount . ' ' . $code;
    }

    private function extractIp(Request $request): string
    {
        if ($fwd = $request->header('X-Forwarded-For')) {
            $parts = explode(',', $fwd);
            $first = trim($parts[0]);
            if ($first !== '') {
                return $first;
            }
        }
        if ($real = $request->header('X-Real-IP')) {
            return trim($real);
        }

        return (string) ($request->ip() ?: '127.0.0.1');
    }

    private function lookupIpGeo(string $ip): array
    {
        if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
            return ['country' => 'Egypt', 'countryCode' => 'EG', 'currency' => 'EGP'];
        }

        return Cache::remember('ip_geo_currency:' . md5($ip), now()->addDay(), function () use ($ip) {
            try {
                $client = new Client(['timeout' => 3]);
                $res = $client->get("http://ip-api.com/json/{$ip}?fields=status,country,countryCode,currency");
                $data = json_decode((string) $res->getBody(), true);
                if (is_array($data) && ($data['status'] ?? null) === 'success') {
                    return [
                        'country' => $data['country'] ?? 'Egypt',
                        'countryCode' => $data['countryCode'] ?? 'EG',
                        'currency' => $data['currency'] ?? 'EGP',
                    ];
                }
            } catch (\Throwable $e) {
                // fallback to Egypt/EGP
            }

            return ['country' => 'Egypt', 'countryCode' => 'EG', 'currency' => 'EGP'];
        });
    }

    private function getRatesFromEgp(): array
    {
        return Cache::remember('fx_rates_from_egp', now()->addHours(6), function () {
            try {
                $client = new Client(['timeout' => 4]);
                $res = $client->get('https://open.er-api.com/v6/latest/EGP');
                $data = json_decode((string) $res->getBody(), true);
                if (is_array($data) && ($data['result'] ?? null) === 'success' && is_array($data['rates'] ?? null)) {
                    return $data['rates'];
                }
            } catch (\Throwable $e) {
                // fallback
            }

            return self::FALLBACK_RATES_FROM_EGP;
        });
    }
}
