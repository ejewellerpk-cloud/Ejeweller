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
                    $purchases = $this->extractActionCount($row['actions'] ?? [], ['purchase', 'omni_purchase', 'offsite_conversion.fb_pixel_purchase']);
                    $purchaseValue = $this->extractActionValue($row['action_values'] ?? [], ['purchase', 'omni_purchase', 'offsite_conversion.fb_pixel_purchase']);
                    $metaRoas = $spend > 0 ? round($purchaseValue / $spend, 4) : null;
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
     * @param  list<array<string,mixed>>|mixed  $actions
     * @param  list<string>  $types
     */
    private function extractActionCount($actions, array $types): int
    {
        if (!is_array($actions)) {
            return 0;
        }
        $preferred = null;
        $fallback = 0;
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $type = (string) ($action['action_type'] ?? '');
            $value = (int) ($action['value'] ?? 0);
            if ($type === 'purchase') {
                $preferred = $value;
            } elseif (in_array($type, $types, true)) {
                $fallback = max($fallback, $value);
            }
        }

        return $preferred !== null ? $preferred : $fallback;
    }

    /**
     * @param  list<array<string,mixed>>|mixed  $actions
     * @param  list<string>  $types
     */
    private function extractActionValue($actions, array $types): float
    {
        if (!is_array($actions)) {
            return 0.0;
        }
        $preferred = null;
        $fallback = 0.0;
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $type = (string) ($action['action_type'] ?? '');
            $value = (float) ($action['value'] ?? 0);
            if ($type === 'purchase') {
                $preferred = $value;
            } elseif (in_array($type, $types, true)) {
                $fallback = max($fallback, $value);
            }
        }

        return $preferred !== null ? $preferred : $fallback;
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
