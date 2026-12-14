<?php

namespace App\Services;

use App\Models\MarketingAdInsightDaily;
use App\Models\MarketingAdVerdict;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignAdset;
use Dipokhalder\Settings\Facades\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Classifies ads from ORIGINAL synced Meta insight rows only (never estimates).
 * Never auto-pauses or auto-scales — only writes recommendations; admin must Approve.
 */
class WinningAdDetectionService
{
    public function __construct(
        protected MetaAdInsightsSyncService $insightsSync,
        protected MarketingCampaignService $campaigns,
    ) {
    }

    /**
     * Live Meta pull → upsert → recompute verdicts.
     *
     * @return array{ok:bool,message:string,sync?:array,detection?:array,board?:array}
     */
    public function refreshAndDetect(?string $from = null, ?string $to = null, string $window = '7d'): array
    {
        if (!Schema::hasTable('marketing_ad_insight_dailies') || !Schema::hasTable('marketing_ad_verdicts')) {
            return [
                'ok' => false,
                'needs_migrate' => true,
                'message' => 'Winning Ads tables missing. On server run: php artisan migrate --force',
                'stale' => true,
                'board' => $this->board($window, true),
            ];
        }

        $sync = $this->insightsSync->syncLive($from, $to);
        if (!($sync['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $sync['message'] ?? 'Live Meta Insights sync failed.',
                'sync' => $sync,
                'stale' => true,
                'board' => $this->board($window, true),
            ];
        }

        $detection = $this->computeVerdicts($window, $sync['synced_at'] ?? null);

        return [
            'ok' => true,
            'message' => 'Live Meta Insights synced, then winning-ad detection updated.',
            'sync' => $sync,
            'detection' => $detection,
            'stale' => false,
            'board' => $this->board($window, false),
        ];
    }

    /**
     * @return array{ok:bool,message:string,computed:int,window:string,synced_at:?string}
     */
    public function computeVerdicts(string $window = '7d', ?string $syncedAtIso = null): array
    {
        $days = $this->windowDays($window);
        $to = Carbon::today();
        $from = $to->copy()->subDays($days - 1);
        $thresholds = $this->thresholds();

        $syncedAt = $syncedAtIso
            ? Carbon::parse($syncedAtIso)
            : ($this->lastSyncedAt() ?: now());

        $rows = MarketingAdInsightDaily::query()
            ->whereBetween('insight_date', [$from->toDateString(), $to->toDateString()])
            ->get();

        if ($rows->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'No synced ad insight rows in window. Run live Refresh & Detect first.',
                'computed' => 0,
                'window' => $window,
                'synced_at' => $syncedAt?->toIso8601String(),
            ];
        }

        $grouped = $rows->groupBy('meta_ad_id');
        $accountMedianRoas = $this->median(
            $grouped->map(function (Collection $adRows) {
                $spend = (float) $adRows->sum('spend');
                $value = (float) $adRows->sum('purchase_value');

                // Ignore zero-value purchases (ROAS unknown, not truly 0x).
                return ($spend > 0 && $value > 0) ? ($value / $spend) : null;
            })->filter(fn ($v) => $v !== null)->values()->all()
        );

        $recentFrom = $to->copy()->subDays(2)->toDateString();
        $priorFrom = $to->copy()->subDays(min($days, 9))->toDateString();
        $priorTo = $to->copy()->subDays(3)->toDateString();

        $computed = 0;
        foreach ($grouped as $metaAdId => $adRows) {
            /** @var Collection<int, MarketingAdInsightDaily> $adRows */
            $spend = round((float) $adRows->sum('spend'), 4);
            $impressions = (int) $adRows->sum('impressions');
            $clicks = (int) $adRows->sum('clicks');
            $purchases = (int) $adRows->sum('purchases');
            $purchaseValue = round((float) $adRows->sum('purchase_value'), 4);
            $storeRevenue = $adRows->sum(fn ($r) => (float) ($r->store_revenue ?? 0));
            $storeOrders = (int) $adRows->sum(fn ($r) => (int) ($r->store_orders ?? 0));

            // Prefer summed Meta purchase value; if purchases exist without value, ROAS is unknown (null) not 0.00x.
            if ($spend > 0 && $purchaseValue > 0) {
                $metaRoas = round($purchaseValue / $spend, 4);
            } elseif ($spend > 0 && $purchases > 0 && $purchaseValue <= 0) {
                $metaRoas = null;
            } elseif ($spend > 0) {
                $metaRoas = 0.0;
            } else {
                $metaRoas = null;
            }
            $metaCpa = $purchases > 0 ? round($spend / $purchases, 4) : null;
            $storeRoas = $spend > 0 && $storeRevenue > 0 ? round($storeRevenue / $spend, 4) : null;
            $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 6) : null;
            $freq = $adRows->avg(fn ($r) => $r->frequency !== null ? (float) $r->frequency : null);

            $first = $adRows->sortBy('insight_date')->first();
            $daysActive = max(1, $adRows->pluck('insight_date')->unique()->count());

            $recent = $adRows->filter(fn ($r) => $r->insight_date->toDateString() >= $recentFrom);
            $prior = $adRows->filter(function ($r) use ($priorFrom, $priorTo) {
                $d = $r->insight_date->toDateString();

                return $d >= $priorFrom && $d <= $priorTo;
            });

            $recentCtr = $this->ctrOf($recent);
            $priorCtr = $this->ctrOf($prior);
            $recentCpa = $this->cpaOf($recent);
            $priorCpa = $this->cpaOf($prior);
            $recentFreq = $recent->avg(fn ($r) => $r->frequency !== null ? (float) $r->frequency : null);
            $priorFreq = $prior->avg(fn ($r) => $r->frequency !== null ? (float) $r->frequency : null);

            [$status, $confidence, $reasons, $recommendation, $scores] = $this->classify(
                $spend,
                $impressions,
                $purchases,
                $metaRoas,
                $metaCpa,
                $accountMedianRoas,
                $daysActive,
                $recentCtr,
                $priorCtr,
                $recentCpa,
                $priorCpa,
                $recentFreq,
                $priorFreq,
                $thresholds
            );

            $existing = MarketingAdVerdict::query()
                ->where('meta_ad_id', (string) $metaAdId)
                ->where('window', $window)
                ->first();

            $recStatus = 'open';
            if ($existing
                && $existing->recommendation_status === 'dismissed'
                && $existing->status === $status
                && $existing->recommendation === $recommendation
            ) {
                $recStatus = 'dismissed';
            }

            MarketingAdVerdict::query()->updateOrCreate(
                [
                    'meta_ad_id' => (string) $metaAdId,
                    'window' => $window,
                ],
                [
                    'meta_ad_name' => (string) ($first->meta_ad_name ?? ''),
                    'meta_adset_id' => $first->meta_adset_id,
                    'meta_campaign_id' => $first->meta_campaign_id,
                    'marketing_campaign_id' => $first->marketing_campaign_id,
                    'marketing_campaign_adset_id' => $first->marketing_campaign_adset_id,
                    'status' => $status,
                    'confidence' => $confidence,
                    'spend' => $spend,
                    'impressions' => $impressions,
                    'clicks' => $clicks,
                    'purchases' => $purchases,
                    'purchase_value' => $purchaseValue,
                    'meta_roas' => $metaRoas,
                    'meta_cpa' => $metaCpa,
                    'store_roas' => $storeRoas,
                    'ctr' => $ctr,
                    'frequency' => $freq !== null ? round((float) $freq, 4) : null,
                    'account_median_roas' => $accountMedianRoas,
                    'reasons' => $reasons,
                    'scores' => array_merge($scores, [
                        'store_orders' => $storeOrders,
                        'store_revenue' => round((float) $storeRevenue, 2),
                        'days_active' => $daysActive,
                    ]),
                    'recommendation' => $recommendation,
                    'recommendation_status' => in_array($recommendation, [
                        MarketingAdVerdict::REC_PAUSE,
                        MarketingAdVerdict::REC_SCALE,
                        MarketingAdVerdict::REC_REFRESH,
                    ], true) ? $recStatus : 'open',
                    'synced_at' => $syncedAt,
                    'computed_at' => now(),
                ]
            );
            $computed++;
        }

