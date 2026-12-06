<?php

namespace App\Services;

use App\Models\MarketingAdInsightDaily;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignAdset;
use Dipokhalder\Settings\Facades\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Live-fetch original Meta Ads Insights at ad level, then upsert local daily rows.
 * Detection must only run after a successful sync batch.
 */
class MetaAdInsightsSyncService
{
    /**
     * @return array{
     *   ok:bool,message:string,updated?:int,skipped?:int,pages?:int,
     *   sync_batch?:string,synced_at?:string,from?:string,to?:string,errors?:list<string>
     * }
     */
    public function syncLive(?string $from = null, ?string $to = null): array
    {
        if (!Schema::hasTable('marketing_ad_insight_dailies')) {
            return [
                'ok' => false,
                'needs_migrate' => true,
                'message' => 'Table marketing_ad_insight_dailies missing. Run: php artisan migrate --force',
            ];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Set Meta Ad Account ID and Marketing API token in Facebook CAPI settings.',
            ];
        }

        $from = $from ?: now()->subDays(13)->toDateString();
        $to = $to ?: now()->toDateString();
        $syncBatch = (string) Str::uuid();
        $syncedAt = now();

        $hubCampaigns = MarketingCampaign::query()
            ->whereNotNull('external_campaign_id')
            ->where('external_campaign_id', '!=', '')
            ->get(['id', 'external_campaign_id', 'currency']);

        $byExternalCampaign = $hubCampaigns->keyBy(fn (MarketingCampaign $c) => (string) $c->external_campaign_id);

        $adsets = MarketingCampaignAdset::query()
            ->whereNotNull('external_adset_id')
            ->where('external_adset_id', '!=', '')
            ->get(['id', 'marketing_campaign_id', 'external_adset_id', 'meta_ads']);

        $byExternalAdset = $adsets->keyBy(fn (MarketingCampaignAdset $a) => (string) $a->external_adset_id);

        $fields = implode(',', [
            'ad_id',
            'ad_name',
            'adset_id',
            'campaign_id',
            'spend',
            'impressions',
            'reach',
            'frequency',
            'clicks',
            'inline_link_clicks',
            'ctr',
            'cpc',
            'cpm',
            'actions',
            'action_values',
            'purchase_roas',
            'date_start',
        ]);

