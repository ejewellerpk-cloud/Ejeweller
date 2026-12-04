<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketingCampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'channel' => $this->channel,
            'objective' => $this->objective,
            'status' => $this->status,
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => $this->utm_campaign,
            'utm_content' => $this->utm_content,
            'utm_term' => $this->utm_term,
            'utm_query' => $this->utm_query,
            'landing_path' => $this->landing_path,
            'tracking_url' => $this->tracking_url,
            'daily_budget' => $this->daily_budget,
            'total_budget' => $this->total_budget,
            'currency' => $this->currency,
            'starts_at' => optional($this->starts_at)->toDateString(),
            'ends_at' => optional($this->ends_at)->toDateString(),
            'external_campaign_id' => $this->external_campaign_id,
            'notes' => $this->notes,
            'total_spend' => (float) ($this->total_spend ?? $this->spends_sum_spend ?? 0),
            'product_ids' => $this->whenLoaded('products', fn () => $this->products->pluck('id')->values()->all()),
            'products' => $this->whenLoaded('products', function () {
                return $this->products->map(function ($p) {
                    return [
                        'id' => $p->id,
                        'name' => $p->name,
                        'sku' => $p->sku,
                        'slug' => $p->slug,
                        'selling_price' => (float) ($p->selling_price ?? 0),
                        'discount' => (float) ($p->discount ?? 0),
                        'buying_price' => (float) ($p->buying_price ?? 0),
                        'cover' => $p->cover,
                        'thumb' => $p->thumb,
                        'images' => array_slice($p->images ?? [], 0, 8),
                        'image_items' => array_slice($p->image_items ?? [], 0, 12),
                        'videos' => ($p->relationLoaded('videos') ? $p->videos : collect())->map(function ($v) {
                            $uploadable = (int) $v->video_provider === 20
                                && (bool) $v->getFirstMedia('product_video');

                            return [
                                'id' => $v->id,
                                'video_provider' => $v->video_provider,
                                'link' => $v->link,
                                'thumbnail' => $v->thumbnail_url ?: null,
                                'uploadable' => $uploadable,
                            ];
                        })->values()->all(),
                        'url' => rtrim(config('app.url'), '/') . '/product/' . $p->slug,
                    ];
                })->values()->all();
            }),
            'adsets' => $this->whenLoaded('adsets', function () {
                return $this->adsets->map(function ($a) {
                    $products = ($a->relationLoaded('products') ? $a->products : collect());
                    if ($products->isEmpty() && $a->product) {
                        $products = collect([$a->product]);
                    }

                    $productRows = $products->map(fn ($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'sku' => $p->sku,
                        'slug' => $p->slug,
                        'url' => rtrim(config('app.url'), '/') . '/product/' . $p->slug,
                        'thumb' => $p->thumb ?? $p->cover ?? null,
                        'selling_price' => (float) ($p->selling_price ?? 0),
                        'image_items' => array_slice($p->image_items ?? [], 0, 12),
                        'has_video' => ($p->relationLoaded('videos') ? $p->videos : collect())->isNotEmpty(),
                        'videos' => ($p->relationLoaded('videos') ? $p->videos : collect())->map(function ($v) {
                            $uploadable = (int) $v->video_provider === 20
                                && (bool) $v->getFirstMedia('product_video');

                            return [
                                'id' => $v->id,
                                'video_provider' => $v->video_provider,
                                'link' => $v->link,
                                'thumbnail' => $v->thumbnail_url ?: null,
                                'uploadable' => $uploadable,
                            ];
                        })->values()->all(),
                    ])->values()->all();
                    $thumbs = [];
                    foreach ($productRows as $pr) {
                        $url = trim((string) ($pr['thumb'] ?? ''));
                        if ($url !== '') {
                            $thumbs[] = $url;
                        }
                        if (count($thumbs) >= 4) {
                            break;
                        }
                    }

                    return [
                        'id' => $a->id,
                        'name' => $a->name,
                        'product_id' => $a->product_id,
                        'product_name' => $a->product?->name,
                        'thumb' => $thumbs[0] ?? null,
                        'thumbs' => $thumbs,
                        'is_draft' => (bool) ($a->is_draft ?? empty($a->external_adset_id)),
                        'external_adset_id' => $a->external_adset_id,
                        'external_ad_id' => $a->external_ad_id,
                        'status' => $a->status,
                        'meta_effective_status' => $a->meta_effective_status,
                        'meta_ads' => $this->normalizeMetaAds($a->meta_ads ?? null),
                        'ads_on_meta' => $this->countMetaAds($a->meta_ads ?? null),
                        'ads_running' => $this->countMetaAds($a->meta_ads ?? null, true),
                        'daily_budget' => (float) $a->daily_budget,
                        'selling_price' => (float) $a->selling_price,
                        'discount_percent' => (float) $a->discount_percent,
                        'effective_price' => (float) $a->effective_price,
                        'buying_price' => (float) $a->buying_price,
                        'shipping_cost' => (float) $a->shipping_cost,
                        'margin' => (float) $a->margin,
                        'max_cpa' => (float) $a->max_cpa,
                        'margin_share_pct' => (int) $a->margin_share_pct,
                        'budget_reason' => $a->budget_reason,
                        'targeting' => $this->normalizeAdsetTargeting($a->targeting),
                        'sort_order' => (int) ($a->sort_order ?? 0),
                        'products' => $productRows,
                        'last_error' => $a->last_error,
                        'last_synced_at' => optional($a->last_synced_at)->toDateTimeString(),
                    ];
                })->values()->all();
            }),
            'spends' => $this->whenLoaded('spends', function () {
                return $this->spends->map(fn ($s) => [
                    'id' => $s->id,
                    'spend_date' => optional($s->spend_date)->toDateString(),
                    'spend' => (float) $s->spend,
                    'currency' => $s->currency,
                    'impressions' => $s->impressions,
                    'clicks' => $s->clicks,
                    'notes' => $s->notes,
                ]);
            }),
            'created_at' => optional($this->created_at)->toDateTimeString(),
            'updated_at' => optional($this->updated_at)->toDateTimeString(),
        ];
    }

    /**
     * @param  mixed  $ads
     * @return list<array<string, mixed>>
     */
    private function normalizeMetaAds($ads): array
    {
        if (! is_array($ads)) {
            return [];
        }
        $out = [];
        foreach ($ads as $ad) {
            if (! is_array($ad) && ! is_object($ad)) {
                continue;
            }
            $row = (array) $ad;
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $status = strtoupper((string) ($row['status'] ?? ''));
            $effective = strtoupper((string) ($row['effective_status'] ?? $row['status'] ?? ''));
            $onMeta = (bool) ($row['on_meta'] ?? true);
            // Ads Manager deletions should not keep counting as "On Meta".
            if (! $onMeta || in_array($status, ['DELETED', 'ARCHIVED'], true) || in_array($effective, ['DELETED', 'ARCHIVED'], true)) {
                continue;
            }
            $thumb = trim((string) ($row['thumbnail'] ?? $row['thumbnail_url'] ?? $row['image_url'] ?? ''));
            $out[] = [
                'id' => $id,
                'name' => (string) ($row['name'] ?? ('Ad '.$id)),
                'status' => $status,
                'effective_status' => $effective,
                'creative_id' => isset($row['creative_id']) ? (string) $row['creative_id'] : null,
                'thumbnail' => $thumb !== '' ? $thumb : null,
                'on_meta' => true,
                'updated_time' => $row['updated_time'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @param  mixed  $ads
     */
    private function countMetaAds($ads, bool $runningOnly = false): int
    {
        $n = 0;
        foreach ($this->normalizeMetaAds($ads) as $ad) {
            if (! ($ad['on_meta'] ?? true)) {
                continue;
            }
            if ($runningOnly) {
                $eff = (string) ($ad['effective_status'] ?: $ad['status']);
                if ($eff !== 'ACTIVE') {
                    continue;
                }
            }
            $n++;
        }

        return $n;
    }

    /**
     * Ensure creative_*_ids stay JSON objects (never numeric arrays), string keys, int ids.
     */
    private function normalizeAdsetTargeting($targeting): object|array
    {
        if (! is_array($targeting) || $targeting === []) {
            return new \stdClass();
        }

        $targeting['creative_media_ids'] = $this->normalizeCreativeIdMap(
            $targeting['creative_media_ids'] ?? null
        );
        $targeting['creative_video_ids'] = $this->normalizeCreativeIdMap(
            $targeting['creative_video_ids'] ?? null
        );

        return $targeting;
    }

    /**
     * @param  mixed  $map
     */
    private function normalizeCreativeIdMap($map): object
    {
        $clean = [];
        if (is_array($map) || is_object($map)) {
            foreach ((array) $map as $productId => $ids) {
                $pid = (string) (int) $productId;
                if ($pid === '0' || ! is_array($ids)) {
                    continue;
                }
                $nums = array_values(array_unique(array_filter(array_map('intval', $ids))));
                // Keep empty arrays too — means "explicitly no images/videos for this product".
                $clean[$pid] = $nums;
            }
        }

        // Always encode as JSON object so Vue can look up by product id.
        return (object) $clean;
    }
}
