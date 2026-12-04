<?php

namespace App\Analytics\Enterprise\Services;

use App\Analytics\Models\AnalyticsEvent;
use App\Analytics\Models\AnalyticsSession;
use App\Analytics\Services\AnalyticsAdvancedService;
use App\Analytics\Services\AnalyticsDashboardService;
use App\Analytics\Support\AnalyticsSchema;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EnterpriseGrowthService
{
    public function __construct(
        private readonly AnalyticsDashboardService $dashboard,
        private readonly AnalyticsAdvancedService $advanced,
    ) {}

    public function recoveryOverview(int $siteId, string $from, string $to): array
    {
        $funnel = $this->dashboard->funnel($siteId, $from, $to);
        $byStep = collect($funnel)->keyBy('step');
        $carts = (int) ($byStep->get('Cart')['count'] ?? 0);
        $checkout = (int) ($byStep->get('Checkout')['count'] ?? 0);
        $orders = (int) ($byStep->get('Order')['count'] ?? 0);
        $abandoned = $this->countEvents($siteId, 'checkout_abandoned', $from, $to);
        $started = $this->countEvents($siteId, 'checkout_started', $from, $to);
        $abandonRate = $carts > 0 ? round((($carts - $orders) / max(1, $carts)) * 100, 1) : 0;
        $checkoutAbandonRate = $started > 0
            ? round(($abandoned / max(1, $started)) * 100, 1)
            : 0;

        $queue = ['pending' => 0, 'sent' => 0, 'recovered' => 0, 'failed' => 0];
        $campaigns = [];
        if (AnalyticsSchema::hasTable('analytics_recovery_queue')) {
            $queue = DB::table('analytics_recovery_queue')
                ->where('site_id', $siteId)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all() + $queue;
        }
        if (AnalyticsSchema::hasTable('analytics_recovery_campaigns')) {
            $campaigns = DB::table('analytics_recovery_campaigns')
                ->where('site_id', $siteId)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'channel' => $c->channel,
                    'is_active' => (bool) $c->is_active,
                    'discount_percent' => $c->discount_percent,
                    'delays_minutes' => json_decode($c->delays_minutes ?? '[]', true),
                ])
                ->all();
        }

        return [
            'kpis' => [
                'add_to_cart' => $carts,
                'checkout_started' => $checkout ?: $started,
                'orders' => $orders,
                'abandoned' => $abandoned,
                'cart_abandonment_rate' => $abandonRate,
                'checkout_abandonment_rate' => $checkoutAbandonRate,
                'recoverable_value_estimate' => $this->estimateRecoverableValue($siteId, $from, $to),
            ],
            'queue' => [
                'pending' => (int) ($queue['pending'] ?? 0),
                'sent' => (int) ($queue['sent'] ?? 0),
                'recovered' => (int) ($queue['recovered'] ?? 0),
                'failed' => (int) ($queue['failed'] ?? 0),
            ],
            'campaigns' => $campaigns,
            'recent_abandons' => $this->recentAbandons($siteId, 25),
        ];
    }

    public function ensureDefaultCampaign(int $siteId): array
    {
        if (!AnalyticsSchema::hasTable('analytics_recovery_campaigns')) {
            return ['created' => false, 'campaign' => null];
        }

        $existing = DB::table('analytics_recovery_campaigns')
            ->where('site_id', $siteId)
            ->where('is_active', true)
            ->first();

        if ($existing) {
            return ['created' => false, 'campaign' => $existing];
        }

        $id = DB::table('analytics_recovery_campaigns')->insertGetId([
            'site_id' => $siteId,
            'name' => 'Default cart recovery',
            'channel' => 'email',
            'delays_minutes' => json_encode(config('analytics_enterprise.recovery.default_delays_minutes', [60, 1440])),
            'template' => json_encode([
                'subject' => 'You left something in your cart',
                'body' => 'Complete your order before items sell out.',
            ]),
            'discount_percent' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'created' => true,
            'campaign' => DB::table('analytics_recovery_campaigns')->where('id', $id)->first(),
        ];
    }

    public function segmentsOverview(int $siteId): array
    {
        $rfm = $this->advanced->rfmSegments();
        $mapped = [];
        foreach ($rfm['segments'] ?? [] as $row) {
            $slug = $this->normalizeSegmentSlug($row['segment'] ?? 'other');
            $mapped[$slug] = ($mapped[$slug] ?? 0) + (int) ($row['customers'] ?? 0);
        }

        $cards = [];
        foreach (['vip', 'loyal', 'promising', 'at_risk', 'hibernating', 'new', 'other'] as $slug) {
            if (!isset($mapped[$slug]) && !in_array($slug, ['vip', 'at_risk', 'new', 'loyal'], true)) {
                continue;
            }
            $cards[] = [
                'segment_slug' => $slug,
                'label' => $this->segmentLabel($slug),
                'customers' => (int) ($mapped[$slug] ?? 0),
                'description' => $this->segmentDescription($slug),
            ];
        }

        usort($cards, fn ($a, $b) => $b['customers'] <=> $a['customers']);

        $stored = [];
        if (AnalyticsSchema::hasTable('analytics_customer_scores')) {
            $stored = DB::table('analytics_customer_scores')
                ->where('site_id', $siteId)
                ->select('segment_slug', DB::raw('COUNT(*) as customers'), DB::raw('AVG(ltv) as avg_ltv'))
                ->groupBy('segment_slug')
                ->get()
                ->map(fn ($r) => [
                    'segment_slug' => $r->segment_slug,
                    'customers' => (int) $r->customers,
                    'avg_ltv' => round((float) $r->avg_ltv, 2),
                ])
                ->all();
        }

        return [
            'cards' => $cards,
            'customers' => array_slice($rfm['customers'] ?? [], 0, 40),
            'stored' => $stored,
            'synced_at' => now()->toIso8601String(),
        ];
    }

    public function syncSegmentScores(int $siteId): array
    {
        if (!AnalyticsSchema::hasTable('analytics_customer_scores')) {
            return ['synced' => 0, 'message' => 'analytics_customer_scores table missing'];
        }

        $rfm = $this->advanced->rfmSegments();
        $now = now();
        $synced = 0;

        foreach ($rfm['customers'] ?? [] as $customer) {
            $email = $customer['email'] ?? null;
            $userId = null;
            if ($email) {
                $userId = User::query()->where('email', $email)->value('id');
            }
            if (!$userId && isset($customer['user_id'])) {
                $userId = (int) $customer['user_id'];
            }
            if (!$userId) {
                continue;
            }

            $slug = $this->normalizeSegmentSlug($customer['segment'] ?? 'other');
            $payload = [
                'ltv' => (float) ($customer['monetary'] ?? 0),
                'rfm_recency' => null,
                'rfm_frequency' => null,
                'rfm_monetary' => null,
                'segment_slug' => $slug,
                'calculated_at' => $now,
                'updated_at' => $now,
            ];

            $existing = DB::table('analytics_customer_scores')
                ->where('site_id', $siteId)
                ->where('user_id', $userId)
                ->first();

            if ($existing) {
                DB::table('analytics_customer_scores')->where('id', $existing->id)->update($payload);
            } else {
                DB::table('analytics_customer_scores')->insert($payload + [
                    'site_id' => $siteId,
                    'user_id' => $userId,
                    'created_at' => $now,
                ]);
            }
            $synced++;
        }

        return ['synced' => $synced, 'message' => "Synced {$synced} customer scores"];
    }

    public function attributionReport(int $siteId, string $from, string $to, string $model = 'last_click'): array
    {
        $channels = [];
        $fromTouches = false;

        if (AnalyticsSchema::hasTable('analytics_attribution_touches')) {
            $tz = config('app.timezone', 'UTC');
            $fromAt = Carbon::parse($from, $tz)->startOfDay();
            $toAt = Carbon::parse($to, $tz)->endOfDay();

            $rows = DB::table('analytics_attribution_touches')
                ->where('site_id', $siteId)
                ->whereBetween('touched_at', [$fromAt, $toAt])
                ->select(
                    'source',
                    DB::raw('SUM(revenue) as revenue'),
                    DB::raw('COUNT(*) as orders'),
                    DB::raw('COUNT(*) as touches')
                )
                ->groupBy('source')
                ->orderByDesc('revenue')
                ->get();

            if ($rows->isNotEmpty()) {
                $fromTouches = true;
                $channels = $rows->map(fn ($r) => [
                    'source' => $r->source ?: 'direct',
                    'revenue' => (float) $r->revenue,
                    'orders' => (int) $r->orders,
                    'touches' => (int) $r->touches,
                    'spend' => 0.0,
                    'roas' => null,
                ])->all();
            }
        }

        if ($channels === []) {
            $channels = $this->attributionFromSessions($siteId, $from, $to);
        }

        $spendBySource = [];
        if (AnalyticsSchema::hasTable('analytics_campaign_costs')) {
            $spendBySource = DB::table('analytics_campaign_costs')
                ->where('site_id', $siteId)
                ->whereBetween('cost_date', [$from, $to])
                ->select('source', DB::raw('SUM(spend) as spend'))
                ->groupBy('source')
                ->pluck('spend', 'source')
                ->all();
        }

        foreach ($channels as &$ch) {
            $spend = (float) ($spendBySource[$ch['source']] ?? 0);
            $ch['spend'] = $spend;
            $ch['roas'] = $spend > 0 ? round(((float) $ch['revenue']) / $spend, 2) : null;
        }
        unset($ch);

        $totalRevenue = array_sum(array_column($channels, 'revenue'));
        $totalSpend = array_sum(array_column($channels, 'spend'));

        return [
            'model' => $model,
            'source' => $fromTouches ? 'attribution_touches' : 'sessions_last_click',
            'channels' => $channels,
            'totals' => [
                'revenue' => round($totalRevenue, 2),
                'spend' => round($totalSpend, 2),
                'roas' => $totalSpend > 0 ? round($totalRevenue / $totalSpend, 2) : null,
            ],
        ];
    }

    public function saveCampaignCost(int $siteId, array $data): array
    {
        if (!AnalyticsSchema::hasTable('analytics_campaign_costs')) {
            throw new \RuntimeException('Campaign costs table missing');
        }

        $id = DB::table('analytics_campaign_costs')->insertGetId([
            'site_id' => $siteId,
            'cost_date' => $data['cost_date'] ?? now()->toDateString(),
            'source' => $data['source'] ?? 'ads',
            'campaign' => $data['campaign'] ?? null,
            'spend' => (float) ($data['spend'] ?? 0),
            'currency' => $data['currency'] ?? config('app.currency', 'PKR'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (array) DB::table('analytics_campaign_costs')->where('id', $id)->first();
    }

    public function recentJourneyVisitors(int $siteId, int $limit = 30): array
    {
        if (!AnalyticsSchema::hasTable('analytics_visitors')) {
            return [];
        }

        $limit = max(5, min(100, $limit));

        $rows = DB::table('analytics_visitors as v')
            ->leftJoin('analytics_events as e', function ($join) use ($siteId) {
                $join->on('e.visitor_id', '=', 'v.id')->where('e.site_id', '=', $siteId);
            })
            ->leftJoin('users as u', 'u.id', '=', 'v.user_id')
            ->where('v.site_id', $siteId)
            ->select(
                'v.id',
                'v.visitor_uuid',
                'v.user_id',
                'v.session_count',
                'u.name as user_name',
                'u.email as user_email',
                DB::raw('COUNT(e.id) as events'),
                DB::raw('MAX(e.occurred_at) as last_seen'),
                DB::raw('MIN(e.occurred_at) as first_event'),
                DB::raw("MAX(CASE WHEN e.event_name IN ('order_placed','order_confirmed') THEN 1 ELSE 0 END) as has_order"),
                DB::raw("MAX(CASE WHEN e.event_name = 'checkout_started' THEN 1 ELSE 0 END) as has_checkout"),
                DB::raw("MAX(CASE WHEN e.event_name = 'add_to_cart' THEN 1 ELSE 0 END) as has_cart"),
                DB::raw("MAX(CASE WHEN e.event_name = 'product_viewed' THEN 1 ELSE 0 END) as has_product")
            )
            ->groupBy('v.id', 'v.visitor_uuid', 'v.user_id', 'v.session_count', 'u.name', 'u.email')
            ->orderByDesc(DB::raw('MAX(e.occurred_at)'))
            ->limit($limit)
            ->get();

        return $rows->map(function ($r) {
            $uuid = (string) $r->visitor_uuid;
            $guest = 'Guest '.substr($uuid, 0, 8);
            $furthest = 'Browsing';
            if ((int) $r->has_order === 1) {
                $furthest = 'Ordered';
            } elseif ((int) $r->has_checkout === 1) {
                $furthest = 'Checkout';
            } elseif ((int) $r->has_cart === 1) {
                $furthest = 'Cart';
            } elseif ((int) $r->has_product === 1) {
                $furthest = 'Product';
            }

            $last = $r->last_seen ? \Carbon\Carbon::parse($r->last_seen) : null;
            $first = $r->first_event ? \Carbon\Carbon::parse($r->first_event) : null;
            $duration = ($first && $last) ? max(0, $first->diffInSeconds($last)) : 0;
            $idle = $last ? max(0, $last->diffInSeconds(now())) : null;
            $ghosted = (int) $r->has_order !== 1 && $idle !== null && $idle >= 15 * 60;

            return [
                'visitor_uuid' => $uuid,
                'user_id' => $r->user_id ? (int) $r->user_id : null,
                'customer_name' => $r->user_name,
                'customer_email' => $r->user_email,
                'customer_label' => $r->user_name ?: $guest,
                'is_guest' => !$r->user_id,
                'events' => (int) $r->events,
                'session_count' => (int) ($r->session_count ?? 0),
                'last_seen' => $r->last_seen,
                'furthest' => $furthest,
                'duration_seconds' => $duration,
                'ghosted' => $ghosted,
                'converted' => (int) $r->has_order === 1,
            ];
        })->all();
    }

    public function alertRules(int $siteId): array
    {
        if (!AnalyticsSchema::hasTable('analytics_alert_rules')) {
            return [];
        }

        return DB::table('analytics_alert_rules')
            ->where('site_id', $siteId)
            ->orderByDesc('id')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'metric' => $r->metric,
                'operator' => $r->operator,
                'threshold' => (float) $r->threshold,
                'channels' => json_decode($r->channels ?? '[]', true) ?: [],
                'is_active' => (bool) $r->is_active,
            ])
            ->all();
    }

    public function storeAlertRule(int $siteId, array $data): array
    {
        if (!AnalyticsSchema::hasTable('analytics_alert_rules')) {
            throw new \RuntimeException('Alert rules table missing');
        }

        $id = DB::table('analytics_alert_rules')->insertGetId([
            'site_id' => $siteId,
            'name' => $data['name'] ?? 'New alert',
            'metric' => $data['metric'] ?? 'orders',
            'operator' => $data['operator'] ?? '<',
            'threshold' => (float) ($data['threshold'] ?? 0),
            'channels' => json_encode($data['channels'] ?? ['email']),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return collect($this->alertRules($siteId))->firstWhere('id', $id) ?? [];
    }

    public function toggleAlertRule(int $siteId, int $id, bool $active): bool
    {
        if (!AnalyticsSchema::hasTable('analytics_alert_rules')) {
            return false;
        }

        return DB::table('analytics_alert_rules')
            ->where('site_id', $siteId)
            ->where('id', $id)
            ->update(['is_active' => $active, 'updated_at' => now()]) > 0;
    }

    public function recentIncidents(int $siteId, int $limit = 20): array
    {
        if (!AnalyticsSchema::hasTable('analytics_alert_incidents')) {
            return [];
        }

        return DB::table('analytics_alert_incidents as i')
            ->leftJoin('analytics_alert_rules as r', 'r.id', '=', 'i.rule_id')
            ->where('i.site_id', $siteId)
            ->orderByDesc('i.fired_at')
            ->limit($limit)
            ->get([
                'i.id',
                'i.observed_value',
                'i.severity',
                'i.message',
                'i.fired_at',
                'i.acknowledged_at',
                'r.name as rule_name',
            ])
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function seedDefaultAlerts(int $siteId): array
    {
        if (!AnalyticsSchema::hasTable('analytics_alert_rules')) {
            return ['created' => 0];
        }

        $defaults = [
            ['name' => 'Low daily orders', 'metric' => 'orders', 'operator' => '<', 'threshold' => 5],
            ['name' => 'High cart abandonment', 'metric' => 'cart_abandonment_rate', 'operator' => '>', 'threshold' => 70],
            ['name' => 'Conversion drop', 'metric' => 'conversion_rate', 'operator' => '<', 'threshold' => 1],
        ];

        $created = 0;
        foreach ($defaults as $rule) {
            $exists = DB::table('analytics_alert_rules')
                ->where('site_id', $siteId)
                ->where('name', $rule['name'])
                ->exists();
            if ($exists) {
                continue;
            }
            $this->storeAlertRule($siteId, $rule + ['channels' => ['email'], 'is_active' => true]);
            $created++;
        }

        return ['created' => $created, 'rules' => $this->alertRules($siteId)];
    }

    private function recentAbandons(int $siteId, int $limit): array
    {
        if (!AnalyticsSchema::hasTable('analytics_events')) {
            return [];
        }

        $checkoutSignals = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->whereIn('event_name', ['checkout_abandoned', 'checkout_started'])
            ->orderByDesc('occurred_at')
            ->limit($limit)
            ->get(['id', 'event_name', 'occurred_at', 'page_url', 'visitor_id', 'session_id', 'revenue', 'properties', 'product_id'])
            ->map(fn ($e) => $this->mapAbandonRow($e))
            ->all();

        // Live "add to cart" without a later order should appear here too —
        // previously only checkout_abandoned showed, so cart-only drops were invisible.
        $cartSignals = $this->recentUnresolvedCartAdds($siteId, $limit);

        return collect($checkoutSignals)
            ->concat($cartSignals)
            ->sortByDesc(fn ($row) => $row['occurred_at'] ?? '')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Latest add_to_cart per visitor with no order_placed afterwards.
     *
     * @return list<array<string, mixed>>
     */
    private function recentUnresolvedCartAdds(int $siteId, int $limit): array
    {
        $since = now()->subDays(14);

        $adds = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->where('event_name', 'add_to_cart')
            ->where('occurred_at', '>=', $since)
            ->orderByDesc('occurred_at')
            ->limit(max(50, $limit * 8))
            ->get(['id', 'event_name', 'occurred_at', 'page_url', 'visitor_id', 'session_id', 'revenue', 'properties', 'product_id']);

        if ($adds->isEmpty()) {
            return [];
        }

        $seenVisitors = [];
        $rows = [];

        foreach ($adds as $event) {
            $visitorKey = $event->visitor_id
                ? 'v:' . $event->visitor_id
                : ($event->session_id ? 's:' . $event->session_id : 'e:' . $event->id);

            if (isset($seenVisitors[$visitorKey])) {
                continue;
            }
            $seenVisitors[$visitorKey] = true;

            $orderedAfter = AnalyticsEvent::query()
                ->where('site_id', $siteId)
                ->where('event_name', 'order_placed')
                ->where('occurred_at', '>=', $event->occurred_at)
                ->when(
                    $event->visitor_id,
                    fn ($q) => $q->where('visitor_id', $event->visitor_id),
                    fn ($q) => $event->session_id
                        ? $q->where('session_id', $event->session_id)
                        : $q->whereRaw('1 = 0')
                )
                ->exists();

            if ($orderedAfter) {
                continue;
            }

            $row = $this->mapAbandonRow($event);
            $row['event'] = 'cart_abandoned';
            $row['id'] = 'cart-' . $event->id;
            $rows[] = $row;

            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAbandonRow(AnalyticsEvent $e): array
    {
        $props = is_array($e->properties) ? $e->properties : (json_decode($e->properties ?? '{}', true) ?: []);
        $userId = $props['user_id'] ?? null;

        if (!$userId && $e->visitor_id && AnalyticsSchema::hasTable('analytics_visitors')) {
            $userId = DB::table('analytics_visitors')->where('id', $e->visitor_id)->value('user_id');
        }

        return [
            'id' => $e->id,
            'event' => $e->event_name,
            'occurred_at' => $e->occurred_at?->toIso8601String(),
            'page_url' => $e->page_url,
            'user_id' => $userId ? (int) $userId : null,
            'visitor_id' => $e->visitor_id,
            'value' => (float) ($e->revenue ?: ($props['cart_total'] ?? $props['value'] ?? 0)),
            'email' => $props['email'] ?? null,
            'product_id' => $e->product_id ?? ($props['product_id'] ?? null),
        ];
    }

    private function estimateRecoverableValue(int $siteId, string $from, string $to): float
    {
        if (!AnalyticsSchema::hasTable('analytics_events')) {
            return 0;
        }

        $tz = config('app.timezone', 'UTC');
        $sum = AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->where('event_name', 'checkout_abandoned')
            ->whereBetween('occurred_at', [
                Carbon::parse($from, $tz)->startOfDay(),
                Carbon::parse($to, $tz)->endOfDay(),
            ])
            ->sum('revenue');

        return round((float) $sum, 2);
    }

    private function attributionFromSessions(int $siteId, string $from, string $to): array
    {
        $sessions = $this->dashboard->sources($siteId, $from, $to);
        $orderRevenueBySource = $this->orderRevenueBySessionSource($siteId, $from, $to);

        return collect($sessions)->map(function ($row) use ($orderRevenueBySource) {
            $source = $row['source'] ?: 'direct';

            return [
                'source' => $source,
                'sessions' => (int) ($row['sessions'] ?? 0),
                'revenue' => (float) ($orderRevenueBySource[$source] ?? 0),
                'orders' => (int) ($orderRevenueBySource[$source . '__orders'] ?? 0),
                'touches' => (int) ($row['sessions'] ?? 0),
                'spend' => 0.0,
                'roas' => null,
            ];
        })->values()->all();
    }

    private function orderRevenueBySessionSource(int $siteId, string $from, string $to): array
    {
        if (!AnalyticsSchema::hasTable('analytics_events') || !AnalyticsSchema::hasTable('analytics_sessions')) {
            return [];
        }

        $tz = config('app.timezone', 'UTC');
        // Group by raw column for MySQL ONLY_FULL_GROUP_BY, normalize empty → direct in PHP.
        $rows = DB::table('analytics_events as e')
            ->join('analytics_sessions as s', 's.id', '=', 'e.session_id')
            ->where('e.site_id', $siteId)
            ->whereIn('e.event_name', ['order_placed', 'order_confirmed'])
            ->whereBetween('e.occurred_at', [
                Carbon::parse($from, $tz)->startOfDay(),
                Carbon::parse($to, $tz)->endOfDay(),
            ])
            ->select(
                's.source',
                DB::raw('SUM(COALESCE(e.revenue, 0)) as revenue'),
                DB::raw('COUNT(*) as orders')
            )
            ->groupBy('s.source')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $source = trim((string) ($row->source ?? '')) !== '' ? (string) $row->source : 'direct';
            $out[$source] = ($out[$source] ?? 0) + (float) $row->revenue;
            $out[$source . '__orders'] = ($out[$source . '__orders'] ?? 0) + (int) $row->orders;
        }

        return $out;
    }

    private function countEvents(int $siteId, string $name, string $from, string $to): int
    {
        if (!AnalyticsSchema::hasTable('analytics_events')) {
            return 0;
        }
        $tz = config('app.timezone', 'UTC');

        return (int) AnalyticsEvent::query()
            ->where('site_id', $siteId)
            ->where('event_name', $name)
            ->whereBetween('occurred_at', [
                Carbon::parse($from, $tz)->startOfDay(),
                Carbon::parse($to, $tz)->endOfDay(),
            ])
            ->count();
    }

    /**
     * Ad → Landing → Cart → Abandon → Order funnel (campaign / ad content level).
     *
     * Uses first-party analytics_sessions + analytics_events. utm_content maps to "ad"
     * when Meta ads are tagged. No raw emails / phones in the payload.
     *
     * @return array<string, mixed>
     */
    /**
     * Ads-only funnel: sessions must match Hub marketing_campaigns.utm_campaign.
     * Organic site / FB-IG referrer traffic is excluded.
     */
    public function adFunnelReport(
        int $siteId,
        string $from,
        string $to,
        ?string $campaignFilter = null,
        ?string $contentFilter = null,
        int $journeyLimit = 40
    ): array {
        $emptyPayload = [
            'from' => $from,
            'to' => $to,
            'kpis' => $this->emptyAdFunnelKpis(),
            'steps' => $this->emptyAdFunnelSteps(),
            'campaigns' => [],
            'ads' => [],
            'journeys' => [],
            'hub_campaigns' => [],
            'message' => null,
            'filters' => ['campaign' => null, 'content' => null],
        ];

        if (! AnalyticsSchema::hasTable('analytics_sessions') || ! AnalyticsSchema::hasTable('analytics_events')) {
            $emptyPayload['message'] = 'Analytics tables are not installed yet.';

            return $emptyPayload;
        }

        $tz = config('app.timezone', 'UTC');
        try {
            $fromAt = Carbon::parse($from, $tz)->startOfDay();
            $toAt = Carbon::parse($to, $tz)->endOfDay();
        } catch (\Throwable) {
            $fromAt = now($tz)->subDays(29)->startOfDay();
            $toAt = now($tz)->endOfDay();
            $from = $fromAt->toDateString();
            $to = $toAt->toDateString();
        }

        if ($fromAt->gt($toAt)) {
            [$fromAt, $toAt] = [$toAt->copy()->startOfDay(), $fromAt->copy()->endOfDay()];
            $from = $fromAt->toDateString();
            $to = $toAt->toDateString();
        }

        if ($fromAt->diffInDays($toAt) > 90) {
            $fromAt = $toAt->copy()->subDays(90)->startOfDay();
            $from = $fromAt->toDateString();
        }

        $emptyPayload['from'] = $from;
        $emptyPayload['to'] = $to;

        // Only Hub campaigns (ads pushed/created in Campaign Hub).
        $hubCampaigns = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('marketing_campaigns')) {
            $hubCampaigns = DB::table('marketing_campaigns')
                ->whereNotNull('utm_campaign')
                ->where('utm_campaign', '!=', '')
                ->orderByDesc('id')
                ->get(['id', 'name', 'utm_campaign', 'utm_source', 'utm_medium', 'channel'])
                ->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'name' => (string) $r->name,
                    'utm_campaign' => (string) $r->utm_campaign,
                    'utm_source' => (string) ($r->utm_source ?? ''),
                    'utm_medium' => (string) ($r->utm_medium ?? ''),
                    'channel' => (string) ($r->channel ?? ''),
                ])
                ->values()
                ->all();
        }

        $hubSlugs = array_values(array_unique(array_filter(array_column($hubCampaigns, 'utm_campaign'))));
        $campaignNames = [];
        foreach ($hubCampaigns as $hc) {
            $campaignNames[$hc['utm_campaign']] = $hc['name'];
        }

        if ($hubSlugs === []) {
            $emptyPayload['message'] = 'No Hub campaigns with UTM tags yet. Create / push Meta ads first — funnel only counts Hub ad traffic.';
            $emptyPayload['hub_campaigns'] = [];

            return $emptyPayload;
        }

        $campaignFilter = $this->sanitizeUtmToken($campaignFilter);
        // Allow filtering default creatives (empty utm_content).
        $contentIsDefault = is_string($contentFilter)
            && in_array(strtolower(trim($contentFilter)), ['(default ad)', 'default', '__default__'], true);
        $contentFilter = $contentIsDefault ? null : $this->sanitizeUtmToken($contentFilter);
        if ($campaignFilter !== null && ! in_array($campaignFilter, $hubSlugs, true)) {
            $campaignFilter = null;
        }
        $journeyLimit = max(10, min(100, $journeyLimit));

        $viewEvents = ['product_viewed', 'ViewContent', 'page_view', 'PageView'];
        $cartEvents = ['add_to_cart', 'AddToCart'];
        $checkoutEvents = ['checkout_started', 'InitiateCheckout'];
        $abandonEvents = ['checkout_abandoned', 'cart_abandoned'];
        $orderEvents = ['order_placed', 'order_confirmed', 'Purchase'];

        $sessionQuery = DB::table('analytics_sessions as s')
            ->where('s.site_id', $siteId)
            ->whereBetween('s.started_at', [$fromAt, $toAt])
            // Hard ads-only gate: must match a Hub utm_campaign (excludes organic site / FB referrer).
            ->whereIn('s.campaign', $hubSlugs);

        if ($campaignFilter !== null) {
            $sessionQuery->where('s.campaign', $campaignFilter);
        }
        if ($contentIsDefault) {
            $sessionQuery->where(function ($q) {
                $q->whereNull('s.content')->orWhere('s.content', '=', '');
            });
        } elseif ($contentFilter !== null) {
            $sessionQuery->where('s.content', $contentFilter);
        }

        // Revenue: prefer order_placed only so order_confirmed does not double-count the same purchase.
        $metricSelect = "
            COUNT(DISTINCT s.id) as landed,
            COUNT(DISTINCT CASE WHEN e.event_name IN (".$this->sqlInList($viewEvents).") THEN s.id END) as viewed,
            COUNT(DISTINCT CASE WHEN e.event_name IN (".$this->sqlInList($cartEvents).") THEN s.id END) as carted,
            COUNT(DISTINCT CASE WHEN e.event_name IN (".$this->sqlInList($checkoutEvents).") THEN s.id END) as checkout,
            COUNT(DISTINCT CASE WHEN e.event_name IN (".$this->sqlInList($abandonEvents).") THEN s.id END) as abandoned_explicit,
            COUNT(DISTINCT CASE WHEN e.event_name IN (".$this->sqlInList($orderEvents).") THEN s.id END) as ordered,
            COALESCE(SUM(CASE WHEN e.event_name IN ('order_placed','Purchase') THEN COALESCE(e.revenue, 0) ELSE 0 END), 0) as revenue
        ";

        $joinEvents = function ($join) use ($siteId) {
            $join->on('e.session_id', '=', 's.id')
                ->where('e.site_id', '=', $siteId);
        };

        // Uncapped KPI totals for the filtered ads-only universe.
        $kpiRow = (clone $sessionQuery)
            ->leftJoin('analytics_events as e', $joinEvents)
            ->selectRaw($metricSelect)
            ->first();

        $totals = $this->normalizeFunnelMetrics($kpiRow);
        $steps = $this->buildFunnelSteps($totals);

        // Campaign-wise rollup.
        $campaignAgg = (clone $sessionQuery)
            ->leftJoin('analytics_events as e', $joinEvents)
            ->groupBy('s.campaign')
            ->selectRaw('s.campaign as campaign_raw, '.$metricSelect)
            ->orderByDesc('landed')
            ->get();

        $campaignRows = $campaignAgg->map(function ($row) use ($campaignNames) {
            $campaign = filled($row->campaign_raw) ? (string) $row->campaign_raw : '(none)';
            $metrics = $this->normalizeFunnelMetrics($row);

            return [
                'campaign' => $campaign,
                'campaign_name' => $campaignNames[$campaign] ?? null,
                'label' => $campaignNames[$campaign] ?? $campaign,
                ...$metrics,
            ];
        })->values()->all();

        // Ad-wise rollup (utm_campaign + utm_content / product creative).
        $adAgg = (clone $sessionQuery)
            ->leftJoin('analytics_events as e', $joinEvents)
            ->groupBy('s.campaign', 's.content')
            ->selectRaw('s.campaign as campaign_raw, s.content as content_raw, '.$metricSelect)
            ->orderByDesc('landed')
            ->limit(200)
            ->get();

        $adRows = $adAgg->map(function ($row) use ($campaignNames) {
            $campaign = filled($row->campaign_raw) ? (string) $row->campaign_raw : '(none)';
            $content = filled($row->content_raw) ? (string) $row->content_raw : '(default ad)';
            $metrics = $this->normalizeFunnelMetrics($row);

            return [
                'campaign' => $campaign,
                'campaign_name' => $campaignNames[$campaign] ?? null,
                'content' => $content,
                'ad_label' => $this->adFunnelLabel($campaign, $content, $campaignNames[$campaign] ?? null),
                ...$metrics,
            ];
        })->values()->all();

        // Nest ads under campaigns for UI drill-down.
        $adsByCampaign = collect($adRows)->groupBy('campaign');
        foreach ($campaignRows as &$cRow) {
            $cRow['ads'] = $adsByCampaign->get($cRow['campaign'], collect())->values()->all();
            $cRow['ad_count'] = count($cRow['ads']);
        }
        unset($cRow);

        $journeys = AnalyticsSchema::hasTable('analytics_visitors')
            ? $this->adFunnelJourneys(
                $siteId,
                $fromAt,
                $toAt,
                $hubSlugs,
                $campaignFilter,
                $contentFilter,
                $contentIsDefault,
                $journeyLimit,
                $viewEvents,
                $cartEvents,
                $checkoutEvents,
                $abandonEvents,
                $orderEvents,
                $campaignNames
            )
            : [];

        return [
            'from' => $from,
            'to' => $to,
            'filters' => [
                'campaign' => $campaignFilter,
                'content' => $contentIsDefault ? '(default ad)' : $contentFilter,
            ],
            'hub_campaigns' => $hubCampaigns,
            'kpis' => $totals,
            'steps' => $steps,
            'campaigns' => $campaignRows,
            'ads' => $adRows,
            'journeys' => $journeys,
            'message' => $adRows === []
                ? 'No Hub ad sessions in this range. Funnel only counts traffic from your Campaign Hub UTM links (not organic site traffic).'
                : null,
        ];
    }

    /**
     * @param  list<string>  $hubSlugs
     * @param  list<string>  $viewEvents
     * @param  list<string>  $cartEvents
     * @param  list<string>  $checkoutEvents
     * @param  list<string>  $abandonEvents
     * @param  list<string>  $orderEvents
     * @param  array<string, string>  $campaignNames
     * @return list<array<string, mixed>>
     */
    private function adFunnelJourneys(
        int $siteId,
        Carbon $fromAt,
        Carbon $toAt,
        array $hubSlugs,
        ?string $campaignFilter,
        ?string $contentFilter,
        bool $contentIsDefault,
        int $limit,
        array $viewEvents,
        array $cartEvents,
        array $checkoutEvents,
        array $abandonEvents,
        array $orderEvents,
        array $campaignNames
    ): array {
        $q = DB::table('analytics_sessions as s')
            ->leftJoin('analytics_visitors as v', 'v.id', '=', 's.visitor_id')
            ->leftJoin('analytics_events as e', function ($join) use ($siteId) {
                $join->on('e.session_id', '=', 's.id')
                    ->where('e.site_id', '=', $siteId);
            })
            ->where('s.site_id', $siteId)
            ->whereBetween('s.started_at', [$fromAt, $toAt])
            ->whereIn('s.campaign', $hubSlugs);

        if ($campaignFilter !== null) {
            $q->where('s.campaign', $campaignFilter);
        }
        if ($contentIsDefault) {
            $q->where(function ($inner) {
                $inner->whereNull('s.content')->orWhere('s.content', '=', '');
            });
        } elseif ($contentFilter !== null) {
            $q->where('s.content', $contentFilter);
        }

        $rows = $q->groupBy('s.id', 's.session_uuid', 's.landing_page', 's.source', 's.medium', 's.campaign', 's.content', 's.started_at', 'v.visitor_uuid')
            ->selectRaw("
                s.id as session_id,
                s.session_uuid,
                s.landing_page,
                s.source,
                s.medium,
                s.campaign,
                s.content,
                s.started_at,
                v.visitor_uuid,
                MAX(CASE WHEN e.event_name IN (".$this->sqlInList($viewEvents).") THEN 1 ELSE 0 END) as has_view,
                MAX(CASE WHEN e.event_name IN (".$this->sqlInList($cartEvents).") THEN 1 ELSE 0 END) as has_cart,
                MAX(CASE WHEN e.event_name IN (".$this->sqlInList($checkoutEvents).") THEN 1 ELSE 0 END) as has_checkout,
                MAX(CASE WHEN e.event_name IN (".$this->sqlInList($abandonEvents).") THEN 1 ELSE 0 END) as has_abandon,
                MAX(CASE WHEN e.event_name IN (".$this->sqlInList($orderEvents).") THEN 1 ELSE 0 END) as has_order,
                COALESCE(MAX(CASE WHEN e.event_name IN ('order_placed','Purchase') THEN COALESCE(e.revenue, 0) END), 0) as revenue
            ")
            ->orderByDesc('s.started_at')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row) use ($campaignNames) {
            $hasOrder = (int) $row->has_order === 1;
            $hasCart = (int) $row->has_cart === 1;
            $hasCheckout = (int) $row->has_checkout === 1;
            $hasAbandon = (int) $row->has_abandon === 1 || (($hasCart || $hasCheckout) && ! $hasOrder);
            $hasView = (int) $row->has_view === 1;

            $stage = 'landed';
            if ($hasOrder) {
                $stage = 'ordered';
            } elseif ($hasAbandon) {
                $stage = 'abandoned';
            } elseif ($hasCheckout) {
                $stage = 'checkout';
            } elseif ($hasCart) {
                $stage = 'carted';
            } elseif ($hasView) {
                $stage = 'viewed';
            }

            $campaign = (string) ($row->campaign ?: '(none)');
            $content = (string) ($row->content ?: '(default ad)');

            return [
                'visitor' => $this->maskVisitorId((string) ($row->visitor_uuid ?? '')),
                'session' => $this->maskSessionId((string) ($row->session_uuid ?? '')),
                'started_at' => $row->started_at
                    ? Carbon::parse($row->started_at)->toDateTimeString()
                    : null,
                'source' => (string) ($row->source ?: '(direct)'),
                'medium' => (string) ($row->medium ?: '(none)'),
                'campaign' => $campaign,
                'campaign_name' => $campaignNames[$campaign] ?? null,
                'content' => $content,
                'ad_label' => $this->adFunnelLabel($campaign, $content, $campaignNames[$campaign] ?? null),
                'landing_path' => $this->safeLandingPath((string) ($row->landing_page ?? '')),
                'stage' => $stage,
                'stage_label' => $this->adFunnelStageLabel($stage),
                'path' => [
                    'landed' => true,
                    'viewed' => $hasView || $hasCart || $hasCheckout || $hasOrder,
                    'carted' => $hasCart || $hasCheckout || $hasOrder,
                    'checkout' => $hasCheckout || $hasOrder,
                    'abandoned' => $hasAbandon && ! $hasOrder,
                    'ordered' => $hasOrder,
                ],
                'revenue' => $hasOrder ? round((float) $row->revenue, 2) : 0.0,
            ];
        })->values()->all();
    }

    /** @return array{landed:int,viewed:int,carted:int,checkout:int,abandoned:int,ordered:int,revenue:float,conv_land_to_order:float,abandon_rate:float} */
    private function emptyAdFunnelKpis(): array
    {
        return [
            'landed' => 0,
            'viewed' => 0,
            'carted' => 0,
            'checkout' => 0,
            'abandoned' => 0,
            'ordered' => 0,
            'revenue' => 0.0,
            'conv_land_to_order' => 0.0,
            'abandon_rate' => 0.0,
        ];
    }

    /** @return list<array{key:string,label:string,count:int,pct_of_landed:float}> */
    private function emptyAdFunnelSteps(): array
    {
        return [
            ['key' => 'landed', 'label' => 'Ad → Landing', 'count' => 0, 'pct_of_landed' => 0.0],
            ['key' => 'viewed', 'label' => 'Product view', 'count' => 0, 'pct_of_landed' => 0.0],
            ['key' => 'carted', 'label' => 'Add to cart', 'count' => 0, 'pct_of_landed' => 0.0],
            ['key' => 'checkout', 'label' => 'Checkout', 'count' => 0, 'pct_of_landed' => 0.0],
            ['key' => 'abandoned', 'label' => 'Abandoned', 'count' => 0, 'pct_of_landed' => 0.0],
            ['key' => 'ordered', 'label' => 'Ordered', 'count' => 0, 'pct_of_landed' => 0.0],
        ];
    }

    /**
     * @param  object|null  $row
     * @return array{landed:int,viewed:int,carted:int,checkout:int,abandoned:int,ordered:int,revenue:float,conv_land_to_order:float,abandon_rate:float}
     */
    private function normalizeFunnelMetrics(?object $row): array
    {
        $landed = (int) ($row->landed ?? 0);
        $viewed = (int) ($row->viewed ?? 0);
        $carted = (int) ($row->carted ?? 0);
        $checkout = (int) ($row->checkout ?? 0);
        $ordered = (int) ($row->ordered ?? 0);
        $abandonedExplicit = (int) ($row->abandoned_explicit ?? 0);
        $abandonedInferred = max(0, max($carted, $checkout) - $ordered);
        $abandoned = max($abandonedExplicit, $abandonedInferred);
        $revenue = round((float) ($row->revenue ?? 0), 2);

        return [
            'landed' => $landed,
            'viewed' => $viewed,
            'carted' => $carted,
            'checkout' => $checkout,
            'abandoned' => $abandoned,
            'ordered' => $ordered,
            'revenue' => $revenue,
            'conv_land_to_order' => $landed > 0 ? round(($ordered / $landed) * 100, 1) : 0.0,
            'conv_cart_to_order' => $carted > 0 ? round(($ordered / $carted) * 100, 1) : 0.0,
            'abandon_rate' => max($carted, $checkout) > 0
                ? round(($abandoned / max(1, max($carted, $checkout))) * 100, 1)
                : 0.0,
        ];
    }

    /**
     * @param  array{landed:int,viewed:int,carted:int,checkout:int,abandoned:int,ordered:int}  $totals
     * @return list<array{key:string,label:string,count:int,pct_of_landed:float}>
     */
    private function buildFunnelSteps(array $totals): array
    {
        $steps = [
            ['key' => 'landed', 'label' => 'Ad → Landing', 'count' => $totals['landed']],
            ['key' => 'viewed', 'label' => 'Product view', 'count' => $totals['viewed']],
            ['key' => 'carted', 'label' => 'Add to cart', 'count' => $totals['carted']],
            ['key' => 'checkout', 'label' => 'Checkout', 'count' => $totals['checkout']],
            ['key' => 'abandoned', 'label' => 'Abandoned', 'count' => $totals['abandoned']],
            ['key' => 'ordered', 'label' => 'Ordered', 'count' => $totals['ordered']],
        ];
        $base = max(1, $totals['landed']);
        foreach ($steps as &$step) {
            $step['pct_of_landed'] = round(($step['count'] / $base) * 100, 1);
        }
        unset($step);

        return $steps;
    }

    /** @param  list<string>  $values */
    private function sqlInList(array $values): string
    {
        return collect($values)
            ->map(fn ($v) => "'".str_replace("'", "''", (string) $v)."'")
            ->implode(', ');
    }

    private function sanitizeUtmToken(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > 120) {
            return null;
        }
        // Allow common UTM characters only.
        if (! preg_match('/^[A-Za-z0-9 _.\-\/|:+]+$/', $value)) {
            return null;
        }

        return $value;
    }

    private function adFunnelLabel(string $campaign, string $content, ?string $campaignName): string
    {
        $camp = $campaignName ?: ($campaign !== '(none)' ? $campaign : 'Untitled campaign');
        $ad = $content !== '' && $content !== '(default ad)' ? $content : 'Default creative';

        return $camp.' · '.$ad;
    }

    private function adFunnelStageLabel(string $stage): string
    {
        return match ($stage) {
            'ordered' => 'Ordered',
            'abandoned' => 'Abandoned',
            'checkout' => 'Checkout started',
            'carted' => 'Added to cart',
            'viewed' => 'Viewed product',
            default => 'Landed',
        };
    }

    private function maskVisitorId(string $uuid): string
    {
        $uuid = trim($uuid);
        if ($uuid === '') {
            return 'anon';
        }
        if (strlen($uuid) <= 10) {
            return $uuid;
        }

        return substr($uuid, 0, 8).'…';
    }

    private function maskSessionId(string $uuid): string
    {
        return $this->maskVisitorId($uuid);
    }

    private function safeLandingPath(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '/';
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            $path = '/';
        }
        // Drop query string (may contain emails / click ids) from admin display.
        return Str::limit($path, 120, '…');
    }

    private function normalizeSegmentSlug(string $label): string
    {
        $l = strtolower($label);
        if (str_contains($l, 'champion') || str_contains($l, 'vip')) {
            return 'vip';
        }
        if (str_contains($l, 'loyal')) {
            return 'loyal';
        }
        if (str_contains($l, 'promising') || str_contains($l, 'potential')) {
            return 'promising';
        }
        if (str_contains($l, 'risk') || str_contains($l, 'about to sleep')) {
            return 'at_risk';
        }
        if (str_contains($l, 'hibernat') || str_contains($l, 'lost')) {
            return 'hibernating';
        }
        if (str_contains($l, 'new') || str_contains($l, 'recent')) {
            return 'new';
        }

        return Str::slug($label) ?: 'other';
    }

    private function segmentLabel(string $slug): string
    {
        return match ($slug) {
            'vip' => 'VIP / Champions',
            'loyal' => 'Loyal',
            'promising' => 'Promising',
            'at_risk' => 'At risk',
            'hibernating' => 'Hibernating',
            'new' => 'New',
            default => ucfirst(str_replace('_', ' ', $slug)),
        };
    }

    private function segmentDescription(string $slug): string
    {
        return match ($slug) {
            'vip' => 'High spend, frequent buyers — treat like Shopify VIP',
            'loyal' => 'Repeat purchasers with strong engagement',
            'promising' => 'Growing order frequency or spend',
            'at_risk' => 'Were active, now cooling off — win-back priority',
            'hibernating' => 'Long inactive — re-engagement campaigns',
            'new' => 'Recently acquired customers',
            default => 'Other RFM bucket',
        };
    }
}
