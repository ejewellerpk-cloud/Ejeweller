<?php

namespace App\Analytics\Services;

use App\Analytics\Models\AnalyticsDailyMetric;
use App\Analytics\Models\AnalyticsDevice;
use App\Analytics\Models\AnalyticsEvent;
use App\Analytics\Models\AnalyticsSession;
use App\Analytics\Models\AnalyticsVisitor;
use App\Analytics\Repositories\EloquentAnalyticsEventRepository;
use App\Analytics\Support\AnalyticsTime;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsDashboardService
{
    public function __construct(
        private readonly AnalyticsRealtimeService $realtime,
        private readonly EloquentAnalyticsEventRepository $events,
    ) {}

    public function overview(int $siteId, string $from, string $to): array
    {
        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();

        $sessions = AnalyticsSession::query()
            ->where('site_id', $siteId)
            ->whereBetween('started_at', [$fromAt, $toAt]);

        $uniqueVisitors = AnalyticsVisitor::query()
            ->where('site_id', $siteId)
            ->whereBetween('last_seen_at', [$fromAt, $toAt])
            ->count();

        $newVisitors = AnalyticsVisitor::query()
            ->where('site_id', $siteId)
            ->whereBetween('first_seen_at', [$fromAt, $toAt])
            ->count();

        // Returning = visited before this range, OR came back again (2+ sessions).
        // New visitors stay as first_seen in range; same person can appear in both after a return.
        $returningVisitors = AnalyticsVisitor::query()
            ->where('site_id', $siteId)
            ->whereBetween('last_seen_at', [$fromAt, $toAt])
            ->where(function ($q) use ($fromAt) {
                $q->where('first_seen_at', '<', $fromAt)
                    ->orWhere('session_count', '>', 1);
            })
            ->count();

        $pageViews = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->where('event_name', 'page_view')
            ->whereBetween('occurred_at', [$fromAt, $toAt])
            ->where(function ($q) {
                $q->whereNull('page_url')
                    ->orWhere(function ($inner) {
                        $inner->where('page_url', 'not like', '%/admin%')
                            ->where('page_url', 'not like', '%/pos%')
                            ->where('page_url', 'not like', '%/exception%');
                    });
            })
            ->count();

        $orders = $this->events->countByName($siteId, 'order_placed', $from, $to);
        $revenue = $this->events->revenueSum($siteId, $from, $to);
        $bounces = (clone $sessions)->where('is_bounce', true)->count();
        $sessionCount = (clone $sessions)->count();

        return [
            'visitors' => $uniqueVisitors,
            'unique_visitors' => $uniqueVisitors,
            'new_visitors' => $newVisitors,
            'returning_visitors' => $returningVisitors,
            'sessions' => $sessionCount,
            'page_views' => $pageViews,
            'orders' => $orders,
            'revenue' => $revenue,
            'bounce_rate' => $sessionCount > 0 ? round(($bounces / $sessionCount) * 100, 2) : 0,
            'conversion_rate' => $sessionCount > 0 ? round(($orders / $sessionCount) * 100, 2) : 0,
            'realtime' => $this->realtime->snapshot($siteId),
        ];
    }

    public function dailySeries(int $siteId, string $from, string $to): array
    {
        return AnalyticsDailyMetric::query()
            ->where('site_id', $siteId)
            ->whereBetween('metric_date', [$from, $to])
            ->orderBy('metric_date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->metric_date->format('Y-m-d'),
                'visitors' => $row->visitors,
                'sessions' => $row->sessions,
                'page_views' => $row->page_views,
                'orders' => $row->orders,
                'revenue' => (float) $row->revenue,
            ])
            ->all();
    }

    public function sources(int $siteId, string $from, string $to): array
    {
        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();

        return AnalyticsSession::query()
            ->select('source', DB::raw('COUNT(*) as sessions'))
            ->where('site_id', $siteId)
            ->whereBetween('started_at', [$fromAt, $toAt])
            ->groupBy('source')
            ->orderByDesc('sessions')
            ->limit(15)
            ->get()
            ->toArray();
    }

    public function topProducts(int $siteId, string $from, string $to): array
    {
        $rows = $this->events->topProducts($siteId, $from, $to);
        if ($rows === []) {
            return [];
        }

        $names = Product::query()
            ->whereIn('id', array_column($rows, 'product_id'))
            ->pluck('name', 'id');

        return array_map(static function (array $row) use ($names) {
            $id = (int) ($row['product_id'] ?? 0);

            return [
                'product_id' => $id,
                'views' => (int) ($row['views'] ?? 0),
                'name' => $names[$id] ?? null,
            ];
        }, $rows);
    }

    public function funnel(int $siteId, string $from, string $to): array
    {
        $steps = [
            ['key' => 'page_view', 'label' => 'Homepage / Pages'],
            ['key' => 'category_viewed', 'label' => 'Category'],
            ['key' => 'product_viewed', 'label' => 'Product'],
            ['key' => 'add_to_cart', 'label' => 'Cart'],
            ['key' => 'checkout_started', 'label' => 'Checkout'],
            ['key' => 'order_placed', 'label' => 'Order'],
        ];

        $counts = [];
        foreach ($steps as $step) {
            $counts[] = [
                'step' => $step['label'],
                'count' => $this->events->countByName($siteId, $step['key'], $from, $to),
            ];
        }

        $base = max(1, $counts[0]['count'] ?? 1);
        foreach ($counts as &$row) {
            $row['conversion_pct'] = round(($row['count'] / $base) * 100, 2);
        }

        return $counts;
    }

    /**
     * Recent add_to_cart events with product + customer identity when available.
     *
     * @return list<array<string, mixed>>
     */
    public function recentAddToCarts(int $siteId, int $limit = 25): array
    {
        $events = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->where('event_name', 'add_to_cart')
            ->orderByDesc('occurred_at')
            ->limit(max(1, min(100, $limit)))
            ->get([
                'id', 'occurred_at', 'product_id', 'product_sku', 'visitor_id',
                'session_id', 'properties', 'page_url',
            ]);

        if ($events->isEmpty()) {
            return [];
        }

        $productIds = $events->pluck('product_id')->filter()->unique()->values()->all();
        $visitorIds = $events->pluck('visitor_id')->filter()->unique()->values()->all();

        $productNames = $productIds !== []
            ? Product::query()->whereIn('id', $productIds)->pluck('name', 'id')
            : collect();

        $visitors = $visitorIds !== []
            ? AnalyticsVisitor::query()->whereIn('id', $visitorIds)->get(['id', 'visitor_uuid', 'user_id'])->keyBy('id')
            : collect();

        $sessionIds = $events->pluck('session_id')->filter()->unique()->values()->all();
        $devices = $sessionIds !== []
            ? AnalyticsDevice::query()->whereIn('session_id', $sessionIds)->get(['session_id', 'country', 'city'])->keyBy('session_id')
            : collect();

        $userIds = $visitors->pluck('user_id')->filter()->unique()->values()->all();
        $users = $userIds !== []
            ? User::query()->whereIn('id', $userIds)->get(['id', 'name', 'email', 'phone'])->keyBy('id')
            : collect();

        return $events->map(function (AnalyticsEvent $event) use ($productNames, $visitors, $users, $devices) {
            $props = is_array($event->properties)
                ? $event->properties
                : (json_decode((string) ($event->properties ?? '{}'), true) ?: []);

            $productId = (int) ($event->product_id ?: ($props['product_id'] ?? 0));
            $visitor = $event->visitor_id ? $visitors->get($event->visitor_id) : null;
            $userId = $visitor?->user_id ? (int) $visitor->user_id : null;
            $user = $userId ? $users->get($userId) : null;
            $device = $event->session_id ? $devices->get($event->session_id) : null;
            $time = AnalyticsTime::payload($event->occurred_at);

            $visitorUuid = (string) ($visitor?->visitor_uuid ?? '');
            $guestLabel = $visitorUuid !== ''
                ? ('Guest '.substr($visitorUuid, 0, 8))
                : 'Guest';

            return [
                'id' => $event->id,
                'occurred_at' => $time['at'],
                'time_local' => $time['local'],
                'timezone' => $time['timezone'],
                'product_id' => $productId ?: null,
                'product_name' => $productId ? ($productNames[$productId] ?? null) : null,
                'product_sku' => $event->product_sku ?: ($props['product_sku'] ?? null),
                'quantity' => (int) ($props['quantity'] ?? 1),
                'user_id' => $userId,
                'customer_name' => $user?->name,
                'customer_email' => $user?->email,
                'customer_phone' => $user?->phone,
                'customer_label' => $user?->name ?: $guestLabel,
                'is_guest' => !$user,
                'visitor_id' => $event->visitor_id,
                'country' => $device?->country,
                'city' => $device?->city,
                'page_url' => $event->page_url,
            ];
        })->values()->all();
    }
}
