<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\MarketingCampaignRequest;
use App\Http\Requests\PaginateRequest;
use App\Http\Resources\MarketingCampaignResource;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignAdset;
use App\Models\MarketingCampaignSpend;
use App\Models\Product;
use App\Services\CartRecoveryService;
use App\Services\MarketingCampaignService;
use App\Services\MetaAdInsightsSyncService;
use App\Services\MetaCatalogSyncService;
use App\Services\WinningAdDetectionService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingCampaignController extends AdminController implements HasMiddleware
{
    public function __construct(
        protected MarketingCampaignService $campaigns,
        protected CartRecoveryService $recovery,
        protected MetaCatalogSyncService $metaCatalog,
        protected MetaAdInsightsSyncService $adInsights,
        protected WinningAdDetectionService $winningAds,
    ) {
        parent::__construct();
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:campaigns'),
        ];
    }

    public function index(PaginateRequest $request)
    {
        try {
            return MarketingCampaignResource::collection($this->campaigns->list($request));
        } catch (\Throwable $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function store(MarketingCampaignRequest $request)
    {
        try {
            return new MarketingCampaignResource($this->campaigns->store($request->validated()));
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function show(MarketingCampaign $campaign)
    {
        try {
            return new MarketingCampaignResource($this->campaigns->show($campaign));
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function update(MarketingCampaignRequest $request, MarketingCampaign $campaign)
    {
        try {
            return new MarketingCampaignResource($this->campaigns->update($campaign, $request->validated()));
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function destroy(Request $request, MarketingCampaign $campaign)
    {
        try {
            $result = $this->campaigns->destroy($campaign, $request->boolean('delete_from_meta'));

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function destroyAdset(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        try {
            $result = $this->campaigns->destroyAdset($campaign, $adset, $request->boolean('delete_from_meta'));

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function planAdsets(Request $request, MarketingCampaign $campaign)
    {
        try {
            $result = $this->campaigns->planAdsets($campaign, $request->boolean('reset'));

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateAdset(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'daily_budget' => ['nullable', 'numeric', 'min:100'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'targeting' => ['nullable', 'array'],
            'targeting.age_min' => ['nullable', 'integer', 'min:13', 'max:65'],
            'targeting.age_max' => ['nullable', 'integer', 'min:13', 'max:65'],
            'targeting.preferred_age_max' => ['nullable', 'integer', 'min:13', 'max:65'],
            'targeting.genders' => ['nullable', 'array'],
            'targeting.geo_locations' => ['nullable', 'array'],
            'targeting.targeting_automation' => ['nullable', 'array'],
            // Soft rules only — strict *.* integer rules drop dynamic product-id keys.
            'targeting.creative_media_ids' => ['nullable', 'array'],
            'targeting.creative_video_ids' => ['nullable', 'array'],
            'targeting.placements' => ['nullable', 'array'],
            'targeting.placements.*' => ['nullable', 'string', 'max:40'],
            'targeting.call_to_action' => ['nullable', 'string', 'max:40'],
            'targeting.creative_format' => ['nullable', 'string', 'max:20'],
            'targeting.copy_template_id' => ['nullable', 'string', 'max:40'],
            'targeting.primary_text' => ['nullable', 'string', 'max:2000'],
            'targeting.headline' => ['nullable', 'string', 'max:120'],
            'targeting.link_description' => ['nullable', 'string', 'max:120'],
            'targeting.placements_manual' => ['nullable', 'boolean'],
            'targeting.bid_strategy' => ['nullable', 'string', 'max:40'],
            'targeting.cost_per_result_goal' => ['nullable', 'numeric', 'min:0'],
            'targeting.auto_note' => ['nullable', 'string', 'max:500'],
            // Top-level alias — more reliable than nested assoc keys alone
            'creative_media_ids' => ['nullable', 'array'],
            'creative_video_ids' => ['nullable', 'array'],
            'sync_meta_delivery' => ['nullable', 'boolean'],
        ]);

        // Always take creative picks from raw input (validated nested maps are unreliable).
        // Keep string keys via foreach assignment — array_merge reindexes numeric keys.
        $rawCreative = $request->input('creative_media_ids');
        if (! is_array($rawCreative)) {
            $rawCreative = $request->input('targeting.creative_media_ids');
        }
        if (is_array($rawCreative)) {
            $clean = [];
            foreach ($rawCreative as $productId => $ids) {
                $pid = (string) (int) $productId;
                if ($pid === '0' || ! is_array($ids)) {
                    continue;
                }
                $clean[$pid] = array_values(array_unique(array_filter(array_map('intval', $ids))));
            }
            $data['targeting'] = array_replace($data['targeting'] ?? [], [
                'creative_media_ids' => $clean,
            ]);
            $data['creative_media_ids'] = $clean;
        }

        $rawVideos = $request->input('creative_video_ids');
        if (! is_array($rawVideos)) {
            $rawVideos = $request->input('targeting.creative_video_ids');
        }
        if (is_array($rawVideos)) {
            $cleanVideos = [];
            foreach ($rawVideos as $productId => $ids) {
                $pid = (string) (int) $productId;
                if ($pid === '0' || ! is_array($ids)) {
                    continue;
                }
                $cleanVideos[$pid] = array_values(array_unique(array_filter(array_map('intval', $ids))));
            }
            $data['targeting'] = array_replace($data['targeting'] ?? [], [
                'creative_video_ids' => $cleanVideos,
            ]);
            $data['creative_video_ids'] = $cleanVideos;
        }

        try {
            $result = $this->campaigns->updateAdsetPlan($campaign, $adset, $data);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function copyAdset(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate([
            'target_campaign_id' => ['nullable', 'integer'],
            'target_adset_id' => ['nullable', 'integer'],
        ]);

        try {
            $result = $this->campaigns->copyAdset(
                $campaign,
                $adset,
                isset($data['target_campaign_id']) ? (int) $data['target_campaign_id'] : null,
                isset($data['target_adset_id']) ? (int) $data['target_adset_id'] : null
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function moveAdset(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate([
            'target_campaign_id' => ['required', 'integer'],
            'pause_source' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->campaigns->moveAdsetToCampaign(
                $campaign,
                $adset,
                (int) $data['target_campaign_id'],
                array_key_exists('pause_source', $data) ? (bool) $data['pause_source'] : true
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function refreshAdsetCreatives(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate([
            'activate' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->campaigns->refreshAdsetCreativesOnMeta(
                $campaign,
                $adset,
                !empty($data['activate'])
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function moveAdsetProduct(Request $request, MarketingCampaign $campaign)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'from_adset_id' => ['required', 'integer'],
            'to_adset_id' => ['required', 'integer'],
        ]);

        try {
            $result = $this->campaigns->moveProductBetweenAdsets(
                $campaign,
                (int) $data['product_id'],
                (int) $data['from_adset_id'],
                (int) $data['to_adset_id']
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function addAdsetProduct(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate(['product_id' => ['required', 'integer']]);

        try {
            $result = $this->campaigns->addProductToAdset($campaign, $adset, (int) $data['product_id']);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function removeAdsetProduct(MarketingCampaign $campaign, MarketingCampaignAdset $adset, Product $product)
    {
        try {
            $result = $this->campaigns->removeProductFromAdset($campaign, $adset, (int) $product->id);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function addSpend(Request $request, MarketingCampaign $campaign)
    {
        $data = $request->validate([
            'spend_date' => ['nullable', 'date'],
            'spend' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'impressions' => ['nullable', 'integer', 'min:0'],
            'clicks' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        try {
            $spend = $this->campaigns->addSpend($campaign, $data);

            return response(['status' => true, 'data' => $spend]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteSpend(MarketingCampaignSpend $spend)
    {
        try {
            $this->campaigns->deleteSpend($spend);

            return response(['status' => true, 'message' => 'Spend deleted']);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function performance(Request $request)
    {
        try {
            return response([
                'status' => true,
                'data' => $this->campaigns->performance(
                    $request->input('from'),
                    $request->input('to')
                ),
            ]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Product-level ads spend / store revenue / profit & loss.
     */
    public function productProfitLoss(Request $request)
    {
        try {
            return response([
                'status' => true,
                'data' => $this->campaigns->productProfitLoss(
                    $request->input('from'),
                    $request->input('to')
                ),
            ]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function catalog(Request $request)
    {
        try {
            // Metadata only in admin UI — full items stream via /feeds/meta-catalog.csv
            return response(['status' => true, 'data' => $this->campaigns->catalogFeed(false)]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function audiences(Request $request)
    {
        try {
            $segment = $request->input('segment', 'all');

            return response([
                'status' => true,
                'data' => $this->campaigns->audienceExport($segment, false),
            ]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function exportAudienceCsv(Request $request): StreamedResponse
    {
        $segment = $request->input('segment', 'all');
        $csv = $this->campaigns->audienceCsv($segment);

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, 'meta-audience-' . $segment . '.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function syncAudience(Request $request)
    {
        try {
            $result = $this->campaigns->syncAudienceToMeta($request->input('segment', 'all'));

            return response(['status' => (bool) ($result['synced'] ?? false), 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncMetaSpend(Request $request)
    {
        try {
            $result = $this->campaigns->syncMetaInsightsSpends(
                $request->input('from'),
                $request->input('to')
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function createLookalike(Request $request)
    {
        try {
            $result = $this->campaigns->createLookalikeAudience(
                (string) $request->input('segment', 'all'),
                (float) $request->input('ratio', 0.01),
                (string) $request->input('country', 'PK')
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function metaStatus()
    {
        try {
            $result = $this->campaigns->testMetaConnection();

            return response(['status' => (bool) ($result['ok'] ?? false), 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function metaCampaigns()
    {
        try {
            $result = $this->campaigns->listMetaCampaigns((int) request('limit', 25));

            return response(['status' => (bool) ($result['ok'] ?? false), 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function metaPages()
    {
        try {
            $result = $this->campaigns->listMetaPages();

            return response(['status' => (bool) ($result['ok'] ?? false), 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function verifyMeta(MarketingCampaign $campaign)
    {
        try {
            $result = $this->campaigns->verifyMetaCampaign($campaign);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function products(Request $request)
    {
        try {
            $items = $this->campaigns->productsForPicker(
                $request->input('search'),
                (int) $request->input('limit', 40)
            );
            $statuses = $this->metaCatalog->statusesForProductIds(array_column($items, 'id'));
            foreach ($items as &$item) {
                $item['meta_sync'] = $statuses[$item['id']] ?? null;
            }

            return response(['status' => true, 'data' => $items]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function prepareProduct(Product $product)
    {
        try {
            $data = $this->metaCatalog->prepare($product, false);

            return response(['status' => (bool) ($data['ok'] ?? false), 'data' => $data]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function validateProduct(Product $product)
    {
        try {
            $data = $this->metaCatalog->validate($product);

            return response(['status' => (bool) ($data['ok'] ?? false), 'data' => $data]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncProduct(Product $product, Request $request)
    {
        try {
            $result = $this->metaCatalog->syncProduct($product, (bool) $request->boolean('force'));

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncProductsBulk(Request $request)
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'force' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->metaCatalog->syncMany($data['product_ids'], (bool) ($data['force'] ?? false));

            return response(['status' => true, 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function catalogSyncStatus()
    {
        try {
            return response(['status' => true, 'data' => $this->metaCatalog->dashboard()]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function catalogRetryFailed(Request $request)
    {
        try {
            $ids = $request->input('product_ids');
            $result = $this->metaCatalog->retryFailed(is_array($ids) ? $ids : null);

            return response(['status' => true, 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function pushToMeta(Request $request, MarketingCampaign $campaign)
    {
        try {
            $shellOnly = $request->boolean('shell_only');
            $result = $this->campaigns->pushCampaignToMeta($campaign, $shellOnly);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function attachMetaAds(Request $request, MarketingCampaign $campaign)
    {
        $data = $request->validate([
            'adset_id' => ['nullable', 'integer'],
        ]);

        try {
            $ids = !empty($data['adset_id']) ? [(int) $data['adset_id']] : null;
            $result = $this->campaigns->attachAdsToMeta($campaign, $ids);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function setCampaignStatus(Request $request, MarketingCampaign $campaign)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:ACTIVE,PAUSED,active,paused'],
        ]);

        try {
            $result = $this->campaigns->setCampaignMetaStatus($campaign, $data['status']);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function setAdsetStatus(Request $request, MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:ACTIVE,PAUSED,active,paused'],
        ]);

        try {
            $result = $this->campaigns->setAdsetStatus($campaign, $adset, $data['status']);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Enable / pause a single Meta ad inside an ad set (live Ads Manager parity).
     */
    public function setMetaAdStatus(
        Request $request,
        MarketingCampaign $campaign,
        MarketingCampaignAdset $adset,
        string $metaAdId
    ) {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:ACTIVE,PAUSED,ARCHIVED,DELETED,active,paused,archived,deleted'],
        ]);

        try {
            $result = $this->campaigns->setMetaAdStatus(
                $campaign,
                $adset,
                $metaAdId,
                $data['status']
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncMetaLive()
    {
        try {
            $result = $this->campaigns->syncAllMetaLiveStatuses();

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncAdsets(MarketingCampaign $campaign)
    {
        try {
            $result = $this->campaigns->syncCampaignLiveFromMeta($campaign);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function recoveryOverview(Request $request)
    {
        try {
            $growth = app(\App\Analytics\Enterprise\Services\EnterpriseGrowthService::class);
            $siteId = \App\Analytics\Models\AnalyticsSite::query()->where('is_active', true)->orderBy('id')->value('id');
            $from = $request->input('from', now()->subDays(6)->toDateString());
            $to = $request->input('to', now()->toDateString());

            $data = $siteId
                ? $growth->recoveryOverview((int) $siteId, $from, $to)
                : ['kpis' => [], 'queue' => [], 'campaigns' => [], 'recent_abandons' => []];

            return response(['status' => true, 'data' => $data]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function recoveryEnqueue(Request $request)
    {
        try {
            $result = $this->recovery->enqueueFromAbandons(
                null,
                (int) $request->input('hours', 72)
            );

            return response(['status' => true, 'data' => $result]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function recoveryProcess()
    {
        try {
            return response(['status' => true, 'data' => $this->recovery->processDue()]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function attribution(Request $request)
    {
        try {
            $growth = app(\App\Analytics\Enterprise\Services\EnterpriseGrowthService::class);
            $siteId = \App\Analytics\Models\AnalyticsSite::query()->where('is_active', true)->orderBy('id')->value('id');
            $from = $request->input('from', now()->subDays(29)->toDateString());
            $to = $request->input('to', now()->toDateString());

            $data = $siteId
                ? $growth->attributionReport((int) $siteId, $from, $to, $request->input('model', 'last_click'))
                : ['channels' => [], 'totals' => []];

            return response(['status' => true, 'data' => $data]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Ad → Landing → Cart → Abandon → Order funnel (per campaign / creative).
     */
    public function funnel(Request $request)
    {
        try {
            $data = $request->validate([
                'from' => ['nullable', 'date'],
                'to' => ['nullable', 'date', 'after_or_equal:from'],
                'campaign' => ['nullable', 'string', 'max:120'],
                'content' => ['nullable', 'string', 'max:120'],
                'limit' => ['nullable', 'integer', 'min:10', 'max:100'],
            ]);

            $growth = app(\App\Analytics\Enterprise\Services\EnterpriseGrowthService::class);
            $siteId = \App\Analytics\Models\AnalyticsSite::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->value('id');

            $from = $data['from'] ?? now()->subDays(29)->toDateString();
            $to = $data['to'] ?? now()->toDateString();

            if (! $siteId) {
                return response([
                    'status' => true,
                    'data' => [
                        'from' => $from,
                        'to' => $to,
                        'kpis' => [
                            'landed' => 0,
                            'viewed' => 0,
                            'carted' => 0,
                            'checkout' => 0,
                            'abandoned' => 0,
                            'ordered' => 0,
                            'revenue' => 0,
                            'conv_land_to_order' => 0,
                            'abandon_rate' => 0,
                        ],
                        'steps' => [],
                        'campaigns' => [],
                        'ads' => [],
                        'journeys' => [],
                        'hub_campaigns' => [],
                        'message' => 'No active analytics site configured.',
                    ],
                ]);
            }

            return response([
                'status' => true,
                'data' => $growth->adFunnelReport(
                    (int) $siteId,
                    $from,
                    $to,
                    $data['campaign'] ?? null,
                    $data['content'] ?? null,
                    (int) ($data['limit'] ?? 40)
                ),
            ]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncAdInsights(Request $request)
    {
        try {
            $result = $this->adInsights->syncLive(
                $request->input('from'),
                $request->input('to')
            );

            $detect = $request->boolean('detect');
            $detection = null;
            if ($detect && ($result['ok'] ?? false)) {
                $window = (string) $request->input('window', '7d');
                $detection = $this->winningAds->computeVerdicts($window, $result['synced_at'] ?? null);
            }

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => array_merge($result, $detection ? ['detection' => $detection] : []),
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function refreshWinningAds(Request $request)
    {
        try {
            $window = (string) $request->input('window', '7d');
            $result = $this->winningAds->refreshAndDetect(
                $request->input('from'),
                $request->input('to'),
                $window
            );

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function winningAds(Request $request)
    {
        try {
            $window = (string) $request->input('window', '7d');
            $board = $this->winningAds->board($window);

            return response(['status' => true, 'data' => $board]);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function approveWinningAdRecommendation(int $recommendation)
    {
        try {
            $result = $this->winningAds->approveRecommendation($recommendation);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result['data'] ?? null,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function dismissWinningAdRecommendation(int $recommendation)
    {
        try {
            $result = $this->winningAds->dismissRecommendation($recommendation);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function approveAllPauseRecommendations(Request $request)
    {
        try {
            $result = $this->winningAds->approveOpenPauseRecommendations();

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncAdsetDelivery(MarketingCampaign $campaign, MarketingCampaignAdset $adset)
    {
        try {
            $result = $this->campaigns->syncAdsetDeliveryToMeta($campaign, $adset);

            return response([
                'status' => (bool) ($result['ok'] ?? false),
                'message' => $result['message'] ?? null,
                'data' => $result,
            ], ($result['ok'] ?? false) ? 200 : 422);
        } catch (Exception $e) {
            return response(['status' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