        $url = "https://graph.facebook.com/v21.0/{$accountId}/insights";
        $query = [
            'access_token' => $token,
            'level' => 'ad',
            'fields' => $fields,
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $from, 'until' => $to]),
            'limit' => 500,
        ];

        $updated = 0;
        $skipped = 0;
        $pages = 0;
        $errors = [];
        $nextUrl = null;

        do {
            $pages++;
            if ($nextUrl) {
                $response = $this->metaHttp()->get($nextUrl);
            } else {
                $response = $this->metaHttp()->get($url, $query);
            }

            if (!$response->successful() && !$nextUrl && $pages === 1 && str_contains($fields, 'purchase_roas')) {
                // Some ad accounts reject purchase_roas — retry without it.
                $fields = str_replace(',purchase_roas', '', $fields);
                $query['fields'] = $fields;
                $response = $this->metaHttp()->get($url, $query);
            }

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'message' => 'Meta ad Insights failed: ' . $this->formatMetaError($response),
                    'updated' => $updated,
                    'pages' => $pages,
                    'errors' => $errors,
                ];
            }

            $rows = $response->json('data') ?? [];
            foreach ($rows as $row) {
                try {
                    $adId = (string) ($row['ad_id'] ?? '');
                    $date = (string) ($row['date_start'] ?? '');
                    if ($adId === '' || $date === '') {
                        $skipped++;
                        continue;
                    }

                    $campaignId = (string) ($row['campaign_id'] ?? '');
                    $adsetId = (string) ($row['adset_id'] ?? '');
                    $hub = $byExternalCampaign->get($campaignId);
                    $hubAdset = $byExternalAdset->get($adsetId);

                    $spend = round((float) ($row['spend'] ?? 0), 4);
                    $impressions = (int) ($row['impressions'] ?? 0);
                    $clicks = (int) ($row['clicks'] ?? 0);
                    $purchaseTypes = [
                        'omni_purchase',
                        'purchase',
                        'offsite_conversion.fb_pixel_purchase',
                        'website_purchase',
                        'onsite_web_purchase',
                        'onsite_web_app_purchase',
                        'web_in_store_purchase',
                    ];
                    $purchases = $this->extractBestActionMetric($row['actions'] ?? [], $purchaseTypes, true);
                    $purchaseValue = $this->extractBestActionMetric($row['action_values'] ?? [], $purchaseTypes, false);
                    // Prefer Meta's own purchase_roas when present (Ads Manager parity).
                    $metaRoas = $this->extractPurchaseRoas($row['purchase_roas'] ?? null);
                    if ($metaRoas === null && $spend > 0 && $purchaseValue > 0) {
                        $metaRoas = round($purchaseValue / $spend, 4);
                    } elseif ($metaRoas === null && $spend > 0 && $purchases > 0 && $purchaseValue <= 0) {
                        // Purchases without value → ROAS unknown (not 0.00x).
                        $metaRoas = null;
                    } elseif ($metaRoas === null && $spend > 0) {
                        $metaRoas = 0.0;
                    }
                    $metaCpa = $purchases > 0 ? round($spend / $purchases, 4) : null;

                    $currency = $hub?->currency ?: $this->defaultCurrency();

                    MarketingAdInsightDaily::query()->updateOrCreate(
                        [
                            'meta_ad_id' => $adId,
                            'insight_date' => $date,
                        ],
                        [
                            'meta_ad_account_id' => $accountId,
                            'meta_ad_name' => (string) ($row['ad_name'] ?? ''),
                            'meta_adset_id' => $adsetId ?: null,
                            'meta_campaign_id' => $campaignId ?: null,
                            'meta_creative_id' => $this->creativeIdFromAdsetSnapshot($hubAdset, $adId),
                            'marketing_campaign_id' => $hub?->id,
                            'marketing_campaign_adset_id' => $hubAdset?->id,
                            'spend' => $spend,
                            'impressions' => $impressions,
                            'reach' => isset($row['reach']) ? (int) $row['reach'] : null,
                            'frequency' => isset($row['frequency']) ? round((float) $row['frequency'], 4) : null,
                            'clicks' => $clicks,
                            'inline_link_clicks' => isset($row['inline_link_clicks']) ? (int) $row['inline_link_clicks'] : null,
                            'ctr' => isset($row['ctr']) ? round((float) $row['ctr'], 6) : null,
                            'cpc' => isset($row['cpc']) ? round((float) $row['cpc'], 4) : null,
                            'cpm' => isset($row['cpm']) ? round((float) $row['cpm'], 4) : null,
                            'purchases' => $purchases,
                            'purchase_value' => round($purchaseValue, 4),
                            'meta_roas' => $metaRoas,
                            'meta_cpa' => $metaCpa,
                            'currency' => $currency,
                            'sync_batch' => $syncBatch,
                            'synced_at' => $syncedAt,
                        ]
                    );
                    $updated++;
                } catch (\Throwable $e) {
                    $errors[] = ($row['ad_id'] ?? 'row') . ': ' . $e->getMessage();
                }
            }

            $nextUrl = $response->json('paging.next') ?? null;
            if ($pages >= 40) {
                break;
            }
        } while ($nextUrl);

        Settings::group('site')->set([
            'site_winning_ads_last_synced_at' => $syncedAt->toIso8601String(),
            'site_winning_ads_last_sync_batch' => $syncBatch,
        ]);

        return [
            'ok' => true,
            'message' => "Live-synced {$updated} Meta ad Insight day(s) ({$from} → {$to})."
                . ($skipped ? " Skipped {$skipped} incomplete row(s)." : ''),
            'updated' => $updated,
            'skipped' => $skipped,
            'pages' => $pages,
            'sync_batch' => $syncBatch,
            'synced_at' => $syncedAt->toIso8601String(),
            'from' => $from,
            'to' => $to,
            'errors' => $errors,
        ];
    }

    private function creativeIdFromAdsetSnapshot(?MarketingCampaignAdset $adset, string $metaAdId): ?string
    {
        if (!$adset) {
            return null;
        }
        $ads = is_array($adset->meta_ads) ? $adset->meta_ads : [];
        foreach ($ads as $ad) {
            if ((string) ($ad['id'] ?? '') === $metaAdId) {
                $cid = $ad['creative']['id'] ?? $ad['creative_id'] ?? null;

                return $cid ? (string) $cid : null;
            }
        }

        return null;
    }

    /**
     * Pick the best matching Meta action metric (prefer omni_*, never lock onto a zero "purchase" row).
     *
     * @param  list<array<string,mixed>>|mixed  $actions
     * @param  list<string>  $types  Priority order
     */
    private function extractBestActionMetric($actions, array $types, bool $asInt): float|int
    {
        if (!is_array($actions)) {
            return $asInt ? 0 : 0.0;
        }

        $byType = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $type = (string) ($action['action_type'] ?? '');
            if ($type === '' || !in_array($type, $types, true)) {
                continue;
            }
            $byType[$type] = (float) ($action['value'] ?? 0);
        }

        // Prefer first non-zero in priority order, else max (covers purchase=0 + omni>0).
        foreach ($types as $type) {
            if (isset($byType[$type]) && $byType[$type] > 0) {
                return $asInt ? (int) round($byType[$type]) : round($byType[$type], 4);
            }
        }

        $max = $byType === [] ? 0.0 : max($byType);

        return $asInt ? (int) round($max) : round($max, 4);
    }

    /**
     * @param  list<array<string,mixed>>|mixed  $purchaseRoas
     */
    private function extractPurchaseRoas($purchaseRoas): ?float
    {
        if (!is_array($purchaseRoas) || $purchaseRoas === []) {
            return null;
        }

        $priority = [
            'omni_purchase',
            'purchase',
            'offsite_conversion.fb_pixel_purchase',
            'website_purchase',
        ];
        $byType = [];
        foreach ($purchaseRoas as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string) ($row['action_type'] ?? '');
            $byType[$type] = (float) ($row['value'] ?? 0);
        }

        foreach ($priority as $type) {
            if (isset($byType[$type]) && $byType[$type] > 0) {
                return round($byType[$type], 4);
            }
        }

        $vals = array_filter($byType, fn ($v) => $v > 0);

        return $vals === [] ? null : round(max($vals), 4);
    }

    /** @return array{0:?string,1:?string} */
    private function metaCredentials(): array
    {
        $token = Settings::group('site')->get('site_meta_marketing_token')
            ?: Settings::group('site')->get('site_facebook_capi_token');
        $adAccount = Settings::group('site')->get('site_meta_ad_account_id');

        if (!$token || !$adAccount) {
            return [null, null];
        }

        $accountId = str_starts_with((string) $adAccount, 'act_')
            ? (string) $adAccount
            : ('act_' . $adAccount);

        return [(string) $token, $accountId];
    }

    private function metaHttp()
    {
        return Http::timeout(45)->connectTimeout(8);
    }

    private function formatMetaError($response): string
    {
        $error = $response->json('error') ?? [];
        if (!is_array($error) || $error === []) {
            return (string) $response->body();
        }

        $parts = array_filter([
            $error['error_user_msg'] ?? null,
            $error['error_user_title'] ?? null,
            $error['message'] ?? null,
        ]);

        return implode(' — ', array_unique($parts)) ?: 'Unknown Meta API error';
    }

    private function defaultCurrency(): string
    {
        return (string) (Settings::group('site')->get('site_default_currency_code') ?: 'PKR');
    }
}