        return [
            'ok' => true,
            'message' => "Computed {$computed} ad verdict(s) for {$window}.",
            'computed' => $computed,
            'window' => $window,
            'synced_at' => $syncedAt?->toIso8601String(),
            'account_median_roas' => $accountMedianRoas,
        ];
    }

    /**
     * @return array{ok:bool,stale:bool,synced_at:?string,window:string,summary:array,ads:list<array>,recommendations:list<array>}
     */
    public function board(string $window = '7d', ?bool $forceStale = null): array
    {
        if (!Schema::hasTable('marketing_ad_verdicts') || !Schema::hasTable('marketing_ad_insight_dailies')) {
            return [
                'ok' => false,
                'needs_migrate' => true,
                'stale' => true,
                'synced_at' => null,
                'window' => $window,
                'summary' => [
                    'winner' => 0,
                    'loser' => 0,
                    'fatigued' => 0,
                    'average' => 0,
                    'testing' => 0,
                    'total' => 0,
                ],
                'ads' => [],
                'recommendations' => [],
                'thresholds' => $this->thresholds(),
                'labels' => [
                    'meta_roas' => 'Meta purchase ROAS (Ads Manager)',
                    'store_roas' => 'Store UTM ROAS (Hub attribution)',
                    'pipeline' => 'Run: php artisan migrate --force',
                ],
                'message' => 'Winning Ads tables missing. Run: php artisan migrate --force',
            ];
        }

        $syncedAt = $this->lastSyncedAt();
        $stale = $forceStale;
        if ($stale === null) {
            $stale = !$syncedAt || $syncedAt->lt(now()->subHours(6));
        }

        $verdicts = MarketingAdVerdict::query()
            ->with(['campaign:id,name', 'adset:id,name'])
            ->where('window', $window)
            ->orderByRaw("CASE status WHEN 'winner' THEN 1 WHEN 'fatigued' THEN 2 WHEN 'average' THEN 3 WHEN 'testing' THEN 4 WHEN 'loser' THEN 5 ELSE 6 END")
            ->orderByDesc('spend')
            ->get();

        $summary = [
            'winner' => $verdicts->where('status', 'winner')->count(),
            'loser' => $verdicts->where('status', 'loser')->count(),
            'fatigued' => $verdicts->where('status', 'fatigued')->count(),
            'average' => $verdicts->where('status', 'average')->count(),
            'testing' => $verdicts->where('status', 'testing')->count(),
            'total' => $verdicts->count(),
        ];

        $ads = $verdicts->map(fn (MarketingAdVerdict $v) => $this->serializeVerdict($v))->values()->all();

        $recommendations = $verdicts
            ->filter(fn (MarketingAdVerdict $v) => $v->recommendation_status === 'open'
                && in_array($v->recommendation, [
                    MarketingAdVerdict::REC_PAUSE,
                    MarketingAdVerdict::REC_SCALE,
                    MarketingAdVerdict::REC_REFRESH,
                ], true))
            ->map(fn (MarketingAdVerdict $v) => $this->serializeVerdict($v))
            ->values()
            ->all();

        return [
            'ok' => true,
            'stale' => (bool) $stale,
            'synced_at' => $syncedAt?->toIso8601String(),
            'window' => $window,
            'summary' => $summary,
            'ads' => $ads,
            'recommendations' => $recommendations,
            'thresholds' => $this->thresholds(),
            'labels' => [
                'meta_roas' => 'Meta purchase ROAS (Ads Manager)',
                'store_roas' => 'Store UTM ROAS (Hub attribution)',
                'pipeline' => 'Live Meta Insights → detect → recommend (admin Approve only; never auto-stop)',
            ],
        ];
    }

    /**
     * @return array{ok:bool,message:string,data?:array}
     */
    public function approveRecommendation(int $verdictId): array
    {
        $verdict = MarketingAdVerdict::query()->find($verdictId);
        if (!$verdict) {
            return ['ok' => false, 'message' => 'Recommendation not found.'];
        }

        if ($verdict->recommendation_status !== 'open') {
            return ['ok' => false, 'message' => 'Recommendation already ' . $verdict->recommendation_status . '.'];
        }

        $campaign = $verdict->marketing_campaign_id
            ? MarketingCampaign::query()->find($verdict->marketing_campaign_id)
            : null;
        $adset = $verdict->marketing_campaign_adset_id
            ? MarketingCampaignAdset::query()->find($verdict->marketing_campaign_adset_id)
            : null;

        if (!$campaign || !$adset) {
            return ['ok' => false, 'message' => 'Hub campaign/ad set link missing for this Meta ad.'];
        }

        $rec = (string) $verdict->recommendation;
        $result = ['ok' => false, 'message' => 'Unsupported recommendation.'];

        if ($rec === MarketingAdVerdict::REC_PAUSE) {
            $result = $this->campaigns->setMetaAdStatus($campaign, $adset, (string) $verdict->meta_ad_id, 'PAUSED');
        } elseif ($rec === MarketingAdVerdict::REC_SCALE) {
            $current = max(300.0, (float) ($adset->daily_budget ?: 0));
            $next = round($current * 1.2, 2);
            $result = $this->campaigns->updateAdsetPlan($campaign, $adset, [
                'daily_budget' => $next,
            ]);
            if (($result['ok'] ?? false) && !empty($adset->external_adset_id)) {
                $metaBudget = $this->pushMetaAdsetBudget((string) $adset->external_adset_id, $next);
                if (!($metaBudget['ok'] ?? false)) {
                    $result = [
                        'ok' => false,
                        'message' => 'Hub budget saved, but Meta budget push failed: ' . ($metaBudget['message'] ?? 'unknown'),
                        'hub' => $result,
                        'meta' => $metaBudget,
                    ];
                } else {
                    $result['message'] = "Scale approved: daily budget {$current} → {$next} (Hub + Meta).";
                    $result['daily_budget'] = $next;
                }
            } elseif ($result['ok'] ?? false) {
                $result['message'] = "Scale approved locally: daily budget {$current} → {$next} (ad set not on Meta yet).";
                $result['daily_budget'] = $next;
            }
        } elseif ($rec === MarketingAdVerdict::REC_REFRESH) {
            $result = [
                'ok' => true,
                'message' => 'Marked for creative refresh — open Plan / Push Ads to ship new creatives.',
            ];
        }

        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $result['message'] ?? 'Could not apply recommendation on Meta.',
                'data' => $result,
            ];
        }

        $verdict->update(['recommendation_status' => 'approved']);

        return [
            'ok' => true,
            'message' => $result['message'] ?? 'Recommendation approved.',
            'data' => [
                'verdict' => $this->serializeVerdict($verdict->fresh()),
                'action' => $result,
            ],
        ];
    }

    /**
     * Approve every open “pause” recommendation (weak / loser ads) in one click.
     *
     * @return array{ok:bool,message:string,approved:int,failed:int,errors:list<string>}
     */
    public function approveOpenPauseRecommendations(): array
    {
        $ids = MarketingAdVerdict::query()
            ->where('recommendation', MarketingAdVerdict::REC_PAUSE)
            ->where('recommendation_status', 'open')
            ->orderBy('id')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return [
                'ok' => true,
                'message' => 'No open pause recommendations.',
                'approved' => 0,
                'failed' => 0,
                'errors' => [],
            ];
        }

        $approved = 0;
        $failed = 0;
        $errors = [];
        foreach ($ids as $id) {
            $result = $this->approveRecommendation((int) $id);
            if ($result['ok'] ?? false) {
                $approved++;
            } else {
                $failed++;
                $errors[] = '#' . $id . ': ' . ($result['message'] ?? 'failed');
            }
        }

        $ok = $approved > 0 && $failed === 0;
        $message = $approved . ' ad(s) paused on Meta';
        if ($failed > 0) {
            $message .= ', ' . $failed . ' failed';
            $ok = $approved > 0;
        }
        $message .= '.';

        return [
            'ok' => $ok || ($approved === 0 && $failed === 0),
            'message' => $message,
            'approved' => $approved,
            'failed' => $failed,
            'errors' => array_slice($errors, 0, 8),
        ];
    }

    /**
     * @return array{ok:bool,message?:string}
     */
    private function pushMetaAdsetBudget(string $externalAdsetId, float $dailyBudgetMajor): array
    {
        $token = Settings::group('site')->get('site_meta_marketing_token')
            ?: Settings::group('site')->get('site_facebook_capi_token');
        if (!$token || $externalAdsetId === '') {
            return ['ok' => false, 'message' => 'Meta credentials or ad set id missing.'];
        }

        $minor = (int) round(max(0, $dailyBudgetMajor) * 100);
        $res = \Illuminate\Support\Facades\Http::timeout(18)->connectTimeout(6)
            ->asForm()
            ->post("https://graph.facebook.com/v21.0/{$externalAdsetId}", [
                'access_token' => $token,
                'daily_budget' => $minor,
            ]);

        if (!$res->successful()) {
            $error = $res->json('error') ?? [];
            $msg = is_array($error)
                ? implode(' — ', array_filter([
                    $error['error_user_msg'] ?? null,
                    $error['message'] ?? null,
                ]))
                : (string) $res->body();

            return ['ok' => false, 'message' => $msg ?: 'Meta budget update failed.'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function dismissRecommendation(int $verdictId): array
    {
        $verdict = MarketingAdVerdict::query()->find($verdictId);
        if (!$verdict) {
            return ['ok' => false, 'message' => 'Recommendation not found.'];
        }
        $verdict->update(['recommendation_status' => 'dismissed']);

        return ['ok' => true, 'message' => 'Recommendation dismissed.'];
    }

    /**
     * @return array{0:string,1:?float,2:list<string>,3:?string,4:array}
     */
    private function classify(
        float $spend,
        int $impressions,
        int $purchases,
        ?float $metaRoas,
        ?float $metaCpa,
        ?float $medianRoas,
        int $daysActive,
        ?float $recentCtr,
        ?float $priorCtr,
        ?float $recentCpa,
        ?float $priorCpa,
        ?float $recentFreq,
        ?float $priorFreq,
        array $t
    ): array {
        $reasons = [];
        $scores = [
            'meta_roas' => $metaRoas,
            'meta_cpa' => $metaCpa,
            'median_roas' => $medianRoas,
        ];

        if ($daysActive < (int) $t['min_days'] || $spend < (float) $t['min_spend'] || $impressions < (int) $t['min_impressions']) {
            $reasons[] = sprintf(
                'Testing: need ≥%d days, ≥%s spend, ≥%d impressions (have %d days, %s spend, %d imps).',
                (int) $t['min_days'],
                number_format((float) $t['min_spend'], 0),
                (int) $t['min_impressions'],
                $daysActive,
                number_format($spend, 0),
                $impressions
            );

            return [MarketingAdVerdict::STATUS_TESTING, null, $reasons, MarketingAdVerdict::REC_KEEP, $scores];
        }

        // Fatigue: CTR down + frequency up + CPA up
        $fatigued = $priorCtr !== null && $recentCtr !== null && $priorCtr > 0
            && $recentCtr < ($priorCtr * 0.75)
            && $priorFreq !== null && $recentFreq !== null
            && $recentFreq > ($priorFreq * 1.15)
            && $priorCpa !== null && $recentCpa !== null
            && $recentCpa > ($priorCpa * 1.2);

        if ($fatigued) {
            $reasons[] = 'Fatigue: recent CTR down, frequency up, CPA up vs prior days.';
            $confidence = 0.7;

            return [MarketingAdVerdict::STATUS_FATIGUED, $confidence, $reasons, MarketingAdVerdict::REC_REFRESH, $scores];
        }

        $roasFloor = (float) $t['roas_floor'];
        $winnerMult = (float) $t['winner_roas_multiplier'];
        $softPurchases = (int) $t['soft_purchases'];
        $strongPurchases = (int) $t['strong_purchases'];

        if ($spend >= (float) $t['min_spend'] && $purchases === 0 && $spend >= (float) $t['loser_spend_no_purchase']) {
            $reasons[] = sprintf('Loser: %s spend with 0 Meta purchases.', number_format($spend, 0));

            return [MarketingAdVerdict::STATUS_LOSER, 0.75, $reasons, MarketingAdVerdict::REC_PAUSE, $scores];
        }

        // Purchases counted but Meta sent no purchase value → cannot compute ROAS yet.
        // Still useful: Meta CPA = spend/purchases (Ads Manager "Cost per result").
        if ($purchases > 0 && $metaRoas === null) {
            $cpaNote = $metaCpa !== null
                ? sprintf(' Meta CPA %s (Ads Manager cost/purchase).', number_format($metaCpa, 0))
                : '';
            $reasons[] = sprintf(
                'Average: %d website purchase(s); purchase value missing so Meta ROAS unknown.%s Check Pixel/CAPI Purchase value.',
                $purchases,
                $cpaNote
            );

            return [MarketingAdVerdict::STATUS_AVERAGE, 0.5, $reasons, MarketingAdVerdict::REC_KEEP, $scores];
        }

        if ($metaRoas !== null && $metaRoas < $roasFloor && $purchases > 0) {
            $reasons[] = sprintf('Loser: Meta ROAS %.2fx below floor %.2fx.', $metaRoas, $roasFloor);

            return [MarketingAdVerdict::STATUS_LOSER, 0.7, $reasons, MarketingAdVerdict::REC_PAUSE, $scores];
        }

        $beatMedian = $medianRoas !== null && $metaRoas !== null && $metaRoas >= ($medianRoas * $winnerMult);
        $beatFloor = $metaRoas !== null && $metaRoas >= max($roasFloor, 1.0);

        if ($purchases >= $strongPurchases && ($beatMedian || $beatFloor)) {
            $confidence = 0.85;
            $reasons[] = sprintf(
                'Strong winner: %d Meta purchases, Meta ROAS %.2fx (account median %.2fx).',
                $purchases,
                $metaRoas ?? 0,
                $medianRoas ?? 0
            );

            return [MarketingAdVerdict::STATUS_WINNER, $confidence, $reasons, MarketingAdVerdict::REC_SCALE, $scores];
        }

        if ($purchases >= $softPurchases && ($beatMedian || $beatFloor)) {
            $confidence = 0.65;
            $reasons[] = sprintf(
                'Soft winner: %d Meta purchases, Meta ROAS %.2fx vs median %.2fx.',
                $purchases,
                $metaRoas ?? 0,
                $medianRoas ?? 0
            );

            return [MarketingAdVerdict::STATUS_WINNER, $confidence, $reasons, MarketingAdVerdict::REC_SCALE, $scores];
        }

        $reasons[] = 'Average: enough data, performance near account band.';

        return [MarketingAdVerdict::STATUS_AVERAGE, 0.55, $reasons, MarketingAdVerdict::REC_KEEP, $scores];
    }

    private function serializeVerdict(MarketingAdVerdict $v): array
    {
        return [
            'id' => $v->id,
            'meta_ad_id' => $v->meta_ad_id,
            'meta_ad_name' => $v->meta_ad_name,
            'meta_adset_id' => $v->meta_adset_id,
            'meta_campaign_id' => $v->meta_campaign_id,
            'marketing_campaign_id' => $v->marketing_campaign_id,
            'marketing_campaign_adset_id' => $v->marketing_campaign_adset_id,
            'campaign_name' => $v->campaign?->name,
            'adset_name' => $v->adset?->name,
            'window' => $v->window,
            'status' => $v->status,
            'confidence' => $v->confidence !== null ? (float) $v->confidence : null,
            'spend' => (float) $v->spend,
            'impressions' => (int) $v->impressions,
            'clicks' => (int) $v->clicks,
            'purchases' => (int) $v->purchases,
            'purchase_value' => (float) $v->purchase_value,
            'meta_roas' => $v->meta_roas !== null ? (float) $v->meta_roas : null,
            'meta_cpa' => $v->meta_cpa !== null ? (float) $v->meta_cpa : null,
            'store_roas' => $v->store_roas !== null ? (float) $v->store_roas : null,
            'ctr' => $v->ctr !== null ? (float) $v->ctr : null,
            'frequency' => $v->frequency !== null ? (float) $v->frequency : null,
            'account_median_roas' => $v->account_median_roas !== null ? (float) $v->account_median_roas : null,
            'reasons' => $v->reasons ?? [],
            'scores' => $v->scores ?? [],
            'recommendation' => $v->recommendation,
            'recommendation_status' => $v->recommendation_status,
            'synced_at' => optional($v->synced_at)->toIso8601String(),
            'computed_at' => optional($v->computed_at)->toIso8601String(),
        ];
    }

    private function thresholds(): array
    {
        return [
            'min_days' => (int) (Settings::group('site')->get('site_winning_ads_min_days') ?: 3),
            'min_spend' => (float) (Settings::group('site')->get('site_winning_ads_min_spend') ?: 1500),
            'min_impressions' => (int) (Settings::group('site')->get('site_winning_ads_min_impressions') ?: 1000),
            'soft_purchases' => (int) (Settings::group('site')->get('site_winning_ads_soft_purchases') ?: 5),
            'strong_purchases' => (int) (Settings::group('site')->get('site_winning_ads_strong_purchases') ?: 15),
            'roas_floor' => (float) (Settings::group('site')->get('site_winning_ads_roas_floor') ?: 0.8),
            'winner_roas_multiplier' => (float) (Settings::group('site')->get('site_winning_ads_winner_mult') ?: 1.25),
            'loser_spend_no_purchase' => (float) (Settings::group('site')->get('site_winning_ads_loser_spend') ?: 3000),
        ];
    }

    private function windowDays(string $window): int
    {
        return match ($window) {
            '14d' => 14,
            '30d' => 30,
            default => 7,
        };
    }

    private function lastSyncedAt(): ?Carbon
    {
        $raw = Settings::group('site')->get('site_winning_ads_last_synced_at');
        if ($raw) {
            try {
                return Carbon::parse($raw);
            } catch (\Throwable $e) {
                // fall through
            }
        }

        if (!Schema::hasTable('marketing_ad_insight_dailies')) {
            return null;
        }

        try {
            $latest = MarketingAdInsightDaily::query()->max('synced_at');

            return $latest ? Carbon::parse($latest) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @param  Collection<int, MarketingAdInsightDaily>  $rows */
    private function ctrOf(Collection $rows): ?float
    {
        $imps = (int) $rows->sum('impressions');
        $clicks = (int) $rows->sum('clicks');
        if ($imps <= 0) {
            return null;
        }

        return ($clicks / $imps) * 100;
    }

    /** @param  Collection<int, MarketingAdInsightDaily>  $rows */
    private function cpaOf(Collection $rows): ?float
    {
        $spend = (float) $rows->sum('spend');
        $purchases = (int) $rows->sum('purchases');
        if ($purchases <= 0) {
            return null;
        }

        return $spend / $purchases;
    }

    /** @param  list<float|null>  $values */
    private function median(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null && is_numeric($v)));
        sort($values);
        $n = count($values);
        if ($n === 0) {
            return null;
        }
        $mid = intdiv($n, 2);
        if ($n % 2) {
            return round((float) $values[$mid], 4);
        }

        return round(((float) $values[$mid - 1] + (float) $values[$mid]) / 2, 4);
    }
}
