<?php

namespace App\Analytics\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Resolve country/city for analytics context.
 * Prefer CDN headers, then timezone hints, then optional IP lookup.
 */
class AnalyticsGeoResolver
{
    /** @var array<string, string> */
    private const TIMEZONE_COUNTRY = [
        'Asia/Karachi' => 'PK',
        'Asia/Dubai' => 'AE',
        'Asia/Riyadh' => 'SA',
        'Asia/Qatar' => 'QA',
        'Asia/Kuwait' => 'KW',
        'Asia/Bahrain' => 'BH',
        'Asia/Muscat' => 'OM',
        'Asia/Calcutta' => 'IN',
        'Asia/Kolkata' => 'IN',
        'Asia/Dhaka' => 'BD',
        'Europe/London' => 'GB',
        'America/New_York' => 'US',
        'America/Los_Angeles' => 'US',
        'America/Chicago' => 'US',
        'UTC' => null,
    ];

    /**
     * @param  array<string, mixed>  $context
     * @return array{country:?string,city:?string,ip:?string}
     */
    public static function enrich(array $context, Request $request): array
    {
        $ip = $request->ip();
        $country = self::cleanCountry(
            $context['country']
            ?? $request->header('CF-IPCountry')
            ?? $request->header('X-AppEngine-Country')
            ?? $request->header('X-Country-Code')
            ?? $request->header('CloudFront-Viewer-Country')
        );
        $city = self::cleanCity(
            $context['city']
            ?? $request->header('CF-IPCity')
            ?? $request->header('X-AppEngine-City')
            ?? $request->header('X-City')
        );

        if (!$country) {
            $country = self::countryFromTimezone($context['timezone'] ?? null);
        }

        if ((!$country || !$city) && $ip && !self::isPrivateIp($ip)) {
            $looked = self::lookupIp($ip);
            $country = $country ?: ($looked['country'] ?? null);
            $city = $city ?: ($looked['city'] ?? null);
        }

        // Store default fallback for this shop when still unknown but timezone is Pakistan-ish.
        if (!$country && str_contains(strtolower((string) ($context['timezone'] ?? '')), 'karachi')) {
            $country = 'PK';
        }

        return [
            'ip' => $ip,
            'country' => $country,
            'city' => $city,
        ];
    }

    public static function countryFromTimezone(?string $timezone): ?string
    {
        $tz = trim((string) $timezone);
        if ($tz === '') {
            return null;
        }
        if (array_key_exists($tz, self::TIMEZONE_COUNTRY)) {
            return self::TIMEZONE_COUNTRY[$tz];
        }
        if (str_starts_with($tz, 'Asia/')) {
            return null;
        }

        return null;
    }

    /**
     * @return array{country:?string,city:?string}
     */
    private static function lookupIp(string $ip): array
    {
        $cacheKey = 'analytics:geo:ip:'.hash('sha256', $ip);

        try {
            return Cache::remember($cacheKey, now()->addDays(7), function () use ($ip) {
                $res = Http::timeout(1.5)
                    ->acceptJson()
                    ->get('http://ip-api.com/json/'.$ip, [
                        'fields' => 'status,countryCode,city',
                    ]);
                if (!$res->successful() || ($res->json('status') !== 'success')) {
                    return ['country' => null, 'city' => null];
                }

                return [
                    'country' => self::cleanCountry($res->json('countryCode')),
                    'city' => self::cleanCity($res->json('city')),
                ];
            });
        } catch (Throwable) {
            return ['country' => null, 'city' => null];
        }
    }

    private static function isPrivateIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    private static function cleanCountry(mixed $value): ?string
    {
        $v = strtoupper(trim((string) ($value ?? '')));
        if ($v === '' || in_array($v, ['XX', 'T1', 'ZZ', 'N/A'], true)) {
            return null;
        }

        return mb_substr($v, 0, 8);
    }

    private static function cleanCity(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '' || strcasecmp($v, 'null') === 0) {
            return null;
        }

        return mb_substr($v, 0, 128);
    }
}
