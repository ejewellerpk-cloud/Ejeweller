<?php

namespace App\Analytics\Services;

use App\Analytics\Support\AnalyticsPathFilter;
use App\Analytics\Support\AnalyticsRedis;
use App\Analytics\Support\AnalyticsTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class AnalyticsRealtimeService
{
    private function prefix(int $siteId): string
    {
        return config('analytics.realtime.redis_prefix', 'analytics:rt') . ':' . $siteId;
    }

    private function todayKey(): string
    {
        return Carbon::now(config('app.timezone', 'UTC'))->toDateString();
    }

    private function cacheKey(int $siteId, string $suffix): string
    {
        return 'analytics:rt:cache:' . $siteId . ':' . $suffix;
    }

    /**
     * @param  array{country?:?string,city?:?string,path?:?string,page_url?:?string}  $meta
     */
    public function touchActiveVisitor(int $siteId, string $sessionUuid, array $meta = []): void
    {
        $path = AnalyticsPathFilter::normalizePath($meta['path'] ?? $meta['page_url'] ?? null);
        if (AnalyticsPathFilter::isInternal($path)) {
            return;
        }

        $country = $this->cleanGeo($meta['country'] ?? null, 8);
        $city = $this->cleanGeo($meta['city'] ?? null, 128);

        if (!AnalyticsRedis::available()) {
            $key = $this->cacheKey($siteId, 'active');
            $active = Cache::get($key, []);
            $prev = is_array($active[$sessionUuid] ?? null) ? $active[$sessionUuid] : [];
            $active[$sessionUuid] = [
                'session_uuid' => $sessionUuid,
                'country' => $country ?: ($prev['country'] ?? null),
                'city' => $city ?: ($prev['city'] ?? null),
                'path' => $path !== '' ? $path : '/',
                'ts' => now()->timestamp,
            ];
            Cache::put($key, $active, now()->addMinutes(10));

            return;
        }

        $key = $this->prefix($siteId) . ':active';
        $metaKey = $this->prefix($siteId) . ':active_meta';
        $window = config('analytics.realtime.active_window_seconds', 300);
        $prevRaw = Redis::hget($metaKey, $sessionUuid);
        $prev = is_string($prevRaw) ? (json_decode($prevRaw, true) ?: []) : [];
        $payload = [
            'session_uuid' => $sessionUuid,
            'country' => $country ?: ($prev['country'] ?? null),
            'city' => $city ?: ($prev['city'] ?? null),
            'path' => $path !== '' ? $path : '/',
            'ts' => now()->timestamp,
        ];
        Redis::zadd($key, now()->timestamp, $sessionUuid);
        Redis::hset($metaKey, $sessionUuid, json_encode($payload));
        Redis::expire($key, $window + 60);
        Redis::expire($metaKey, $window + 60);
        Redis::zremrangebyscore($key, 0, now()->subSeconds($window)->timestamp);
    }

    public function increment(int $siteId, string $metric, int $by = 1): void
    {
        $day = $this->todayKey();

        if (!AnalyticsRedis::available()) {
            $key = $this->cacheKey($siteId, 'counters:' . $day);
            $counters = Cache::get($key, []);
            $counters[$metric] = (int) ($counters[$metric] ?? 0) + $by;
            Cache::put($key, $counters, now()->endOfDay()->addHour());

            return;
        }

        $key = $this->prefix($siteId) . ':counters:' . $day;
        Redis::hincrby($key, $metric, $by);
        Redis::expire($key, 172800);
    }

    public function recordPage(int $siteId, string $path): void
    {
        $path = AnalyticsPathFilter::normalizePath($path);
        if ($path === '' || AnalyticsPathFilter::isInternal($path)) {
            return;
        }

        $path = mb_substr($path, 0, 512);
        $day = $this->todayKey();

        if (!AnalyticsRedis::available()) {
            $key = $this->cacheKey($siteId, 'pages:' . $day);
            $pages = Cache::get($key, []);
            $pages[$path] = (int) ($pages[$path] ?? 0) + 1;
            Cache::put($key, $pages, now()->endOfDay()->addHour());

            return;
        }

        $key = $this->prefix($siteId) . ':pages:' . $day;
        Redis::zincrby($key, 1, $path);
        Redis::expire($key, 172800);
    }

    public function recordSource(int $siteId, string $source): void
    {
        $day = $this->todayKey();

        if (!AnalyticsRedis::available()) {
            $key = $this->cacheKey($siteId, 'sources:' . $day);
            $sources = Cache::get($key, []);
            $sources[$source] = (int) ($sources[$source] ?? 0) + 1;
            Cache::put($key, $sources, now()->endOfDay()->addHour());

            return;
        }

        $key = $this->prefix($siteId) . ':sources:' . $day;
        Redis::zincrby($key, 1, $source);
        Redis::expire($key, 172800);
    }

    /**
     * @param  array{country?:?string,city?:?string}  $filters
     */
    public function snapshot(int $siteId, array $filters = []): array
    {
        $live = $this->liveVisitors($siteId, $filters);

        if (!AnalyticsRedis::available()) {
            $base = $this->snapshotFromCache($siteId);
        } else {
            $prefix = $this->prefix($siteId);
            $day = $this->todayKey();
            $counters = Redis::hgetall($prefix . ':counters:' . $day) ?: [];
            $pages = $this->zsetTop($prefix . ':pages:' . $day, 8);
            $sources = $this->zsetTop($prefix . ':sources:' . $day, 8);

            $base = [
                'page_views_today' => (int) ($counters['page_views'] ?? 0),
                'orders_today' => (int) ($counters['orders'] ?? 0),
                'add_to_carts_today' => (int) ($counters['add_to_cart'] ?? 0),
                'top_pages' => array_values(array_filter(
                    $pages,
                    fn ($row) => !AnalyticsPathFilter::isInternal($row['label'] ?? null)
                )),
                'top_sources' => $sources,
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $data = array_merge($base, $live);
        $this->cacheSnapshot($siteId, $data);

        return $data;
    }

    /**
     * @param  array{country?:?string,city?:?string}  $filters
     * @return array{
     *   active_visitors:int,
     *   live_visitors:list<array<string,mixed>>,
     *   countries:list<string>,
     *   cities:list<string>
     * }
     */
    public function liveVisitors(int $siteId, array $filters = []): array
    {
        $countryFilter = $this->cleanGeo($filters['country'] ?? null, 8);
        $cityFilter = $this->cleanGeo($filters['city'] ?? null, 128);
        $window = config('analytics.realtime.active_window_seconds', 300);
        $cutoff = now()->subSeconds($window)->timestamp;

        $rows = [];
        if (!AnalyticsRedis::available()) {
            $active = Cache::get($this->cacheKey($siteId, 'active'), []);
            foreach ($active as $sessionUuid => $meta) {
                if (is_int($meta) || is_numeric($meta)) {
                    if ((int) $meta < $cutoff) {
                        continue;
                    }
                    $meta = ['session_uuid' => (string) $sessionUuid, 'ts' => (int) $meta, 'path' => '/', 'country' => null, 'city' => null];
                }
                if (!is_array($meta) || (int) ($meta['ts'] ?? 0) < $cutoff) {
                    continue;
                }
                if (AnalyticsPathFilter::isInternal($meta['path'] ?? null)) {
                    continue;
                }
                $rows[] = $this->normalizeLiveRow($meta, (string) $sessionUuid);
            }
        } else {
            $key = $this->prefix($siteId) . ':active';
            $metaKey = $this->prefix($siteId) . ':active_meta';
            Redis::zremrangebyscore($key, 0, $cutoff);
            $members = Redis::zrevrange($key, 0, 199) ?: [];
            $rawMeta = $members ? (Redis::hmget($metaKey, $members) ?: []) : [];
            foreach ($members as $i => $sessionUuid) {
                $decoded = json_decode((string) ($rawMeta[$i] ?? ''), true);
                if (!is_array($decoded)) {
                    $decoded = ['session_uuid' => $sessionUuid, 'path' => '/', 'country' => null, 'city' => null, 'ts' => now()->timestamp];
                }
                if (AnalyticsPathFilter::isInternal($decoded['path'] ?? null)) {
                    continue;
                }
                $rows[] = $this->normalizeLiveRow($decoded, (string) $sessionUuid);
            }
        }

        $countries = collect($rows)->pluck('country')->filter()->unique()->sort()->values()->all();
        $cities = collect($rows)->pluck('city')->filter()->unique()->sort()->values()->all();

        if ($countryFilter) {
            $rows = array_values(array_filter($rows, fn ($r) => strcasecmp((string) ($r['country'] ?? ''), $countryFilter) === 0));
        }
        if ($cityFilter) {
            $rows = array_values(array_filter($rows, fn ($r) => strcasecmp((string) ($r['city'] ?? ''), $cityFilter) === 0));
        }

        return [
            'active_visitors' => count($rows),
            'live_visitors' => array_slice($rows, 0, 100),
            'countries' => $countries,
            'cities' => $cities,
        ];
    }

    private function snapshotFromCache(int $siteId): array
    {
        $day = $this->todayKey();
        $counters = Cache::get($this->cacheKey($siteId, 'counters:' . $day), []);
        $pages = $this->topFromAssoc(Cache::get($this->cacheKey($siteId, 'pages:' . $day), []), 8);
        $sources = $this->topFromAssoc(Cache::get($this->cacheKey($siteId, 'sources:' . $day), []), 8);

        return [
            'page_views_today' => (int) ($counters['page_views'] ?? 0),
            'orders_today' => (int) ($counters['orders'] ?? 0),
            'add_to_carts_today' => (int) ($counters['add_to_cart'] ?? 0),
            'top_pages' => array_values(array_filter(
                $pages,
                fn ($row) => !AnalyticsPathFilter::isInternal($row['label'] ?? null)
            )),
            'top_sources' => $sources,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private function normalizeLiveRow(array $meta, string $sessionUuid): array
    {
        $seen = isset($meta['ts'])
            ? Carbon::createFromTimestamp((int) $meta['ts'], 'UTC')
            : now();
        $time = AnalyticsTime::payload($seen);

        return [
            'session_uuid' => (string) ($meta['session_uuid'] ?? $sessionUuid),
            'country' => $this->cleanGeo($meta['country'] ?? null, 8),
            'city' => $this->cleanGeo($meta['city'] ?? null, 128),
            'path' => AnalyticsPathFilter::normalizePath($meta['path'] ?? '/') ?: '/',
            'seen_at' => $time['at'],
            'time_local' => $time['local'],
            'timezone' => $time['timezone'],
        ];
    }

    private function cleanGeo(mixed $value, int $max): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '' || strtoupper($v) === 'XX' || strtoupper($v) === 'T1') {
            return null;
        }

        return mb_substr($v, 0, $max);
    }

    private function topFromAssoc(array $data, int $limit): array
    {
        arsort($data);

        return collect($data)->take($limit)->map(fn ($score, $label) => [
            'label' => $label,
            'value' => (int) $score,
        ])->values()->all();
    }

    private function zsetTop(string $key, int $limit): array
    {
        $raw = Redis::zrevrange($key, 0, $limit - 1, true) ?: [];

        return collect($raw)->map(fn ($score, $member) => [
            'label' => $member,
            'value' => (int) $score,
        ])->values()->all();
    }

    public function cacheSnapshot(int $siteId, array $data): void
    {
        Cache::put('analytics:realtime:' . $siteId, $data, 30);
    }
}
