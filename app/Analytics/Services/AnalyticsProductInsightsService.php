<?php

namespace App\Analytics\Services;

use App\Analytics\Models\AnalyticsDevice;
use App\Analytics\Models\AnalyticsEvent;
use App\Analytics\Models\AnalyticsVisitor;
use App\Analytics\Support\AnalyticsSchema;
use App\Analytics\Support\AnalyticsTime;
use App\Analytics\Support\ProductUrlAttribution;
use App\Enums\Ask;
use App\Enums\PaymentStatus;
use App\Enums\Status;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AnalyticsProductInsightsService
{
    private const PRODUCT_EVENTS = [
        'product_viewed',
        'add_to_cart',
        'remove_from_cart',
        'add_to_wishlist',
        'remove_wishlist',
        'checkout_started',
        'order_placed',
        'order_confirmed',
    ];

    public function catalog(int $siteId, string $from, string $to, ?string $search = null): array
    {
        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();
        $fromDate = $fromAt->toDateString();
        $toDate = $toAt->toDateString();

        $eventAgg = $this->safeEventAggregation($siteId, $fromDate, $toDate);
        $urlPageViews = $this->safeUrlPageViews($siteId, $fromDate, $toDate);
        $salesAgg = $this->salesAggregation($fromAt, $toAt);

        $query = Product::query()
            ->withSum('stockItems as stock_qty', 'quantity')
            ->where('status', Status::ACTIVE);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('sku', 'like', '%' . $search . '%');
            });
        }

        return $query->orderBy('name')->limit(500)->get()->map(function (Product $product) use ($eventAgg, $salesAgg, $urlPageViews) {
            $pid = $product->id;
            $events = $eventAgg->get($pid, collect());
            $byName = $events->pluck('total', 'event_name');

            $views = ProductUrlAttribution::mergeViewCount(
                (int) ($byName['product_viewed'] ?? 0),
                (int) ($urlPageViews[$pid] ?? 0)
            );
            $addToCart = (int) ($byName['add_to_cart'] ?? 0);
            $removeCart = (int) ($byName['remove_from_cart'] ?? 0);
            $checkout = (int) ($byName['checkout_started'] ?? 0);
            $ordersTracked = (int) (($byName['order_placed'] ?? 0) + ($byName['order_confirmed'] ?? 0));
            $wishlist = (int) (($byName['add_to_wishlist'] ?? 0) - ($byName['remove_wishlist'] ?? 0));

            $sale = $salesAgg->get($pid);
            $unitsSold = (int) ($sale?->units_sold ?? 0);
            $revenue = (float) ($sale?->revenue ?? 0);

            $viewToCart = $views > 0 ? round(($addToCart / $views) * 100, 2) : 0;
            $cartToOrder = $addToCart > 0 ? round(($unitsSold / $addToCart) * 100, 2) : 0;

            return [
                'product_id' => $pid,
                'name' => $product->name,
                'sku' => $product->sku,
                'stock' => (int) ($product->stock_qty ?? 0),
                'page_views' => $views,
                'add_to_cart' => $addToCart,
                'remove_from_cart' => $removeCart,
                'checkout_started' => $checkout,
                'orders_tracked' => $ordersTracked,
                'units_sold' => $unitsSold,
                'revenue' => $revenue,
                'wishlist_net' => max(0, $wishlist),
                'view_to_cart_rate' => $viewToCart,
                'cart_to_purchase_rate' => $cartToOrder,
            ];
        })->sortByDesc(fn ($row) => $row['page_views'] + $row['units_sold'])->values()->all();
    }

    public function detail(int $siteId, int $productId, string $from, string $to): array
    {
        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();
        $fromDate = $fromAt->toDateString();
        $toDate = $toAt->toDateString();

        $product = Product::query()
            ->withSum('stockItems as stock_qty', 'quantity')
            ->findOrFail($productId);

        $metrics = array_fill_keys(self::PRODUCT_EVENTS, 0);
        $daily = collect();
        $topPages = [];

        if (AnalyticsSchema::hasEventsTable()) {
            try {
                AnalyticsEvent::query()
                    ->where('site_id', $siteId)
                    ->where('product_id', $productId)
                    ->whereIn('event_name', self::PRODUCT_EVENTS)
                    ->whereBetween('event_date', [$fromDate, $toDate])
                    ->select('event_name', DB::raw('COUNT(*) as total'))
                    ->groupBy('event_name')
                    ->get()
                    ->each(function ($row) use (&$metrics) {
                        $metrics[$row->event_name] = (int) $row->total;
                    });

                $daily = AnalyticsEvent::query()
                    ->where('site_id', $siteId)
                    ->where('product_id', $productId)
                    ->whereIn('event_name', ['product_viewed', 'add_to_cart', 'order_placed'])
                    ->whereBetween('event_date', [$fromDate, $toDate])
                    ->select('event_date', 'event_name', DB::raw('COUNT(*) as total'))
                    ->groupBy('event_date', 'event_name')
                    ->orderBy('event_date')
                    ->get()
                    ->groupBy(fn ($row) => Carbon::parse($row->event_date)->toDateString());

                $productSlug = $product->slug ? strtolower($product->slug) : null;
                $topPages = AnalyticsEvent::query()
                    ->where('site_id', $siteId)
                    ->whereBetween('event_date', [$fromDate, $toDate])
                    ->whereIn('event_name', ['product_viewed', 'page_view'])
                    ->whereNotNull('page_url')
                    ->where('page_url', '!=', '')
                    ->where(function ($q) use ($productId, $productSlug) {
                        $q->where('product_id', $productId);
                        if ($productSlug) {
                            $q->orWhere('page_url', 'like', '%/product/' . $productSlug . '%');
                        }
                    })
                    ->select('page_url', DB::raw('COUNT(*) as views'))
                    ->groupBy('page_url')
                    ->orderByDesc('views')
                    ->limit(15)
                    ->get()
                    ->map(fn ($r) => ['url' => $this->safePageUrl($r->page_url), 'views' => (int) $r->views])
                    ->filter(fn ($row) => $row['url'] !== null)
                    ->values()
                    ->all();
            } catch (Throwable $e) {
                Log::warning('Analytics product detail metrics failed', [
                    'site_id' => $siteId,
                    'product_id' => $productId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $urlViews = $this->safeUrlPageViews($siteId, $fromDate, $toDate);
        $metrics['product_viewed'] = ProductUrlAttribution::mergeViewCount(
            (int) ($metrics['product_viewed'] ?? 0),
            (int) ($urlViews[$productId] ?? 0)
        );

        $series = [];
        for ($current = strtotime($fromDate); $current <= strtotime($toDate); $current += 86400) {
            $day = date('Y-m-d', $current);
            $dayRows = $daily->get($day, collect());
            $byName = $dayRows->pluck('total', 'event_name');
            $series[] = [
                'date' => $day,
                'views' => (int) ($byName['product_viewed'] ?? 0),
                'add_to_cart' => (int) ($byName['add_to_cart'] ?? 0),
                'orders' => (int) ($byName['order_placed'] ?? 0),
            ];
        }

        $commerce = $this->productCommerceTotals($productId, $fromAt, $toAt);
        $eventBreakdown = $this->eventBreakdown($siteId, $productId, $fromDate, $toDate, $metrics);
        $recentEvents = $this->recentProductEvents($siteId, $productId, $fromDate, $toDate, 40);
        $topUsers = $this->topProductUsers($siteId, $productId, $fromDate, $toDate, 20);

        return [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'stock' => (int) ($product->stock_qty ?? 0),
            ],
            'metrics' => $metrics,
            'event_breakdown' => $eventBreakdown,
            'recent_events' => $recentEvents,
            'top_users' => $topUsers,
            'daily_series' => $series,
            'top_pages' => $topPages,
            'commerce' => [
                'units_sold' => (int) ($commerce?->units ?? 0),
                'revenue' => (float) ($commerce?->revenue ?? 0),
            ],
            'funnel' => [
                ['step' => 'Product views', 'count' => $metrics['product_viewed'] ?? 0],
                ['step' => 'Add to cart', 'count' => $metrics['add_to_cart'] ?? 0],
                ['step' => 'Checkout started', 'count' => $metrics['checkout_started'] ?? 0],
                ['step' => 'Order (tracked)', 'count' => ($metrics['order_placed'] ?? 0) + ($metrics['order_confirmed'] ?? 0)],
                ['step' => 'Sold (store)', 'count' => (int) ($commerce?->units ?? 0)],
            ],
        ];
    }

    /**
     * @param  array<string, int>  $metrics
     * @return list<array<string, mixed>>
     */
    private function eventBreakdown(int $siteId, int $productId, string $fromDate, string $toDate, array $metrics): array
    {
        $stats = collect();
        if (AnalyticsSchema::hasEventsTable()) {
            try {
                $stats = AnalyticsEvent::query()
                    ->where('site_id', $siteId)
                    ->where('product_id', $productId)
                    ->whereIn('event_name', self::PRODUCT_EVENTS)
                    ->whereBetween('event_date', [$fromDate, $toDate])
                    ->select(
                        'event_name',
                        DB::raw('COUNT(*) as total'),
                        DB::raw('COUNT(DISTINCT visitor_id) as unique_visitors'),
                        DB::raw('MAX(occurred_at) as last_at')
                    )
                    ->groupBy('event_name')
                    ->get()
                    ->keyBy('event_name');
            } catch (Throwable $e) {
                Log::warning('Analytics product event breakdown failed', [
                    'product_id' => $productId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return collect(self::PRODUCT_EVENTS)->map(function (string $name) use ($metrics, $stats) {
            $row = $stats->get($name);
            $time = AnalyticsTime::payload(
                isset($row->last_at) ? Carbon::parse($row->last_at) : null
            );

            return [
                'event' => $name,
                'label' => str_replace('_', ' ', $name),
                'count' => (int) ($metrics[$name] ?? 0),
                'unique_visitors' => (int) ($row->unique_visitors ?? 0),
                'last_at' => $time['at'],
                'time_local' => $time['local'],
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentProductEvents(
        int $siteId,
        int $productId,
        string $fromDate,
        string $toDate,
        int $limit = 40
    ): array {
        if (!AnalyticsSchema::hasEventsTable()) {
            return [];
        }

        try {
            $events = AnalyticsEvent::query()
                ->where('site_id', $siteId)
                ->where('product_id', $productId)
                ->whereIn('event_name', self::PRODUCT_EVENTS)
                ->whereBetween('event_date', [$fromDate, $toDate])
                ->orderByDesc('occurred_at')
                ->limit(max(1, min(100, $limit)))
                ->get([
                    'id', 'event_name', 'occurred_at', 'product_id', 'product_sku',
                    'visitor_id', 'session_id', 'properties', 'page_url', 'revenue', 'order_id',
                ]);
        } catch (Throwable $e) {
            Log::warning('Analytics product recent events failed', [
                'product_id' => $productId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        return $this->enrichEventRows($events, $productId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topProductUsers(
        int $siteId,
        int $productId,
        string $fromDate,
        string $toDate,
        int $limit = 20
    ): array {
        if (!AnalyticsSchema::hasEventsTable()) {
            return [];
        }

        try {
            $rows = AnalyticsEvent::query()
                ->where('site_id', $siteId)
                ->where('product_id', $productId)
                ->whereIn('event_name', self::PRODUCT_EVENTS)
                ->whereBetween('event_date', [$fromDate, $toDate])
                ->whereNotNull('visitor_id')
                ->select(
                    'visitor_id',
                    DB::raw('COUNT(*) as events'),
                    DB::raw("SUM(CASE WHEN event_name = 'product_viewed' THEN 1 ELSE 0 END) as views"),
                    DB::raw("SUM(CASE WHEN event_name = 'add_to_cart' THEN 1 ELSE 0 END) as carts"),
                    DB::raw("SUM(CASE WHEN event_name IN ('order_placed','order_confirmed') THEN 1 ELSE 0 END) as orders"),
                    DB::raw('MAX(occurred_at) as last_at')
                )
                ->groupBy('visitor_id')
                ->orderByDesc('events')
                ->limit(max(1, min(50, $limit)))
                ->get();
        } catch (Throwable $e) {
            Log::warning('Analytics product top users failed', [
                'product_id' => $productId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        if ($rows->isEmpty()) {
            return [];
        }

        $visitorIds = $rows->pluck('visitor_id')->filter()->unique()->values()->all();
        $visitors = AnalyticsVisitor::query()
            ->whereIn('id', $visitorIds)
            ->get(['id', 'visitor_uuid', 'user_id'])
            ->keyBy('id');
        $userIds = $visitors->pluck('user_id')->filter()->unique()->values()->all();
        $users = $userIds !== []
            ? User::query()->whereIn('id', $userIds)->get(['id', 'name', 'email', 'phone'])->keyBy('id')
            : collect();

        return $rows->map(function ($row) use ($visitors, $users) {
            $visitor = $visitors->get($row->visitor_id);
            $userId = $visitor?->user_id ? (int) $visitor->user_id : null;
            $user = $userId ? $users->get($userId) : null;
            $visitorUuid = (string) ($visitor?->visitor_uuid ?? '');
            $guestLabel = $visitorUuid !== '' ? ('Guest '.substr($visitorUuid, 0, 8)) : 'Guest';
            $time = AnalyticsTime::payload(isset($row->last_at) ? Carbon::parse($row->last_at) : null);

            return [
                'visitor_id' => (int) $row->visitor_id,
                'user_id' => $userId,
                'customer_name' => $user?->name,
                'customer_email' => $user?->email,
                'customer_phone' => $user?->phone,
                'customer_label' => $user?->name ?: $guestLabel,
                'is_guest' => !$user,
                'events' => (int) $row->events,
                'views' => (int) $row->views,
                'carts' => (int) $row->carts,
                'orders' => (int) $row->orders,
                'last_at' => $time['at'],
                'time_local' => $time['local'],
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, AnalyticsEvent>  $events
     * @return list<array<string, mixed>>
     */
    private function enrichEventRows(Collection $events, int $fallbackProductId): array
    {
        if ($events->isEmpty()) {
            return [];
        }

        $visitorIds = $events->pluck('visitor_id')->filter()->unique()->values()->all();
        $sessionIds = $events->pluck('session_id')->filter()->unique()->values()->all();

        $visitors = $visitorIds !== []
            ? AnalyticsVisitor::query()->whereIn('id', $visitorIds)->get(['id', 'visitor_uuid', 'user_id'])->keyBy('id')
            : collect();
        $devices = $sessionIds !== []
            ? AnalyticsDevice::query()->whereIn('session_id', $sessionIds)->get(['session_id', 'country', 'city'])->keyBy('session_id')
            : collect();
        $userIds = $visitors->pluck('user_id')->filter()->unique()->values()->all();
        $users = $userIds !== []
            ? User::query()->whereIn('id', $userIds)->get(['id', 'name', 'email', 'phone'])->keyBy('id')
            : collect();

        $product = Product::query()->find($fallbackProductId, ['id', 'name', 'sku']);

        return $events->map(function (AnalyticsEvent $event) use ($visitors, $users, $devices, $product, $fallbackProductId) {
            $props = is_array($event->properties)
                ? $event->properties
                : (json_decode((string) ($event->properties ?? '{}'), true) ?: []);

            $visitor = $event->visitor_id ? $visitors->get($event->visitor_id) : null;
            $userId = $visitor?->user_id ? (int) $visitor->user_id : null;
            $user = $userId ? $users->get($userId) : null;
            $device = $event->session_id ? $devices->get($event->session_id) : null;
            $time = AnalyticsTime::payload($event->occurred_at);
            $visitorUuid = (string) ($visitor?->visitor_uuid ?? '');
            $guestLabel = $visitorUuid !== '' ? ('Guest '.substr($visitorUuid, 0, 8)) : 'Guest';
            $productId = (int) ($event->product_id ?: $fallbackProductId);

            return [
                'id' => $event->id,
                'event' => $event->event_name,
                'event_label' => str_replace('_', ' ', (string) $event->event_name),
                'occurred_at' => $time['at'],
                'time_local' => $time['local'],
                'timezone' => $time['timezone'],
                'product_id' => $productId ?: null,
                'product_name' => $product?->name,
                'product_sku' => $event->product_sku ?: ($props['product_sku'] ?? $product?->sku),
                'quantity' => (int) ($props['quantity'] ?? 1),
                'revenue' => $event->revenue !== null ? (float) $event->revenue : null,
                'order_id' => $event->order_id,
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

    /** @return Collection<int, Collection<int, object>> */
    private function safeEventAggregation(int $siteId, string $fromDate, string $toDate): Collection
    {
        if (!AnalyticsSchema::hasEventsTable()) {
            return collect();
        }

        try {
            return ProductUrlAttribution::eventsGroupedByProductId(
                $siteId,
                $fromDate,
                $toDate,
                self::PRODUCT_EVENTS
            );
        } catch (Throwable $e) {
            Log::warning('Analytics product event aggregation failed', [
                'site_id' => $siteId,
                'error' => $e->getMessage(),
            ]);

            return collect();
        }
    }

    /** @return array<int, int> */
    private function safeUrlPageViews(int $siteId, string $fromDate, string $toDate): array
    {
        if (!AnalyticsSchema::hasEventsTable()) {
            return [];
        }

        try {
            return ProductUrlAttribution::pageViewsByProductId($siteId, $fromDate, $toDate);
        } catch (Throwable $e) {
            Log::warning('Analytics URL page view aggregation failed', [
                'site_id' => $siteId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    private function productCommerceTotals(int $productId, Carbon $fromAt, Carbon $toAt): ?object
    {
        try {
            $orderClass = Order::class;

            return DB::table('stocks')
                ->join('orders', function ($join) use ($orderClass) {
                    $join->on('stocks.model_id', '=', 'orders.id')
                        ->where('stocks.model_type', '=', $orderClass);
                })
                ->where('stocks.product_id', $productId)
                ->where('orders.active', Ask::YES)
                ->where('orders.payment_status', PaymentStatus::PAID)
                ->whereBetween('orders.order_datetime', [$fromAt, $toAt])
                ->select(
                    DB::raw('SUM(stocks.quantity) as units'),
                    DB::raw('SUM(stocks.total) as revenue')
                )
                ->first();
        } catch (Throwable $e) {
            Log::warning('Analytics product commerce totals failed', [
                'product_id' => $productId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function salesAggregation(Carbon $fromAt, Carbon $toAt): Collection
    {
        try {
            $orderClass = Order::class;

            return DB::table('stocks')
                ->join('orders', function ($join) use ($orderClass) {
                    $join->on('stocks.model_id', '=', 'orders.id')
                        ->where('stocks.model_type', '=', $orderClass);
                })
                ->where('orders.active', Ask::YES)
                ->where('orders.payment_status', PaymentStatus::PAID)
                ->whereBetween('orders.order_datetime', [$fromAt, $toAt])
                ->select(
                    'stocks.product_id',
                    DB::raw('SUM(stocks.quantity) as units_sold'),
                    DB::raw('SUM(stocks.total) as revenue')
                )
                ->groupBy('stocks.product_id')
                ->get()
                ->keyBy('product_id');
        } catch (Throwable $e) {
            Log::warning('Analytics product sales aggregation failed', [
                'error' => $e->getMessage(),
            ]);

            return collect();
        }
    }

    private function safePageUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $url);
        if ($clean === false) {
            return null;
        }

        return Str::limit($clean, 500, '…');
    }
}
