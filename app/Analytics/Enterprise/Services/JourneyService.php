<?php

namespace App\Analytics\Enterprise\Services;

use App\Analytics\Models\AnalyticsEvent;
use App\Analytics\Support\AnalyticsSchema;
use App\Analytics\Support\AnalyticsTime;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class JourneyService
{
    /** @var list<string> */
    private const FUNNEL_ORDER = [
        'page_view',
        'product_viewed',
        'add_to_wishlist',
        'add_to_cart',
        'remove_from_cart',
        'checkout_started',
        'checkout_abandoned',
        'order_placed',
        'order_confirmed',
    ];

    public function forVisitor(int $siteId, string $visitorUuid, int $limit = 200): array
    {
        return $this->buildTimeline($siteId, visitorUuid: $visitorUuid, limit: $limit);
    }

    public function forCustomer(int $siteId, int $userId, int $limit = 200): array
    {
        return $this->buildTimeline($siteId, userId: $userId, limit: $limit);
    }

    private function buildTimeline(int $siteId, ?string $visitorUuid = null, ?int $userId = null, int $limit = 200): array
    {
        if (!AnalyticsSchema::hasTable('analytics_events')) {
            return $this->emptyPayload();
        }

        $visitorRows = collect();
        if ($visitorUuid) {
            $row = DB::table('analytics_visitors')
                ->where('site_id', $siteId)
                ->where('visitor_uuid', $visitorUuid)
                ->first(['id', 'visitor_uuid', 'user_id', 'first_seen_at', 'last_seen_at', 'session_count']);
            if ($row) {
                $visitorRows->push($row);
            }
        }
        if ($userId) {
            $visitorRows = $visitorRows->merge(
                DB::table('analytics_visitors')
                    ->where('site_id', $siteId)
                    ->where('user_id', $userId)
                    ->get(['id', 'visitor_uuid', 'user_id', 'first_seen_at', 'last_seen_at', 'session_count'])
            )->unique('id')->values();
        }

        $visitorIds = $visitorRows->pluck('id')->filter()->unique()->values()->all();
        if (($visitorUuid || $userId) && $visitorIds === []) {
            return $this->emptyPayload(merged: (bool) $userId);
        }

        $limit = max(20, min(400, $limit));
        $q = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->orderBy('occurred_at')
            ->limit($limit);

        if ($visitorIds !== []) {
            $q->whereIn('visitor_id', $visitorIds);
        }

        $events = $q->get([
            'id', 'event_name', 'occurred_at', 'page_url', 'page_title',
            'product_id', 'product_sku', 'revenue', 'properties', 'session_id',
        ]);

        $productIds = $events->pluck('product_id')->filter()->unique()->values()->all();
        $productNames = $productIds !== []
            ? Product::query()->whereIn('id', $productIds)->pluck('name', 'id')
            : collect();

        $primary = $visitorRows->first();
        $linkedUserId = $userId ?: ($primary?->user_id ? (int) $primary->user_id : null);
        $user = $linkedUserId
            ? User::query()->find($linkedUserId, ['id', 'name', 'email', 'phone'])
            : null;

        $visitorUuidResolved = $visitorUuid ?: (string) ($primary?->visitor_uuid ?? '');
        $guestLabel = $visitorUuidResolved !== ''
            ? ('Guest '.substr($visitorUuidResolved, 0, 8))
            : 'Guest';

        $steps = [];
        $prevAt = null;
        $maxStage = 0;
        $furthestLabel = 'Landed';
        $pages = [];

        foreach ($events as $index => $e) {
            $at = $e->occurred_at ? Carbon::parse($e->occurred_at) : null;
            $dwellSeconds = null;
            $dwellLabel = null;
            if ($prevAt && $at) {
                $dwellSeconds = max(0, $prevAt->diffInSeconds($at));
                $dwellLabel = $this->formatDuration($dwellSeconds);
            }

            $path = $this->pagePath($e->page_url);
            if ($path) {
                $pages[$path] = true;
            }

            $productId = $e->product_id ? (int) $e->product_id : null;
            $productName = $productId ? ($productNames[$productId] ?? null) : null;
            $stage = $this->stageForEvent((string) $e->event_name);
            if ($stage >= $maxStage) {
                $maxStage = $stage;
                $furthestLabel = $this->labelForEvent((string) $e->event_name, $e, $productName);
            }

            $time = AnalyticsTime::payload($at);
            $steps[] = [
                'id' => $e->id,
                'index' => $index + 1,
                'type' => $e->event_name,
                'label' => $this->labelForEvent((string) $e->event_name, $e, $productName),
                'occurred_at' => $time['at'],
                'time_local' => $time['local'],
                'timezone' => $time['timezone'],
                'page_url' => $e->page_url,
                'page_path' => $path,
                'page_title' => $e->page_title,
                'product_id' => $productId,
                'product_name' => $productName,
                'product_sku' => $e->product_sku,
                'revenue' => $e->revenue !== null ? (float) $e->revenue : null,
                'session_id' => $e->session_id,
                'stage' => $stage,
                'dwell_from_previous_seconds' => $dwellSeconds,
                'dwell_from_previous_label' => $dwellLabel,
                'meta' => [
                    'page_url' => $e->page_url,
                    'product_id' => $productId,
                    'revenue' => $e->revenue,
                ],
            ];

            $prevAt = $at;
        }

        $firstAt = $events->first()?->occurred_at ? Carbon::parse($events->first()->occurred_at) : null;
        $lastAt = $events->last()?->occurred_at ? Carbon::parse($events->last()->occurred_at) : null;
        $totalSeconds = ($firstAt && $lastAt) ? max(0, $firstAt->diffInSeconds($lastAt)) : 0;
        $idleSeconds = $lastAt ? max(0, $lastAt->diffInSeconds(now())) : null;
        $reachedOrder = $maxStage >= $this->stageForEvent('order_placed');
        $ghosted = !$reachedOrder && $idleSeconds !== null && $idleSeconds >= 15 * 60;
        $lastStep = $steps !== [] ? $steps[array_key_last($steps)] : null;

        $entries = array_map(static function (array $step) {
            return [
                'type' => $step['type'],
                'label' => $step['label'],
                'occurred_at' => $step['occurred_at'],
                'meta' => $step['meta'],
            ];
        }, $steps);

        if (AnalyticsSchema::hasTable('analytics_journey_entries') && $entries !== []) {
            $this->materialize($siteId, $visitorUuidResolved ?: null, $linkedUserId, $entries);
        }

        return [
            'entries' => $entries,
            'steps' => $steps,
            'merged' => (bool) $userId,
            'visitor' => [
                'visitor_uuid' => $visitorUuidResolved ?: null,
                'user_id' => $linkedUserId,
                'customer_name' => $user?->name,
                'customer_email' => $user?->email,
                'customer_phone' => $user?->phone,
                'customer_label' => $user?->name ?: $guestLabel,
                'is_guest' => !$user,
                'session_count' => (int) ($primary?->session_count ?? 0),
                'first_seen_at' => $primary?->first_seen_at,
                'last_seen_at' => $primary?->last_seen_at,
            ],
            'summary' => [
                'steps_count' => count($steps),
                'pages_count' => count($pages),
                'furthest_stage' => $maxStage,
                'furthest_label' => $furthestLabel,
                'total_duration_seconds' => $totalSeconds,
                'total_duration_label' => $this->formatDuration($totalSeconds),
                'idle_since_seconds' => $idleSeconds,
                'idle_since_label' => $idleSeconds !== null ? $this->formatDuration($idleSeconds) : null,
                'ghosted' => $ghosted,
                'ghosted_after' => $ghosted ? ($lastStep['label'] ?? 'last step') : null,
                'ghosted_after_path' => $ghosted ? ($lastStep['page_path'] ?? null) : null,
                'converted' => $reachedOrder,
                'funnel' => $this->funnelProgress($maxStage),
            ],
        ];
    }

    private function emptyPayload(bool $merged = false): array
    {
        return [
            'entries' => [],
            'steps' => [],
            'merged' => $merged,
            'visitor' => null,
            'summary' => [
                'steps_count' => 0,
                'pages_count' => 0,
                'furthest_stage' => 0,
                'furthest_label' => null,
                'total_duration_seconds' => 0,
                'total_duration_label' => '0s',
                'idle_since_seconds' => null,
                'idle_since_label' => null,
                'ghosted' => false,
                'ghosted_after' => null,
                'ghosted_after_path' => null,
                'converted' => false,
                'funnel' => $this->funnelProgress(0),
            ],
        ];
    }

    /** @return list<array{key:string,label:string,reached:bool}> */
    private function funnelProgress(int $maxStage): array
    {
        $milestones = [
            ['key' => 'land', 'label' => 'Landed', 'stage' => 1],
            ['key' => 'product', 'label' => 'Product', 'stage' => 2],
            ['key' => 'cart', 'label' => 'Cart', 'stage' => 4],
            ['key' => 'checkout', 'label' => 'Checkout', 'stage' => 6],
            ['key' => 'order', 'label' => 'Order', 'stage' => 8],
        ];

        return array_map(static fn ($m) => [
            'key' => $m['key'],
            'label' => $m['label'],
            'reached' => $maxStage >= $m['stage'],
        ], $milestones);
    }

    private function stageForEvent(string $name): int
    {
        $idx = array_search($name, self::FUNNEL_ORDER, true);
        if ($idx === false) {
            return 1;
        }

        return $idx + 1;
    }

    private function labelForEvent(string $name, $event, ?string $productName = null): string
    {
        $productBit = $productName
            ?: ($event->product_id ? ('#'.$event->product_id) : null);

        return match ($name) {
            'page_view' => 'Visited '.($this->pagePath($event->page_url) ?: 'page'),
            'product_viewed' => 'Viewed product'.($productBit ? ' '.$productBit : ''),
            'add_to_cart' => 'Added to cart'.($productBit ? ' — '.$productBit : ''),
            'remove_from_cart' => 'Removed from cart'.($productBit ? ' — '.$productBit : ''),
            'add_to_wishlist' => 'Wishlisted'.($productBit ? ' — '.$productBit : ''),
            'remove_wishlist' => 'Removed wishlist'.($productBit ? ' — '.$productBit : ''),
            'checkout_started' => 'Started checkout',
            'checkout_abandoned' => 'Abandoned checkout',
            'order_placed', 'order_confirmed' => 'Placed order',
            'search_performed' => 'Searched',
            default => ucfirst(str_replace('_', ' ', $name)),
        };
    }

    private function pagePath(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : $url;
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        if ($seconds < 3600) {
            $m = intdiv($seconds, 60);
            $s = $seconds % 60;

            return $s > 0 ? "{$m}m {$s}s" : "{$m}m";
        }
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $m > 0 ? "{$h}h {$m}m" : "{$h}h";
    }

    private function materialize(int $siteId, ?string $visitorUuid, ?int $userId, array $entries): void
    {
        foreach (array_slice($entries, 0, 20) as $entry) {
            DB::table('analytics_journey_entries')->insertOrIgnore([
                'site_id' => $siteId,
                'visitor_uuid' => $visitorUuid,
                'user_id' => $userId,
                'entry_type' => $entry['type'],
                'label' => $entry['label'],
                'meta' => json_encode($entry['meta'] ?? []),
                'occurred_at' => $entry['occurred_at'] ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
