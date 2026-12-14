<?php

namespace App\Services;

use App\Analytics\Models\AnalyticsSite;
use App\Analytics\Support\AnalyticsSchema;
use App\Http\Requests\PaginateRequest;
use App\Libraries\AppLibrary;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignAdset;
use App\Models\MarketingCampaignSpend;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Dipokhalder\Settings\Facades\Settings;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MarketingCampaignService
{
    protected array $campaignFilter = [
        'name', 'channel', 'status', 'objective', 'utm_campaign',
    ];

    public function list(PaginateRequest $request)
    {
        if (!Schema::hasTable('marketing_campaigns')) {
            return collect();
        }

        $requests = $request->all();
        $method = (int) $request->get('paginate', 0) === 1 ? 'paginate' : 'get';
        $methodValue = (int) $request->get('paginate', 0) === 1 ? $request->get('per_page', 20) : '*';
        $column = in_array($request->get('order_column'), $this->campaignFilter, true)
            ? $request->get('order_column')
            : 'id';
        $type = in_array(strtolower((string) $request->get('order_type')), ['asc', 'desc'], true)
            ? $request->get('order_type')
            : 'desc';

        return MarketingCampaign::query()
            ->with([
                'products' => fn ($q) => $q->with(['videos', 'media']),
                'adsets' => fn ($q) => $q->with([
                    'product' => fn ($pq) => $pq->with('media'),
                    'products' => fn ($pq) => $pq->with(['media', 'videos.media']),
                ])->orderBy('sort_order')->orderByDesc('id'),
            ])
            ->withSum(['spends as total_spend'], 'spend')
            ->where(function ($query) use ($requests) {
                foreach ($requests as $key => $value) {
                    if (in_array($key, $this->campaignFilter, true) && $value !== null && $value !== '') {
                        $query->where($key, 'like', '%' . $value . '%');
                    }
                }
            })
            ->orderBy($column, $type)
            ->$method($methodValue);
    }

    public function store(array $data): MarketingCampaign
    {
        if (!Schema::hasTable('marketing_campaigns')) {
            throw new Exception('Campaigns table missing. Run: php artisan migrate --force');
        }

        $productIds = $data['product_ids'] ?? null;
        unset($data['product_ids']);

        if (empty($data['utm_campaign'])) {
            $data['utm_campaign'] = MarketingCampaign::slugifyCampaignName($data['name'] ?? 'campaign');
        }

        $data['utm_source'] = $data['utm_source'] ?? $this->defaultSourceForChannel($data['channel'] ?? 'meta');
        $data['utm_medium'] = $data['utm_medium'] ?? 'cpc';
        $data['landing_path'] = $data['landing_path'] ?? '/';
        $data['currency'] = $data['currency'] ?? $this->defaultCurrency();
        $data['status'] = $data['status'] ?? 'draft';
        $data['objective'] = $this->normalizeCampaignObjective($data['objective'] ?? null);

        $campaign = MarketingCampaign::query()->create($data);
        $this->syncProducts($campaign, $productIds);

        return $this->show($campaign->fresh());
    }

    public function show(MarketingCampaign $campaign): MarketingCampaign
    {
        return $campaign->load([
            'spends' => fn ($q) => $q->orderByDesc('spend_date'),
            'products' => fn ($q) => $q->with(['videos', 'media']),
            'adsets' => fn ($q) => $q->with([
                'product' => fn ($pq) => $pq->with('media'),
                'products' => fn ($pq) => $pq->with(['media', 'videos.media']),
            ])->orderBy('sort_order')->orderByDesc('id'),
        ])->loadSum(['spends as total_spend'], 'spend');
    }

    public function update(MarketingCampaign $campaign, array $data): MarketingCampaign
    {
        $productIds = array_key_exists('product_ids', $data) ? $data['product_ids'] : false;
        unset($data['product_ids']);

        if (isset($data['utm_campaign']) && $data['utm_campaign'] !== $campaign->utm_campaign) {
            $exists = MarketingCampaign::query()
                ->where('utm_campaign', $data['utm_campaign'])
                ->where('id', '!=', $campaign->id)
                ->exists();
            if ($exists) {
                throw new Exception('UTM campaign slug already in use.');
            }
        }

        if (array_key_exists('objective', $data)) {
            $data['objective'] = $this->normalizeCampaignObjective($data['objective']);
        }

        $campaign->update($data);

        if ($productIds !== false) {
            $this->syncProducts($campaign, $productIds);
        }

        return $this->show($campaign->fresh());
    }

    /**
     * Lightweight product catalog for campaign media picker.
     */
    public function productsForPicker(?string $search = null, int $limit = 40): array
    {
        $limit = max(1, min(80, $limit));

        $query = Product::query()
            ->with(['videos', 'media', 'brand:id,name', 'category:id,name'])
            ->withSum('productStocks as product_stocks_sum_quantity', 'quantity')
            ->where('status', \App\Enums\Status::ACTIVE)
            ->when($search, function ($q) use ($search) {
                $term = '%' . trim($search) . '%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', $term)
                        ->orWhere('sku', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderByDesc('id')
            ->limit($limit);

        return $query->get()->map(fn (Product $p) => $this->mapProductForCampaign($p))->values()->all();
    }

    private function syncProducts(MarketingCampaign $campaign, mixed $productIds): void
    {
        if (!Schema::hasTable('marketing_campaign_product')) {
            return;
        }

        $ids = collect(is_array($productIds) ? $productIds : [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $sync = [];
        foreach ($ids as $index => $id) {
            $sync[$id] = ['sort_order' => $index];
        }

        $campaign->products()->sync($sync);
    }

    private function mapProductForCampaign(Product $product): array
    {
        $price = (float) ($product->selling_price ?? 0);
        $offerActive = \App\Libraries\AppLibrary::isProductOfferActive(
            $product->discount,
            $product->offer_start_date,
            $product->offer_end_date
        );
        $salePrice = $offerActive
            ? \App\Libraries\AppLibrary::productOfferPrice(
                $price,
                $product->discount,
                $product->offer_start_date,
                $product->offer_end_date
            )
            : null;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'slug' => $product->slug,
            'description' => \Illuminate\Support\Str::limit(strip_tags((string) ($product->description ?? '')), 280),
            'selling_price' => $price,
            'discount' => (float) ($product->discount ?? 0),
            'sale_price' => $salePrice !== null && $salePrice < $price ? round($salePrice, 2) : null,
            'category' => $product->category?->name,
            'brand' => $product->brand?->name,
            'stock' => (int) $product->stock,
            'cover' => $product->cover,
            'thumb' => $product->thumb,
            'images' => array_slice($product->images ?? [], 0, 8),
            'videos' => $product->videos->map(fn ($v) => [
                'id' => $v->id,
                'video_provider' => $v->video_provider,
                'link' => $v->link,
                'thumbnail' => $v->thumbnail_url ?: null,
            ])->values()->all(),
            'url' => rtrim(config('app.url'), '/') . '/product/' . $product->slug,
        ];
    }

    public function destroy(MarketingCampaign $campaign, bool $deleteFromMeta = false): array
    {
        $metaResult = null;
        if ($deleteFromMeta && !empty($campaign->external_campaign_id)) {
            $metaResult = $this->deleteMetaObject((string) $campaign->external_campaign_id, 'campaign');
            if (!($metaResult['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'message' => 'Could not delete from Meta Ads Manager: ' . ($metaResult['message'] ?? 'unknown error')
                        . ' Admin record was not deleted. Fix Meta access / billing, or delete without Meta.',
                    'meta' => $metaResult,
                ];
            }
        }

        $campaign->delete();

        return [
            'ok' => true,
            'deleted_from_meta' => (bool) ($metaResult['ok'] ?? false),
            'message' => ($metaResult['ok'] ?? false)
                ? 'Campaign deleted from admin and Meta Ads Manager.'
                : 'Campaign deleted from admin only.',
            'meta' => $metaResult,
        ];
    }

    public function destroyAdset(MarketingCampaign $campaign, MarketingCampaignAdset $adset, bool $deleteFromMeta = false): array
    {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set does not belong to this campaign.'];
        }

        $metaResult = null;
        if ($deleteFromMeta) {
            // Prefer deleting the ad set; Meta removes nested ads with it.
            if ($adset->external_adset_id) {
                $metaResult = $this->deleteMetaObject((string) $adset->external_adset_id, 'adset');
                if (!($metaResult['ok'] ?? false)) {
                    return [
                        'ok' => false,
                        'message' => 'Could not delete ad set from Meta: ' . ($metaResult['message'] ?? 'unknown error')
                            . ' Local record kept.',
                        'meta' => $metaResult,
                    ];
                }
            } elseif ($adset->external_ad_id) {
                $metaResult = $this->deleteMetaObject((string) $adset->external_ad_id, 'ad');
            }
        }

        $adset->delete();

        return [
            'ok' => true,
            'deleted_from_meta' => (bool) ($metaResult['ok'] ?? false),
            'message' => ($metaResult['ok'] ?? false)
                ? 'Ad set deleted from admin and Meta Ads Manager.'
                : 'Ad set deleted from admin only.',
            'meta' => $metaResult,
        ];
    }

    private function deleteMetaObject(string $objectId, string $label = 'object'): array
    {
        [$token] = $this->metaCredentials();
        if (!$token) {
            return ['ok' => false, 'message' => 'Meta Marketing API token missing.'];
        }

        $response = $this->metaHttp()->delete("https://graph.facebook.com/v21.0/{$objectId}", [
            'access_token' => $token,
        ]);

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => $this->formatMetaError($response),
                'label' => $label,
            ];
        }

        return [
            'ok' => true,
            'message' => "Meta {$label} deleted.",
            'id' => $objectId,
            'label' => $label,
        ];
    }

    /**
     * Build draft ad sets: default 1 product → 1 ad set. Used by planner before Meta push.
     */
    public function planAdsets(MarketingCampaign $campaign, bool $resetUnpushed = false): array
    {
        if (!Schema::hasTable('marketing_campaign_adsets')) {
            return ['ok' => false, 'message' => 'Run php artisan migrate --force first.'];
        }

        $campaign->load(['products' => fn ($q) => $q->with(['media', 'category:id,name', 'brand:id,name'])]);
        if ($campaign->products->isEmpty()) {
            return ['ok' => false, 'message' => 'Link products on this campaign first.'];
        }

        if ($resetUnpushed) {
            MarketingCampaignAdset::query()
                ->where('marketing_campaign_id', $campaign->id)
                ->where(function ($q) {
                    $q->where('is_draft', true)->orWhereNull('external_adset_id');
                })
                ->whereNull('external_adset_id')
                ->delete();
        }

        $assigned = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->with('products:id')
            ->get()
            ->flatMap(fn ($a) => $a->products->pluck('id'))
            ->unique()
            ->all();

        // Also count legacy product_id
        $legacy = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNotNull('product_id')
            ->pluck('product_id')
            ->all();
        $assigned = array_values(array_unique(array_merge($assigned, $legacy)));

        $created = 0;
        $campaignCap = (float) ($campaign->daily_budget ?: 0);
        $sort = (int) MarketingCampaignAdset::query()->where('marketing_campaign_id', $campaign->id)->max('sort_order');

        foreach ($campaign->products as $product) {
            if (in_array($product->id, $assigned, true)) {
                continue;
            }
            $sort++;
            $this->createDraftAdset($campaign, [$product], $campaignCap, $sort);
            $created++;
        }

        $campaign = $this->show($campaign->fresh());

        return [
            'ok' => true,
            'created' => $created,
            'message' => $created > 0
                ? "Planned {$created} ad set(s) — 1 product each. Review before Push."
                : 'Ad set plan ready. Review, edit, then Push to Meta.',
            'campaign' => $campaign,
            'adsets' => $campaign->adsets,
        ];
    }

    private function createDraftAdset(MarketingCampaign $campaign, array $products, float $campaignCap, int $sort = 0): MarketingCampaignAdset
    {
        $products = array_values(array_filter($products));
        $primary = $products[0];
        $economics = $this->aggregateAdsetEconomics($products, $campaignCap);
        $targeting = $this->autoTargetingForProducts($products);
        // Single-product ad sets: land on that product page (never homepage "/").
        // Multi-product: leave unset so each creative uses its own /product/{slug}.
        if (count($products) === 1 && ! empty($primary->slug)) {
            $targeting['landing_path'] = '/product/' . ltrim((string) $primary->slug, '/');
        }
        $name = count($products) === 1
            ? ($campaign->name . ' · ' . $primary->name)
            : ($campaign->name . ' · ' . count($products) . ' products');

        $adset = MarketingCampaignAdset::query()->create([
            'marketing_campaign_id' => $campaign->id,
            'product_id' => $primary->id,
            'name' => $this->sanitizeMetaAdText($name, 100),
            'status' => 'PAUSED',
            'is_draft' => true,
            'daily_budget' => $economics['daily_budget'],
            'selling_price' => $economics['selling_price'],
            'discount_percent' => $economics['discount_percent'],
            'effective_price' => $economics['effective_price'],
            'buying_price' => $economics['buying_price'],
            'shipping_cost' => $economics['shipping_cost'],
            'margin' => $economics['margin'],
            'max_cpa' => $economics['max_cpa'],
            'margin_share_pct' => $economics['margin_share_pct'],
            'budget_reason' => $economics['budget_reason'],
            'targeting' => $targeting,
            'sort_order' => $sort,
        ]);

        $sync = [];
        foreach ($products as $i => $p) {
            $sync[$p->id] = ['sort_order' => $i];
        }
        if (Schema::hasTable('marketing_campaign_adset_product')) {
            $adset->products()->sync($sync);
        }

        return $adset->load(['products.media', 'product']);
    }

    private function aggregateAdsetEconomics(array $products, float $campaignCap = 0): array
    {
        $okRows = [];
        foreach ($products as $product) {
            $row = $this->computeProductAdEconomics($product, $campaignCap);
            if ($row['ok'] ?? false) {
                $okRows[] = $row;
            }
        }
        if ($okRows === []) {
            $fallback = $this->computeProductAdEconomics($products[0], $campaignCap);

            $minBudget = $this->metaMinDailyBudgetMajor();

            return array_merge($fallback, [
                'ok' => false,
                'daily_budget' => $minBudget,
                'daily_budget_minor' => (int) round($minBudget * 100),
                'budget_reason' => $fallback['message'] ?? 'Margin too low',
            ]);
        }

        // Conservative: use the tightest (lowest) safe daily budget / CPA across products.
        usort($okRows, fn ($a, $b) => ($a['daily_budget'] <=> $b['daily_budget']));
        $picked = $okRows[0];
        if (count($okRows) > 1) {
            $picked['budget_reason'] = 'Multi-product ad set — using safest budget from lowest-margin item. '
                . ($picked['budget_reason'] ?? '');
        }

        return $picked;
    }

    public function autoTargetingForProducts(array $products): array
    {
        $names = collect($products)->map(fn ($p) => strtolower(
            trim(($p->name ?? '') . ' ' . ($p->category?->name ?? '') . ' ' . ($p->brand?->name ?? ''))
        ))->implode(' ');

        $genders = null;
        if (preg_match('/\b(women|woman|ladies|female|girl|earring|necklace|bracelet|ring|jewelry|jewellery)\b/', $names)) {
            $genders = [2]; // female-leaning catalog — Advantage can expand
        } elseif (preg_match('/\b(men|man|male|gents)\b/', $names)) {
            $genders = [1];
        }

        $ageMin = 18;
        $preferredAgeMax = 54;
        if (preg_match('/\b(kids|child|baby)\b/', $names)) {
            $ageMin = 18; // parents
            $preferredAgeMax = 45;
        }

        // Advantage+ audience: Meta rejects age_max < 65. Keep preferred age for UI only.
        $targeting = [
            'geo_locations' => ['countries' => ['PK']],
            'age_min' => $ageMin,
            'age_max' => 65,
            'preferred_age_max' => $preferredAgeMax,
            'targeting_automation' => ['advantage_audience' => 1],
            // Image → Feed only; video/reel products → Feed + Reels (editable in planner).
            // Never default Audience Network — low-quality / Eyecon-style inventory.
            'placements' => $this->defaultPlacementsForProducts($products),
            'placements_manual' => false,
            // Cost per result goal (COST_CAP) — mirrors Ads Manager “Cost per result goal”.
            'bid_strategy' => 'cost_cap',
            'cost_per_result_goal' => null,
            'call_to_action' => 'ORDER_NOW',
            // multi = many pics → many ads; one = 1 pic → 1 ad; carousel = many pics → 1 ad
            'creative_format' => 'multi',
            // Professional PK ecommerce copy — operator can switch in planner.
            'copy_template_id' => 'cod_order',
            'primary_text' => '',
            'headline' => '',
            'link_description' => '',
            'auto_note' => 'Advantage+ audience — Meta requires max age 65; preferred lean '
                . $ageMin . '–' . $preferredAgeMax . ' is stored as a suggestion only. '
                . 'Placements default FB/IG only (no Audience Network). Bid: Cost per result.',
        ];
        if ($genders) {
            $targeting['genders'] = $genders;
        }

        return $targeting;
    }

    /**
     * @return list<string>
     */
    public function imageDefaultPlacements(): array
    {
        return ['facebook_feed', 'instagram_feed'];
    }

    /**
     * @return list<string>
     */
    public function videoDefaultPlacements(): array
    {
        return [
            'facebook_feed',
            'facebook_reels',
            'instagram_feed',
            'instagram_reels',
        ];
    }

    /**
     * @param  array<int, mixed>|\Illuminate\Support\Collection  $products
     * @return list<string>
     */
    public function defaultPlacementsForProducts($products): array
    {
        return $this->productsHaveVideo($products)
            ? $this->videoDefaultPlacements()
            : $this->imageDefaultPlacements();
    }

    /**
     * @param  array<int, mixed>|\Illuminate\Support\Collection  $products
     */
    public function productsHaveVideo($products): bool
    {
        foreach ($products as $product) {
            if (!$product) {
                continue;
            }
            if (method_exists($product, 'relationLoaded')
                && $product->relationLoaded('videos')
                && $product->videos
                && $product->videos->count() > 0
            ) {
                return true;
            }
            if (method_exists($product, 'getMedia')) {
                foreach ($product->getMedia('product') as $media) {
                    $mime = strtolower((string) ($media->mime_type ?? ''));
                    if (str_starts_with($mime, 'video/')) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Allowed placement keys for planner UI → Meta targeting mapping.
     *
     * @return list<string>
     */
    public function allowedPlacementKeys(): array
    {
        return [
            'automatic',
            'facebook_feed',
            'facebook_story',
            'facebook_reels',
            'instagram_feed',
            'instagram_story',
            'instagram_reels',
            'instagram_explore',
            'messenger',
            'audience_network',
            'whatsapp',
        ];
    }

    /**
     * Meta call_to_action.type values usable with website link ads (value.link).
     *
     * @return list<string>
     */
    public function allowedCallToActionTypes(): array
    {
        return [
            'ORDER_NOW',
            'SHOP_NOW',
            'BUY_NOW',
            'LEARN_MORE',
            'GET_OFFER',
            'ADD_TO_CART',
            'SIGN_UP',
            'SUBSCRIBE',
            'CONTACT_US',
            'GET_QUOTE',
            'APPLY_NOW',
            'BOOK_NOW',
            'DOWNLOAD',
            'WATCH_MORE',
            'SEE_MORE',
            'VISIT_WEBSITE',
            'BROWSE_SHOP',
            'VIEW_PRODUCT',
            'SELL_NOW',
            'BUY',
            'GET_STARTED',
            'MESSAGE_PAGE',
            'WHATSAPP_MESSAGE',
            'DONATE_NOW',
            'GET_DIRECTIONS',
            'CALL_NOW',
            'OPEN_LINK',
            'NO_BUTTON',
            'SEND_A_GIFT',
            'PURCHASE_GIFT_CARDS',
            'SEE_SHOP',
            'FIND_OUT_MORE',
            'GET_DETAILS',
            'INQUIRE_NOW',
            'REQUEST_TIME',
            'BOOK_TRAVEL',
            'LISTEN_NOW',
            'WATCH_VIDEO',
            'EVENT_RSVP',
            'GET_SHOWTIMES',
            'START_ORDER',
            'VIEW_CART',
            'BUY_TICKETS',
            'FOLLOW_PAGE',
            'LIKE_PAGE',
            'SHARE',
        ];
    }

    public function normalizeCallToActionType($type): string
    {
        $cta = strtoupper(trim((string) $type));
        $allowed = array_fill_keys($this->allowedCallToActionTypes(), true);

        return isset($allowed[$cta]) ? $cta : 'ORDER_NOW';
    }

    /**
     * Built-in Meta ad copy templates (primary text / headline / link description).
     * Tokens: {{name}} {{price}} {{old_price}} {{discount}} {{currency}} {{cta}}
     *
     * @return list<array{id:string,label:string,blurb:string,primary_text:string,headline:string,link_description:string}>
     */
    public function adCopyTemplates(): array
    {
        return [
            [
                'id' => 'cod_order',
                'label' => 'COD · Order Now',
                'blurb' => 'Cash on delivery + clear Order Now CTA (best default for PK).',
                'primary_text' => "{{name}}\n\nCash on delivery available across Pakistan.\nTap Order Now — confirm size/color on the product page.",
                'headline' => '{{name}}',
                'link_description' => 'Order now · COD available',
            ],
            [
                'id' => 'sale_urgency',
                'label' => 'Sale · Limited offer',
                'blurb' => 'Discount / flash-sale pressure when {{discount}} is present.',
                'primary_text' => "{{discount}} OFF on {{name}}\n\nLimited-time offer — order today before the deal ends.\nSecure checkout · fast dispatch.",
                'headline' => '{{discount}} OFF · {{name}}',
                'link_description' => 'Was {{old_price}} · now {{price}}',
            ],
            [
                'id' => 'social_proof',
                'label' => 'Social proof · Trending',
                'blurb' => 'Trust / trending angle without fake numbers.',
                'primary_text' => "Trending now: {{name}}\n\nLoved by shoppers for everyday wear.\nOrder Now — easy returns & COD.",
                'headline' => 'Trending · {{name}}',
                'link_description' => 'Shop the look · {{price}}',
            ],
            [
                'id' => 'quality_style',
                'label' => 'Quality · Style',
                'blurb' => 'Premium / finish focused for jewellery & accessories.',
                'primary_text' => "{{name}}\n\nPremium finish · everyday comfort · gift-ready packing.\nOrder Now — see full details & photos on site.",
                'headline' => '{{name}}',
                'link_description' => 'Premium style · {{price}}',
            ],
            [
                'id' => 'short_clean',
                'label' => 'Short · Clean',
                'blurb' => 'Minimal primary text for feed/Reels.',
                'primary_text' => "{{name}} — {{price}}\nOrder Now.",
                'headline' => '{{name}}',
                'link_description' => '{{price}} · Order now',
            ],
            [
                'id' => 'pair_deal_en',
                'label' => 'Pair deal · EN (2 pairs)',
                'blurb' => 'Gold+Silver / 2-pair climber offer — English. Point ads at the Duo product.',
                'primary_text' => "Gold + Silver star ear climbers — 2 pairs for {{price}}\n\nSingle pair was {{old_price}} for two. This duo deal saves you money.\nNo extra piercing · climbs the ear · COD across Pakistan.\n\nTap Order Now — confirm on the product page.",
                'headline' => '2 pairs · {{price}}',
                'link_description' => 'Gold + Silver duo · COD',
            ],
            [
                'id' => 'pair_deal_ur',
                'label' => 'Pair deal · Roman Urdu',
                'blurb' => '2-pair climber offer — Roman Urdu for PK feed/Reels.',
                'primary_text' => "Gold + Silver star ear climbers — 2 pairs sirf {{price}}\n\nAlag alag lo to zyada; is duo deal mein dono pairs ek price pe.\nExtra piercing nahi · ear pe climb karta hai · poore Pakistan COD.\n\nOrder Now dabao — page pe confirm karo.",
                'headline' => '2 pairs · {{price}}',
                'link_description' => 'Duo deal · COD Pakistan',
            ],
            [
                'id' => 'custom',
                'label' => 'Custom copy',
                'blurb' => 'Use your own primary text, headline, and description below.',
                'primary_text' => '',
                'headline' => '',
                'link_description' => '',
            ],
        ];
    }

    public function normalizeCopyTemplateId($id): string
    {
        $id = strtolower(trim((string) $id));
        foreach ($this->adCopyTemplates() as $tpl) {
            if ($tpl['id'] === $id) {
                return $id;
            }
        }

        return 'cod_order';
    }

    /**
     * Resolve final Meta ad copy for a product from template + optional overrides.
     *
     * @return array{primary_text:string,headline:string,link_description:string,copy_template_id:string}
     */
    public function resolveProductAdCopy($product, array $targeting = [], ?string $ctaType = null): array
    {
        $templateId = $this->normalizeCopyTemplateId($targeting['copy_template_id'] ?? 'cod_order');
        $templates = collect($this->adCopyTemplates())->keyBy('id');
        $tpl = $templates->get($templateId) ?: $templates->get('cod_order');

        $overridePrimary = trim((string) ($targeting['primary_text'] ?? ''));
        $overrideHeadline = trim((string) ($targeting['headline'] ?? ''));
        $overrideDesc = trim((string) ($targeting['link_description'] ?? ''));

        $primary = $overridePrimary !== '' ? $overridePrimary : (string) ($tpl['primary_text'] ?? '');
        $headline = $overrideHeadline !== '' ? $overrideHeadline : (string) ($tpl['headline'] ?? '');
        $linkDesc = $overrideDesc !== '' ? $overrideDesc : (string) ($tpl['link_description'] ?? '');

        // Custom with empty fields → safe product fallback.
        if ($primary === '') {
            $primary = (string) ($product->name ?? 'Shop now');
        }
        if ($headline === '') {
            $headline = (string) ($product->name ?? 'Shop now');
        }

        $vars = $this->adCopyVariables($product, $ctaType ?: ($targeting['call_to_action'] ?? 'ORDER_NOW'));
        $primary = $this->interpolateAdCopy($primary, $vars);
        $headline = $this->interpolateAdCopy($headline, $vars);
        $linkDesc = $this->interpolateAdCopy($linkDesc, $vars);

        // If sale template but no discount, strip empty "OFF" awkwardness.
        $discountLabel = trim((string) ($vars['discount'] ?? ''));
        if ($discountLabel === '') {
            $primary = preg_replace('/\s*OFF\s*/i', ' ', $primary) ?? $primary;
            $headline = preg_replace('/\s*OFF\s*·?\s*/i', '', $headline) ?? $headline;
            $primary = preg_replace("/\n{3,}/", "\n\n", trim($primary)) ?? $primary;
        }

        return [
            'copy_template_id' => $templateId,
            'primary_text' => $this->sanitizeMetaAdText($primary, 500),
            'headline' => $this->sanitizeMetaAdText($headline, 40),
            'link_description' => $this->sanitizeMetaAdText($linkDesc, 30),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function adCopyVariables($product, string $ctaType = 'ORDER_NOW'): array
    {
        $name = trim((string) ($product->name ?? 'Product'));
        $selling = (float) ($product->selling_price ?? 0);
        $discountPct = (float) ($product->discount ?? 0);
        $effective = AppLibrary::productOfferPrice(
            $selling,
            $discountPct,
            $product->offer_start_date ?? null,
            $product->offer_end_date ?? null
        );
        $currency = 'Rs';
        try {
            $currencyId = Settings::group('site')->get('site_default_currency');
            $cur = \App\Models\Currency::find($currencyId);
            if ($cur && !empty($cur->symbol)) {
                $currency = (string) $cur->symbol;
            } elseif ($cur && !empty($cur->code)) {
                $currency = (string) $cur->code;
            }
        } catch (\Throwable $e) {
            // keep Rs
        }

        $hasDiscount = $discountPct > 0 && $effective > 0 && $effective < $selling;
        $ctaLabel = match (strtoupper($ctaType)) {
            'SHOP_NOW' => 'Shop Now',
            'BUY_NOW' => 'Buy Now',
            'LEARN_MORE' => 'Learn More',
            default => 'Order Now',
        };

        return [
            'name' => $name,
            'product_name' => $name,
            'price' => $currency . number_format($hasDiscount ? $effective : $selling, 0),
            'old_price' => $currency . number_format($selling, 0),
            'discount' => $hasDiscount ? (rtrim(rtrim(number_format($discountPct, 1), '0'), '.') . '%') : '',
            'currency' => $currency,
            'cta' => $ctaLabel,
        ];
    }

    private function interpolateAdCopy(string $text, array $vars): string
    {
        $out = $text;
        foreach ($vars as $key => $value) {
            $out = str_replace(['{{' . $key . '}}', '{' . $key . '}'], (string) $value, $out);
        }
        // Drop leftover empty token lines lightly.
        $out = preg_replace('/\{\{[a-z_]+\}\}/i', '', $out) ?? $out;

        return trim(preg_replace("/[ \t]+\n/", "\n", $out) ?? $out);
    }

    public function normalizeCreativeFormat($format): string
    {
        $f = strtolower(trim((string) $format));
        if ($f === 'carousel') {
            return 'carousel';
        }
        if ($f === 'one') {
            return 'one';
        }
        // multi, legacy "single" (meant 1 image = 1 ad / many pics many ads), empty → multi
        return 'multi';
    }

    /**
     * Map planner placement keys into Meta publisher/position targeting fields.
     * Empty / automatic → omit fields so Meta uses Advantage+ automatic placements.
     *
     * @param  list<string>|mixed  $placements
     * @return array<string, mixed>
     */
    public function mapPlacementsForMeta($placements): array
    {
        if (!is_array($placements) || $placements === []) {
            return [];
        }

        $allowed = array_fill_keys($this->allowedPlacementKeys(), true);
        $keys = [];
        foreach ($placements as $key) {
            $k = strtolower(trim((string) $key));
            if ($k !== '' && isset($allowed[$k])) {
                $keys[] = $k;
            }
        }
        $keys = array_values(array_unique($keys));
        if ($keys === [] || in_array('automatic', $keys, true)) {
            return [];
        }

        $platforms = [];
        $facebook = [];
        $instagram = [];
        $messenger = [];
        $audience = [];

        foreach ($keys as $key) {
            switch ($key) {
                case 'facebook_feed':
                    $platforms['facebook'] = true;
                    $facebook['feed'] = true;
                    break;
                case 'facebook_story':
                    $platforms['facebook'] = true;
                    $facebook['story'] = true;
                    break;
                case 'facebook_reels':
                    $platforms['facebook'] = true;
                    $facebook['facebook_reels'] = true;
                    break;
                case 'instagram_feed':
                    $platforms['instagram'] = true;
                    $instagram['stream'] = true;
                    break;
                case 'instagram_story':
                    $platforms['instagram'] = true;
                    $instagram['story'] = true;
                    break;
                case 'instagram_reels':
                    $platforms['instagram'] = true;
                    $instagram['reels'] = true;
                    break;
                case 'instagram_explore':
                    $platforms['instagram'] = true;
                    $instagram['explore'] = true;
                    break;
                case 'messenger':
                    $platforms['messenger'] = true;
                    $messenger['messenger_home'] = true;
                    break;
                case 'audience_network':
                    $platforms['audience_network'] = true;
                    $audience['classic'] = true;
                    break;
                case 'whatsapp':
                    $platforms['whatsapp'] = true;
                    break;
            }
        }

        if ($platforms === []) {
            return [];
        }

        $out = [
            'publisher_platforms' => array_keys($platforms),
        ];
        if ($facebook !== []) {
            $out['facebook_positions'] = array_keys($facebook);
        }
        if ($instagram !== []) {
            $out['instagram_positions'] = array_keys($instagram);
        }
        if ($messenger !== []) {
            $out['messenger_positions'] = array_keys($messenger);
        }
        if ($audience !== []) {
            $out['audience_network_positions'] = array_keys($audience);
        }

        return $out;
    }

    public function updateAdsetPlan(MarketingCampaign $campaign, MarketingCampaignAdset $adset, array $data): array
    {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }

        $pushed = $adset->isPushed();
        $force = !empty($data['force_pushed_edit']);

        // After Meta push: allow creative/placement/bid/budget edits without full re-plan.
        if ($pushed && !$force) {
            $incoming = is_array($data['targeting'] ?? null) ? $data['targeting'] : [];
            if (isset($data['creative_media_ids']) && is_array($data['creative_media_ids'])) {
                $incoming['creative_media_ids'] = $data['creative_media_ids'];
            }
            if (isset($data['creative_video_ids']) && is_array($data['creative_video_ids'])) {
                $incoming['creative_video_ids'] = $data['creative_video_ids'];
            }
            $allowed = [
                'creative_media_ids',
                'creative_video_ids',
                'creative_format',
                'call_to_action',
                'placements',
                'placements_manual',
                'bid_strategy',
                'cost_per_result_goal',
                'landing_path',
                'copy_template_id',
                'primary_text',
                'headline',
                'link_description',
                'age_min',
                'age_max',
                'preferred_age_max',
                'genders',
                'geo_locations',
                'targeting_automation',
            ];
            $patch = [];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $incoming)) {
                    $patch[$key] = $incoming[$key];
                }
            }
            $budgetChanged = false;
            if (isset($data['daily_budget'])) {
                $adset->daily_budget = max($this->metaMinDailyBudgetMajor(), (float) $data['daily_budget']);
                $budgetChanged = true;
            }
            if ($patch === [] && !$budgetChanged) {
                return [
                    'ok' => false,
                    'message' => 'Already on Meta — you can still change images / format / placements / cost goal here, then Apply to Meta.',
                ];
            }
            // array_replace keeps string/numeric product-id keys; array_merge reindexes them.
            if ($patch !== []) {
                $adset->targeting = $this->normalizeTargetingForStorage(
                    array_replace($adset->targeting ?? [], $patch)
                );
            }
            $adset->save();
            $fresh = $adset->fresh(['products.media', 'products.videos', 'product']);

            $syncMeta = !empty($data['sync_meta_delivery']);
            $deliveryKeys = ['placements', 'placements_manual', 'bid_strategy', 'cost_per_result_goal', 'age_min', 'geo_locations', 'genders'];
            $needsDeliverySync = $budgetChanged || count(array_intersect(array_keys($patch), $deliveryKeys)) > 0;
            $metaSync = null;
            if ($syncMeta && $needsDeliverySync) {
                $metaSync = $this->syncAdsetDeliveryToMeta($campaign, $fresh);
                $fresh = $adset->fresh(['products.media', 'products.videos', 'product']);
            }

            $message = 'Saved locally.';
            if ($metaSync) {
                $message = ($metaSync['ok'] ?? false)
                    ? ($metaSync['message'] ?? 'Applied on Meta.')
                    : ('Hub saved, but Meta sync failed: ' . ($metaSync['message'] ?? 'unknown'));
            } elseif ($needsDeliverySync) {
                $message = 'Delivery settings saved. Click “Apply delivery to Meta” to push placements / cost goal / budget.';
            } else {
                $message = 'Creatives updated locally. Use “Update creatives on Meta” to push new images.';
            }

            return [
                'ok' => (bool) (!$metaSync || ($metaSync['ok'] ?? false)),
                'message' => $message,
                'adset' => [
                    'id' => $fresh->id,
                    'name' => $fresh->name,
                    'targeting' => $fresh->targeting ?: new \stdClass(),
                    'daily_budget' => (float) $fresh->daily_budget,
                    'max_cpa' => (float) $fresh->max_cpa,
                    'is_draft' => (bool) ($fresh->is_draft ?? empty($fresh->external_adset_id)),
                    'external_adset_id' => $fresh->external_adset_id,
                ],
                'needs_meta_creative_refresh' => !$needsDeliverySync,
                'needs_meta_delivery_sync' => $needsDeliverySync && !$syncMeta,
                'meta_delivery' => $metaSync,
            ];
        }

        if (isset($data['name'])) {
            $adset->name = $this->sanitizeMetaAdText((string) $data['name'], 100);
        }
        if (array_key_exists('targeting', $data) && is_array($data['targeting'])) {
            $adset->targeting = $this->normalizeTargetingForStorage(
                array_replace($adset->targeting ?? [], $data['targeting'])
            );
        }
        if (isset($data['daily_budget'])) {
            $adset->daily_budget = max($this->metaMinDailyBudgetMajor(), (float) $data['daily_budget']);
        }
        if (isset($data['product_ids']) && is_array($data['product_ids'])) {
            $ids = array_values(array_unique(array_map('intval', $data['product_ids'])));
            if ($ids === []) {
                return ['ok' => false, 'message' => 'Ad set needs at least one product.'];
            }
            $products = Product::query()->with(['media', 'category:id,name', 'brand:id,name'])->whereIn('id', $ids)->get();
            if ($products->count() !== count($ids)) {
                return ['ok' => false, 'message' => 'One or more products not found.'];
            }
            $ordered = collect($ids)->map(fn ($id) => $products->firstWhere('id', $id))->filter()->all();
            $economics = $this->aggregateAdsetEconomics($ordered, (float) ($campaign->daily_budget ?: 0));
            $adset->fill([
                'product_id' => $ordered[0]->id,
                'daily_budget' => $economics['daily_budget'] ?? $adset->daily_budget,
                'selling_price' => $economics['selling_price'] ?? 0,
                'discount_percent' => $economics['discount_percent'] ?? 0,
                'effective_price' => $economics['effective_price'] ?? 0,
                'buying_price' => $economics['buying_price'] ?? 0,
                'shipping_cost' => $economics['shipping_cost'] ?? 0,
                'margin' => $economics['margin'] ?? 0,
                'max_cpa' => $economics['max_cpa'] ?? 0,
                'margin_share_pct' => $economics['margin_share_pct'] ?? 35,
                'budget_reason' => $economics['budget_reason'] ?? $adset->budget_reason,
            ]);
            if (empty($data['targeting'])) {
                // Preserve planner image picks when products change.
                $keptMedia = data_get($adset->targeting, 'creative_media_ids', []);
                $auto = $this->autoTargetingForProducts($ordered);
                if (is_array($keptMedia) && $keptMedia !== []) {
                    $productIdSet = array_fill_keys(array_map('strval', $ids), true);
                    $filtered = [];
                    foreach ($keptMedia as $pid => $mediaIds) {
                        if (isset($productIdSet[(string) (int) $pid]) && is_array($mediaIds) && $mediaIds !== []) {
                            $filtered[(string) (int) $pid] = array_values(array_unique(array_map('intval', $mediaIds)));
                        }
                    }
                    if ($filtered !== []) {
                        $auto['creative_media_ids'] = $filtered;
                    }
                }
                $adset->targeting = $auto;
            }
            if (Schema::hasTable('marketing_campaign_adset_product')) {
                $sync = [];
                foreach ($ordered as $i => $p) {
                    $sync[$p->id] = ['sort_order' => $i];
                }
                $adset->products()->sync($sync);
            }
        }

        $adset->save();

        $fresh = $adset->fresh(['products.media', 'product']);

        return [
            'ok' => true,
            'message' => 'Ad set updated.',
            'adset' => [
                'id' => $fresh->id,
                'name' => $fresh->name,
                'targeting' => $fresh->targeting ?: new \stdClass(),
                'daily_budget' => (float) $fresh->daily_budget,
                'is_draft' => (bool) ($fresh->is_draft ?? empty($fresh->external_adset_id)),
                'external_adset_id' => $fresh->external_adset_id,
            ],
        ];
    }

    public function copyAdset(
        MarketingCampaign $campaign,
        MarketingCampaignAdset $adset,
        ?int $targetCampaignId = null,
        ?int $targetAdsetId = null
    ): array {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }

        $target = $campaign;
        if ($targetCampaignId && (int) $targetCampaignId !== (int) $campaign->id) {
            $target = MarketingCampaign::query()->find($targetCampaignId);
            if (!$target) {
                return ['ok' => false, 'message' => 'Target campaign not found.'];
            }
            if (!$this->campaignIsMetaChannel($target->channel ?? 'meta')) {
                return ['ok' => false, 'message' => 'Target campaign is not a Meta channel.'];
            }
        }

        $adset->load(['products.media', 'products.category', 'products.brand', 'product']);
        $products = $adset->products->isNotEmpty()
            ? $adset->products->all()
            : array_filter([$adset->product]);
        if ($products === []) {
            return ['ok' => false, 'message' => 'Nothing to copy.'];
        }

        // Ensure products are linked on the target campaign catalog.
        foreach ($products as $product) {
            if ($product && !$target->products()->where('products.id', $product->id)->exists()) {
                $target->products()->syncWithoutDetaching([$product->id]);
            }
        }

        // Copy products into an existing draft ad set (campaign → ad set picker).
        if ($targetAdsetId) {
            $dest = MarketingCampaignAdset::query()
                ->where('marketing_campaign_id', $target->id)
                ->find($targetAdsetId);
            if (!$dest) {
                return ['ok' => false, 'message' => 'Target ad set not found in that campaign.'];
            }
            if ((int) $dest->id === (int) $adset->id) {
                return ['ok' => false, 'message' => 'Pick a different ad set.'];
            }

            $ids = $dest->products()->pluck('products.id')->map(fn ($id) => (int) $id)->all();
            if ($ids === [] && $dest->product_id) {
                $ids = [(int) $dest->product_id];
            }
            foreach ($products as $product) {
                if ($product) {
                    $ids[] = (int) $product->id;
                }
            }
            $ids = array_values(array_unique(array_filter($ids)));
            $copiedProductIds = [];
            foreach ($products as $product) {
                if ($product) {
                    $copiedProductIds[] = (int) $product->id;
                }
            }
            $copiedProductIds = array_values(array_unique(array_filter($copiedProductIds)));

            $planPayload = ['product_ids' => $ids];
            if ($dest->isPushed()) {
                // Allow product merge into live Meta ad sets without rewriting destination targeting.
                $planPayload['force_pushed_edit'] = true;
                if (is_array($dest->targeting) && $dest->targeting !== []) {
                    $planPayload['targeting'] = $dest->targeting;
                }
            }
            $updated = $this->updateAdsetPlan($target, $dest, $planPayload);
            if (!($updated['ok'] ?? false)) {
                return $updated;
            }

            // Merge useful creative picks when destination has none for a product.
            $dest->refresh();
            $srcTargeting = is_array($adset->targeting) ? $adset->targeting : [];
            $dstTargeting = is_array($dest->targeting) ? $dest->targeting : [];
            foreach (['creative_media_ids', 'creative_video_ids'] as $key) {
                $srcMap = is_array($srcTargeting[$key] ?? null) ? $srcTargeting[$key] : [];
                $dstMap = is_array($dstTargeting[$key] ?? null) ? $dstTargeting[$key] : [];
                foreach ($srcMap as $pid => $list) {
                    $pidKey = (string) (int) $pid;
                    if ($pidKey === '0' || ! is_array($list) || $list === []) {
                        continue;
                    }
                    if (! empty($dstMap[$pidKey]) || ! empty($dstMap[(string) $pid])) {
                        continue;
                    }
                    $dstMap[$pidKey] = array_values(array_unique(array_map('intval', $list)));
                }
                $dstTargeting[$key] = $dstMap;
            }
            $dest->update([
                'targeting' => $this->normalizeTargetingForStorage($dstTargeting),
            ]);

            $metaNote = '';
            $refreshed = null;
            if ($dest->isPushed()) {
                // Append only new creatives as PAUSED — never pause/edit existing Meta ads.
                $refreshed = $this->refreshAdsetCreativesOnMeta(
                    $target,
                    $dest->fresh(),
                    false,
                    true,
                    $copiedProductIds
                );
                if ($refreshed['ok'] ?? false) {
                    $metaNote = ' Added '
                        . (int) ($refreshed['ads_created'] ?? 0)
                        . ' new ad(s) as PAUSED. Existing ads were left unchanged.';
                } else {
                    $metaNote = ' Saved locally — existing Meta ads unchanged. Use “Update creatives on Meta” for the new products'
                        . (! empty($refreshed['message']) ? ' (' . $refreshed['message'] . ')' : '')
                        . '.';
                }
            }

            return [
                'ok' => true,
                'message' => 'Products copied into “'
                    . ($dest->name ?: 'Ad set')
                    . '” on “' . $target->name . '”.'
                    . $metaNote,
                'adset' => $dest->fresh(['products.media', 'product']),
                'target_campaign_id' => (int) $target->id,
                'target_adset_id' => (int) $dest->id,
                'merged' => true,
                'pushed_target' => $dest->isPushed(),
                'meta_refresh' => $refreshed,
            ];
        }

        $sort = (int) MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $target->id)
            ->max('sort_order') + 1;
        $copy = $this->createDraftAdset($target, $products, (float) ($target->daily_budget ?: $campaign->daily_budget ?: 0), $sort);
        $suffix = (int) $target->id === (int) $campaign->id
            ? ' (copy)'
            : ' (from ' . $this->sanitizeMetaAdText((string) $campaign->name, 40) . ')';
        $copy->update([
            'name' => $this->sanitizeMetaAdText(($adset->name ?: 'Ad set') . $suffix, 100),
            'targeting' => $adset->targeting ?: $copy->targeting,
            'daily_budget' => $adset->daily_budget ?: $copy->daily_budget,
        ]);

        return [
            'ok' => true,
            'message' => (int) $target->id === (int) $campaign->id
                ? 'Ad set copied as a new draft in this campaign.'
                : 'Ad set copied as a draft into “' . $target->name . '”. Push Ads from that campaign when ready.',
            'adset' => $copy->fresh(['products.media', 'product']),
            'target_campaign_id' => (int) $target->id,
        ];
    }

    /**
     * Move a Hub ad set to another Meta campaign.
     * Drafts: reassign locally. Pushed: Meta cannot move ad sets across campaigns —
     * we copy as draft to the target and leave the source (optionally pause on Meta).
     */
    public function moveAdsetToCampaign(
        MarketingCampaign $campaign,
        MarketingCampaignAdset $adset,
        int $targetCampaignId,
        bool $pauseSourceOnMeta = true
    ): array {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }
        if ((int) $targetCampaignId === (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Pick a different campaign.'];
        }

        $target = MarketingCampaign::query()->find($targetCampaignId);
        if (!$target) {
            return ['ok' => false, 'message' => 'Target campaign not found.'];
        }
        if (!$this->campaignIsMetaChannel($target->channel ?? 'meta')) {
            return ['ok' => false, 'message' => 'Target campaign is not a Meta channel.'];
        }

        // Draft: safe local reassign.
        if (!$adset->isPushed()) {
            $adset->load(['products', 'product']);
            $products = $adset->products->isNotEmpty()
                ? $adset->products
                : collect(array_filter([$adset->product]));
            foreach ($products as $product) {
                if ($product && !$target->products()->where('products.id', $product->id)->exists()) {
                    $target->products()->syncWithoutDetaching([$product->id]);
                }
            }
            $adset->marketing_campaign_id = $target->id;
            $adset->sort_order = (int) MarketingCampaignAdset::query()
                ->where('marketing_campaign_id', $target->id)
                ->max('sort_order') + 1;
            $adset->save();

            return [
                'ok' => true,
                'message' => 'Draft ad set moved to “' . $target->name . '”.',
                'target_campaign_id' => (int) $target->id,
                'adset' => $adset->fresh(['products.media', 'product']),
            ];
        }

        // Pushed: Meta API cannot move ad sets between campaigns — copy draft + optional pause.
        $copied = $this->copyAdset($campaign, $adset, $targetCampaignId);
        if (!($copied['ok'] ?? false)) {
            return $copied;
        }

        $paused = false;
        if ($pauseSourceOnMeta) {
            $pauseResult = $this->setAdsetStatus($campaign, $adset, 'PAUSED');
            $paused = (bool) ($pauseResult['ok'] ?? false);
        }

        return [
            'ok' => true,
            'message' => 'Pushed ad sets cannot move on Meta. Copied as a draft into “'
                . $target->name . '”'
                . ($paused ? ' and paused the source ad set on Meta.' : '.')
                . ' Open that campaign → Plan / Push Ads to go live.',
            'target_campaign_id' => (int) $target->id,
            'adset' => $copied['adset'] ?? null,
            'source_paused' => $paused,
            'copied' => true,
        ];
    }

    public function moveProductBetweenAdsets(
        MarketingCampaign $campaign,
        int $productId,
        int $fromAdsetId,
        int $toAdsetId
    ): array {
        $from = MarketingCampaignAdset::query()->where('marketing_campaign_id', $campaign->id)->find($fromAdsetId);
        $to = MarketingCampaignAdset::query()->where('marketing_campaign_id', $campaign->id)->find($toAdsetId);
        if (!$from || !$to) {
            return ['ok' => false, 'message' => 'Ad set not found.'];
        }
        if ($from->isPushed() || $to->isPushed()) {
            return ['ok' => false, 'message' => 'Move only works on draft (not-yet-pushed) ad sets. Copy first if needed.'];
        }

        $fromIds = $from->products()->pluck('products.id')->all();
        if ($fromIds === [] && $from->product_id) {
            $fromIds = [(int) $from->product_id];
        }
        if (!in_array($productId, array_map('intval', $fromIds), true)) {
            return ['ok' => false, 'message' => 'Product is not in the source ad set.'];
        }

        $newFrom = array_values(array_filter($fromIds, fn ($id) => (int) $id !== $productId));
        $toIds = $to->products()->pluck('products.id')->all();
        if ($toIds === [] && $to->product_id) {
            $toIds = [(int) $to->product_id];
        }
        $toIds[] = $productId;
        $toIds = array_values(array_unique(array_map('intval', $toIds)));

        if ($newFrom === []) {
            $from->delete();
        } else {
            $this->updateAdsetPlan($campaign, $from, ['product_ids' => $newFrom]);
        }
        $this->updateAdsetPlan($campaign, $to->fresh(), ['product_ids' => $toIds]);

        return [
            'ok' => true,
            'message' => 'Product moved.',
            'campaign' => $this->show($campaign->fresh()),
        ];
    }

    public function addProductToAdset(MarketingCampaign $campaign, MarketingCampaignAdset $adset, int $productId): array
    {
        if ($adset->isPushed()) {
            return ['ok' => false, 'message' => 'Cannot edit products on a pushed ad set — copy it first.'];
        }
        $ids = $adset->products()->pluck('products.id')->all();
        if ($ids === [] && $adset->product_id) {
            $ids = [(int) $adset->product_id];
        }
        $ids[] = $productId;

        return $this->updateAdsetPlan($campaign, $adset, ['product_ids' => array_values(array_unique($ids))]);
    }

    public function removeProductFromAdset(MarketingCampaign $campaign, MarketingCampaignAdset $adset, int $productId): array
    {
        if ($adset->isPushed()) {
            return ['ok' => false, 'message' => 'Cannot edit products on a pushed ad set — copy it first.'];
        }
        $ids = $adset->products()->pluck('products.id')->all();
        if ($ids === [] && $adset->product_id) {
            $ids = [(int) $adset->product_id];
        }
        $ids = array_values(array_filter($ids, fn ($id) => (int) $id !== $productId));
        if ($ids === []) {
            $adset->delete();

            return ['ok' => true, 'message' => 'Ad set removed (no products left).', 'deleted' => true];
        }

        return $this->updateAdsetPlan($campaign, $adset, ['product_ids' => $ids]);
    }

    public function addSpend(MarketingCampaign $campaign, array $data): MarketingCampaignSpend
    {
        $spend = $campaign->spends()->create([
            'spend_date' => $data['spend_date'] ?? now()->toDateString(),
            'spend' => (float) ($data['spend'] ?? 0),
            'currency' => $data['currency'] ?? $campaign->currency ?? $this->defaultCurrency(),
            'impressions' => $data['impressions'] ?? null,
            'clicks' => $data['clicks'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->mirrorSpendToAnalytics($campaign, $spend);

        return $spend;
    }

    public function deleteSpend(MarketingCampaignSpend $spend): void
    {
        $spend->delete();
    }

    public function performance(?string $from = null, ?string $to = null): array
    {
        $from = $from ?: now()->subDays(29)->toDateString();
        $to = $to ?: now()->toDateString();

        if (!Schema::hasTable('marketing_campaigns')) {
            return [
                'from' => $from,
                'to' => $to,
                'campaigns' => [],
                'totals' => ['spend' => 0, 'revenue' => 0, 'orders' => 0, 'roas' => null],
                'message' => 'Run php artisan migrate --force to create campaign tables.',
            ];
        }

        $siteId = $this->defaultAnalyticsSiteId();

        $campaigns = MarketingCampaign::query()
            ->with(['spends' => function ($q) use ($from, $to) {
                $q->whereBetween('spend_date', [$from, $to]);
            }])
            ->orderByDesc('id')
            ->get();

        $attribution = $this->campaignAttribution($siteId, $from, $to);

        $rows = $campaigns->map(function (MarketingCampaign $c) use ($attribution) {
            $key = strtolower((string) $c->utm_campaign);
            $attr = $attribution[$key] ?? ['orders' => 0, 'revenue' => 0.0, 'sessions' => 0];
            $metrics = $this->aggregateCampaignSpendMetrics($c->spends);
            $spend = (float) $metrics['spend'];
            $impressions = (int) $metrics['impressions'];
            $clicks = (int) $metrics['clicks'];
            $revenue = (float) $attr['revenue'];
            $orders = (int) $attr['orders'];

            return [
                'id' => $c->id,
                'name' => $c->name,
                'channel' => $c->channel,
                'status' => $c->status,
                'utm_campaign' => $c->utm_campaign,
                'tracking_url' => $c->tracking_url,
                'spend' => round($spend, 2),
                'impressions' => $impressions,
                'clicks' => $clicks,
                'sessions' => (int) $attr['sessions'],
                'orders' => $orders,
                'revenue' => round($revenue, 2),
                'roas' => $spend > 0 ? round($revenue / $spend, 2) : null,
                'cpa' => $orders > 0 && $spend > 0 ? round($spend / $orders, 2) : null,
                'cpc' => $clicks > 0 && $spend > 0 ? round($spend / $clicks, 2) : null,
                'cpm' => $impressions > 0 && $spend > 0 ? round(($spend / $impressions) * 1000, 2) : null,
                'ctr' => $impressions > 0 && $clicks > 0 ? round(($clicks / $impressions) * 100, 2) : null,
                'metric_source' => $metrics['source'],
                'revenue_source' => 'store_utm',
            ];
        })->values()->all();

        $totalSpend = array_sum(array_column($rows, 'spend'));
        $totalRevenue = array_sum(array_column($rows, 'revenue'));
        $totalOrders = array_sum(array_column($rows, 'orders'));
        $totalImpressions = array_sum(array_column($rows, 'impressions'));
        $totalClicks = array_sum(array_column($rows, 'clicks'));

        return [
            'from' => $from,
            'to' => $to,
            'campaigns' => $rows,
            'totals' => [
                'spend' => round($totalSpend, 2),
                'revenue' => round($totalRevenue, 2),
                'orders' => $totalOrders,
                'impressions' => $totalImpressions,
                'clicks' => $totalClicks,
                'roas' => $totalSpend > 0 ? round($totalRevenue / $totalSpend, 2) : null,
                'cpa' => $totalOrders > 0 && $totalSpend > 0 ? round($totalSpend / $totalOrders, 2) : null,
                'cpc' => $totalClicks > 0 && $totalSpend > 0 ? round($totalSpend / $totalClicks, 2) : null,
                'cpm' => $totalImpressions > 0 && $totalSpend > 0
                    ? round(($totalSpend / $totalImpressions) * 1000, 2)
                    : null,
                'ctr' => $totalImpressions > 0 && $totalClicks > 0
                    ? round(($totalClicks / $totalImpressions) * 100, 2)
                    : null,
            ],
            'labels' => [
                'spend' => 'Ad spend (Meta sync preferred; manual if no sync)',
                'revenue' => 'Store revenue attributed by Hub UTM (not Meta Ads Manager ROAS)',
                'orders' => 'Store purchases (1 per session; order_placed/confirmed deduped)',
            ],
        ];
    }

    /**
     * Prefer Meta Insights rows per day; fall back to manual spends so the same day is not stacked.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\MarketingCampaignSpend>  $spends
     * @return array{spend:float,impressions:int,clicks:int,source:string}
     */
    private function aggregateCampaignSpendMetrics($spends): array
    {
        $byDate = [];
        foreach ($spends as $row) {
            $date = optional($row->spend_date)->toDateString() ?: (string) $row->spend_date;
            if ($date === '') {
                continue;
            }
            $isMeta = trim((string) ($row->notes ?? '')) === 'meta-insights-sync';
            if (! isset($byDate[$date]) || ($isMeta && ! ($byDate[$date]['is_meta'] ?? false))) {
                $byDate[$date] = [
                    'spend' => (float) $row->spend,
                    'impressions' => (int) ($row->impressions ?? 0),
                    'clicks' => (int) ($row->clicks ?? 0),
                    'is_meta' => $isMeta,
                ];
            } elseif (! $isMeta && ! ($byDate[$date]['is_meta'] ?? false)) {
                $byDate[$date]['spend'] += (float) $row->spend;
                $byDate[$date]['impressions'] += (int) ($row->impressions ?? 0);
                $byDate[$date]['clicks'] += (int) ($row->clicks ?? 0);
            }
        }

        $spend = 0.0;
        $impressions = 0;
        $clicks = 0;
        $metaDays = 0;
        foreach ($byDate as $day) {
            $spend += (float) $day['spend'];
            $impressions += (int) $day['impressions'];
            $clicks += (int) $day['clicks'];
            if ($day['is_meta']) {
                $metaDays++;
            }
        }

        $source = 'none';
        if ($byDate !== []) {
            $source = $metaDays > 0
                ? ($metaDays === count($byDate) ? 'meta_insights' : 'mixed')
                : 'manual';
        }

        return [
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'source' => $source,
        ];
    }

    /**
     * Product-level ads P&amp;L for Campaign Hub.
     * Spend is allocated from campaign Meta/manual spends (no product-level Insights yet).
     * Revenue is store UTM (utm_content = product slug), session-deduped.
     *
     * @return array<string, mixed>
     */
    public function productProfitLoss(?string $from = null, ?string $to = null): array
    {
        $from = $from ?: now()->subDays(29)->toDateString();
        $to = $to ?: now()->toDateString();

        $labels = [
            'spend' => 'Allocated ad spend (campaign Meta Insights preferred; split across products by live/Meta ads weight)',
            'revenue' => 'Store revenue from Hub UTM where utm_content matches product slug (not Meta Ads Manager)',
            'profit' => 'Ad P&L = store revenue − allocated spend',
            'net_est' => 'Est. net = store revenue − est. COGS − allocated spend (uses product/ad-set buying + shipping when available)',
        ];

        if (! Schema::hasTable('marketing_campaigns') || ! Schema::hasTable('marketing_campaign_adsets')) {
            return [
                'from' => $from,
                'to' => $to,
                'products' => [],
                'totals' => $this->emptyProductProfitTotals(),
                'labels' => $labels,
                'message' => 'Run php artisan migrate --force to create campaign tables.',
            ];
        }

        $campaigns = MarketingCampaign::query()
            ->with([
                'spends' => fn ($q) => $q->whereBetween('spend_date', [$from, $to]),
                'adsets' => fn ($q) => $q->with([
                    'product' => fn ($pq) => $pq->select('id', 'name', 'slug', 'sku', 'buying_price', 'selling_price', 'shipping_cost')->with('media'),
                    'products' => fn ($pq) => $pq->select('products.id', 'products.name', 'products.slug', 'products.sku', 'products.buying_price', 'products.selling_price', 'products.shipping_cost')->with('media'),
                ])->orderBy('sort_order')->orderByDesc('id'),
            ])
            ->orderByDesc('id')
            ->get();

        /** @var array<int, array<string, mixed>> $byProduct */
        $byProduct = [];
        /** @var array<int, float> $campaignSpendById */
        $campaignSpendById = [];
        /** @var array<int, array<int, float>> $weights [campaignId][productId] */
        $weights = [];

        foreach ($campaigns as $campaign) {
            $metrics = $this->aggregateCampaignSpendMetrics($campaign->spends);
            $campaignSpendById[(int) $campaign->id] = (float) $metrics['spend'];
            $weights[(int) $campaign->id] = [];

            foreach ($campaign->adsets as $adset) {
                $productModels = $adset->products;
                if ($productModels->isEmpty() && $adset->product) {
                    $productModels = collect([$adset->product]);
                }
                if ($productModels->isEmpty()) {
                    continue;
                }

                $metaAds = is_array($adset->meta_ads) ? array_values($adset->meta_ads) : [];
                $adsOnMeta = 0;
                $adsRunning = 0;
                $adRows = [];
                foreach ($metaAds as $ad) {
                    if (! is_array($ad) && ! is_object($ad)) {
                        continue;
                    }
                    $row = (array) $ad;
                    $id = (string) ($row['id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    $eff = strtoupper((string) ($row['effective_status'] ?? $row['status'] ?? ''));
                    $configured = strtoupper((string) ($row['configured_status'] ?? $row['status'] ?? ''));
                    $isActive = $eff === 'ACTIVE' || ($eff === '' && $configured === 'ACTIVE');
                    $adsOnMeta++;
                    if ($isActive) {
                        $adsRunning++;
                    }
                    $adRows[] = [
                        'id' => $id,
                        'name' => (string) ($row['name'] ?? ('Ad '.$id)),
                        'status' => $configured ?: $eff ?: 'UNKNOWN',
                        'effective_status' => $eff ?: $configured,
                        'is_active' => $isActive,
                        'thumbnail' => $row['thumbnail_url'] ?? $row['thumbnail'] ?? $row['image_url'] ?? null,
                        'adset_id' => (int) $adset->id,
                        'adset_name' => (string) ($adset->name ?: ''),
                        'campaign_id' => (int) $campaign->id,
                        'campaign_name' => (string) $campaign->name,
                    ];
                }

                $productCount = max(1, $productModels->count());
                $adWeightBase = $adsOnMeta > 0 ? $adsOnMeta : 1.0;
                $weightEach = $adWeightBase / $productCount;
                $adsetActive = strtoupper((string) ($adset->meta_effective_status ?: $adset->status)) === 'ACTIVE'
                    && ! empty($adset->external_adset_id);
                $isDraft = (bool) ($adset->is_draft ?? empty($adset->external_adset_id));

                foreach ($productModels as $product) {
                    $pid = (int) $product->id;
                    if (! isset($byProduct[$pid])) {
                        $slug = Str::slug((string) ($product->slug ?: $product->name ?: ('product-'.$pid)))
                            ?: ('product-'.$pid);
                        $byProduct[$pid] = [
                            'id' => $pid,
                            'name' => (string) $product->name,
                            'sku' => (string) ($product->sku ?? ''),
                            'slug' => (string) ($product->slug ?? ''),
                            'utm_content' => $slug,
                            'thumb' => (string) ($product->thumb ?? ''),
                            'selling_price' => (float) ($product->selling_price ?? 0),
                            'buying_price' => (float) ($product->buying_price ?? 0),
                            'shipping_cost' => (float) ($product->shipping_cost ?? 0),
                            'ads_on_meta' => 0,
                            'ads_running' => 0,
                            'adsets_total' => 0,
                            'adsets_on_meta' => 0,
                            'adsets_active' => 0,
                            'daily_budget' => 0.0,
                            'campaigns' => [],
                            'ads' => [],
                            'unit_cogs_est' => null,
                        ];
                    }

                    $byProduct[$pid]['adsets_total']++;
                    if (! empty($adset->external_adset_id)) {
                        $byProduct[$pid]['adsets_on_meta']++;
                    }
                    if ($adsetActive) {
                        $byProduct[$pid]['adsets_active']++;
                    }
                    if (! $isDraft) {
                        $byProduct[$pid]['daily_budget'] += (float) ($adset->daily_budget ?? 0);
                    }

                    // Same Meta ads appear under each product in a multi-product ad set.
                    $byProduct[$pid]['ads_on_meta'] += $adsOnMeta;
                    $byProduct[$pid]['ads_running'] += $adsRunning;

                    $cid = (int) $campaign->id;
                    if (! isset($byProduct[$pid]['campaigns'][$cid])) {
                        $byProduct[$pid]['campaigns'][$cid] = [
                            'id' => $cid,
                            'name' => (string) $campaign->name,
                            'utm_campaign' => (string) ($campaign->utm_campaign ?? ''),
                        ];
                    }

                    foreach ($adRows as $adRow) {
                        $key = $adRow['id'].'@'.$adRow['adset_id'];
                        if (! isset($byProduct[$pid]['ads'][$key])) {
                            $byProduct[$pid]['ads'][$key] = $adRow;
                        }
                    }

                    $unitCogs = null;
                    $buy = (float) ($adset->buying_price ?? 0);
                    $ship = (float) ($adset->shipping_cost ?? 0);
                    if ($buy > 0 || $ship > 0) {
                        $unitCogs = $buy + $ship;
                    } elseif ((float) ($product->buying_price ?? 0) > 0 || (float) ($product->shipping_cost ?? 0) > 0) {
                        $unitCogs = (float) $product->buying_price + (float) $product->shipping_cost;
                    }
                    if ($unitCogs !== null) {
                        $prev = $byProduct[$pid]['unit_cogs_est'];
                        $byProduct[$pid]['unit_cogs_est'] = $prev === null
                            ? $unitCogs
                            : min((float) $prev, $unitCogs);
                    }

                    $weights[$cid][$pid] = ($weights[$cid][$pid] ?? 0) + $weightEach;
                }
            }
        }

        // Allocate campaign spend by product weights.
        foreach ($campaignSpendById as $cid => $spend) {
            $w = $weights[$cid] ?? [];
            $sum = array_sum($w);
            if ($spend <= 0 || $sum <= 0) {
                continue;
            }
            foreach ($w as $pid => $weight) {
                if (! isset($byProduct[$pid])) {
                    continue;
                }
                $byProduct[$pid]['spend'] = ($byProduct[$pid]['spend'] ?? 0)
                    + ($spend * ((float) $weight / $sum));
            }
        }

        $siteId = $this->defaultAnalyticsSiteId();
        $contentAttribution = $this->productContentAttribution($siteId, $from, $to);

        $productsOut = [];
        $totalSpend = 0.0;
        $totalRevenue = 0.0;
        $totalOrders = 0;
        $totalCogs = 0.0;
        $profitCount = 0;
        $lossCount = 0;
        $breakEvenCount = 0;
        $uniqueLiveAds = [];

        foreach ($byProduct as $pid => $row) {
            $slugKey = strtolower((string) $row['utm_content']);
            $attr = $contentAttribution[$slugKey]
                ?? $contentAttribution[strtolower((string) ($row['slug'] ?? ''))]
                ?? ['orders' => 0, 'revenue' => 0.0, 'sessions' => 0];

            // Also try product-{id}
            $alt = 'product-'.$pid;
            if (($attr['orders'] ?? 0) === 0 && isset($contentAttribution[$alt])) {
                $attr = $contentAttribution[$alt];
            }

            $spend = round((float) ($row['spend'] ?? 0), 2);
            $revenue = round((float) ($attr['revenue'] ?? 0), 2);
            $orders = (int) ($attr['orders'] ?? 0);
            $sessions = (int) ($attr['sessions'] ?? 0);
            $unitCogs = $row['unit_cogs_est'] !== null ? round((float) $row['unit_cogs_est'], 2) : null;
            $cogs = $unitCogs !== null ? round($unitCogs * $orders, 2) : null;
            $profit = round($revenue - $spend, 2);
            $netEst = $cogs !== null ? round($revenue - $cogs - $spend, 2) : null;

            $result = 'no_data';
            if ($spend > 0 || $revenue > 0) {
                if ($profit > 0.5) {
                    $result = 'profit';
                    $profitCount++;
                } elseif ($profit < -0.5) {
                    $result = 'loss';
                    $lossCount++;
                } else {
                    $result = 'break_even';
                    $breakEvenCount++;
                }
            }

            $ads = array_values($row['ads']);
            usort($ads, function ($a, $b) {
                return ((int) ($b['is_active'] ?? false)) <=> ((int) ($a['is_active'] ?? false))
                    ?: strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });

            // Spread product store metrics evenly across ads for visibility (not Meta ad Insights).
            $adCount = max(1, count($ads));
            $adsWithShare = array_map(function ($ad) use ($revenue, $orders, $sessions, $spend, $adCount) {
                return [
                    ...$ad,
                    'sessions_share' => round($sessions / $adCount, 1),
                    'orders_share' => round($orders / $adCount, 2),
                    'revenue_share' => round($revenue / $adCount, 2),
                    'spend_share' => round($spend / $adCount, 2),
                    'profit_share' => round(($revenue - $spend) / $adCount, 2),
                ];
            }, $ads);

            $productsOut[] = [
                'id' => $pid,
                'name' => $row['name'],
                'sku' => $row['sku'],
                'slug' => $row['slug'],
                'utm_content' => $row['utm_content'],
                'thumb' => $row['thumb'],
                'selling_price' => round((float) $row['selling_price'], 2),
                'ads_on_meta' => (int) $row['ads_on_meta'],
                'ads_running' => (int) $row['ads_running'],
                'adsets_total' => (int) $row['adsets_total'],
                'adsets_on_meta' => (int) $row['adsets_on_meta'],
                'adsets_active' => (int) $row['adsets_active'],
                'daily_budget' => round((float) $row['daily_budget'], 2),
                'campaigns' => array_values($row['campaigns']),
                'sessions' => $sessions,
                'orders' => $orders,
                'spend' => $spend,
                'revenue' => $revenue,
                'roas' => $spend > 0 ? round($revenue / $spend, 2) : null,
                'cpa' => $orders > 0 && $spend > 0 ? round($spend / $orders, 2) : null,
                'unit_cogs_est' => $unitCogs,
                'cogs_est' => $cogs,
                'profit' => $profit,
                'net_est' => $netEst,
                'result' => $result,
                'ads' => $adsWithShare,
            ];

            $totalSpend += $spend;
            $totalRevenue += $revenue;
            $totalOrders += $orders;
            if ($cogs !== null) {
                $totalCogs += $cogs;
            }
            foreach ($ads as $ad) {
                if (! empty($ad['is_active'])) {
                    $uniqueLiveAds[(string) $ad['id']] = true;
                }
            }
        }

        usort($productsOut, function ($a, $b) {
            // Loss first (most negative), then profit, then no_data by spend/ads.
            $rank = ['loss' => 0, 'break_even' => 1, 'profit' => 2, 'no_data' => 3];
            $ra = $rank[$a['result']] ?? 9;
            $rb = $rank[$b['result']] ?? 9;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            if ($a['result'] === 'loss') {
                return $a['profit'] <=> $b['profit'];
            }

            return $b['spend'] <=> $a['spend'];
        });

        $totalProfit = round($totalRevenue - $totalSpend, 2);
        $hasCogs = collect($productsOut)->contains(fn ($p) => $p['cogs_est'] !== null);

        return [
            'from' => $from,
            'to' => $to,
            'products' => $productsOut,
            'totals' => [
                'products' => count($productsOut),
                'products_profit' => $profitCount,
                'products_loss' => $lossCount,
                'products_break_even' => $breakEvenCount,
                'ads_running' => count($uniqueLiveAds),
                'spend' => round($totalSpend, 2),
                'revenue' => round($totalRevenue, 2),
                'orders' => $totalOrders,
                'roas' => $totalSpend > 0 ? round($totalRevenue / $totalSpend, 2) : null,
                'cpa' => $totalOrders > 0 && $totalSpend > 0 ? round($totalSpend / $totalOrders, 2) : null,
                'cogs_est' => $hasCogs ? round($totalCogs, 2) : null,
                'profit' => $totalProfit,
                'net_est' => $hasCogs ? round($totalRevenue - $totalCogs - $totalSpend, 2) : null,
                'result' => $totalSpend > 0 || $totalRevenue > 0
                    ? ($totalProfit > 0.5 ? 'profit' : ($totalProfit < -0.5 ? 'loss' : 'break_even'))
                    : 'no_data',
            ],
            'labels' => $labels,
            'message' => $productsOut === []
                ? 'No campaign products yet. Plan / push ad sets with products to see P&L.'
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyProductProfitTotals(): array
    {
        return [
            'products' => 0,
            'products_profit' => 0,
            'products_loss' => 0,
            'products_break_even' => 0,
            'ads_running' => 0,
            'spend' => 0,
            'revenue' => 0,
            'orders' => 0,
            'roas' => null,
            'cpa' => null,
            'cogs_est' => null,
            'profit' => 0,
            'net_est' => null,
            'result' => 'no_data',
        ];
    }

    /**
     * Store purchases keyed by analytics_sessions.content (utm_content), 1 order/session.
     *
     * @return array<string, array{sessions:int,orders:int,revenue:float}>
     */
    private function productContentAttribution(?int $siteId, string $from, string $to): array
    {
        if (! $siteId || ! AnalyticsSchema::hasTable('analytics_sessions') || ! AnalyticsSchema::hasTable('analytics_events')) {
            return [];
        }

        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();

        $sessions = DB::table('analytics_sessions')
            ->where('site_id', $siteId)
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->whereBetween('started_at', [$fromAt, $toAt])
            ->select('content', DB::raw('COUNT(*) as sessions'))
            ->groupBy('content')
            ->pluck('sessions', 'content')
            ->all();

        $orders = DB::query()
            ->fromSub(function ($q) use ($siteId, $fromAt, $toAt) {
                $q->from('analytics_events as e')
                    ->join('analytics_sessions as s', 's.id', '=', 'e.session_id')
                    ->where('e.site_id', $siteId)
                    ->whereIn('e.event_name', ['order_placed', 'order_confirmed', 'Purchase'])
                    ->whereNotNull('s.content')
                    ->where('s.content', '!=', '')
                    ->whereBetween('e.occurred_at', [$fromAt, $toAt])
                    ->groupBy('s.content', 'e.session_id')
                    ->select(
                        's.content',
                        'e.session_id',
                        DB::raw('MAX(COALESCE(e.revenue, 0)) as revenue')
                    );
            }, 'purchase_sessions')
            ->select(
                'content',
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(revenue) as revenue')
            )
            ->groupBy('content')
            ->get();

        $out = [];
        foreach ($sessions as $content => $count) {
            $key = strtolower((string) $content);
            $out[$key] = [
                'sessions' => (int) $count,
                'orders' => 0,
                'revenue' => 0.0,
            ];
        }
        foreach ($orders as $row) {
            $key = strtolower((string) $row->content);
            $out[$key] = [
                'sessions' => (int) ($out[$key]['sessions'] ?? 0),
                'orders' => (int) $row->orders,
                'revenue' => (float) $row->revenue,
            ];
        }

        return $out;
    }

    public function catalogFeed(bool $includeItems = true): array
    {
        $currency = $this->defaultCurrency();
        $base = rtrim(config('app.url'), '/');
        $company = Settings::group('company')->get('company_name') ?: config('app.name');

        $query = Product::query()
            ->with(['brand:id,name', 'category:id,name', 'media'])
            ->where('status', \App\Enums\Status::ACTIVE)
            ->orderBy('id');

        $count = (clone $query)->count();
        $items = [];

        if ($includeItems) {
            $query->chunkById(200, function ($products) use (&$items, $currency, $base, $company) {
                foreach ($products as $product) {
                    $price = (float) ($product->selling_price ?? 0);
                    $items[] = [
                        'id' => (string) $product->id,
                        'title' => $product->name,
                        'description' => Str::limit(strip_tags((string) ($product->description ?? $product->name)), 5000),
                        'availability' => 'in stock',
                        'condition' => 'new',
                        'price' => number_format($price, 2, '.', '') . ' ' . $currency,
                        'link' => $base . '/product/' . $product->slug,
                        'image_link' => $product->cover ?: $product->image,
                        'brand' => $product->brand?->name ?: $company,
                        'google_product_category' => $product->category?->name,
                    ];
                }
            });
        }

        return [
            'count' => $count,
            'currency' => $currency,
            'items' => $items,
            'csv_url' => url('/feeds/meta-catalog.csv'),
            'instructions' => 'Use this CSV URL in Meta Commerce Manager → Catalog → Data Sources.',
        ];
    }

    public function catalogCsv(): string
    {
        $feed = $this->catalogFeed(true);
        $headers = ['id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand', 'google_product_category'];
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, $headers);
        foreach ($feed['items'] as $item) {
            fputcsv($fh, array_map(fn ($h) => $item[$h] ?? '', $headers));
        }
        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);

        return $csv;
    }

    public function audienceExport(string $segment = 'all', bool $includeRows = true): array
    {
        $query = User::query()->whereNotNull('email')->where('email', '!=', '');

        if ($segment !== 'all' && AnalyticsSchema::hasTable('analytics_customer_scores')) {
            $siteId = $this->defaultAnalyticsSiteId();
            $userIds = DB::table('analytics_customer_scores')
                ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
                ->where('segment_slug', $segment)
                ->whereNotNull('user_id')
                ->pluck('user_id');
            $query->whereIn('id', $userIds);
        }

        $count = (clone $query)->count();
        $rows = [];

        if ($includeRows) {
            $query->orderBy('id')->limit(10000)->get(['id', 'name', 'email', 'phone'])
                ->each(function (User $user) use (&$rows) {
                    $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [''];
                    $rows[] = [
                        'email' => strtolower(trim((string) $user->email)),
                        'email_hash' => hash('sha256', strtolower(trim((string) $user->email))),
                        'phone' => preg_replace('/\D+/', '', (string) ($user->phone ?? '')),
                        'fn' => strtolower(trim($parts[0] ?? '')),
                        'ln' => strtolower(trim($parts[1] ?? '')),
                    ];
                });
        }

        return [
            'segment' => $segment,
            'count' => $count,
            'rows' => $rows,
            'meta_ready' => true,
            'note' => 'Upload CSV in Meta Ads Manager → Audiences → Customer list.',
        ];
    }

    public function audienceCsv(string $segment = 'all'): string
    {
        $export = $this->audienceExport($segment, true);
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['email', 'phone', 'fn', 'ln']);
        foreach ($export['rows'] as $row) {
            fputcsv($fh, [$row['email'], $row['phone'], $row['fn'], $row['ln']]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);

        return $csv;
    }

    /**
     * Optional Graph API custom audience sync when Marketing API token + ad account are set.
     */
    public function syncAudienceToMeta(string $segment = 'all'): array
    {
        $token = Settings::group('site')->get('site_meta_marketing_token')
            ?: Settings::group('site')->get('site_facebook_capi_token');
        $adAccount = Settings::group('site')->get('site_meta_ad_account_id');

        if (!$token || !$adAccount) {
            return [
                'synced' => false,
                'message' => 'Set Meta Marketing token and Ad Account ID in Facebook CAPI settings, or download CSV for manual upload.',
            ];
        }

        $export = $this->audienceExport($segment);
        if ($export['count'] === 0) {
            return ['synced' => false, 'message' => 'No customers in this segment.'];
        }

        $accountId = str_starts_with((string) $adAccount, 'act_') ? $adAccount : ('act_' . $adAccount);

        $create = Http::asForm()->post("https://graph.facebook.com/v19.0/{$accountId}/customaudiences", [
            'access_token' => $token,
            'name' => 'Shopperzz ' . $segment . ' ' . now()->format('Y-m-d'),
            'subtype' => 'CUSTOM',
            'description' => 'Synced from Shopperzz segment: ' . $segment,
            'customer_file_source' => 'USER_PROVIDED_ONLY',
        ]);

        if (!$create->successful()) {
            return [
                'synced' => false,
                'message' => 'Meta audience create failed: ' . ($create->json('error.message') ?? $create->body()),
            ];
        }

        $audienceId = $create->json('id');
        $schema = ['EMAIL', 'PHONE', 'FN', 'LN'];
        $payload = [];
        foreach (array_slice($export['rows'], 0, 10000) as $row) {
            $payload[] = [
                $row['email_hash'],
                $row['phone'] ? hash('sha256', $row['phone']) : '',
                $row['fn'] ? hash('sha256', $row['fn']) : '',
                $row['ln'] ? hash('sha256', $row['ln']) : '',
            ];
        }

        $users = Http::asForm()->post("https://graph.facebook.com/v19.0/{$audienceId}/users", [
            'access_token' => $token,
            'payload' => json_encode([
                'schema' => $schema,
                'data' => $payload,
            ]),
        ]);

        if (!$users->successful()) {
            return [
                'synced' => false,
                'audience_id' => $audienceId,
                'message' => 'Audience created but user upload failed: ' . ($users->json('error.message') ?? $users->body()),
            ];
        }

        return [
            'synced' => true,
            'audience_id' => $audienceId,
            'uploaded' => count($payload),
            'message' => 'Custom audience synced to Meta.',
        ];
    }

    /**
     * Pull Meta Ads Insights (campaign level, daily) into marketing_campaign_spends.
     * Matches Hub campaigns by external_campaign_id. Upserts by (campaign, spend_date, meta-sync note).
     *
     * @return array{ok:bool,message:string,updated?:int,skipped?:int,errors?:list<string>}
     */
    public function syncMetaInsightsSpends(?string $from = null, ?string $to = null): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Set Meta Ad Account ID and Marketing API token in Facebook CAPI settings.',
            ];
        }

        $from = $from ?: now()->subDays(29)->toDateString();
        $to = $to ?: now()->toDateString();

        $hubCampaigns = MarketingCampaign::query()
            ->whereNotNull('external_campaign_id')
            ->where('external_campaign_id', '!=', '')
            ->get(['id', 'external_campaign_id', 'name', 'currency', 'channel', 'utm_campaign']);

        if ($hubCampaigns->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'No Hub campaigns linked to Meta (missing external_campaign_id). Push a campaign first.',
            ];
        }

        $byExternal = $hubCampaigns->keyBy(fn (MarketingCampaign $c) => (string) $c->external_campaign_id);
        $ids = $byExternal->keys()->all();

        $response = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$accountId}/insights", [
            'access_token' => $token,
            'level' => 'campaign',
            'fields' => 'campaign_id,campaign_name,spend,impressions,clicks,date_start',
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $from, 'until' => $to]),
            'filtering' => json_encode([[
                'field' => 'campaign.id',
                'operator' => 'IN',
                'value' => $ids,
            ]]),
            'limit' => 500,
        ]);

        if (!$response->successful()) {
            // Fallback without filtering (some accounts reject campaign.id filter).
            $response = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$accountId}/insights", [
                'access_token' => $token,
                'level' => 'campaign',
                'fields' => 'campaign_id,campaign_name,spend,impressions,clicks,date_start',
                'time_increment' => 1,
                'time_range' => json_encode(['since' => $from, 'until' => $to]),
                'limit' => 500,
            ]);
        }

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => 'Meta Insights failed: ' . $this->formatMetaError($response),
            ];
        }

        $rows = $response->json('data') ?? [];
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $noteTag = 'meta-insights-sync';

        foreach ($rows as $row) {
            $campaignId = (string) ($row['campaign_id'] ?? '');
            $hub = $byExternal->get($campaignId);
            if (!$hub) {
                $skipped++;
                continue;
            }

            $date = (string) ($row['date_start'] ?? '');
            if ($date === '') {
                $skipped++;
                continue;
            }

            $spend = round((float) ($row['spend'] ?? 0), 2);
            $impressions = isset($row['impressions']) ? (int) $row['impressions'] : null;
            $clicks = isset($row['clicks']) ? (int) $row['clicks'] : null;
            $currency = $hub->currency ?: $this->defaultCurrency();

            try {
                $existing = MarketingCampaignSpend::query()
                    ->where('marketing_campaign_id', $hub->id)
                    ->whereDate('spend_date', $date)
                    ->where('notes', $noteTag)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'spend' => $spend,
                        'currency' => $currency,
                        'impressions' => $impressions,
                        'clicks' => $clicks,
                    ]);
                } else {
                    $created = $hub->spends()->create([
                        'spend_date' => $date,
                        'spend' => $spend,
                        'currency' => $currency,
                        'impressions' => $impressions,
                        'clicks' => $clicks,
                        'notes' => $noteTag,
                    ]);
                    $this->mirrorSpendToAnalytics($hub, $created);
                }
                $updated++;
            } catch (\Throwable $e) {
                $errors[] = ($hub->name ?: $campaignId) . ': ' . $e->getMessage();
            }
        }

        return [
            'ok' => true,
            'message' => "Synced {$updated} Meta Insights day(s) ({$from} → {$to})."
                . ($skipped ? " Skipped {$skipped} unmatched row(s)." : ''),
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * Create a Meta Lookalike Audience from a freshly synced (or provided) Custom Audience.
     *
     * @return array{ok:bool,message:string,lookalike_id?:string,source_audience_id?:string}
     */
    public function createLookalikeAudience(string $segment = 'all', float $ratio = 0.01, string $country = 'PK'): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Set Meta Ad Account ID and Marketing API token in Facebook CAPI settings.',
            ];
        }

        $ratio = max(0.01, min(0.20, $ratio));
        $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $country) ?: 'PK', 0, 2));

        $sync = $this->syncAudienceToMeta($segment);
        if (empty($sync['synced']) || empty($sync['audience_id'])) {
            return [
                'ok' => false,
                'message' => $sync['message'] ?? 'Could not create source Custom Audience for lookalike.',
                'source_audience_id' => $sync['audience_id'] ?? null,
            ];
        }

        $sourceId = (string) $sync['audience_id'];
        $create = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/customaudiences", [
            'access_token' => $token,
            'name' => 'Shopperzz LAL ' . $segment . ' ' . (int) round($ratio * 100) . '% ' . now()->format('Y-m-d'),
            'subtype' => 'LOOKALIKE',
            'origin_audience_id' => $sourceId,
            'lookalike_spec' => json_encode([
                'type' => 'similarity',
                'country' => $country,
                'ratio' => $ratio,
            ]),
        ]);

        if (!$create->successful()) {
            return [
                'ok' => false,
                'source_audience_id' => $sourceId,
                'message' => 'Lookalike create failed: ' . $this->formatMetaError($create),
            ];
        }

        return [
            'ok' => true,
            'source_audience_id' => $sourceId,
            'lookalike_id' => (string) ($create->json('id') ?? ''),
            'message' => 'Lookalike audience created on Meta (' . (int) round($ratio * 100) . '% / ' . $country . ').',
        ];
    }

    public function testMetaConnection(): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Ad Account ID and Marketing API Token in Facebook CAPI settings first.',
                'billing' => $this->emptyBillingStatus($accountId ?? null),
            ];
        }

        $tokenInfo = $this->inspectMetaTokenIdentity($token);
        $tokenSource = Settings::group('site')->get('site_meta_marketing_token')
            ? 'site_meta_marketing_token'
            : 'site_facebook_capi_token';

        $billing = $this->inspectMetaBilling($token, $accountId);
        if (!($billing['account_ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $billing['message'] ?? 'Could not reach Meta ad account.',
                'ad_account_id' => $accountId,
                'billing' => $billing,
                'token' => $tokenInfo,
                'token_source' => $tokenSource,
                'ads_manager_url' => $this->adsManagerCampaignUrl($accountId),
                'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
            ];
        }

        $listed = $this->listMetaCampaigns(10);
        $ready = (bool) ($billing['ready'] ?? false);
        $state = (string) ($billing['state'] ?? '');
        $who = trim((string) (($tokenInfo['name'] ?? '') ?: ($tokenInfo['id'] ?? '')));

        return [
            'ok' => true,
            'message' => $state === 'access_blocked'
                ? ('Meta connected as ' . ($who !== '' ? $who : 'unknown token user') . ', but billing/status API access is blocked for this ad account.')
                : ($ready
                    ? ('Meta Marketing API connected as ' . ($who !== '' ? $who : 'token user') . ' — billing ready.')
                    : ('Meta Marketing API connected as ' . ($who !== '' ? $who : 'token user') . ' — add a payment method before Push Ads.')),
            'ad_account_id' => $billing['ad_account_id'] ?? $accountId,
            'name' => $billing['name'] ?? null,
            'currency' => $billing['currency'] ?? null,
            'timezone' => $billing['timezone'] ?? null,
            'account_status' => $billing['account_status'] ?? null,
            'billing' => $billing,
            'billing_ready' => $ready,
            'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
            'token' => $tokenInfo,
            'token_source' => $tokenSource,
            'recent_campaigns' => $listed['campaigns'] ?? [],
            'recent_campaigns_message' => $listed['message'] ?? null,
            'ads_manager_url' => $this->adsManagerCampaignUrl($accountId),
        ];
    }

    /**
     * Resolve which Meta user/system-user the saved token belongs to, plus granted scopes.
     *
     * @return array{
     *   ok:bool,id?:string,name?:string,permissions?:list<string>,missing_recommended?:list<string>,
     *   message?:string,raw_permissions?:list<array>
     * }
     */
    public function inspectMetaTokenIdentity(string $token): array
    {
        $me = $this->metaHttp()->get('https://graph.facebook.com/v21.0/me', [
            'access_token' => $token,
            'fields' => 'id,name',
        ]);

        if (!$me->successful()) {
            return [
                'ok' => false,
                'message' => $this->formatMetaError($me),
                'permissions' => [],
                'missing_recommended' => ['ads_management', 'ads_read'],
            ];
        }

        $meData = $me->json() ?: [];
        $permsRes = $this->metaHttp()->get('https://graph.facebook.com/v21.0/me/permissions', [
            'access_token' => $token,
        ]);

        $granted = [];
        $raw = [];
        if ($permsRes->successful()) {
            foreach ($permsRes->json('data') ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $raw[] = $row;
                if (($row['status'] ?? '') === 'granted' && !empty($row['permission'])) {
                    $granted[] = (string) $row['permission'];
                }
            }
        }

        $recommended = ['ads_management', 'ads_read'];
        $missing = array_values(array_filter($recommended, fn ($p) => !in_array($p, $granted, true)));

        return [
            'ok' => true,
            'id' => isset($meData['id']) ? (string) $meData['id'] : null,
            'name' => isset($meData['name']) ? (string) $meData['name'] : null,
            'permissions' => $granted,
            'missing_recommended' => $missing,
            'raw_permissions' => $raw,
            'message' => !empty($meData['name'])
                ? ('Connected as ' . $meData['name'] . ' (' . ($meData['id'] ?? 'no-id') . ')')
                : ('Connected as ID ' . ($meData['id'] ?? 'unknown')),
        ];
    }

    /**
     * Inspect ad-account funding / payment readiness for Push Ads.
     *
     * @return array{
     *   account_ok:bool,ready:bool,state:string,message:string,ad_account_id?:string,
     *   name?:string,currency?:string,timezone?:string,account_status?:int|null,
     *   has_funding_source?:bool,funding_checked?:bool,billing_url?:string,disable_reason?:mixed
     * }
     */
    public function inspectMetaBilling(?string $token = null, ?string $accountId = null): array
    {
        if (!$token || !$accountId) {
            [$token, $accountId] = $this->metaCredentials();
        }
        if (!$token || !$accountId) {
            return $this->emptyBillingStatus(null);
        }

        $response = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$accountId}", [
            'access_token' => $token,
            'fields' => 'id,name,account_status,currency,timezone_name,amount_spent,balance,funding_source,funding_source_details,disable_reason',
        ]);

        if (!$response->successful()) {
            if ($this->isMetaApiAccessBlocked($response)) {
                return [
                    'account_ok' => true,
                    'ready' => true,
                    'state' => 'access_blocked',
                    'message' => 'Meta blocked billing/status API access for this ad account. Payment method may already be fine, but this token/app cannot inspect it.',
                    'ad_account_id' => $accountId,
                    'billing_url' => $this->metaBillingUrl($accountId),
                    'funding_checked' => false,
                    'has_funding_source' => false,
                ];
            }
            return [
                'account_ok' => false,
                'ready' => false,
                'state' => 'error',
                'message' => $this->formatMetaError($response),
                'ad_account_id' => $accountId,
                'billing_url' => $this->metaBillingUrl($accountId),
                'funding_checked' => false,
                'has_funding_source' => false,
            ];
        }

        $data = $response->json() ?: [];
        $status = isset($data['account_status']) ? (int) $data['account_status'] : null;
        $fundingDetails = $data['funding_source_details'] ?? null;
        $fundingSource = $data['funding_source'] ?? null;
        $fundingChecked = array_key_exists('funding_source', $data)
            || array_key_exists('funding_source_details', $data);
        $hasFunding = (is_array($fundingDetails) && $fundingDetails !== [])
            || ($fundingSource !== null && $fundingSource !== '' && $fundingSource !== []);

        // Meta account_status: 1=ACTIVE, 3=UNSETTLED (billing), 2=DISABLED, …
        $blockedStatuses = [2, 3, 7, 8, 9, 100, 101, 202];
        $statusBlocked = $status !== null && in_array($status, $blockedStatuses, true);

        if ($statusBlocked) {
            $state = $status === 3 ? 'unsettled' : 'account_blocked';
            $message = $status === 3
                ? 'Ad account is unsettled — open Billing & payments and settle / add a valid payment method.'
                : 'Ad account is not active for ads (status ' . $status . '). Check Billing & account quality in Meta.';
            $ready = false;
        } elseif ($fundingChecked && !$hasFunding) {
            $state = 'payment_required';
            $message = 'No payment method on this ad account. Add a card in Meta Billing, then Push Ads.';
            $ready = false;
        } elseif ($hasFunding) {
            $state = 'ready';
            $message = 'Payment method on file — ready to create paused ads.';
            $ready = true;
        } else {
            // Token may lack funding fields — do not hard-block, but warn.
            $state = 'unknown';
            $message = 'Connected, but billing could not be verified from the API. If Push Ads fails, add a payment method in Meta Billing.';
            $ready = true;
        }

        return [
            'account_ok' => true,
            'ready' => $ready,
            'state' => $state,
            'message' => $message,
            'ad_account_id' => (string) ($data['id'] ?? $accountId),
            'name' => $data['name'] ?? null,
            'currency' => $data['currency'] ?? null,
            'timezone' => $data['timezone_name'] ?? null,
            'account_status' => $status,
            'amount_spent' => $data['amount_spent'] ?? null,
            'balance' => $data['balance'] ?? null,
            'has_funding_source' => $hasFunding,
            'funding_checked' => $fundingChecked,
            'disable_reason' => $data['disable_reason'] ?? null,
            'billing_url' => $this->metaBillingUrl($accountId),
            'status_label' => $this->metaAccountStatusLabel($status),
        ];
    }

    private function emptyBillingStatus(?string $accountId): array
    {
        return [
            'account_ok' => false,
            'ready' => false,
            'state' => 'not_configured',
            'message' => 'Save Meta Ad Account ID and Marketing API Token first.',
            'ad_account_id' => $accountId,
            'billing_url' => $accountId ? $this->metaBillingUrl($accountId) : 'https://business.facebook.com/billing_hub',
            'funding_checked' => false,
            'has_funding_source' => false,
        ];
    }

    private function metaBillingUrl(string $accountId): string
    {
        $act = preg_replace('/\D+/', '', $accountId) ?: str_replace('act_', '', $accountId);

        return 'https://business.facebook.com/billing_hub/payment_methods?asset_id=' . rawurlencode((string) $act);
    }

    private function metaAccountStatusLabel(?int $status): string
    {
        return match ($status) {
            1 => 'Active',
            2 => 'Disabled',
            3 => 'Unsettled',
            7 => 'Pending risk review',
            8 => 'Pending settlement',
            9 => 'In grace period',
            100 => 'Pending closure',
            101 => 'Closed',
            default => $status === null ? 'Unknown' : ('Status ' . $status),
        };
    }

    public function pushCampaignToMeta(MarketingCampaign $campaign, bool $shellOnly = false): array
    {
        if (!in_array($campaign->channel, ['meta', 'facebook', 'instagram'], true)) {
            return [
                'ok' => false,
                'message' => 'Only Meta channel campaigns can be pushed to Meta Ads.',
            ];
        }

        if (!empty($campaign->external_campaign_id)) {
            [, $accountId] = $this->metaCredentials();

            return [
                'ok' => false,
                'already_exists' => true,
                'external_campaign_id' => $campaign->external_campaign_id,
                'message' => 'Campaign already pushed to Meta (ID ' . $campaign->external_campaign_id . '). Use “Push Ads” to add product ads under this campaign, or open Ads Manager.',
                'ads_manager_url' => $accountId
                    ? $this->adsManagerCampaignUrl($accountId, (string) $campaign->external_campaign_id)
                    : null,
            ];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Ad Account ID and Marketing API Token in Facebook CAPI settings first.',
            ];
        }

        // Product image → website URL ads are most reliable as OUTCOME_SALES + WEBSITE destination.
        // Pure TRAFFIC shells often reject LINK_CLICKS/WEBSITE combos (subcode 2490408) on newer accounts.
        $objective = match ((string) $campaign->objective) {
            'awareness' => 'OUTCOME_AWARENESS',
            'traffic' => 'OUTCOME_TRAFFIC',
            'engagement' => 'OUTCOME_ENGAGEMENT',
            'leads' => 'OUTCOME_LEADS',
            'app_promotion' => 'OUTCOME_APP_PROMOTION',
            'sales', 'catalog', 'conversions' => 'OUTCOME_SALES',
            default => 'OUTCOME_SALES',
        };
        if ($campaign->products()->exists() && $objective === 'OUTCOME_TRAFFIC') {
            $objective = 'OUTCOME_SALES';
        }

        // Budget lives on the ad set, so campaign-level Advantage budget sharing must be declared.
        $payload = [
            'access_token' => $token,
            'name' => trim((string) $campaign->name) ?: ('Campaign ' . $campaign->id),
            'objective' => $objective,
            'status' => 'PAUSED',
            'special_ad_categories' => '[]',
            'buying_type' => 'AUCTION',
            'is_adset_budget_sharing_enabled' => 'false',
        ];

        $response = Http::asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/campaigns", $payload);

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => 'Meta campaign create failed: ' . $this->formatMetaError($response),
                'meta_error' => $response->json('error'),
            ];
        }

        $metaId = (string) ($response->json('id') ?? '');
        if ($metaId === '') {
            return [
                'ok' => false,
                'message' => 'Meta returned success but no campaign id.',
            ];
        }

        // Always create campaign shell only. Ad sets are planned as drafts and pushed
        // later from Plan / Push Ads — never auto-pushed with the campaign.
        unset($shellOnly);
        $this->planAdsets($campaign->fresh(['products.media', 'products.category', 'products.brand']), false);
        $draftCount = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNull('external_adset_id')
            ->count();

        $campaign->update([
            'external_campaign_id' => $metaId,
            'status' => $campaign->status === 'draft' ? 'paused' : $campaign->status,
            'notes' => trim(($campaign->notes ? $campaign->notes . "\n" : '')
                . "Meta campaign created (PAUSED). {$draftCount} draft ad set(s) ready — open Plan / Push Ads to review and push."),
        ]);

        $verified = $this->fetchMetaCampaignById($token, $metaId);
        $adsManagerUrl = $this->adsManagerCampaignUrl($accountId, $metaId);

        return [
            'ok' => true,
            'shell_only' => true,
            'external_campaign_id' => $metaId,
            'ads_created' => 0,
            'draft_adsets' => $draftCount,
            'verified' => $verified,
            'message' => $draftCount > 0
                ? "Meta campaign created as PAUSED with {$draftCount} draft ad set(s). Open Plan / Push Ads to review images, budget, and push."
                : 'Meta campaign created as PAUSED. Link products, then open Plan / Push Ads.',
            'ads_manager_url' => $adsManagerUrl,
            'hint' => 'Ad sets are not pushed yet — use Plan / Push Ads when ready.',
        ];
    }

    /**
     * Attach PAUSED ad set + product ads to an already-pushed Meta campaign.
     * Use after Page ID / products are set (first push only creates the campaign shell).
     */
    public function attachAdsToMeta(MarketingCampaign $campaign, ?array $adsetIds = null): array
    {
        if (!in_array($campaign->channel, ['meta', 'facebook', 'instagram'], true)) {
            return [
                'ok' => false,
                'message' => 'Only Meta channel campaigns can receive Meta ads.',
            ];
        }

        if (empty($campaign->external_campaign_id)) {
            return [
                'ok' => false,
                'message' => 'Push the campaign to Meta first, then use Push Ads.',
            ];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Ad Account ID and Marketing API Token in Facebook CAPI settings first.',
            ];
        }

        $billing = $this->inspectMetaBilling($token, $accountId);
        if (($billing['account_ok'] ?? false) && ($billing['state'] ?? '') === 'payment_required') {
            return [
                'ok' => false,
                'billing_required' => true,
                'billing' => $billing,
                'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
                'message' => $billing['message']
                    ?? 'Add a payment method in Meta Billing & payments, then try Push Ads again.',
            ];
        }
        if (($billing['account_ok'] ?? false) && in_array(($billing['state'] ?? ''), ['unsettled', 'account_blocked'], true)) {
            return [
                'ok' => false,
                'billing_required' => true,
                'billing' => $billing,
                'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
                'message' => $billing['message'] ?? 'Ad account billing must be fixed before Push Ads.',
            ];
        }

        $pageId = $this->resolveMetaPageId($token);
        if (!$pageId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Page ID in Facebook CAPI settings first (needed for ad creatives).',
            ];
        }

        $campaign->load(['products' => fn ($q) => $q->with(['videos', 'media'])]);
        if ($campaign->products->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'Link at least one product (with image) on this campaign, Save, then Push Ads.',
            ];
        }

        $metaCampaignId = (string) $campaign->external_campaign_id;
        $remote = $this->fetchMetaCampaignById($token, $metaCampaignId);
        $remoteObjective = (string) ($remote['objective'] ?? '');

        // Product website ads need OUTCOME_SALES. Do this BEFORE ad set create — Traffic shells keep returning 2490408.
        $recreated = false;
        if ($remoteObjective !== 'OUTCOME_SALES') {
            $newMetaId = $this->createMetaCampaignShell($token, $accountId, $campaign, 'OUTCOME_SALES');
            if (empty($newMetaId['id'])) {
                return [
                    'ok' => false,
                    'message' => 'Could not create OUTCOME_SALES Meta campaign: ' . ($newMetaId['error'] ?? 'unknown'),
                    'previous_objective' => $remoteObjective ?: 'unknown',
                    'external_campaign_id' => $metaCampaignId,
                ];
            }
            $oldId = $metaCampaignId;
            $metaCampaignId = (string) $newMetaId['id'];
            $campaign->update([
                'external_campaign_id' => $metaCampaignId,
                'objective' => 'conversions',
                'notes' => trim(($campaign->notes ? $campaign->notes . "\n" : '')
                    . "Switched Meta campaign to OUTCOME_SALES for product ads (old ID {$oldId}, objective {$remoteObjective})."),
            ]);
            $recreated = true;
            $campaign = $campaign->fresh(['products.videos', 'products.media']);
        }

        if (!$adsetIds) {
            $this->planAdsets($campaign, false);
        }
        $draftQuery = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNull('external_adset_id')
            ->with(['products' => fn ($q) => $q->with(['videos', 'media']), 'product'])
            ->orderBy('sort_order');
        if ($adsetIds) {
            $ids = array_values(array_unique(array_map('intval', $adsetIds)));
            $draftQuery->whereIn('id', $ids);
        }
        $drafts = $draftQuery->get();

        if ($drafts->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'No draft ad sets to push. Open Plan ad sets, or all ad sets were already pushed.',
                'external_campaign_id' => $metaCampaignId,
                'ads_manager_url' => $this->adsManagerCampaignUrl($accountId, $metaCampaignId),
            ];
        }

        $mediaSummary = $this->pushDraftAdsetsToMeta(
            $token,
            $accountId,
            $metaCampaignId,
            $campaign,
            $drafts,
            $pageId,
            'OUTCOME_SALES'
        );

        $adsCreated = (int) ($mediaSummary['ads_created'] ?? 0);
        $adsManagerUrl = $this->adsManagerCampaignUrl($accountId, $metaCampaignId);

        if ($adsCreated < 1) {
            $billingRequired = (bool) ($mediaSummary['billing_required'] ?? false);

            return [
                'ok' => false,
                'external_campaign_id' => $metaCampaignId,
                'media' => $mediaSummary,
                'ads_manager_url' => $adsManagerUrl,
                'recreated_sales_campaign' => $recreated,
                'billing_required' => $billingRequired,
                'billing_url' => $billingRequired ? $this->metaBillingUrl($accountId) : null,
                'message' => $mediaSummary['message'] ?? 'Could not create ads on Meta.',
            ];
        }

        $campaign->update([
            'notes' => trim(($campaign->notes ? $campaign->notes . "\n" : '') . 'Attached ' . $adsCreated . ' Meta ad(s) (PAUSED).'),
        ]);

        $suffix = $recreated
            ? ' (new OUTCOME_SALES Meta campaign — old Traffic shell left Off in Ads Manager).'
            : '';

        return [
            'ok' => true,
            'external_campaign_id' => $metaCampaignId,
            'ads_created' => $adsCreated,
            'media' => $mediaSummary,
            'ads_manager_url' => $adsManagerUrl,
            'recreated_sales_campaign' => $recreated,
            'message' => "Created {$adsCreated} PAUSED ad(s) under your Meta campaign{$suffix} Open Ads Manager → Ads tab (clear Off filters), review, then turn On.",
        ];
    }

    private function metaErrorLooksLikeGoalMismatch(array $mediaSummary): bool
    {
        $blob = strtolower(json_encode($mediaSummary) ?: '');

        return str_contains($blob, '2490408')
            || str_contains($blob, 'performance goal')
            || str_contains($blob, 'optimization_goal');
    }

    /**
     * Create a PAUSED Meta campaign shell and return ['id' => string]|['error' => string].
     */
    private function createMetaCampaignShell(
        string $token,
        string $accountId,
        MarketingCampaign $campaign,
        string $objective
    ): array {
        $response = Http::asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/campaigns", [
            'access_token' => $token,
            'name' => trim((string) $campaign->name) ?: ('Campaign ' . $campaign->id),
            'objective' => $objective,
            'status' => 'PAUSED',
            'special_ad_categories' => '[]',
            'buying_type' => 'AUCTION',
            'is_adset_budget_sharing_enabled' => 'false',
        ]);

        if (!$response->successful()) {
            return ['error' => $this->formatMetaError($response)];
        }

        $id = (string) ($response->json('id') ?? '');

        return $id !== '' ? ['id' => $id] : ['error' => 'Meta returned no campaign id'];
    }

    /**
     * Confirm a linked campaign still exists on Meta and return Ads Manager deep link.
     */
    public function verifyMetaCampaign(MarketingCampaign $campaign): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Ad Account ID and Marketing API Token in Facebook CAPI settings first.',
            ];
        }

        if (empty($campaign->external_campaign_id)) {
            return [
                'ok' => false,
                'message' => 'This campaign is not linked to Meta yet. Click Push Meta first.',
                'configured_ad_account' => $accountId,
            ];
        }

        $meta = $this->fetchMetaCampaignById($token, (string) $campaign->external_campaign_id);
        if (!($meta['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $meta['message'] ?? 'Campaign not found on Meta.',
                'external_campaign_id' => $campaign->external_campaign_id,
                'configured_ad_account' => $accountId,
                'hint' => 'Meta ID in admin may be stale, or the token cannot read this campaign. Check Ad Account ID matches Ads Manager act=…',
            ];
        }

        $remoteAccount = isset($meta['account_id']) ? ('act_' . $meta['account_id']) : null;
        $matches = $remoteAccount && (
            $remoteAccount === $accountId
            || (string) $meta['account_id'] === str_replace('act_', '', $accountId)
        );

        return [
            'ok' => true,
            'message' => $matches
                ? 'Found on Meta as ' . ($meta['effective_status'] ?? $meta['status'] ?? 'PAUSED') . ' — look for Off status in Ads Manager (clear Delivery filters).'
                : 'Found on Meta, but under a different ad account than configured in settings.',
            'external_campaign_id' => $campaign->external_campaign_id,
            'configured_ad_account' => $accountId,
            'remote_ad_account' => $remoteAccount,
            'matches_configured_account' => $matches,
            'campaign' => $meta,
            'ads_manager_url' => $this->adsManagerCampaignUrl($remoteAccount ?: $accountId, (string) $campaign->external_campaign_id),
            'hint' => 'In Ads Manager filters, include Off / Paused. Search by campaign ID: ' . $campaign->external_campaign_id,
        ];
    }

    /**
     * Pages the Marketing token can manage (for picking a Page ID that can run ads).
     */
    public function listMetaPages(): array
    {
        [$token] = $this->metaCredentials();
        if (!$token) {
            return [
                'ok' => false,
                'message' => 'Save Meta Marketing API Token first.',
                'pages' => [],
            ];
        }

        $response = Http::get('https://graph.facebook.com/v21.0/me/accounts', [
            'access_token' => $token,
            'fields' => 'id,name,tasks,access_token',
            'limit' => 50,
        ]);

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => 'Could not list Pages: ' . $this->formatMetaError($response),
                'pages' => [],
                'hint' => 'Token needs pages_show_list / pages_manage_ads (or a System User assigned to the Page with Advertise access).',
            ];
        }

        $configured = preg_replace('/\D+/', '', (string) (Settings::group('site')->get('site_meta_page_id') ?: '')) ?: null;
        $pages = [];
        foreach ($response->json('data') ?? [] as $row) {
            $tasks = $row['tasks'] ?? [];
            $pages[] = [
                'id' => (string) ($row['id'] ?? ''),
                'name' => $row['name'] ?? '',
                'tasks' => $tasks,
                'can_advertise' => in_array('ADVERTISE', $tasks, true) || in_array('MANAGE', $tasks, true),
                'is_configured' => $configured && $configured === (string) ($row['id'] ?? ''),
            ];
        }

        $configuredOk = $configured && collect($pages)->contains(fn ($p) => $p['id'] === $configured && ($p['can_advertise'] ?? false));

        return [
            'ok' => true,
            'configured_page_id' => $configured,
            'configured_can_advertise' => $configuredOk,
            'pages' => $pages,
            'message' => count($pages)
                ? ('Token can see ' . count($pages) . ' Page(s). Pick one with Advertise access.')
                : 'Token sees no Pages. Assign the Page to this Business / System User with Advertise permission.',
            'hint' => 'Error 1487202 means the token/ad account cannot create ads for the saved Page ID. In Meta Business Suite → Settings → Pages → assign people/system users → Advertise (or Full control), and link the Page to your ad account.',
        ];
    }

    /**
     * List recent campaigns on the configured Meta ad account (includes PAUSED/Off).
     */
    public function listMetaCampaigns(int $limit = 25): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Save Meta Ad Account ID and Marketing API Token first.',
                'campaigns' => [],
            ];
        }

        $response = Http::get("https://graph.facebook.com/v21.0/{$accountId}/campaigns", [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,objective,updated_time',
            'effective_status' => json_encode([
                'ACTIVE',
                'PAUSED',
                'PENDING_REVIEW',
                'CAMPAIGN_PAUSED',
                'WITH_ISSUES',
                'IN_PROCESS',
                'PENDING_BILLING_INFO',
            ]),
            'limit' => max(1, min(50, $limit)),
        ]);

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => 'Could not list Meta campaigns: ' . $this->formatMetaError($response),
                'configured_ad_account' => $accountId,
                'campaigns' => [],
                'ads_manager_url' => $this->adsManagerCampaignUrl($accountId),
            ];
        }

        $campaigns = $response->json('data') ?? [];

        return [
            'ok' => true,
            'message' => count($campaigns)
                ? ('Meta returned ' . count($campaigns) . ' campaign(s) on ' . $accountId . ' (includes Off/Paused).')
                : ('No campaigns on ' . $accountId . ' via API. If Ads Manager also empty, push may have used a different account — re-check Ad Account ID.'),
            'configured_ad_account' => $accountId,
            'campaigns' => $campaigns,
            'ads_manager_url' => $this->adsManagerCampaignUrl($accountId),
        ];
    }

    /**
     * Build ordered ad set create payloads that match Meta objective rules.
     *
     * @param  array<string, mixed>  $base
     * @return list<array<string, mixed>>
     */
    private function metaAdSetAttemptsForObjective(string $metaObjective, array $base, ?string $pixelId = null): array
    {
        if ($metaObjective === 'OUTCOME_AWARENESS') {
            return [array_merge($base, ['optimization_goal' => 'REACH'])];
        }

        $attempts = [];

        if ($metaObjective === 'OUTCOME_SALES') {
            // Customer lifecycle strategy: type 0 = BROAD =
            // "Get conversions from all audiences" (not new-customer-only / value-priority).
            $salesBase = array_merge($base, [
                'ad_set_goal' => json_encode(['type' => 0]),
            ]);

            // Keep attempts short — each failed Graph call adds several seconds.
            if ($pixelId) {
                $attempts[] = array_merge($salesBase, [
                    'optimization_goal' => 'OFFSITE_CONVERSIONS',
                    'destination_type' => 'WEBSITE',
                    'promoted_object' => json_encode([
                        'pixel_id' => $pixelId,
                        'custom_event_type' => 'PURCHASE',
                    ]),
                ]);
            }

            $attempts[] = array_merge($salesBase, [
                'optimization_goal' => 'LANDING_PAGE_VIEWS',
                'destination_type' => 'WEBSITE',
            ]);
            $attempts[] = array_merge($salesBase, [
                'optimization_goal' => 'LINK_CLICKS',
                'destination_type' => 'WEBSITE',
            ]);

            return $attempts;
        }

        // OUTCOME_TRAFFIC fallbacks (usually avoided for product ads).
        return [
            array_merge($base, ['optimization_goal' => 'LINK_CLICKS']),
            array_merge($base, ['optimization_goal' => 'LANDING_PAGE_VIEWS']),
            array_merge($base, [
                'optimization_goal' => 'LINK_CLICKS',
                'destination_type' => 'WEBSITE',
            ]),
        ];
    }

    private function resolveMetaPixelId(): ?string
    {
        $pixel = Settings::group('site')->get('site_facebook_pixel_id');
        $pixel = preg_replace('/\D+/', '', (string) ($pixel ?: '')) ?: null;

        return $pixel;
    }

    private function metaHttp()
    {
        return Http::timeout(18)->connectTimeout(6);
    }

    private function isMetaBillingError($response): bool
    {
        $sub = (string) ($response->json('error.error_subcode') ?? '');
        $blob = strtolower(implode(' ', array_filter([
            (string) ($response->json('error.error_user_msg') ?? ''),
            (string) ($response->json('error.error_user_title') ?? ''),
            (string) ($response->json('error.message') ?? ''),
            $sub,
        ])));

        return $sub === '1359188'
            || str_contains($blob, 'payment method')
            || str_contains($blob, 'billing and payment')
            || str_contains($blob, 'no payment method');
    }

    private function isMetaApiAccessBlocked($response): bool
    {
        $sub = (string) ($response->json('error.error_subcode') ?? '');
        $blob = strtolower(implode(' ', array_filter([
            (string) ($response->json('error.error_user_msg') ?? ''),
            (string) ($response->json('error.error_user_title') ?? ''),
            (string) ($response->json('error.message') ?? ''),
            $sub,
        ])));

        return $sub === '5258005'
            || str_contains($blob, 'api access blocked');
    }

    /**
     * Meta Customer lifecycle strategy (`ad_set_goal`) not available for this ad account.
     */
    private function isMetaAdSetGoalUnsupportedError($response): bool
    {
        $sub = (string) ($response->json('error.error_subcode') ?? '');

        return $sub === '1870252'
            || $sub === '1870253'
            || str_contains(strtolower((string) ($response->json('error.message') ?? '')), 'ad_set_goal');
    }

    private function isMetaBudgetTooLowError($response): bool
    {
        $sub = (string) ($response->json('error.error_subcode') ?? '');
        $blob = strtolower(implode(' ', array_filter([
            (string) ($response->json('error.error_user_msg') ?? ''),
            (string) ($response->json('error.error_user_title') ?? ''),
            (string) ($response->json('error.message') ?? ''),
        ])));

        return $sub === '1885272'
            || str_contains($blob, 'budget is too low')
            || str_contains($blob, 'budget must be more');
    }

    /** Parse Meta's "must be more than PKR277.81" style floor from an error response. */
    private function parseMetaMinBudgetMajor($response): ?float
    {
        $blob = implode(' ', array_filter([
            (string) ($response->json('error.error_user_msg') ?? ''),
            (string) ($response->json('error.error_user_title') ?? ''),
            (string) ($response->json('error.message') ?? ''),
            (string) ($response->json('error.error_data.blame_field_specs') ?? ''),
        ]));
        if (preg_match('/more than\s*(?:PKR|Rs\.?|USD|\$)?\s*([0-9]+(?:\.[0-9]+)?)/i', $blob, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    private function fetchMetaCampaignById(string $token, string $metaId): array
    {
        $response = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$metaId}", [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,configured_status,account_id,objective,updated_time',
        ]);

        if (!$response->successful()) {
            return [
                'ok' => false,
                'message' => $this->formatMetaError($response),
            ];
        }

        $data = $response->json() ?: [];

        return array_merge(['ok' => true], $data);
    }

    private function adsManagerCampaignUrl(string $accountId, ?string $campaignId = null): string
    {
        $act = str_replace('act_', '', $accountId);
        $url = 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=' . rawurlencode($act);
        if ($campaignId) {
            $url .= '&selected_campaign_ids=' . rawurlencode($campaignId);
        }

        return $url;
    }

    /**
     * First-push helper: plan 1:1 drafts then push to Meta.
     */
    private function attachMetaCreativesFromProducts(
        string $token,
        string $accountId,
        string $metaCampaignId,
        MarketingCampaign $campaign,
        $products,
        ?string $pageId = null,
        ?string $knownObjective = null
    ): array {
        if ($products->isEmpty()) {
            return [
                'ads_created' => 0,
                'message' => 'No products linked to this campaign — product images/videos were not attached.',
            ];
        }

        $this->planAdsets($campaign, false);
        $drafts = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNull('external_adset_id')
            ->with(['products' => fn ($q) => $q->with(['videos', 'media']), 'product'])
            ->orderBy('sort_order')
            ->get();

        return $this->pushDraftAdsetsToMeta(
            $token,
            $accountId,
            $metaCampaignId,
            $campaign,
            $drafts,
            $pageId,
            $knownObjective
        );
    }

    /**
     * Push planned draft ad sets to Meta (1 Meta ad set each; 1+ product ads inside).
     */
    private function pushDraftAdsetsToMeta(
        string $token,
        string $accountId,
        string $metaCampaignId,
        MarketingCampaign $campaign,
        $drafts,
        ?string $pageId = null,
        ?string $knownObjective = null
    ): array {
        if (!Schema::hasTable('marketing_campaign_adsets')) {
            return [
                'ads_created' => 0,
                'message' => 'Run php artisan migrate --force to enable margin-safe ad sets.',
            ];
        }

        $pageId = $pageId ?: $this->resolveMetaPageId($token);
        if (!$pageId) {
            return [
                'ads_created' => 0,
                'message' => 'Set Meta Page ID in Facebook CAPI settings so product creatives can be created automatically.',
            ];
        }

        if ($drafts->isEmpty()) {
            return [
                'ads_created' => 0,
                'message' => 'No draft ad sets to push.',
            ];
        }

        $metaObjective = $knownObjective ?: null;
        if (!$metaObjective) {
            $remoteCampaign = $this->fetchMetaCampaignById($token, $metaCampaignId);
            $metaObjective = (string) ($remoteCampaign['objective'] ?? 'OUTCOME_SALES');
        }
        $pixelId = $this->resolveMetaPixelId();

        $created = 0;
        $adsCreated = 0;
        $errors = [];
        $billingBlocked = false;
        $adsetRows = [];
        $base = rtrim((string) config('app.url'), '/');
        if (Str::startsWith($base, 'http://')) {
            $base = 'https://' . substr($base, 7);
        }
        $captionUrl = $base;
        $host = parse_url($base, PHP_URL_HOST) ?: 'ejeweller.pk';

        foreach ($drafts as $draft) {
            // Re-read targeting so planner creative_media_ids are never stale in-memory.
            $draft->refresh();
            $draft->load(['products' => fn ($q) => $q->with(['videos', 'media']), 'product']);

            $products = $draft->products;
            if ($products->isEmpty() && $draft->product) {
                $products = collect([$draft->product->loadMissing(['videos', 'media'])]);
            }
            if ($products->isEmpty()) {
                $errors[] = ($draft->name ?: 'Ad set') . ': no products';
                continue;
            }

            $minMajor = $this->metaMinDailyBudgetMajor();
            $budgetMajor = max($minMajor, (float) ($draft->daily_budget ?: $minMajor));
            if ((float) ($draft->daily_budget ?: 0) < $minMajor) {
                $draft->update(['daily_budget' => $budgetMajor]);
            }
            $storedTargeting = is_array($draft->targeting) ? $draft->targeting : [];
            $targeting = $this->normalizeTargetingForMeta(
                $storedTargeting !== []
                    ? $storedTargeting
                    : $this->autoTargetingForProducts($products->all())
            );

            $bidControls = $this->resolveAdsetBidControls($draft);
            // Persist resolved goal onto targeting so planner shows what Meta got.
            if ($bidControls['cost_per_result_goal'] !== null) {
                $storedTargeting['bid_strategy'] = $bidControls['hub_strategy'];
                $storedTargeting['cost_per_result_goal'] = $bidControls['cost_per_result_goal'];
                $draft->targeting = $this->normalizeTargetingForStorage($storedTargeting);
                $draft->save();
            }

            $adSetRes = null;
            $attemptErrors = [];
            $budgetRetries = 0;
            while ($budgetRetries < 3) {
                $budgetMinor = (int) round($budgetMajor * 100);
                $baseAttempt = [
                    'access_token' => $token,
                    'name' => $this->sanitizeMetaAdText((string) $draft->name, 100),
                    'campaign_id' => $metaCampaignId,
                    'daily_budget' => $budgetMinor,
                    'billing_event' => 'IMPRESSIONS',
                    'bid_strategy' => $bidControls['bid_strategy'],
                    'status' => 'PAUSED',
                    'targeting' => json_encode($targeting),
                ];
                if ($bidControls['bid_strategy'] === 'COST_CAP' && !empty($bidControls['bid_amount'])) {
                    $baseAttempt['bid_amount'] = (int) $bidControls['bid_amount'];
                }
                $attempts = $this->metaAdSetAttemptsForObjective($metaObjective, $baseAttempt, $pixelId);

                $adSetRes = null;
                $attemptErrors = [];
                foreach ($attempts as $attempt) {
                    $adSetRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/adsets", $attempt);
                    // Some ad accounts do not expose Customer lifecycle strategy yet (subcode 1870252).
                    if (!$adSetRes->successful() && $this->isMetaAdSetGoalUnsupportedError($adSetRes) && isset($attempt['ad_set_goal'])) {
                        $fallback = $attempt;
                        unset($fallback['ad_set_goal']);
                        $adSetRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/adsets", $fallback);
                    }
                    // COST_CAP not accepted for this objective/account → retry same attempt as lowest cost.
                    if (
                        !$adSetRes->successful()
                        && ($attempt['bid_strategy'] ?? '') === 'COST_CAP'
                    ) {
                        $lowest = $attempt;
                        $lowest['bid_strategy'] = 'LOWEST_COST_WITHOUT_CAP';
                        unset($lowest['bid_amount']);
                        $adSetRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/adsets", $lowest);
                    }
                    if ($adSetRes->successful()) {
                        break;
                    }
                    $attemptErrors[] = $this->formatMetaError($adSetRes);
                    if ($this->isMetaBillingError($adSetRes)) {
                        $billingBlocked = true;
                        break;
                    }
                }

                if ($billingBlocked || ($adSetRes && $adSetRes->successful())) {
                    break;
                }

                if ($adSetRes && $this->isMetaBudgetTooLowError($adSetRes)) {
                    $required = $this->parseMetaMinBudgetMajor($adSetRes);
                    $next = $required
                        ? (float) (ceil($required / 10) * 10 + 10) // e.g. 277.81 → 290
                        : ($budgetMajor + 50);
                    $next = max($next, $budgetMajor + 10, $this->metaMinDailyBudgetMajor());
                    $budgetMajor = $next;
                    $draft->update(['daily_budget' => $budgetMajor]);
                    $budgetRetries++;
                    continue;
                }

                break;
            }

            if ($billingBlocked) {
                $errors[] = $draft->name . ': ' . ($attemptErrors[0] ?? 'billing required');
                break;
            }
            if (!$adSetRes || !$adSetRes->successful()) {
                $errors[] = $draft->name . ': ad set — ' . ($attemptErrors[0] ?? 'failed');
                $draft->update(['last_error' => $attemptErrors[0] ?? 'ad set failed']);
                continue;
            }

            $adSetId = (string) ($adSetRes->json('id') ?? '');
            if ($adSetId === '') {
                $errors[] = $draft->name . ': Meta returned no ad set id';
                continue;
            }

            $firstAdId = null;
            $firstCreativeId = null;
            $productAds = 0;
            $ctaType = $this->normalizeCallToActionType(
                data_get($draft->targeting, 'call_to_action', 'ORDER_NOW')
            );
            $creativeFormat = $this->normalizeCreativeFormat(
                data_get($draft->targeting, 'creative_format', 'multi')
            );

            $adsResult = $this->createAdsForDraftInMetaAdset(
                $draft,
                $products,
                $campaign,
                $token,
                $accountId,
                $pageId,
                $base,
                $captionUrl,
                $host,
                $adSetId,
                $ctaType,
                $creativeFormat,
                $errors,
                $billingBlocked
            );
            $firstAdId = $adsResult['first_ad_id'];
            $firstCreativeId = $adsResult['first_creative_id'];
            $productAds = $adsResult['ads_created'];
            $adsCreated += $productAds;
            if ($billingBlocked) {
                break;
            }

            if ($productAds < 1) {
                $errors[] = $draft->name . ': no ads created inside ad set';
                continue;
            }

            $draftPatch = [
                'external_adset_id' => $adSetId,
                'external_ad_id' => $firstAdId,
                'external_creative_id' => $firstCreativeId,
                'status' => 'PAUSED',
                'is_draft' => false,
                'meta_effective_status' => 'PAUSED',
                'last_error' => null,
                'last_synced_at' => now(),
            ];
            if (Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
                $draftPatch['meta_ads'] = $this->fetchMetaAdsForAdset($token, $adSetId) ?? [];
            }
            $draft->update($draftPatch);
            $adsetRows[] = $draft->id;
            $created++;
        }

        if ($billingBlocked && $created === 0) {
            $message = 'Meta blocked ad creation: this ad account has no valid payment method. '
                . 'Open Ads Manager → Billing & payments and add a card/payment method, then try Push Ads again.';
        } else {
            $message = $created > 0
                ? "Pushed {$created} ad set(s) with {$adsCreated} product ad(s) (PAUSED). Enable winners from the campaign list."
                : 'Could not push draft ad sets.';
            if ($errors) {
                $message .= ' Issues: ' . implode('; ', array_slice($errors, 0, 3));
            }
        }

        return [
            'ads_created' => $adsCreated,
            'adsets_pushed' => $created,
            'adset_ids' => $adsetRows,
            'page_id' => $pageId,
            'errors' => $errors,
            'billing_required' => $billingBlocked,
            'meta_objective' => $metaObjective,
            'pixel_id' => $pixelId,
            'message' => $message,
        ];
    }

    /**
     * Meta PKR floor varies by account (often >250; recently ~278).
     * Keep a safe default; push path also retries higher when Meta returns 1885272.
     */
    private function metaMinDailyBudgetMajor(): float
    {
        return 300.0;
    }

    /**
     * Keep planner JSON Meta-safe (Advantage+ age_max must be 65).
     */
    private function normalizeTargetingForStorage(array $targeting): array
    {
        $advantage = (int) data_get(
            $targeting,
            'targeting_automation.advantage_audience',
            1
        );
        $ageMin = max(13, min(65, (int) ($targeting['age_min'] ?? 18)));
        $preferred = (int) ($targeting['preferred_age_max'] ?? $targeting['age_max'] ?? 54);
        $preferred = max($ageMin, min(65, $preferred));

        $targeting['age_min'] = $ageMin;
        $targeting['preferred_age_max'] = $preferred;
        $targeting['targeting_automation'] = array_merge(
            ['advantage_audience' => 1],
            is_array($targeting['targeting_automation'] ?? null) ? $targeting['targeting_automation'] : []
        );
        if ($advantage || (int) data_get($targeting, 'targeting_automation.advantage_audience', 1) === 1) {
            // Meta Advantage+ audience: hard max age control cannot be < 65.
            $targeting['age_max'] = 65;
        } else {
            $targeting['age_max'] = $preferred;
        }

        // Normalize creative picks: { "productId": [mediaId, ...] } — keep explicit empty lists.
        if (array_key_exists('creative_media_ids', $targeting)) {
            $clean = [];
            foreach ((array) ($targeting['creative_media_ids'] ?? []) as $productId => $ids) {
                $pid = (string) (int) $productId;
                if ($pid === '0' || !is_array($ids)) {
                    continue;
                }
                $clean[$pid] = array_values(array_unique(array_filter(array_map('intval', $ids))));
            }
            $targeting['creative_media_ids'] = $clean;
        }

        // Uploaded product videos selected for Meta: { "productId": [videoId, ...] }
        if (array_key_exists('creative_video_ids', $targeting)) {
            $cleanVideos = [];
            foreach ((array) ($targeting['creative_video_ids'] ?? []) as $productId => $ids) {
                $pid = (string) (int) $productId;
                if ($pid === '0' || !is_array($ids)) {
                    continue;
                }
                $cleanVideos[$pid] = array_values(array_unique(array_filter(array_map('intval', $ids))));
            }
            $targeting['creative_video_ids'] = $cleanVideos;
        }

        if (isset($targeting['placements'])) {
            $allowed = array_fill_keys($this->allowedPlacementKeys(), true);
            $placements = [];
            foreach ((array) $targeting['placements'] as $key) {
                $k = strtolower(trim((string) $key));
                if ($k !== '' && isset($allowed[$k])) {
                    $placements[] = $k;
                }
            }
            $placements = array_values(array_unique($placements));
            if (in_array('automatic', $placements, true)) {
                $placements = ['automatic'];
            }
            $targeting['placements'] = $placements !== []
                ? $placements
                : $this->imageDefaultPlacements();
        }

        if (array_key_exists('placements_manual', $targeting)) {
            $targeting['placements_manual'] = (bool) $targeting['placements_manual'];
        }

        if (array_key_exists('bid_strategy', $targeting) || array_key_exists('cost_per_result_goal', $targeting)) {
            $bid = $this->normalizeBidControlsFromTargeting($targeting);
            $targeting['bid_strategy'] = $bid['hub_strategy'];
            $targeting['cost_per_result_goal'] = $bid['cost_per_result_goal'];
        }

        $targeting['call_to_action'] = $this->normalizeCallToActionType(
            $targeting['call_to_action'] ?? 'ORDER_NOW'
        );
        $targeting['creative_format'] = $this->normalizeCreativeFormat(
            $targeting['creative_format'] ?? 'multi'
        );
        $targeting['copy_template_id'] = $this->normalizeCopyTemplateId(
            $targeting['copy_template_id'] ?? 'cod_order'
        );
        foreach (['primary_text', 'headline', 'link_description'] as $copyKey) {
            if (array_key_exists($copyKey, $targeting)) {
                $targeting[$copyKey] = trim((string) $targeting[$copyKey]);
            }
        }

        return $targeting;
    }

    private function normalizeTargetingForMeta(array $targeting): array
    {
        $targeting = $this->normalizeTargetingForStorage($targeting);
        $out = [
            'geo_locations' => $targeting['geo_locations'] ?? ['countries' => ['PK']],
            'age_min' => (int) ($targeting['age_min'] ?? 18),
            'age_max' => 65,
            'targeting_automation' => $targeting['targeting_automation'] ?? ['advantage_audience' => 1],
        ];
        if (!empty($targeting['genders']) && is_array($targeting['genders'])) {
            $out['genders'] = array_values(array_map('intval', $targeting['genders']));
        }

        $placements = $targeting['placements'] ?? $this->imageDefaultPlacements();
        $placementFields = $this->mapPlacementsForMeta($placements);
        foreach ($placementFields as $key => $value) {
            $out[$key] = $value;
        }

        // Strip UI-only keys if any leaked in (CTA/format/copy are creative-level, not ad set targeting).
        unset(
            $out['auto_note'],
            $out['preferred_age_max'],
            $out['placements'],
            $out['placements_manual'],
            $out['creative_media_ids'],
            $out['creative_video_ids'],
            $out['bid_strategy'],
            $out['cost_per_result_goal'],
            $out['call_to_action'],
            $out['creative_format'],
            $out['copy_template_id'],
            $out['primary_text'],
            $out['headline'],
            $out['link_description'],
            $out['landing_path']
        );

        return $out;
    }

    /**
     * Hub bid UI → Meta bid_strategy + bid_amount (minor units).
     *
     * @param  array<string, mixed>  $targeting
     * @return array{hub_strategy:string,bid_strategy:string,bid_amount:?int,cost_per_result_goal:?float}
     */
    public function normalizeBidControlsFromTargeting(array $targeting, ?float $fallbackGoal = null): array
    {
        $raw = strtolower(trim((string) ($targeting['bid_strategy'] ?? 'cost_cap')));
        $raw = str_replace(['-', ' '], '_', $raw);
        $goal = (float) ($targeting['cost_per_result_goal'] ?? 0);
        if ($goal <= 0 && $fallbackGoal !== null && $fallbackGoal > 0) {
            $goal = (float) $fallbackGoal;
        }
        $goal = $goal > 0 ? round($goal, 2) : null;

        if (in_array($raw, ['lowest_cost', 'lowest_cost_without_cap', 'highest_volume', 'automatic'], true)) {
            return [
                'hub_strategy' => 'lowest_cost',
                'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
                'bid_amount' => null,
                'cost_per_result_goal' => $goal,
            ];
        }

        // Default professional control for PK jewellery: Cost per result goal (COST_CAP).
        if ($goal !== null && $goal > 0) {
            return [
                'hub_strategy' => 'cost_cap',
                'bid_strategy' => 'COST_CAP',
                'bid_amount' => (int) round($goal * 100),
                'cost_per_result_goal' => $goal,
            ];
        }

        return [
            'hub_strategy' => 'cost_cap',
            'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
            'bid_amount' => null,
            'cost_per_result_goal' => null,
        ];
    }

    /**
     * @return array{hub_strategy:string,bid_strategy:string,bid_amount:?int,cost_per_result_goal:?float}
     */
    public function resolveAdsetBidControls(MarketingCampaignAdset $adset): array
    {
        $targeting = is_array($adset->targeting) ? $adset->targeting : [];

        return $this->normalizeBidControlsFromTargeting(
            $targeting,
            (float) ($adset->max_cpa ?? 0) ?: null
        );
    }

    /**
     * Push placements + bid strategy + budget from Hub onto a live Meta ad set.
     *
     * @return array{ok:bool,message:string,meta?:array}
     */
    public function syncAdsetDeliveryToMeta(MarketingCampaign $campaign, MarketingCampaignAdset $adset): array
    {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }
        if (!$adset->external_adset_id) {
            return ['ok' => false, 'message' => 'Ad set is not on Meta yet — Push Ads first.'];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return ['ok' => false, 'message' => 'Meta credentials missing.'];
        }

        $targeting = $this->normalizeTargetingForMeta(
            is_array($adset->targeting) ? $adset->targeting : []
        );
        $bid = $this->resolveAdsetBidControls($adset);
        $budgetMajor = max($this->metaMinDailyBudgetMajor(), (float) ($adset->daily_budget ?: 0));
        $payload = [
            'access_token' => $token,
            'targeting' => json_encode($targeting),
            'daily_budget' => (int) round($budgetMajor * 100),
            'bid_strategy' => $bid['bid_strategy'],
            'billing_event' => 'IMPRESSIONS',
        ];
        if ($bid['bid_strategy'] === 'COST_CAP' && !empty($bid['bid_amount'])) {
            $payload['bid_amount'] = (int) $bid['bid_amount'];
        }

        $res = $this->metaHttp()->asForm()->post(
            "https://graph.facebook.com/v21.0/{$adset->external_adset_id}",
            $payload
        );

        // Some accounts reject COST_CAP mid-flight — fall back to lowest cost so placements still apply.
        if (!$res->successful() && ($payload['bid_strategy'] ?? '') === 'COST_CAP') {
            $fallback = $payload;
            $fallback['bid_strategy'] = 'LOWEST_COST_WITHOUT_CAP';
            unset($fallback['bid_amount']);
            $res = $this->metaHttp()->asForm()->post(
                "https://graph.facebook.com/v21.0/{$adset->external_adset_id}",
                $fallback
            );
            if ($res->successful()) {
                $adset->update([
                    'daily_budget' => $budgetMajor,
                    'last_error' => null,
                    'last_synced_at' => now(),
                ]);

                return [
                    'ok' => true,
                    'message' => 'Placements & budget applied on Meta. Cost cap rejected by Meta — left on Lowest cost.',
                    'meta' => ['bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', 'fallback' => true],
                ];
            }
        }

        if (!$res->successful()) {
            $msg = $this->formatMetaError($res);
            $adset->update(['last_error' => $msg]);

            return ['ok' => false, 'message' => $msg];
        }

        $adset->update([
            'daily_budget' => $budgetMajor,
            'last_error' => null,
            'last_synced_at' => now(),
        ]);

        $goalNote = ($bid['bid_strategy'] === 'COST_CAP' && $bid['cost_per_result_goal'])
            ? (' · Cost/result Rs' . number_format((float) $bid['cost_per_result_goal'], 0))
            : ' · Lowest cost';

        return [
            'ok' => true,
            'message' => 'Delivery controls applied on Meta (placements + bid' . $goalNote . ').',
            'meta' => [
                'bid_strategy' => $bid['bid_strategy'],
                'cost_per_result_goal' => $bid['cost_per_result_goal'],
                'daily_budget' => $budgetMajor,
            ],
        ];
    }

    /**
     * Margin-safe daily budget from product price, discount %, buying cost, shipping.
     * Caps ad spend so admin does not lose money on ads vs product margin.
     */
    public function computeProductAdEconomics($product, float $campaignDailyCap = 0): array
    {
        $selling = (float) ($product->selling_price ?? 0);
        $discountPct = (float) ($product->discount ?? 0);
        $effective = AppLibrary::productOfferPrice(
            $selling,
            $discountPct,
            $product->offer_start_date ?? null,
            $product->offer_end_date ?? null
        );
        $buying = (float) ($product->buying_price ?? 0);
        if ($buying <= 0 && $effective > 0) {
            // Missing COGS → assume 50% cost so we still protect margin.
            $buying = round($effective * 0.5, 2);
            $costAssumed = true;
        } else {
            $costAssumed = false;
        }

        $shippingRaw = $product->shipping_cost ?? 0;
        $shipping = is_numeric($shippingRaw) ? (float) $shippingRaw : 0.0;
        $margin = round($effective - $buying - $shipping, 2);
        $sharePct = 35; // max % of margin allowed as CPA
        $maxCpa = round(max(0, $margin) * ($sharePct / 100), 2);

        if ($effective <= 0) {
            return ['ok' => false, 'message' => 'selling price missing'];
        }
        if ($margin < 50) {
            return [
                'ok' => false,
                'message' => 'margin after discount/cost is PKR ' . number_format($margin, 0)
                    . ' — too low for safe ads (need ≥ 50). Update buying price / discount.',
                'margin' => $margin,
                'effective_price' => $effective,
            ];
        }
        if ($maxCpa < 20) {
            return [
                'ok' => false,
                'message' => 'max CPA (35% of margin) is too small for Meta ads',
                'margin' => $margin,
                'max_cpa' => $maxCpa,
            ];
        }

        // Daily budget ≈ up to ~3 conversions of risk, never above campaign cap or 2× margin.
        // Meta PKR minimum is ~250/day — never suggest below that.
        $minBudget = $this->metaMinDailyBudgetMajor();
        $suggested = round(min(max($maxCpa * 2, $minBudget), $margin * 2, max($maxCpa * 3, $minBudget)), 2);
        if ($campaignDailyCap > 0) {
            $suggested = min($suggested, max($campaignDailyCap, $minBudget));
        }
        $suggested = max($minBudget, $suggested);

        $reason = sprintf(
            'Price %s − discount %s%% = %s; cost %s%s + ship %s → margin %s. Max CPA %s%% = %s. Daily budget %s (PAUSED).',
            number_format($selling, 0),
            number_format($discountPct, 1),
            number_format($effective, 0),
            number_format($buying, 0),
            $costAssumed ? ' (assumed 50%)' : '',
            number_format($shipping, 0),
            number_format($margin, 0),
            $sharePct,
            number_format($maxCpa, 0),
            number_format($suggested, 0)
        );

        return [
            'ok' => true,
            'selling_price' => $selling,
            'discount_percent' => $discountPct,
            'effective_price' => $effective,
            'buying_price' => $buying,
            'shipping_cost' => $shipping,
            'margin' => $margin,
            'max_cpa' => $maxCpa,
            'margin_share_pct' => $sharePct,
            'daily_budget' => $suggested,
            'daily_budget_minor' => (int) round($suggested * 100),
            'budget_reason' => $reason,
            'cost_assumed' => $costAssumed,
        ];
    }

    /**
     * Enable or pause the Meta campaign shell, then cascade the same status
     * to every pushed ad set and every ad under those ad sets.
     */
    public function setCampaignMetaStatus(MarketingCampaign $campaign, string $status): array
    {
        $status = strtoupper($status) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        if (!in_array($campaign->channel, ['meta', 'facebook', 'instagram'], true)) {
            return ['ok' => false, 'message' => 'Only Meta channel campaigns support this.'];
        }
        if (empty($campaign->external_campaign_id)) {
            return ['ok' => false, 'message' => 'Push the campaign to Meta first.'];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return ['ok' => false, 'message' => 'Meta credentials missing.'];
        }

        if ($status === 'ACTIVE') {
            $billing = $this->inspectMetaBilling($token, $accountId);
            if (in_array(($billing['state'] ?? ''), ['payment_required', 'unsettled', 'account_blocked'], true)) {
                return [
                    'ok' => false,
                    'billing_required' => true,
                    'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
                    'message' => $billing['message'] ?? 'Fix billing before enabling the campaign.',
                ];
            }
        }

        $res = $this->metaHttp()->asForm()->post(
            "https://graph.facebook.com/v21.0/{$campaign->external_campaign_id}",
            [
                'access_token' => $token,
                'status' => $status,
            ]
        );
        if (!$res->successful()) {
            return [
                'ok' => false,
                'billing_required' => $this->isMetaBillingError($res),
                'billing_url' => $this->isMetaBillingError($res) ? $this->metaBillingUrl($accountId) : null,
                'message' => $this->formatMetaError($res),
            ];
        }

        $local = $status === 'ACTIVE' ? 'active' : 'paused';
        $campaign->update(['status' => $local]);

        $cascade = $this->cascadeCampaignChildrenStatus($campaign, $token, $status);

        $parts = [
            $status === 'ACTIVE' ? 'Campaign enabled on Meta' : 'Campaign paused on Meta',
        ];
        if (($cascade['adsets'] ?? 0) > 0) {
            $parts[] = $cascade['adsets'] . ' ad set(s)';
        }
        if (($cascade['ads'] ?? 0) > 0) {
            $parts[] = $cascade['ads'] . ' ad(s)';
        }
        $message = $parts[0];
        if (count($parts) > 1) {
            $message .= ' + ' . implode(' + ', array_slice($parts, 1)) . ' set to ' . $status . '.';
        } else {
            $message .= '.';
        }
        if (!empty($cascade['errors'])) {
            $message .= ' Some children failed: ' . implode('; ', array_slice($cascade['errors'], 0, 3));
        }

        return [
            'ok' => true,
            'status' => $local,
            'meta_status' => $status,
            'adsets_updated' => (int) ($cascade['adsets'] ?? 0),
            'ads_updated' => (int) ($cascade['ads'] ?? 0),
            'cascade_errors' => $cascade['errors'] ?? [],
            'message' => $message,
            'campaign' => $this->show($campaign->fresh(['adsets.product', 'products:id'])),
        ];
    }

    /**
     * Apply ACTIVE/PAUSED to every Meta-linked ad set (+ ads) under a campaign.
     *
     * @return array{adsets:int,ads:int,errors:list<string>}
     */
    private function cascadeCampaignChildrenStatus(MarketingCampaign $campaign, string $token, string $status): array
    {
        $status = strtoupper($status) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        $adsetsUpdated = 0;
        $adsUpdated = 0;
        $errors = [];

        $adsets = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNotNull('external_adset_id')
            ->where('external_adset_id', '!=', '')
            ->get();

        foreach ($adsets as $adset) {
            $adsetId = trim((string) $adset->external_adset_id);
            if ($adsetId === '') {
                continue;
            }

            $adsetRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$adsetId}", [
                'access_token' => $token,
                'status' => $status,
            ]);
            if (!$adsetRes->successful()) {
                $errors[] = 'Ad set ' . ($adset->name ?: $adsetId) . ': ' . $this->formatMetaError($adsetRes);
                continue;
            }

            $adIds = [];
            $primaryAd = trim((string) ($adset->external_ad_id ?? ''));
            if ($primaryAd !== '') {
                $adIds[$primaryAd] = true;
            }
            foreach ((array) ($adset->meta_ads ?? []) as $snap) {
                $id = trim((string) ($snap['id'] ?? ''));
                if ($id !== '') {
                    $adIds[$id] = true;
                }
            }
            $liveAds = $this->fetchMetaAdsForAdset($token, $adsetId);
            if (is_array($liveAds)) {
                foreach ($liveAds as $live) {
                    $id = trim((string) ($live['id'] ?? ''));
                    if ($id !== '') {
                        $adIds[$id] = true;
                    }
                }
            }

            $updatedAdsSnapshot = is_array($liveAds) ? $liveAds : (array) ($adset->meta_ads ?? []);
            foreach (array_keys($adIds) as $adId) {
                $adRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$adId}", [
                    'access_token' => $token,
                    'status' => $status,
                ]);
                if (!$adRes->successful()) {
                    $errors[] = 'Ad ' . $adId . ': ' . $this->formatMetaError($adRes);
                    continue;
                }
                $adsUpdated++;
                foreach ($updatedAdsSnapshot as &$snapAd) {
                    if ((string) ($snapAd['id'] ?? '') === (string) $adId) {
                        $snapAd['status'] = $status;
                        if (in_array(strtoupper((string) ($snapAd['effective_status'] ?? '')), ['ACTIVE', 'PAUSED', ''], true)) {
                            $snapAd['effective_status'] = $status;
                        }
                    }
                }
                unset($snapAd);
            }

            // Refresh snapshot from Meta when possible so UI matches Ads Manager.
            $freshAds = $this->fetchMetaAdsForAdset($token, $adsetId);
            $patch = [
                'status' => $status,
                'meta_effective_status' => $status,
                'last_error' => null,
                'last_synced_at' => now(),
            ];
            if (Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
                $patch['meta_ads'] = $freshAds !== null ? $freshAds : $updatedAdsSnapshot;
            }
            $adset->update($patch);
            $adsetsUpdated++;
        }

        return [
            'adsets' => $adsetsUpdated,
            'ads' => $adsUpdated,
            'errors' => $errors,
        ];
    }

    /**
     * Enable or pause a stored Meta ad set. Enabling one pauses sibling ad sets for the same product.
     */
    public function setAdsetStatus(MarketingCampaign $campaign, MarketingCampaignAdset $adset, string $status): array
    {
        $status = strtoupper($status) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set does not belong to this campaign.'];
        }
        if (!$adset->external_adset_id) {
            return ['ok' => false, 'message' => 'Ad set has no Meta id — Push Ads first.'];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return ['ok' => false, 'message' => 'Meta credentials missing.'];
        }

        if ($status === 'ACTIVE') {
            $billing = $this->inspectMetaBilling($token, $accountId);
            if (($billing['state'] ?? '') === 'payment_required' || ($billing['state'] ?? '') === 'unsettled') {
                return [
                    'ok' => false,
                    'billing_required' => true,
                    'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
                    'message' => $billing['message'] ?? 'Add a payment method before enabling ad sets.',
                ];
            }
        }

        $res = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$adset->external_adset_id}", [
            'access_token' => $token,
            'status' => $status,
        ]);
        if (!$res->successful()) {
            $adset->update(['last_error' => $this->formatMetaError($res)]);

            return [
                'ok' => false,
                'billing_required' => $this->isMetaBillingError($res),
                'billing_url' => $this->isMetaBillingError($res) ? $this->metaBillingUrl($accountId) : null,
                'message' => $this->formatMetaError($res),
            ];
        }

        if ($adset->external_ad_id) {
            $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$adset->external_ad_id}", [
                'access_token' => $token,
                'status' => $status,
            ]);
        }

        $adset->update([
            'status' => $status,
            'meta_effective_status' => $status,
            'last_error' => null,
            'last_synced_at' => now(),
        ]);

        $pausedSiblings = 0;
        if ($status === 'ACTIVE' && $adset->product_id) {
            $siblings = MarketingCampaignAdset::query()
                ->where('marketing_campaign_id', $campaign->id)
                ->where('product_id', $adset->product_id)
                ->where('id', '!=', $adset->id)
                ->where('status', 'ACTIVE')
                ->get();
            foreach ($siblings as $sib) {
                if (!$sib->external_adset_id) {
                    continue;
                }
                $pause = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$sib->external_adset_id}", [
                    'access_token' => $token,
                    'status' => 'PAUSED',
                ]);
                if ($pause->successful()) {
                    if ($sib->external_ad_id) {
                        $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$sib->external_ad_id}", [
                            'access_token' => $token,
                            'status' => 'PAUSED',
                        ]);
                    }
                    $sib->update([
                        'status' => 'PAUSED',
                        'meta_effective_status' => 'PAUSED',
                        'last_synced_at' => now(),
                    ]);
                    $pausedSiblings++;
                }
            }
        }

        return [
            'ok' => true,
            'status' => $status,
            'paused_siblings' => $pausedSiblings,
            'message' => $status === 'ACTIVE'
                ? ('Ad set enabled.' . ($pausedSiblings ? " Paused {$pausedSiblings} other version(s) for this product." : ''))
                : 'Ad set paused.',
            'adset' => $adset->fresh('product'),
        ];
    }

    /**
     * Pull live campaign + ad set status from Meta (Ads Manager on/off → local UI).
     */
    public function syncCampaignLiveFromMeta(MarketingCampaign $campaign): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId || !$campaign->external_campaign_id) {
            return ['ok' => false, 'message' => 'Campaign must be pushed to Meta first.'];
        }

        $metaCampaignStatus = null;
        $metaCampaignEffective = null;
        $remote = $this->fetchMetaCampaignById($token, (string) $campaign->external_campaign_id);
        if ($remote['ok'] ?? false) {
            $metaCampaignStatus = strtoupper((string) ($remote['status'] ?? ''));
            $metaCampaignEffective = strtoupper((string) ($remote['effective_status'] ?? $metaCampaignStatus));
            if (in_array($metaCampaignStatus, ['ACTIVE', 'PAUSED'], true)) {
                $local = $metaCampaignStatus === 'ACTIVE' ? 'active' : 'paused';
                if ((string) $campaign->status !== $local) {
                    $campaign->update(['status' => $local]);
                }
            }
        }

        $adsets = $this->syncCampaignAdsets($campaign, $token);
        $fresh = $campaign->fresh([
            'adsets.product.media',
            'adsets.products.media',
            'products:id',
        ]);

        return [
            'ok' => (bool) ($adsets['ok'] ?? false),
            'message' => $adsets['message'] ?? 'Synced from Meta.',
            'campaign_status' => $fresh?->status,
            'meta_campaign_status' => $metaCampaignStatus,
            'meta_campaign_effective_status' => $metaCampaignEffective,
            'updated' => (int) ($adsets['updated'] ?? 0),
            'adsets' => $adsets['adsets'] ?? [],
            'summary' => $fresh ? $this->campaignLiveSummary($fresh) : null,
        ];
    }

    /**
     * Sync every Meta-linked campaign (used by live poll on campaigns page).
     */
    public function syncAllMetaLiveStatuses(): array
    {
        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return [
                'ok' => false,
                'message' => 'Meta credentials missing.',
                'synced' => 0,
                'campaigns' => [],
            ];
        }

        $rows = MarketingCampaign::query()
            ->whereNotNull('external_campaign_id')
            ->where('external_campaign_id', '!=', '')
            ->whereIn('channel', ['meta', 'facebook', 'instagram'])
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $synced = 0;
        $updatedAdsets = 0;
        $errors = [];
        $summaries = [];
        foreach ($rows as $campaign) {
            $result = $this->syncCampaignLiveFromMeta($campaign);
            if ($result['ok'] ?? false) {
                $synced++;
                $updatedAdsets += (int) ($result['updated'] ?? 0);
            } else {
                $errors[] = ($campaign->name ?: '#' . $campaign->id) . ': ' . ($result['message'] ?? 'sync failed');
            }
            $fresh = $campaign->fresh([
                'adsets.product.media',
                'adsets.products.media',
                'products:id',
            ]);
            if ($fresh) {
                $summaries[] = $this->campaignLiveSummary($fresh);
            }
        }

        return [
            'ok' => true,
            'synced' => $synced,
            'updated_adsets' => $updatedAdsets,
            'errors' => array_slice($errors, 0, 5),
            'campaigns' => $summaries,
            'message' => $synced > 0
                ? 'Live-synced '.$synced.' campaign(s) · '.$updatedAdsets.' ad set(s) · '
                    .array_sum(array_map(fn ($s) => (int) ($s['ads_on_meta'] ?? 0), $summaries))
                    .' ad(s) from Meta.'
                : ($errors[0] ?? 'No Meta-linked campaigns to sync.'),
            'synced_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Compact card stats payload for live Refresh Meta / poll UI.
     *
     * @return array<string, mixed>
     */
    private function campaignLiveSummary(MarketingCampaign $campaign): array
    {
        $adsets = ($campaign->relationLoaded('adsets') ? $campaign->adsets : $campaign->adsets()->get())
            ->map(function ($a) {
                $metaAds = $this->presentMetaAds(is_array($a->meta_ads) ? array_values($a->meta_ads) : []);

                $productThumbs = [];
                $products = $a->relationLoaded('products') ? $a->products : collect();
                if ($products->isEmpty() && $a->product) {
                    $products = collect([$a->product]);
                }
                foreach ($products as $p) {
                    $url = trim((string) ($p->thumb ?? $p->cover ?? ''));
                    if ($url !== '') {
                        $productThumbs[] = $url;
                    }
                    if (count($productThumbs) >= 4) {
                        break;
                    }
                }

                return [
                    'id' => (int) $a->id,
                    'status' => $a->status,
                    'meta_effective_status' => $a->meta_effective_status,
                    'external_adset_id' => $a->external_adset_id,
                    'is_draft' => (bool) ($a->is_draft ?? empty($a->external_adset_id)),
                    'daily_budget' => (float) $a->daily_budget,
                    'name' => $a->name,
                    'product_name' => $a->product?->name,
                    'thumb' => $productThumbs[0] ?? null,
                    'thumbs' => $productThumbs,
                    'meta_ads' => $metaAds,
                    'ads_on_meta' => count($metaAds),
                    'ads_running' => count(array_filter($metaAds, function ($ad) {
                        $eff = strtoupper((string) ($ad['effective_status'] ?? $ad['status'] ?? ''));

                        return $eff === 'ACTIVE';
                    })),
                ];
            })
            ->values()
            ->all();

        $onMeta = count(array_filter($adsets, fn ($a) => ! empty($a['external_adset_id'])));
        $drafts = count(array_filter($adsets, fn ($a) => ! empty($a['is_draft']) || empty($a['external_adset_id'])));
        $running = count(array_filter($adsets, function ($a) {
            if (empty($a['external_adset_id'])) {
                return false;
            }
            $eff = strtoupper((string) ($a['meta_effective_status'] ?: $a['status'] ?: ''));

            return $eff === 'ACTIVE';
        }));
        $adsOnMeta = array_sum(array_column($adsets, 'ads_on_meta'));
        $adsRunning = array_sum(array_column($adsets, 'ads_running'));

        return [
            'id' => (int) $campaign->id,
            'status' => $campaign->status,
            'product_count' => $campaign->relationLoaded('products')
                ? $campaign->products->count()
                : (int) $campaign->products()->count(),
            'adset_count' => count($adsets),
            'on_meta' => $onMeta,
            'drafts' => $drafts,
            'running' => $running,
            'ads_on_meta' => $adsOnMeta,
            'ads_running' => $adsRunning,
            'adsets' => $adsets,
        ];
    }

    public function syncCampaignAdsets(MarketingCampaign $campaign, ?string $token = null): array
    {
        if ($token === null) {
            [$token, $accountId] = $this->metaCredentials();
            if (!$token || !$accountId || !$campaign->external_campaign_id) {
                return ['ok' => false, 'message' => 'Campaign must be pushed to Meta first.'];
            }
        } elseif (!$campaign->external_campaign_id) {
            return ['ok' => false, 'message' => 'Campaign must be pushed to Meta first.'];
        }

        $res = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$campaign->external_campaign_id}/adsets", [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,daily_budget,updated_time',
            'limit' => 50,
        ]);
        if (!$res->successful()) {
            return ['ok' => false, 'message' => $this->formatMetaError($res)];
        }

        $remoteById = [];
        foreach ($res->json('data') ?? [] as $remote) {
            $rid = trim((string) ($remote['id'] ?? ''));
            if ($rid !== '') {
                $remoteById[$rid] = $remote;
            }
        }

        // Refresh every local Meta-linked ad set (not only ones returned this page),
        // so deleted ads disappear even when the campaign/adsets edge is partial.
        $localRows = MarketingCampaignAdset::query()
            ->where('marketing_campaign_id', $campaign->id)
            ->whereNotNull('external_adset_id')
            ->where('external_adset_id', '!=', '')
            ->get();

        $updated = 0;
        $adsSynced = 0;
        $hasMetaAdsCol = Schema::hasColumn('marketing_campaign_adsets', 'meta_ads');

        foreach ($localRows as $row) {
            $externalId = (string) $row->external_adset_id;
            $remote = $remoteById[$externalId] ?? null;
            $patch = ['last_synced_at' => now()];

            if ($remote) {
                $status = strtoupper((string) ($remote['status'] ?? $row->status));
                $effective = strtoupper((string) ($remote['effective_status'] ?? $status));
                $patch['status'] = in_array($status, ['ACTIVE', 'PAUSED'], true) ? $status : $row->status;
                $patch['meta_effective_status'] = $effective !== '' ? $effective : ($remote['effective_status'] ?? $status);
                if (isset($remote['daily_budget'])) {
                    $patch['daily_budget'] = round(((float) $remote['daily_budget']) / 100, 2);
                }
            }

            $metaAds = $this->fetchMetaAdsForAdset($token, $externalId);
            if ($metaAds !== null && $hasMetaAdsCol) {
                // Successful fetch (including empty) always replaces the snapshot.
                $patch['meta_ads'] = $metaAds;
                $adsSynced += count($metaAds);
                $currentExternalAd = trim((string) ($row->external_ad_id ?? ''));
                $liveIds = array_column($metaAds, 'id');
                if ($metaAds === []) {
                    $patch['external_ad_id'] = null;
                } elseif ($currentExternalAd === '' || ! in_array($currentExternalAd, $liveIds, true)) {
                    $patch['external_ad_id'] = $metaAds[0]['id'];
                }
            }

            $row->update($patch);
            $updated++;
        }

        return [
            'ok' => true,
            'updated' => $updated,
            'ads_synced' => $adsSynced,
            'message' => "Synced {$updated} ad set(s) · {$adsSynced} ad(s) from Meta.",
            'adsets' => $campaign->fresh(['adsets.product'])->adsets,
        ];
    }

    /**
     * Drop deleted/archived/missing ads from a stored snapshot for API/UI payloads.
     *
     * @param  list<array<string, mixed>>  $ads
     * @return list<array<string, mixed>>
     */
    private function presentMetaAds(array $ads): array
    {
        $dead = ['DELETED', 'ARCHIVED'];
        $out = [];
        foreach ($ads as $ad) {
            if (! is_array($ad)) {
                continue;
            }
            if (($ad['on_meta'] ?? true) === false) {
                continue;
            }
            $status = strtoupper((string) ($ad['status'] ?? ''));
            $effective = strtoupper((string) ($ad['effective_status'] ?? $status));
            if (in_array($status, $dead, true) || in_array($effective, $dead, true)) {
                continue;
            }
            $out[] = $ad;
        }

        return array_values($out);
    }

    /**
     * Pause then archive every ad in a Meta ad set so Push live / refresh does not stack duplicates.
     * Retries briefly on rate-limit responses.
     *
     * @return array{
     *   paused:int,
     *   archived:int,
     *   failed_ids:list<string>,
     *   errors:list<string>,
     *   blocked?:bool,
     *   message?:string
     * }
     */
    private function retireExistingMetaAdsInAdset(string $token, string $adSetId): array
    {
        $out = [
            'paused' => 0,
            'archived' => 0,
            'failed_ids' => [],
            'errors' => [],
        ];

        $list = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$adSetId}/ads", [
            'access_token' => $token,
            'fields' => 'id,status,effective_status',
            'limit' => 50,
        ]);
        if (!$list->successful()) {
            $msg = $this->formatMetaError($list);
            $out['errors'][] = $msg;
            if ($this->isMetaRateLimitError($list)) {
                $out['blocked'] = true;
                $out['message'] = $msg;
            }

            return $out;
        }

        foreach (($list->json('data') ?? []) as $row) {
            $oldId = trim((string) ($row['id'] ?? ''));
            if ($oldId === '') {
                continue;
            }

            $status = strtoupper((string) ($row['status'] ?? ''));
            $effective = strtoupper((string) ($row['effective_status'] ?? $status));
            if (in_array($status, ['DELETED', 'ARCHIVED'], true)
                || in_array($effective, ['DELETED', 'ARCHIVED'], true)) {
                continue;
            }

            $pausedOk = false;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if ($attempt > 0) {
                    usleep(800000 * $attempt);
                }
                $pause = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$oldId}", [
                    'access_token' => $token,
                    'status' => 'PAUSED',
                ]);
                if ($pause->successful()) {
                    $pausedOk = true;
                    $out['paused']++;
                    break;
                }
                $err = $this->formatMetaError($pause);
                if ($this->isMetaRateLimitError($pause)) {
                    $out['blocked'] = true;
                    $out['message'] = $err;
                    $out['failed_ids'][] = $oldId;
                    $out['errors'][] = "{$oldId}: {$err}";

                    return $out;
                }
                if ($attempt === 2) {
                    $out['failed_ids'][] = $oldId;
                    $out['errors'][] = "{$oldId}: {$err}";
                }
            }
            if (!$pausedOk) {
                continue;
            }

            usleep(350000);
            $archive = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$oldId}", [
                'access_token' => $token,
                'status' => 'ARCHIVED',
            ]);
            if ($archive->successful()) {
                $out['archived']++;
            } else {
                // Pause succeeded — Ads Manager Off is enough; archive is best-effort.
                $out['errors'][] = $oldId . ': archive — ' . $this->formatMetaError($archive);
            }
        }

        return $out;
    }

    private function isMetaRateLimitError($response): bool
    {
        $error = $response->json('error') ?? [];
        if (!is_array($error)) {
            return false;
        }
        $code = (int) ($error['code'] ?? 0);
        $sub = (int) ($error['error_subcode'] ?? 0);
        $msg = strtolower((string) ($error['message'] ?? ''));

        return $code === 17
            || $code === 32
            || $code === 613
            || $sub === 2446079
            || str_contains($msg, 'too many calls')
            || str_contains($msg, 'request limit');
    }

    /**
     * Live ads inside a Meta ad set.
     * Returns null when the Meta request fails (keep previous snapshot).
     * Returns [] when the request succeeds but no present ads remain (clear snapshot).
     *
     * @return list<array{id:string,name:string,status:string,effective_status:string,creative_id:?string,on_meta:bool,updated_time:?string}>|null
     */
    private function fetchMetaAdsForAdset(string $token, string $adSetId): ?array
    {
        if ($adSetId === '') {
            return [];
        }

        $presentStatuses = [
            'ACTIVE',
            'PAUSED',
            'PENDING_REVIEW',
            'DISAPPROVED',
            'PREAPPROVED',
            'PENDING_BILLING_INFO',
            'CAMPAIGN_PAUSED',
            'ADSET_PAUSED',
            'IN_PROCESS',
            'WITH_ISSUES',
        ];

        $res = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$adSetId}/ads", [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,configured_status,updated_time,creative{id,thumbnail_url,image_url,object_type}',
            'filtering' => json_encode([
                [
                    'field' => 'effective_status',
                    'operator' => 'IN',
                    'value' => $presentStatuses,
                ],
            ]),
            'limit' => 50,
        ]);
        if (!$res->successful()) {
            return null;
        }

        $dead = ['DELETED', 'ARCHIVED'];
        $out = [];
        foreach ($res->json('data') ?? [] as $remote) {
            $id = trim((string) ($remote['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $status = strtoupper((string) ($remote['configured_status'] ?? $remote['status'] ?? ''));
            $effective = strtoupper((string) ($remote['effective_status'] ?? $remote['status'] ?? ''));
            if (in_array($status, $dead, true) || in_array($effective, $dead, true)) {
                continue;
            }
            $creative = is_array($remote['creative'] ?? null) ? $remote['creative'] : [];
            $thumb = trim((string) ($creative['thumbnail_url'] ?? ''));
            if ($thumb === '') {
                $thumb = trim((string) ($creative['image_url'] ?? ''));
            }
            $out[] = [
                'id' => $id,
                'name' => (string) ($remote['name'] ?? ('Ad '.$id)),
                'status' => $status,
                'effective_status' => $effective,
                'creative_id' => isset($creative['id']) ? (string) $creative['id'] : null,
                'thumbnail' => $thumb !== '' ? $thumb : null,
                'on_meta' => true,
                'updated_time' => $remote['updated_time'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Enable / pause a single Meta ad belonging to a local ad set.
     *
     * @return array<string, mixed>
     */
    public function setMetaAdStatus(
        MarketingCampaign $campaign,
        MarketingCampaignAdset $adset,
        string $metaAdId,
        string $status
    ): array {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }
        if (!$adset->external_adset_id) {
            return ['ok' => false, 'message' => 'Ad set is not on Meta yet.'];
        }

        $metaAdId = preg_replace('/\D+/', '', $metaAdId) ?: '';
        if ($metaAdId === '') {
            return ['ok' => false, 'message' => 'Invalid Meta ad id.'];
        }

        $requested = strtoupper(trim($status));
        $next = match ($requested) {
            'ACTIVE' => 'ACTIVE',
            'ARCHIVED', 'DELETED' => $requested,
            default => 'PAUSED',
        };
        [$token, $accountId] = $this->metaCredentials();
        if (!$token) {
            return ['ok' => false, 'message' => 'Meta credentials missing.'];
        }

        // Confirm the ad currently belongs to this ad set on Meta (or last sync snapshot).
        $known = collect($adset->meta_ads ?? [])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $live = $this->fetchMetaAdsForAdset($token, (string) $adset->external_adset_id);
        $liveIds = collect($live ?? [])->pluck('id')->all();
        if (!in_array($metaAdId, $liveIds, true) && !in_array($metaAdId, $known, true)) {
            return ['ok' => false, 'message' => 'That ad is not in this ad set on Meta.'];
        }

        $res = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$metaAdId}", [
            'access_token' => $token,
            'status' => $next,
        ]);
        if (!$res->successful()) {
            $msg = $this->formatMetaError($res);
            if ($this->isMetaBillingError($res)) {
                return [
                    'ok' => false,
                    'billing_required' => true,
                    'message' => $msg,
                    'billing_url' => $accountId ? $this->metaBillingUrl($accountId) : 'https://business.facebook.com/billing_hub',
                ];
            }

            return ['ok' => false, 'message' => $msg];
        }

        $patch = ['last_synced_at' => now()];
        if (Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
            // Successful empty list must clear deleted ads — never fall back to the old snapshot.
            $freshAds = $this->fetchMetaAdsForAdset($token, (string) $adset->external_adset_id);
            if ($freshAds !== null) {
                foreach ($freshAds as &$ad) {
                    if ((string) $ad['id'] === $metaAdId) {
                        $ad['status'] = $next;
                        if (in_array(($ad['effective_status'] ?? ''), ['ACTIVE', 'PAUSED'], true)) {
                            $ad['effective_status'] = $next;
                        }
                    }
                }
                unset($ad);
                $patch['meta_ads'] = $freshAds;
            } elseif (is_array($live)) {
                foreach ($live as &$ad) {
                    if ((string) $ad['id'] === $metaAdId) {
                        $ad['status'] = $next;
                        if (in_array(($ad['effective_status'] ?? ''), ['ACTIVE', 'PAUSED'], true)) {
                            $ad['effective_status'] = $next;
                        }
                    }
                }
                unset($ad);
                $patch['meta_ads'] = $live;
            }
        }
        $adset->update($patch);

        $statusMsg = match ($next) {
            'ACTIVE' => 'Ad enabled on Meta.',
            'ARCHIVED' => 'Ad archived on Meta.',
            'DELETED' => 'Ad deleted on Meta.',
            default => 'Ad paused on Meta.',
        };

        return [
            'ok' => true,
            'message' => $statusMsg,
            'ad' => [
                'id' => $metaAdId,
                'status' => $next,
            ],
            'meta_ads' => $adset->fresh()->meta_ads ?? [],
            'summary' => $this->campaignLiveSummary($campaign->fresh([
                'adsets.product.media',
                'adsets.products.media',
                'products:id',
            ])),
        ];
    }

    /**
     * Media IDs chosen in the planner for this product (empty → default first image).
     * Each ID becomes a separate Meta ad inside the same ad set.
     *
     * @return list<int|null>
     */
    private function selectedCreativeMediaIdsForProduct(MarketingCampaignAdset $draft, $product): array
    {
        $targeting = is_array($draft->targeting) ? $draft->targeting : [];
        $map = $targeting['creative_media_ids'] ?? [];
        if (!is_array($map) || $map === []) {
            return [null];
        }

        $pid = (int) $product->id;
        $raw = null;
        foreach ($map as $key => $value) {
            if ((int) $key === $pid && is_array($value)) {
                $raw = $value;
                break;
            }
        }
        if (!is_array($raw) || $raw === []) {
            return [null];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw))));

        // One Meta ad per selected media id (same ad set).
        return $ids !== [] ? $ids : [null];
    }

    /**
     * Product video IDs chosen in planner (UPLOAD provider only). Empty → none (images still used).
     *
     * @return list<int>
     */
    private function selectedCreativeVideoIdsForProduct(MarketingCampaignAdset $draft, $product): array
    {
        $targeting = is_array($draft->targeting) ? $draft->targeting : [];
        $map = $targeting['creative_video_ids'] ?? [];
        if (!is_array($map) || $map === []) {
            return [];
        }
        $pid = (int) $product->id;
        $raw = null;
        foreach ($map as $key => $value) {
            if ((int) $key === $pid && is_array($value)) {
                $raw = $value;
                break;
            }
        }
        if (!is_array($raw) || $raw === []) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw))));
    }

    /**
     * Upload a product video (Spatie product_video) to Meta ad account video library.
     *
     * @return array{ok:bool,video_id?:string,image_url?:string,message?:string}
     */
    private function resolveMetaCreativeVideo(string $token, string $accountId, $product, int $videoId): array
    {
        $product->loadMissing('videos.media');
        $video = ($product->videos ?? collect())->first(fn ($v) => (int) $v->id === (int) $videoId);
        if (!$video) {
            return ['ok' => false, 'message' => "selected video #{$videoId} not found"];
        }
        if ((int) $video->video_provider !== 20) {
            return ['ok' => false, 'message' => 'only uploaded product videos (not YouTube/Vimeo links) can push to Meta'];
        }

        $media = $video->getFirstMedia('product_video');
        if (!$media) {
            return ['ok' => false, 'message' => 'product video file missing'];
        }

        $path = null;
        try {
            $path = $media->getPath();
        } catch (\Throwable $e) {
            $path = null;
        }
        if (!$path || !is_readable($path)) {
            // Fallback: download public URL
            try {
                $url = $media->getUrl();
                $absolute = $this->absolutizePublicUrl((string) $url);
                if ($absolute) {
                    $tmp = tempnam(sys_get_temp_dir(), 'metav_') . '.mp4';
                    $bytes = Http::timeout(60)->get($absolute)->body();
                    if ($tmp && $bytes) {
                        file_put_contents($tmp, $bytes);
                        $path = $tmp;
                    }
                }
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => 'could not read video file: ' . $e->getMessage()];
            }
        }
        if (!$path || !is_readable($path)) {
            return ['ok' => false, 'message' => 'video file not readable'];
        }

        try {
            $upload = $this->metaHttp()
                ->attach('source', file_get_contents($path), basename($path))
                ->post("https://graph.facebook.com/v21.0/{$accountId}/advideos", [
                    'access_token' => $token,
                    'title' => $this->sanitizeMetaAdText((string) $product->name, 100),
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Meta video upload error: ' . $e->getMessage()];
        } finally {
            if (isset($tmp) && is_string($tmp) && str_contains($tmp, 'metav_') && is_file($tmp)) {
                @unlink($tmp);
            }
        }

        if (!$upload->successful()) {
            return ['ok' => false, 'message' => 'Meta video upload — ' . $this->formatMetaError($upload)];
        }
        $metaVideoId = (string) ($upload->json('id') ?? '');
        if ($metaVideoId === '') {
            return ['ok' => false, 'message' => 'Meta returned no video id'];
        }

        // Wait briefly for processing (video ads require ready status).
        $ready = false;
        $thumbUrl = null;
        for ($i = 0; $i < 12; $i++) {
            usleep(2500000); // 2.5s
            $statusRes = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$metaVideoId}", [
                'access_token' => $token,
                'fields' => 'status,thumbnails{uri,is_preferred}',
            ]);
            if (!$statusRes->successful()) {
                continue;
            }
            $status = $statusRes->json('status') ?? [];
            $videoStatus = strtolower((string) ($status['video_status'] ?? ''));
            $processing = strtolower((string) data_get($status, 'processing_phase.status', ''));
            if ($videoStatus === 'ready' || $processing === 'complete' || $processing === 'completed') {
                $ready = true;
            }
            $thumbs = $statusRes->json('thumbnails.data') ?? [];
            foreach ($thumbs as $t) {
                if (!empty($t['is_preferred']) && !empty($t['uri'])) {
                    $thumbUrl = (string) $t['uri'];
                    break;
                }
                if (!$thumbUrl && !empty($t['uri'])) {
                    $thumbUrl = (string) $t['uri'];
                }
            }
            if ($ready) {
                break;
            }
        }

        if (!$thumbUrl) {
            $thumbUrl = (string) ($video->thumbnail_url ?: $product->cover ?: $product->thumb ?: '');
            $thumbUrl = $this->absolutizePublicUrl($thumbUrl) ?: $thumbUrl;
        }

        if (!$ready) {
            // Still try — Meta sometimes accepts shortly after upload.
        }

        return [
            'ok' => true,
            'video_id' => $metaVideoId,
            'image_url' => $thumbUrl ?: null,
        ];
    }

    /**
     * @param  array{video_id?:string,image_url?:string}  $videoPayload
     * @return list<array<string, mixed>>
     */
    private function metaVideoCreativeAttempts(
        string $pageId,
        string $link,
        string $title,
        string $message,
        array $videoPayload,
        string $ctaType = 'ORDER_NOW'
    ): array {
        $ctaType = $this->normalizeCallToActionType($ctaType);
        $videoId = (string) ($videoPayload['video_id'] ?? '');
        $imageUrl = (string) ($videoPayload['image_url'] ?? '');
        $videoData = [
            'video_id' => $videoId,
            'title' => $title,
            'message' => $message,
            'call_to_action' => [
                'type' => $ctaType,
                'value' => ['link' => $link],
            ],
        ];
        if ($imageUrl !== '') {
            $videoData['image_url'] = $imageUrl;
        }

        $attempts = [
            [
                'page_id' => $pageId,
                'video_data' => $videoData,
            ],
        ];
        foreach (['ORDER_NOW', 'SHOP_NOW', 'LEARN_MORE'] as $fallback) {
            if ($fallback === $ctaType) {
                continue;
            }
            $alt = $videoData;
            $alt['call_to_action']['type'] = $fallback;
            $attempts[] = [
                'page_id' => $pageId,
                'video_data' => $alt,
            ];
        }

        return $attempts;
    }

    /**
     * Create or update Meta ads inside an existing ad set from planner creative settings.
     * Pass $reuseAdIds (FIFO queue of existing Meta ad IDs) to replace creatives in-place
     * instead of spawning duplicate ads on Push live.
     *
     * @param  \Illuminate\Support\Collection|array  $products
     * @param  list<string>  $errors
     * @param  list<string>  $reuseAdIds  Mutated: consumed IDs removed; leftovers should be archived by caller
     * @return array{first_ad_id:?string,first_creative_id:?string,ads_created:int,ads_updated:int}
     */
    private function createAdsForDraftInMetaAdset(
        MarketingCampaignAdset $draft,
        $products,
        MarketingCampaign $campaign,
        string $token,
        string $accountId,
        string $pageId,
        string $base,
        string $captionUrl,
        string $host,
        string $adSetId,
        string $ctaType,
        string $creativeFormat,
        array &$errors,
        bool &$billingBlocked,
        string $adStatus = 'PAUSED',
        array &$reuseAdIds = []
    ): array {
        $adStatus = strtoupper($adStatus) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        $creativeFormat = $this->normalizeCreativeFormat($creativeFormat);
        if ($creativeFormat === 'carousel') {
            return $this->pushCarouselAdsForDraft(
                $draft,
                $products,
                $campaign,
                $token,
                $accountId,
                $pageId,
                $base,
                $captionUrl,
                $host,
                $adSetId,
                $ctaType,
                $errors,
                $billingBlocked,
                $adStatus,
                $reuseAdIds
            );
        }

        $firstAdId = null;
        $firstCreativeId = null;
        $adsCreated = 0;
        $adsUpdated = 0;

        $targeting = is_array($draft->targeting) ? $draft->targeting : [];
        foreach ($products as $product) {
            $link = $this->productTrackingLink($campaign, $product, $base, $draft);
            $copy = $this->resolveProductAdCopy($product, $targeting, $ctaType);
            $title = $copy['headline'] !== '' ? $copy['headline'] : $this->sanitizeMetaAdText((string) $product->name, 40);
            $message = $copy['primary_text'] !== ''
                ? $copy['primary_text']
                : ($this->sanitizeMetaAdText(strip_tags((string) ($product->description ?: $product->name)), 200) ?: $title);
            $linkDescription = $copy['link_description'];

            // Uploaded product videos (provider UPLOAD=20) selected in planner.
            $videoIds = $this->selectedCreativeVideoIdsForProduct($draft, $product);
            if ($creativeFormat === 'one' && $videoIds !== []) {
                $videoIds = [$videoIds[0]];
                $mediaIds = [];
            } else {
                $mediaIds = $this->selectedCreativeMediaIdsForProduct($draft, $product);
                if ($creativeFormat === 'one') {
                    $mediaIds = [($mediaIds[0] ?? null)];
                }
            }

            $creativeKey = $videoIds !== []
                ? ('v' . (int) ($videoIds[0] ?? 0))
                : ('m' . (int) ($mediaIds[0] ?? $product->id));
            $urlTags = $this->campaignUrlTags($campaign, $product, $creativeKey);

            foreach ($videoIds as $videoIndex => $videoId) {
                $videoPayload = $this->resolveMetaCreativeVideo($token, $accountId, $product, $videoId);
                if (!($videoPayload['ok'] ?? false)) {
                    $errors[] = $product->name . ': ' . ($videoPayload['message'] ?? 'video upload failed');
                    continue;
                }
                $creativeLabel = count($videoIds) > 1
                    ? ($product->name . ' · video ' . ($videoIndex + 1))
                    : ($product->name . ' · video');
                $reuseId = array_shift($reuseAdIds) ?: null;
                // Meta ad/creative names = product title only (not campaign/ad set name).
                $createdAd = $this->createMetaLinkAd(
                    $token,
                    $accountId,
                    $pageId,
                    $adSetId,
                    $creativeLabel,
                    $creativeLabel,
                    $this->metaVideoCreativeAttempts(
                        $pageId,
                        $link,
                        $title,
                        $message,
                        $videoPayload,
                        $ctaType
                    ),
                    $errors,
                    $billingBlocked,
                    $product->name,
                    $urlTags,
                    $adStatus,
                    $reuseId
                );
                if ($billingBlocked) {
                    return [
                        'first_ad_id' => $firstAdId,
                        'first_creative_id' => $firstCreativeId,
                        'ads_created' => $adsCreated,
                        'ads_updated' => $adsUpdated,
                    ];
                }
                if (!$createdAd) {
                    continue;
                }
                $firstAdId = $firstAdId ?: $createdAd['ad_id'];
                $firstCreativeId = $firstCreativeId ?: $createdAd['creative_id'];
                if (!empty($createdAd['updated'])) {
                    $adsUpdated++;
                } else {
                    $adsCreated++;
                }
            }

            foreach ($mediaIds as $mediaIndex => $mediaId) {
                $imagePayload = $this->resolveMetaCreativeImage(
                    $token,
                    $accountId,
                    $product,
                    $mediaId
                );
                if (!($imagePayload['ok'] ?? false)) {
                    $errors[] = $product->name . ': ' . ($imagePayload['message'] ?? 'missing product image');
                    continue;
                }

                $creativeLabel = count($mediaIds) > 1
                    ? ($product->name . ' · img ' . ($mediaIndex + 1))
                    : $product->name;
                $reuseId = array_shift($reuseAdIds) ?: null;
                // Meta ad/creative names = product title only (not campaign/ad set name).
                $createdAd = $this->createMetaLinkAd(
                    $token,
                    $accountId,
                    $pageId,
                    $adSetId,
                    $creativeLabel,
                    $creativeLabel,
                    $this->metaCreativeLinkDataAttempts(
                        $pageId,
                        $link,
                        $captionUrl,
                        $host,
                        $title,
                        $message,
                        $imagePayload,
                        $ctaType,
                        $linkDescription
                    ),
                    $errors,
                    $billingBlocked,
                    $product->name,
                    $urlTags,
                    $adStatus,
                    $reuseId
                );
                if ($billingBlocked) {
                    return [
                        'first_ad_id' => $firstAdId,
                        'first_creative_id' => $firstCreativeId,
                        'ads_created' => $adsCreated,
                        'ads_updated' => $adsUpdated,
                    ];
                }
                if (!$createdAd) {
                    continue;
                }
                $firstAdId = $firstAdId ?: $createdAd['ad_id'];
                $firstCreativeId = $firstCreativeId ?: $createdAd['creative_id'];
                if (!empty($createdAd['updated'])) {
                    $adsUpdated++;
                } else {
                    $adsCreated++;
                }
            }
        }

        return [
            'first_ad_id' => $firstAdId,
            'first_creative_id' => $firstCreativeId,
            'ads_created' => $adsCreated,
            'ads_updated' => $adsUpdated,
        ];
    }

    /**
     * Collect present Meta ad IDs in an ad set for in-place creative reuse (FIFO).
     *
     * @return array{ok:bool,ids:list<string>,blocked?:bool,message?:string,errors?:list<string>}
     */
    private function collectReusableMetaAdIdsInAdset(string $token, string $adSetId): array
    {
        $list = $this->metaHttp()->get("https://graph.facebook.com/v21.0/{$adSetId}/ads", [
            'access_token' => $token,
            'fields' => 'id,status,effective_status,updated_time',
            'limit' => 50,
        ]);
        if (!$list->successful()) {
            $msg = $this->formatMetaError($list);
            $out = ['ok' => false, 'ids' => [], 'errors' => [$msg]];
            if ($this->isMetaRateLimitError($list)) {
                $out['blocked'] = true;
                $out['message'] = $msg;
            }

            return $out;
        }

        $rows = [];
        foreach (($list->json('data') ?? []) as $row) {
            $oldId = preg_replace('/\D+/', '', (string) ($row['id'] ?? '')) ?: '';
            if ($oldId === '') {
                continue;
            }
            $status = strtoupper((string) ($row['status'] ?? ''));
            $effective = strtoupper((string) ($row['effective_status'] ?? $status));
            if (in_array($status, ['DELETED', 'ARCHIVED'], true)
                || in_array($effective, ['DELETED', 'ARCHIVED'], true)) {
                continue;
            }
            $rows[] = [
                'id' => $oldId,
                'updated' => (string) ($row['updated_time'] ?? ''),
            ];
        }
        usort($rows, static fn ($a, $b) => strcmp($a['updated'], $b['updated']));

        return [
            'ok' => true,
            'ids' => array_values(array_map(static fn ($r) => $r['id'], $rows)),
        ];
    }

    /**
     * Archive leftover Meta ads that were not reused after an in-place refresh.
     *
     * @param  list<string>  $adIds
     * @return array{archived:int,paused:int,errors:list<string>}
     */
    private function archiveLeftoverMetaAds(string $token, array $adIds): array
    {
        $out = ['archived' => 0, 'paused' => 0, 'errors' => []];
        foreach ($adIds as $oldId) {
            $oldId = preg_replace('/\D+/', '', (string) $oldId) ?: '';
            if ($oldId === '') {
                continue;
            }
            $pause = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$oldId}", [
                'access_token' => $token,
                'status' => 'PAUSED',
            ]);
            if ($pause->successful()) {
                $out['paused']++;
            } elseif ($this->isMetaRateLimitError($pause)) {
                $out['errors'][] = $oldId . ': ' . $this->formatMetaError($pause);
                break;
            }
            usleep(250000);
            $archive = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$oldId}", [
                'access_token' => $token,
                'status' => 'ARCHIVED',
            ]);
            if ($archive->successful()) {
                $out['archived']++;
            } else {
                $out['errors'][] = $oldId . ': archive — ' . $this->formatMetaError($archive);
            }
        }

        return $out;
    }

    /**
     * Create Meta ads for a pushed ad set using current planner image/format settings.
     * Default: update creatives on the same Meta ad_id (in-place); archive only leftovers.
     * Pass preserveExistingAds=true to only append new ads (PAUSED) without changing old ones.
     * Pass onlyProductIds to create ads just for those products (used by copy-into-adset).
     *
     * @param  list<int>|null  $onlyProductIds
     */
    public function refreshAdsetCreativesOnMeta(
        MarketingCampaign $campaign,
        MarketingCampaignAdset $adset,
        bool $activate = false,
        bool $preserveExistingAds = false,
        ?array $onlyProductIds = null
    ): array {
        if ((int) $adset->marketing_campaign_id !== (int) $campaign->id) {
            return ['ok' => false, 'message' => 'Ad set mismatch.'];
        }
        $adSetId = (string) ($adset->external_adset_id ?? '');
        if ($adSetId === '') {
            return ['ok' => false, 'message' => 'Ad set is not on Meta yet — use Push Ads first.'];
        }

        [$token, $accountId] = $this->metaCredentials();
        if (!$token || !$accountId) {
            return ['ok' => false, 'message' => 'Meta token / ad account not configured.'];
        }

        if ($activate) {
            $billing = $this->inspectMetaBilling($token, $accountId);
            if (($billing['state'] ?? '') === 'payment_required' || ($billing['state'] ?? '') === 'unsettled') {
                return [
                    'ok' => false,
                    'billing_required' => true,
                    'billing_url' => $billing['billing_url'] ?? $this->metaBillingUrl($accountId),
                    'message' => $billing['message'] ?? 'Add a payment method before pushing live.',
                ];
            }
        }

        $pageId = $this->resolveMetaPageId($token);
        if (!$pageId) {
            return ['ok' => false, 'message' => 'Set Meta Page ID in Facebook CAPI settings.'];
        }

        $adStatus = $activate ? 'ACTIVE' : 'PAUSED';

        $adset->load(['products' => fn ($q) => $q->with(['videos', 'media']), 'product']);
        $products = $adset->products;
        if ($products->isEmpty() && $adset->product) {
            $products = collect([$adset->product->loadMissing(['videos', 'media'])]);
        }
        if ($products->isEmpty()) {
            return ['ok' => false, 'message' => 'No products on this ad set.'];
        }
        if (is_array($onlyProductIds) && $onlyProductIds !== []) {
            $want = array_fill_keys(array_map('intval', $onlyProductIds), true);
            $products = $products->filter(fn ($p) => isset($want[(int) $p->id]))->values();
            if ($products->isEmpty()) {
                return ['ok' => false, 'message' => 'No matching products to create ads for.'];
            }
        }

        // Full refresh may auto-tune placements; append/copy must not rewrite live ad set targeting.
        if (! $preserveExistingAds) {
            $targeting = is_array($adset->targeting) ? $adset->targeting : [];
            if (empty($targeting['placements_manual'])) {
                $targeting['placements'] = $this->defaultPlacementsForProducts($products->all());
                $adset->targeting = $this->normalizeTargetingForStorage($targeting);
                $adset->save();
            }

            $metaTargeting = $this->normalizeTargetingForMeta(is_array($adset->targeting) ? $adset->targeting : []);
            $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$adSetId}", [
                'access_token' => $token,
                'targeting' => json_encode($metaTargeting),
            ]);
        }

        $reuseAdIds = [];
        $paused = 0;
        $archived = 0;
        if (! $preserveExistingAds) {
            $collect = $this->collectReusableMetaAdIdsInAdset($token, $adSetId);
            if (!empty($collect['blocked'])) {
                return [
                    'ok' => false,
                    'message' => $collect['message'] ?? 'Could not list existing Meta ads (API limit). Wait a minute and try again.',
                    'errors' => $collect['errors'] ?? [],
                    'paused_old' => 0,
                    'archived_old' => 0,
                ];
            }
            if (!($collect['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'message' => ($collect['errors'][0] ?? 'Could not list existing Meta ads before refresh.'),
                    'errors' => $collect['errors'] ?? [],
                    'paused_old' => 0,
                    'archived_old' => 0,
                ];
            }
            $reuseAdIds = $collect['ids'];
        }

        $base = rtrim((string) config('app.url'), '/');
        if (Str::startsWith($base, 'http://')) {
            $base = 'https://' . substr($base, 7);
        }
        $captionUrl = $base;
        $host = parse_url($base, PHP_URL_HOST) ?: 'ejeweller.pk';
        $errors = [];
        $billingBlocked = false;
        $ctaType = $this->normalizeCallToActionType(data_get($adset->targeting, 'call_to_action', 'ORDER_NOW'));
        $creativeFormat = $this->normalizeCreativeFormat(data_get($adset->targeting, 'creative_format', 'multi'));

        $result = $this->createAdsForDraftInMetaAdset(
            $adset,
            $products,
            $campaign,
            $token,
            $accountId,
            $pageId,
            $base,
            $captionUrl,
            $host,
            $adSetId,
            $ctaType,
            $creativeFormat,
            $errors,
            $billingBlocked,
            $adStatus,
            $reuseAdIds
        );

        if ($billingBlocked) {
            return [
                'ok' => false,
                'billing_required' => true,
                'message' => $errors[0] ?? 'Meta billing / API access blocked.',
                'errors' => $errors,
            ];
        }

        $adsUpdated = (int) ($result['ads_updated'] ?? 0);
        $adsCreated = (int) ($result['ads_created'] ?? 0);
        if (($adsUpdated + $adsCreated) < 1) {
            return [
                'ok' => false,
                'message' => $errors[0] ?? 'Could not update creatives on Meta.',
                'errors' => $errors,
            ];
        }

        // Unused previous ads (fewer creatives than before) → archive so Ads Manager stays clean.
        if (! $preserveExistingAds && $reuseAdIds !== []) {
            $leftover = $this->archiveLeftoverMetaAds($token, $reuseAdIds);
            $paused = (int) ($leftover['paused'] ?? 0);
            $archived = (int) ($leftover['archived'] ?? 0);
            foreach (($leftover['errors'] ?? []) as $err) {
                $errors[] = $err;
            }
            $reuseAdIds = [];
        }

        $adsetActivated = false;
        if ($activate) {
            $enable = $this->setAdsetStatus($campaign, $adset->fresh(), 'ACTIVE');
            $adsetActivated = (bool) ($enable['ok'] ?? false);
            if (!$adsetActivated && !empty($enable['message'])) {
                $errors[] = 'Ads updated live but ad set enable failed: ' . $enable['message'];
            }
        }

        $patch = [
            'external_ad_id' => $result['first_ad_id'] ?: $adset->external_ad_id,
            'external_creative_id' => $result['first_creative_id'] ?: $adset->external_creative_id,
            'last_error' => null,
            'last_synced_at' => now(),
        ];
        if (Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
            $freshAds = $this->fetchMetaAdsForAdset($token, $adSetId);
            if ($freshAds !== null) {
                $patch['meta_ads'] = $freshAds;
            }
        }
        $adset->update($patch);

        $statusLabel = $activate ? 'ACTIVE (live)' : 'PAUSED';
        if ($preserveExistingAds) {
            $msg = "Added {$adsCreated} new ad(s) ({$statusLabel}). Existing ads were left unchanged.";
        } else {
            $parts = [];
            if ($adsUpdated > 0) {
                $parts[] = "{$adsUpdated} existing ad(s) updated in-place";
            }
            if ($adsCreated > 0) {
                $parts[] = "{$adsCreated} new ad(s) created";
            }
            $msg = 'Meta creatives: ' . implode(', ', $parts) . " ({$statusLabel})";
            if ($archived > 0) {
                $msg .= ", {$archived} leftover ad(s) archived";
            } elseif ($paused > 0) {
                $msg .= ", {$paused} leftover ad(s) paused";
            }
            $msg .= '.';
        }
        if ($activate && !$adsetActivated) {
            $msg .= ' Turn the ad set/campaign On in Hub if delivery stays off.';
        }

        return [
            'ok' => true,
            'ads_created' => $adsCreated,
            'ads_updated' => $adsUpdated,
            'paused_old' => $paused,
            'archived_old' => $archived,
            'activated' => $activate,
            'adset_activated' => $adsetActivated,
            'message' => $msg,
            'errors' => $errors,
            'ads_manager_url' => $this->adsManagerCampaignUrl(
                $accountId,
                (string) ($campaign->external_campaign_id ?? '')
            ),
        ];
    }

    /**
     * Build carousel ads (2–10 cards each) from selected product images in the ad set.
     *
     * @param  \Illuminate\Support\Collection|array  $products
     * @param  list<string>  $errors
     * @param  list<string>  $reuseAdIds
     * @return array{first_ad_id:?string,first_creative_id:?string,ads_created:int,ads_updated:int}
     */
    private function pushCarouselAdsForDraft(
        MarketingCampaignAdset $draft,
        $products,
        MarketingCampaign $campaign,
        string $token,
        string $accountId,
        string $pageId,
        string $base,
        string $captionUrl,
        string $host,
        string $adSetId,
        string $ctaType,
        array &$errors,
        bool &$billingBlocked,
        string $adStatus = 'PAUSED',
        array &$reuseAdIds = []
    ): array {
        $adStatus = strtoupper($adStatus) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        $cards = [];
        $urlTags = $this->campaignUrlTags($campaign);
        $targeting = is_array($draft->targeting) ? $draft->targeting : [];
        foreach ($products as $product) {
            $link = $this->productTrackingLink($campaign, $product, $base, $draft);
            $copy = $this->resolveProductAdCopy($product, $targeting, $ctaType);
            $title = $copy['headline'] !== '' ? $copy['headline'] : $this->sanitizeMetaAdText((string) $product->name, 40);
            $description = $copy['link_description'] !== ''
                ? $copy['link_description']
                : $this->sanitizeMetaAdText(strip_tags((string) ($product->description ?: $product->name)), 25);
            $mediaIds = $this->selectedCreativeMediaIdsForProduct($draft, $product);

            foreach ($mediaIds as $mediaId) {
                $imagePayload = $this->resolveMetaCreativeImage(
                    $token,
                    $accountId,
                    $product,
                    $mediaId
                );
                if (!($imagePayload['ok'] ?? false)) {
                    $errors[] = $product->name . ': ' . ($imagePayload['message'] ?? 'missing product image');
                    continue;
                }

                $card = [
                    'link' => $link,
                    'name' => $title,
                    'description' => $description !== '' ? $description : $title,
                    'call_to_action' => [
                        'type' => $ctaType,
                        'value' => ['link' => $link],
                    ],
                ];
                if (!empty($imagePayload['image_hash'])) {
                    $card['image_hash'] = trim((string) $imagePayload['image_hash']);
                } elseif (!empty($imagePayload['picture'])) {
                    $card['picture'] = (string) $imagePayload['picture'];
                } else {
                    continue;
                }
                $cards[] = $card;
            }
        }

        if (count($cards) < 2) {
            // Soft-fallback: format stuck on carousel with <2 images must not block push.
            $fallbackFormat = 'multi';
            $targeting = is_array($draft->targeting) ? $draft->targeting : [];
            $targeting['creative_format'] = $fallbackFormat;
            $draft->targeting = $targeting;
            $draft->save();

            return $this->createAdsForDraftInMetaAdset(
                $draft,
                $products,
                $campaign,
                $token,
                $accountId,
                $pageId,
                $base,
                $captionUrl,
                $host,
                $adSetId,
                $ctaType,
                $fallbackFormat,
                $errors,
                $billingBlocked,
                $adStatus,
                $reuseAdIds
            );
        }

        // Meta allows max 10 cards per carousel — split extras into more carousel ads.
        $chunks = array_chunk($cards, 10);
        $firstAdId = null;
        $firstCreativeId = null;
        $adsCreated = 0;
        $adsUpdated = 0;
        $primaryProduct = $products instanceof \Illuminate\Support\Collection
            ? $products->first()
            : (is_array($products) ? ($products[0] ?? null) : null);
        $productTitle = $this->sanitizeMetaAdText(
            (string) ($primaryProduct->name ?? $draft->product?->name ?? 'Product'),
            100
        );
        $carouselCopy = $primaryProduct
            ? $this->resolveProductAdCopy(
                $primaryProduct,
                is_array($draft->targeting) ? $draft->targeting : [],
                $ctaType
            )
            : ['primary_text' => '', 'headline' => '', 'link_description' => ''];
        $primaryMessage = $carouselCopy['primary_text'] !== ''
            ? $carouselCopy['primary_text']
            : ($productTitle !== '' ? $productTitle : 'Shop our collection');
        // Parent carousel link = first product card (never homepage).
        $seeMoreLink = (string) ($cards[0]['link'] ?? '');
        if ($seeMoreLink === '' && $primaryProduct) {
            $seeMoreLink = $this->productTrackingLink($campaign, $primaryProduct, $base, $draft);
        }

        foreach ($chunks as $chunkIndex => $chunk) {
            if (count($chunk) < 2) {
                // leftover single card — skip rather than invalid carousel
                continue;
            }
            $label = count($chunks) > 1
                ? ($productTitle . ' · carousel ' . ($chunkIndex + 1))
                : ($productTitle . ' · carousel');
            $reuseId = array_shift($reuseAdIds) ?: null;
            $createdAd = $this->createMetaLinkAd(
                $token,
                $accountId,
                $pageId,
                $adSetId,
                $label,
                $label,
                $this->metaCarouselCreativeAttempts(
                    $pageId,
                    $seeMoreLink,
                    $captionUrl,
                    $primaryMessage,
                    $chunk,
                    $ctaType
                ),
                $errors,
                $billingBlocked,
                $productTitle,
                $urlTags,
                $adStatus,
                $reuseId
            );
            if ($billingBlocked) {
                break;
            }
            if (!$createdAd) {
                continue;
            }
            $firstAdId = $firstAdId ?: $createdAd['ad_id'];
            $firstCreativeId = $firstCreativeId ?: $createdAd['creative_id'];
            if (!empty($createdAd['updated'])) {
                $adsUpdated++;
            } else {
                $adsCreated++;
            }
        }

        return [
            'first_ad_id' => $firstAdId,
            'first_creative_id' => $firstCreativeId,
            'ads_created' => $adsCreated,
            'ads_updated' => $adsUpdated,
        ];
    }

    /**
     * Create a Meta adcreative, then either attach it to an existing ad (in-place)
     * or create a new ad. Creative content itself is immutable on Meta — replace via creative_id.
     *
     * @param  list<array<string, mixed>>  $storySpecs
     * @param  list<string>  $errors
     * @return array{ad_id:string,creative_id:string,updated:bool}|null
     */
    private function createMetaLinkAd(
        string $token,
        string $accountId,
        string $pageId,
        string $adSetId,
        string $creativeName,
        string $adName,
        array $storySpecs,
        array &$errors,
        bool &$billingBlocked,
        string $errorPrefix,
        string $urlTags = '',
        string $adStatus = 'PAUSED',
        ?string $reuseAdId = null
    ): ?array {
        unset($pageId);
        $adStatus = strtoupper($adStatus) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
        $creativeId = null;
        $creativeErrors = [];
        foreach ($storySpecs as $storySpec) {
            $payload = [
                'access_token' => $token,
                'name' => $this->sanitizeMetaAdText($creativeName, 100),
                'object_story_spec' => json_encode($storySpec, JSON_UNESCAPED_SLASHES),
            ];
            // Ads Manager → Tracking / URL parameters (analytics UTMs).
            if ($urlTags !== '') {
                $payload['url_tags'] = $urlTags;
            }
            $creativeRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/adcreatives", $payload);
            if ($creativeRes->successful()) {
                $creativeId = (string) ($creativeRes->json('id') ?? '');
                if ($creativeId !== '') {
                    break;
                }
                $creativeErrors[] = 'empty creative id';
                continue;
            }
            $creativeErrors[] = $this->formatMetaError($creativeRes);
            if ($this->isMetaBillingError($creativeRes)) {
                $billingBlocked = true;
                break;
            }
        }

        if ($billingBlocked) {
            $errors[] = $errorPrefix . ': ' . ($creativeErrors[0] ?? 'billing required');
            return null;
        }
        if (!$creativeId) {
            $errors[] = $errorPrefix . ': ' . ($creativeErrors[0] ?? 'creative failed');
            return null;
        }

        $safeName = $this->sanitizeMetaAdText($adName, 100);
        $reuseAdId = $reuseAdId !== null ? (preg_replace('/\D+/', '', $reuseAdId) ?: null) : null;

        // Keep the same Meta ad_id — swap creative only (learning / social proof preserved).
        $failedReuseId = null;
        if ($reuseAdId) {
            $adRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$reuseAdId}", [
                'access_token' => $token,
                'name' => $safeName,
                'creative' => json_encode(['creative_id' => $creativeId]),
                'status' => $adStatus,
            ]);
            if ($adRes->successful()) {
                return ['ad_id' => $reuseAdId, 'creative_id' => $creativeId, 'updated' => true];
            }
            // Missing/deleted ad → fall through to create a new one.
            $errors[] = $errorPrefix . ': reuse ad ' . $reuseAdId . ' — ' . $this->formatMetaError($adRes)
                . ' (creating new ad instead)';
            if ($this->isMetaBillingError($adRes)) {
                $billingBlocked = true;

                return null;
            }
            $failedReuseId = $reuseAdId;
        }

        $adRes = $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$accountId}/ads", [
            'access_token' => $token,
            'name' => $safeName,
            'adset_id' => $adSetId,
            'creative' => json_encode(['creative_id' => $creativeId]),
            'status' => $adStatus,
        ]);

        if (!$adRes->successful()) {
            $errors[] = $errorPrefix . ': ad — ' . $this->formatMetaError($adRes);
            if ($this->isMetaBillingError($adRes)) {
                $billingBlocked = true;
            }
            return null;
        }

        $adId = (string) ($adRes->json('id') ?? '');
        if ($adId === '') {
            $errors[] = $errorPrefix . ': Meta returned no ad id';
            return null;
        }

        // Old ad could not be updated — archive it so Ads Manager does not keep a stale duplicate.
        if ($failedReuseId) {
            $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$failedReuseId}", [
                'access_token' => $token,
                'status' => 'PAUSED',
            ]);
            usleep(200000);
            $this->metaHttp()->asForm()->post("https://graph.facebook.com/v21.0/{$failedReuseId}", [
                'access_token' => $token,
                'status' => 'ARCHIVED',
            ]);
        }

        return ['ad_id' => $adId, 'creative_id' => $creativeId, 'updated' => false];
    }

    /**
     * Product landing URL with campaign UTM params (for analytics).
     * Always prefer /product/{slug}. Ad set landing_path may override only for
     * single-product ad sets — homepage "/" (and site root URLs) are ignored.
     */
    private function productTrackingLink(
        MarketingCampaign $campaign,
        $product,
        string $base,
        ?MarketingCampaignAdset $draft = null
    ): string {
        $productPath = '/product/' . ltrim((string) ($product->slug ?? ''), '/');
        $link = ($product->slug ?? '') !== ''
            ? ($base . $productPath)
            : ($base . '/');

        $override = '';
        $singleProductAdset = true;
        if ($draft) {
            $targeting = is_array($draft->targeting) ? $draft->targeting : [];
            $override = trim((string) ($targeting['landing_path'] ?? ''));
            if ($draft->relationLoaded('products')) {
                $relatedCount = $draft->products->count();
                if ($relatedCount === 0 && $draft->product_id) {
                    $relatedCount = 1;
                }
                $singleProductAdset = $relatedCount <= 1;
            }
        }

        if (
            $singleProductAdset
            && $override !== ''
            && ! $this->isHomepageLandingPath($override, $base)
        ) {
            if (preg_match('#^https?://#i', $override) === 1) {
                $link = $override;
            } else {
                $link = $base . '/' . ltrim($override, '/');
            }
        }

        $params = [];
        parse_str((string) ($campaign->utm_query ?? ''), $params);
        $params['utm_content'] = Str::slug((string) ($product->slug ?: $product->name ?: ('product-' . $product->id)))
            ?: ('product-' . $product->id);
        // Forward-compatible creative token (funnel still keys off utm_content = product slug).
        if (empty($params['utm_term'])) {
            $params['utm_term'] = 'p' . (int) $product->id;
        }
        $q = http_build_query(array_filter($params, fn ($v) => $v !== null && $v !== ''));

        // Absolute override URLs may already include a query string.
        if ($q === '') {
            return $link;
        }
        $sep = str_contains($link, '?') ? '&' : '?';

        return $link . $sep . $q;
    }

    /**
     * True when path/URL is empty, "/", or the site root (homepage).
     */
    private function isHomepageLandingPath(string $pathOrUrl, string $base): bool
    {
        $trim = trim($pathOrUrl);
        if ($trim === '' || $trim === '/') {
            return true;
        }

        if (preg_match('#^https?://#i', $trim) === 1) {
            $normalized = rtrim($trim, '/');
            $baseNorm = rtrim($base, '/');

            return strcasecmp($normalized, $baseNorm) === 0;
        }

        // Paths like "/index" / "/home" are uncommon; only treat bare root as homepage.
        return rtrim($trim, '/') === '';
    }

    /**
     * Meta creative url_tags (Ads Manager Tracking field) from campaign UTMs.
     * utm_content stays product slug (Hub funnel). utm_term = creative short id for winning-ad mapping.
     */
    private function campaignUrlTags(MarketingCampaign $campaign, $product = null, ?string $creativeKey = null): string
    {
        $params = [];
        parse_str((string) ($campaign->utm_query ?? ''), $params);
        if ($product) {
            $params['utm_content'] = Str::slug((string) ($product->slug ?: $product->name ?: ('product-' . $product->id)))
                ?: ('product-' . $product->id);
            $token = $creativeKey
                ?: ('p' . (int) $product->id);
            $params['utm_term'] = Str::slug(substr((string) $token, 0, 48)) ?: ('p' . (int) $product->id);
        } elseif ($creativeKey) {
            $params['utm_term'] = Str::slug(substr((string) $creativeKey, 0, 48));
        }

        return http_build_query(array_filter($params, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * @param  list<array<string, mixed>>  $childAttachments
     * @return list<array<string, mixed>>
     */
    private function metaCarouselCreativeAttempts(
        string $pageId,
        string $seeMoreLink,
        string $captionUrl,
        string $message,
        array $childAttachments,
        string $ctaType = 'ORDER_NOW'
    ): array {
        $ctaType = $this->normalizeCallToActionType($ctaType);
        $attachments = [];
        foreach ($childAttachments as $card) {
            $cardCta = $ctaType;
            if (!empty($card['call_to_action']['type'])) {
                $cardCta = $this->normalizeCallToActionType($card['call_to_action']['type']);
            }
            $link = (string) ($card['link'] ?? $seeMoreLink);
            $row = [
                'link' => $link,
                'name' => (string) ($card['name'] ?? ''),
                'description' => (string) ($card['description'] ?? ''),
                'call_to_action' => [
                    'type' => $cardCta,
                    'value' => ['link' => $link],
                ],
            ];
            if (!empty($card['image_hash'])) {
                $row['image_hash'] = (string) $card['image_hash'];
            } elseif (!empty($card['picture'])) {
                $row['picture'] = (string) $card['picture'];
            }
            $attachments[] = $row;
        }

        return [
            [
                'page_id' => $pageId,
                'link_data' => [
                    'message' => $message,
                    'link' => $seeMoreLink !== '' ? $seeMoreLink : ($attachments[0]['link'] ?? ''),
                    'caption' => $captionUrl,
                    'child_attachments' => $attachments,
                    'multi_share_optimized' => true,
                    'call_to_action' => [
                        'type' => $ctaType,
                        'value' => ['link' => $seeMoreLink !== '' ? $seeMoreLink : ($attachments[0]['link'] ?? '')],
                    ],
                ],
            ],
            // Minimal fallback without caption / parent CTA
            [
                'page_id' => $pageId,
                'link_data' => [
                    'message' => $message,
                    'link' => $seeMoreLink !== '' ? $seeMoreLink : ($attachments[0]['link'] ?? ''),
                    'child_attachments' => $attachments,
                    'multi_share_optimized' => true,
                ],
            ],
        ];
    }

    /**
     * Upload product image to Meta as JPEG (image_hash). Meta rejects many .webp picture URLs.
     *
     * @return array{ok:bool,image_hash?:string,picture?:string,message?:string}
     */
    private function resolveMetaCreativeImage(string $token, string $accountId, $product, ?int $mediaId = null): array
    {
        $collection = method_exists($product, 'getMedia') ? $product->getMedia('product') : collect();
        $media = null;
        if ($mediaId) {
            $media = $collection->first(fn ($m) => (int) $m->id === (int) $mediaId);
            // Do NOT silently fall back to the first gallery image — that made multi-select look broken.
            if (!$media) {
                return [
                    'ok' => false,
                    'message' => "selected image #{$mediaId} not found on product",
                ];
            }
        } else {
            $media = $collection->first();
        }
        $uploadErrors = [];

        // Prefer original, then one conversion — avoid 3–4 sequential Meta uploads per product.
        if ($media) {
            foreach (['', 'preview'] as $conversion) {
                try {
                    $candidate = $conversion === '' ? $media->getPath() : $media->getPath($conversion);
                } catch (\Throwable $e) {
                    continue;
                }
                if (!$candidate || !is_readable($candidate)) {
                    continue;
                }

                $hash = $this->uploadLocalImageToMetaAdImages($token, $accountId, $candidate, $uploadErrors);
                if ($hash) {
                    return ['ok' => true, 'image_hash' => $hash];
                }
            }
        }

        // Download public URL → JPEG → upload (covers remote-only disks).
        $raw = (string) ($product->cover ?: $product->image ?: '');
        if ($media) {
            try {
                $raw = $media->getUrl() ?: $raw;
            } catch (\Throwable $e) {
                // keep $raw
            }
        }
        $absolute = $this->absolutizePublicUrl($raw);
        if ($absolute && !str_contains($absolute, '/images/default/product/')) {
            try {
                $tmp = tempnam(sys_get_temp_dir(), 'metaimg_');
                $bytes = Http::timeout(20)->get($absolute)->body();
                if ($tmp && $bytes) {
                    file_put_contents($tmp, $bytes);
                    $hash = $this->uploadLocalImageToMetaAdImages($token, $accountId, $tmp, $uploadErrors);
                    @unlink($tmp);
                    if ($hash) {
                        return ['ok' => true, 'image_hash' => $hash];
                    }
                }
            } catch (\Throwable $e) {
                $uploadErrors[] = $e->getMessage();
            }
        }

        $detail = $uploadErrors ? (' ' . implode(' | ', array_slice($uploadErrors, 0, 2))) : '';

        return [
            'ok' => false,
            'message' => 'could not upload image to Meta as JPEG (webp/local read failed).' . $detail,
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function metaCreativeLinkDataAttempts(
        string $pageId,
        string $link,
        string $captionUrl,
        string $host, // kept for call-site compatibility
        string $title,
        string $message,
        array $imagePayload,
        string $ctaType = 'ORDER_NOW',
        string $linkDescription = ''
    ): array {
        unset($host);
        $ctaType = $this->normalizeCallToActionType($ctaType);
        $imageFields = [];
        if (!empty($imagePayload['image_hash'])) {
            $imageFields['image_hash'] = trim((string) $imagePayload['image_hash']);
        } elseif (!empty($imagePayload['picture'])) {
            $imageFields['picture'] = (string) $imagePayload['picture'];
        }

        $ctaValue = ['link' => $link];
        $linkDataBase = array_merge($imageFields, [
            'link' => $link,
            'message' => $message,
            'name' => $title,
            'caption' => $captionUrl,
            'call_to_action' => [
                'type' => $ctaType,
                'value' => $ctaValue,
            ],
        ]);
        if ($linkDescription !== '') {
            $linkDataBase['description'] = $linkDescription;
        }

        $attempts = [
            [
                'page_id' => $pageId,
                'link_data' => $linkDataBase,
            ],
        ];

        // Minimal fallbacks if selected CTA is rejected for this objective/placement.
        foreach (['ORDER_NOW', 'SHOP_NOW', 'LEARN_MORE'] as $fallback) {
            if ($fallback === $ctaType) {
                continue;
            }
            $alt = $linkDataBase;
            $alt['call_to_action']['type'] = $fallback;
            $attempts[] = [
                'page_id' => $pageId,
                'link_data' => $alt,
            ];
        }

        return $attempts;
    }

    private function sanitizeMetaAdText(string $text, int $max = 200): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}"], ["'", "'", '"', '"', '-', '-'], $text);
        $text = preg_replace('/\s+/u', ' ', trim(strip_tags($text))) ?: '';

        return Str::limit($text, $max, '');
    }

    private function uploadLocalImageToMetaAdImages(string $token, string $accountId, string $path, array &$errors = []): ?string
    {
        $jpeg = $this->imageFileToJpegBytes($path);
        if ($jpeg === null) {
            $errors[] = basename($path) . ': could not convert to JPEG';

            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'metajpg_');
        if ($tmp === false) {
            $errors[] = basename($path) . ': temp file failed';

            return null;
        }
        $tmpJpg = $tmp . '.jpg';
        @unlink($tmp);
        if (file_put_contents($tmpJpg, $jpeg) === false) {
            $errors[] = basename($path) . ': could not write JPEG temp';

            return null;
        }

        try {
            $upload = $this->metaHttp()->attach('filename', fopen($tmpJpg, 'r'), 'product.jpg')
                ->post("https://graph.facebook.com/v21.0/{$accountId}/adimages", [
                    'access_token' => $token,
                ]);
        } finally {
            @unlink($tmpJpg);
        }

        if (!$upload->successful()) {
            $errors[] = basename($path) . ': ' . $this->formatMetaError($upload);

            return null;
        }

        $images = $upload->json('images') ?? [];
        $first = is_array($images) ? (reset($images) ?: []) : [];
        $hash = trim((string) ($first['hash'] ?? ''));

        return $hash !== '' ? $hash : null;
    }

    private function imageFileToJpegBytes(string $path): ?string
    {
        if (!is_readable($path)) {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        // Already JPEG — upload as-is (faster).
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            $bytes = file_get_contents($path);

            return $bytes === false ? null : $bytes;
        }

        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $img = @imagecreatefromstring($raw);
        if ($img === false && $ext === 'webp' && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($path);
        }
        if ($img === false) {
            return null;
        }

        if (function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($img);
        }
        @imagealphablending($img, true);
        @imagesavealpha($img, false);

        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        if ($canvas === false) {
            imagedestroy($img);

            return null;
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($img);
        imagedestroy($canvas);

        return is_string($jpeg) && $jpeg !== '' ? $jpeg : null;
    }

    private function absolutizePublicUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (Str::startsWith($url, '//')) {
            $url = 'https:' . $url;
        }
        if (Str::startsWith($url, '/')) {
            $url = rtrim((string) config('app.url'), '/') . $url;
        }
        if (!Str::startsWith($url, 'http')) {
            return null;
        }
        if (Str::startsWith($url, 'http://')) {
            $url = 'https://' . substr($url, 7);
        }
        if (str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
            return null;
        }

        return $url;
    }

    private function resolveMetaPageId(string $token): ?string
    {
        $configured = Settings::group('site')->get('site_meta_page_id');
        if ($configured) {
            return preg_replace('/\D+/', '', (string) $configured) ?: null;
        }

        $response = Http::get('https://graph.facebook.com/v21.0/me/accounts', [
            'access_token' => $token,
            'fields' => 'id,name',
            'limit' => 1,
        ]);

        if (!$response->successful()) {
            return null;
        }

        $id = $response->json('data.0.id');

        return $id ? (string) $id : null;
    }

    /**
     * @return array{0:?string,1:?string} [token, act_xxx]
     */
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

        $text = implode(' — ', array_unique($parts)) ?: 'Unknown Meta API error';
        if (!empty($error['error_subcode'])) {
            $text .= ' (subcode ' . $error['error_subcode'] . ')';
        }
        if (!empty($error['error_data']['blame_field_specs'])) {
            $fields = collect($error['error_data']['blame_field_specs'])
                ->flatten()
                ->filter()
                ->unique()
                ->implode(', ');
            if ($fields !== '') {
                $text .= ' [fields: ' . $fields . ']';
            }
        }

        return $text;
    }

    private function campaignAttribution(?int $siteId, string $from, string $to): array
    {
        if (!$siteId || !AnalyticsSchema::hasTable('analytics_sessions') || !AnalyticsSchema::hasTable('analytics_events')) {
            return [];
        }

        $tz = config('app.timezone', 'UTC');
        $fromAt = Carbon::parse($from, $tz)->startOfDay();
        $toAt = Carbon::parse($to, $tz)->endOfDay();

        $sessions = DB::table('analytics_sessions')
            ->where('site_id', $siteId)
            ->whereNotNull('campaign')
            ->where('campaign', '!=', '')
            ->whereBetween('started_at', [$fromAt, $toAt])
            ->select('campaign', DB::raw('COUNT(*) as sessions'))
            ->groupBy('campaign')
            ->pluck('sessions', 'campaign')
            ->all();

        // One purchase per session: order_placed + order_confirmed (and Purchase) must not double-count.
        $orders = DB::query()
            ->fromSub(function ($q) use ($siteId, $fromAt, $toAt) {
                $q->from('analytics_events as e')
                    ->join('analytics_sessions as s', 's.id', '=', 'e.session_id')
                    ->where('e.site_id', $siteId)
                    ->whereIn('e.event_name', ['order_placed', 'order_confirmed', 'Purchase'])
                    ->whereNotNull('s.campaign')
                    ->where('s.campaign', '!=', '')
                    ->whereBetween('e.occurred_at', [$fromAt, $toAt])
                    ->groupBy('s.campaign', 'e.session_id')
                    ->select(
                        's.campaign',
                        'e.session_id',
                        DB::raw('MAX(COALESCE(e.revenue, 0)) as revenue')
                    );
            }, 'purchase_sessions')
            ->select(
                'campaign',
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(revenue) as revenue')
            )
            ->groupBy('campaign')
            ->get();

        $out = [];
        foreach ($sessions as $campaign => $count) {
            $key = strtolower((string) $campaign);
            $out[$key] = [
                'sessions' => (int) $count,
                'orders' => 0,
                'revenue' => 0.0,
            ];
        }
        foreach ($orders as $row) {
            $key = strtolower((string) $row->campaign);
            $out[$key] = [
                'sessions' => (int) ($out[$key]['sessions'] ?? 0),
                'orders' => (int) $row->orders,
                'revenue' => (float) $row->revenue,
            ];
        }

        return $out;
    }

    private function mirrorSpendToAnalytics(MarketingCampaign $campaign, MarketingCampaignSpend $spend): void
    {
        if (!AnalyticsSchema::hasTable('analytics_campaign_costs')) {
            return;
        }

        $siteId = $this->defaultAnalyticsSiteId();
        if (!$siteId) {
            return;
        }

        $source = match ($campaign->channel) {
            'google' => 'google_ads',
            'tiktok' => 'tiktok',
            'meta', 'facebook', 'instagram' => 'facebook',
            default => $campaign->channel ?: 'ads',
        };

        DB::table('analytics_campaign_costs')->insert([
            'site_id' => $siteId,
            'cost_date' => $spend->spend_date->toDateString(),
            'source' => $source,
            'campaign' => $campaign->utm_campaign,
            'spend' => $spend->spend,
            'currency' => $spend->currency,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function defaultAnalyticsSiteId(): ?int
    {
        if (!class_exists(AnalyticsSite::class)) {
            return null;
        }

        return AnalyticsSite::query()->where('is_active', true)->orderBy('id')->value('id');
    }

    private function normalizeCampaignObjective(mixed $objective): string
    {
        $value = strtolower(trim((string) $objective));

        return match ($value) {
            'conversions', 'catalog', 'sales' => 'sales',
            'traffic' => 'traffic',
            'awareness' => 'awareness',
            'engagement' => 'engagement',
            'leads' => 'leads',
            'app_promotion' => 'app_promotion',
            default => 'sales',
        };
    }

    private function campaignIsMetaChannel(string $channel): bool
    {
        return in_array(strtolower(trim($channel)), ['meta', 'facebook', 'instagram'], true);
    }

    private function defaultSourceForChannel(string $channel): string
    {
        return match ($channel) {
            'google' => 'google',
            'tiktok' => 'tiktok',
            'meta', 'facebook', 'instagram' => 'facebook',
            default => $channel,
        };
    }

    private function defaultCurrency(): string
    {
        $currencyId = Settings::group('site')->get('site_default_currency');
        $code = \App\Models\Currency::find($currencyId)?->code;

        return $code ?: 'PKR';
    }
}
