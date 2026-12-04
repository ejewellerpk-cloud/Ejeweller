<?php

namespace App\Services;


use Exception;
use App\Enums\Ask;
use Carbon\Carbon;
use App\Enums\Status;
use App\Models\Product;
use App\Enums\BarcodeType;
use App\Models\ProductTag;
use App\Models\ProductTax;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Libraries\AppLibrary;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductVariation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\PaginateRequest;
use App\Models\ProductAttributeOption;
use Picqer\Barcode\BarcodeGeneratorJPG;
use App\Http\Requests\ChangeImageRequest;
use App\Http\Requests\ProductOfferRequest;
use App\Http\Requests\ShippingAndReturnRequest;
use App\Libraries\QueryExceptionLibrary;
use App\Services\WebpImageService;

class ProductService
{
    public object $product;
    protected array $productFilter = [
        'name',
        'sku',
        'slug',
        'buying_price',
        'selling_price',
        'product_category_id',
        'product_brand_id',
        'barcode_id',
        'tax_id',
        'unit_id',
        'show_stock_out',
        'status',
        'can_purchasable',
        'refundable',
        'weight',
        'order',
        'except',
        'ids'
    ];

    /**
     * @throws Exception
     */
    public function list(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';

            $frontendLite = request()->is('api/frontend/*');
            $listWith = $frontendLite
                ? ['media', 'brand', 'taxes']
                : ['media', 'videos', 'category', 'brand', 'taxes', 'tags', 'reviews', 'variations'];

            if ($orderColumn === 'random') {
                $randomQuery = Product::with($listWith)->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])->withReviewRating()->withSum('productStocks', 'quantity')->withSum(['productOrders as product_orders_sum_quantity'], 'quantity');
                if ($frontendLite) {
                    $randomQuery->withCount('variations')
                        ->withSum(['productOrders as product_orders_last_day_sum_quantity' => fn($q) => $q->where('created_at', '>=', now()->subDay())], 'quantity')
                        ->withCount('cartTrackers');
                }
                return $randomQuery->where(function ($query) use ($requests) {
                    $this->applyHasVideoFilter($query, $requests);
                    foreach ($requests as $key => $request) {
                        if (in_array($key, $this->productFilter)) {
                            if ($key == "except") {
                                $explodes = explode('|', $request);
                                if (count($explodes)) {
                                    foreach ($explodes as $explode) {
                                        $query->where('id', '!=', $explode);
                                    }
                                }
                            } elseif ($key == "ids") {
                                $explodes = explode(',', $request);
                                if (count($explodes)) {
                                    $query->whereIn('id', $explodes);
                                }
                            } else {
                                if ($key == "product_category_id") {
                                    $query->where($key, $request);
                                } elseif ($key == "tax_id") {
                                    $query->whereHas('taxes', function ($q) use ($key, $request) {
                                        $q->where($key, $request);
                                    });
                                } else {
                                    $query->where($key, 'like', '%' . $request . '%');
                                }
                            }
                        }
                    }
                })->inRandomOrder()->$method(
                    $methodValue
                );
            }

            $orderedQuery = Product::with($listWith)->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])->withReviewRating()->withSum('productStocks', 'quantity')->withSum(['productOrders as product_orders_sum_quantity'], 'quantity');
            if ($frontendLite) {
                $orderedQuery->withCount('variations')
                    ->withSum(['productOrders as product_orders_last_day_sum_quantity' => fn($q) => $q->where('created_at', '>=', now()->subDay())], 'quantity')
                    ->withCount('cartTrackers');
            }
            return $orderedQuery->where(function ($query) use ($requests) {
                $this->applyHasVideoFilter($query, $requests);
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->productFilter)) {
                        if ($key == "except") {
                            $explodes = explode('|', $request);
                            if (count($explodes)) {
                                foreach ($explodes as $explode) {
                                    $query->where('id', '!=', $explode);
                                }
                            }
                        } elseif ($key == "ids") {
                            $explodes = explode(',', $request);
                            if (count($explodes)) {
                                $query->whereIn('id', $explodes);
                            }
                        } else {
                            if ($key == "product_category_id") {
                                $query->where($key, $request);
                            } elseif ($key == "tax_id") {
                                $query->whereHas('taxes', function ($q) use ($key, $request) {
                                    $q->where($key, $request);
                                });
                            } else {
                                $query->where($key, 'like', '%' . $request . '%');
                            }
                        }
                    }
                }
            })->orderBy($orderColumn, $orderType)->$method(
                $methodValue
            );
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function store(ProductRequest $request): object
    {
        try {
            DB::transaction(function () use ($request) {
                $this->product = Product::create($request->validated() + ['slug' => Str::slug($request->name), 'variation_price' => $request->selling_price]);
                if ($request->tags) {
                    $tagItems = json_decode($request->tags, true);
                    foreach ($tagItems as $tagItem) {
                        ProductTag::create([
                            'product_id' => $this->product->id,
                            'name'       => $tagItem['text']
                        ]);
                    }
                }

                if ($request->tax_id) {
                    foreach ($request->tax_id as $tax) {
                        ProductTax::create([
                            'product_id' => $this->product->id,
                            'tax_id'     => $tax
                        ]);
                    }
                }
            });
            app(ProductSectionService::class)->clearHomeSectionsCache();
            return $this->product;
        } catch (\Throwable $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function update(ProductRequest $request, Product $product): object
    {
        try {
            DB::transaction(function () use ($request, $product) {
                if ($request->barcode_id != $product->barcode_id || $request->sku != $product->sku) {
                    $product->update($request->validated() + ['slug' => Str::slug($request->name)]);
                    $product->clearMediaCollection('product-barcode');
                    $this->attachProductBarcode($product);
                } else {
                    $product->update($request->validated() + ['slug' => Str::slug($request->name)]);
                }

                if ($request->tags) {
                    $product->tags()->delete();
                    $tagItems = json_decode($request->tags, true);
                    foreach ($tagItems as $tagItem) {
                        ProductTag::create([
                            'product_id' => $product->id,
                            'name'       => $tagItem['text']
                        ]);
                    }
                }

                if ($request->tax_id) {
                    $product->taxes()->delete();
                    foreach ($request->tax_id as $tax) {
                        ProductTax::create([
                            'product_id' => $product->id,
                            'tax_id'     => $tax
                        ]);
                    }
                }

                if (!$request->tax_id) {
                    $product->taxes()->delete();
                }

                if ($product->variations) {
                    $this->product = Product::find($product->id);
                    $checkMinPrice = $product->variations->min('price');
                    if ($checkMinPrice) {
                        $this->product->variation_price = $checkMinPrice;
                        $this->product->save();
                    }
                }
            });
            app(ProductSectionService::class)->clearHomeSectionsCache();
            return $this->product;
        } catch (\Throwable $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function downloadBarcode(Product $product)
    {
        $this->ensureProductBarcode($product);

        return $product->getMedia('product-barcode')->first();
    }

    /**
     * @throws Exception
     */
    public function destroy(Product $product): void
    {
        try {
            DB::transaction(function () use ($product) {
                if ($product->productTaxes) {
                    $product->productTaxes()->delete();
                }
                if ($product->wishlist) {
                    $product->wishlist()->delete();
                }
                $product->delete();
            });
            app(ProductSectionService::class)->clearHomeSectionsCache();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function show(Product $product): Product
    {
        try {
            $this->ensureProductBarcode($product);

            return $product;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function barcodeProduct($barcode)
    {
        try {
            $productVariation = ProductVariation::where(['sku' => $barcode])->first();
            $product = Product::where(['sku' => $barcode])->first();

            if ($productVariation || $product) {
                if ($productVariation) {
                    return [
                        'product_id'   => $productVariation->product_id,
                        'variation_id' => $productVariation->id
                    ];
                }
                if ($product) {
                    return [
                        'product_id'   => $product->id,
                        'variation_id' => ''
                    ];
                }
            } else {
                throw new Exception(trans('all.message.product_match'), 422);
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function uploadImage(ChangeImageRequest $request, Product $product): Product
    {
        try {
            $sourcePath = $request->image->getRealPath();
            $preparedPath = app(WebpImageService::class)->prepareUploadFile($sourcePath);

            if (!$preparedPath) {
                throw new Exception(
                    'Image is too large to process. Use JPG/PNG/WebP under 2 MB with maximum dimensions 2048×2048 pixels.',
                    422
                );
            }

            $previousLimit = (string) ini_get('memory_limit');
            @ini_set('memory_limit', '256M');

            try {
                $product->addMedia($preparedPath)->toMediaCollection('product');
            } finally {
                @ini_set('memory_limit', $previousLimit);
            }

            return $product;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function deleteImage(Product $product, int $mediaId): Product
    {
        try {
            $media = $product->getMedia('product')->firstWhere('id', $mediaId);

            if ($media) {
                $media->delete();
            }

            return Product::find($product->id);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function reorderImages(Product $product, array $ids): Product
    {
        try {
            $mediaItems = $product->getMedia('product');
            $mediaIds = $mediaItems->pluck('id')->all();

            if (count($ids) !== count($mediaIds) || count(array_diff($ids, $mediaIds)) > 0) {
                throw new Exception('Invalid image order payload.', 422);
            }

            \Spatie\MediaLibrary\MediaCollections\Models\Media::setNewOrder($ids);

            return Product::find($product->id);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }


    /**
     * @throws Exception
     */
    public function mostPopularProducts(PaginateRequest $request)
    {
        try {

            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 32) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';
            $rand        = $request->get('rand', 0) > 0 ? $request->get('rand') : 0;

            return Product::select('products.id', 'products.name', 'products.sku', 'products.slug', 'products.selling_price', 'products.variation_price', 'products.add_to_flash_sale', 'products.offer_start_date', 'products.offer_end_date', 'products.discount', 'products.status', 'products.show_stock_out', 'products.can_purchasable', 'products.maximum_purchase_quantity', 'products.use_random_sale', 'products.shipping_type', 'products.shipping_cost', 'products.is_product_quantity_multiply', 'products.created_at')
                ->withReviewRating()
                ->withSum('productStocks', 'quantity')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->withCount('cartTrackers')
                ->withSum(
                    ['productOrders as product_orders_last_day_sum_quantity' => fn ($q) => $q->where('created_at', '>=', now()->subDay())],
                    'quantity'
                )
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with('media', 'taxes')
                ->withCount('variations')
                ->withCount('orderCountable')
                ->where(['status' => Status::ACTIVE])
                ->randAndLimitOrOrderBy($rand, $orderColumn, $orderType)
                ->$method($methodValue);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function productReport(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            return Product::withCount('orders')->where(function ($query) use ($requests) {
                if (isset($requests['from_date']) && isset($requests['to_date'])) {
                    $first_date = date('Y-m-d', strtotime($requests['from_date']));
                    $last_date  = date('Y-m-d', strtotime($requests['to_date']));
                    $query->whereDate('created_at', '>=', $first_date)->whereDate(
                        'created_at',
                        '<=',
                        $last_date
                    );
                }
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->productFilter)) {
                        if ($key == "product_category_id") {
                            $query->where($key, $request);
                        } else {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                    }
                }
            })->$method(
                $methodValue
            );
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function productsReportOverview(Request $request)
    {
        try {
            $requests    = $request->all();
            $products =  Product::withSum('productOrders', 'quantity')->where(function ($query) use ($requests) {
                if (isset($requests['from_date']) && isset($requests['to_date'])) {
                    $first_date = date('Y-m-d', strtotime($requests['from_date']));
                    $last_date  = date('Y-m-d', strtotime($requests['to_date']));
                    $query->whereDate('created_at', '>=', $first_date)->whereDate(
                        'created_at',
                        '<=',
                        $last_date
                    );
                }
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->productFilter)) {
                        if ($key == "product_category_id") {
                            $query->where($key, $request);
                        } else {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                    }
                }
            })->get();

            $productsReportArray = [];

            $productsReportArray['total_products']      = $products->count();
            $productsReportArray['total_categories']    = $products->groupBy('product_category_id')->count();
            $productsReportArray['total_sold_quantity'] = abs($products->sum('product_orders_sum_quantity'));

            return $productsReportArray;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function generateSku()
    {
        try {
            return AppLibrary::sku(rand(1000000, 9999999));
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function shippingAndReturn(ShippingAndReturnRequest $request, Product $product)
    {
        try {
            DB::transaction(function () use ($request, $product) {
                $product->update($request->validated());
            });
            return Product::find($product->id);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
        }
    }

    /**
     * @throws Exception
     */
    public function productOffer(ProductOfferRequest $request, Product $product): object
    {
        try {
            DB::transaction(function () use ($request, $product) {
                $this->product              = $product;
                $product->add_to_flash_sale = $request->add_to_flash_sale;
                $product->discount          = $request->discount;
                $product->offer_start_date  = date('Y-m-d H:i:s', strtotime($request->offer_start_date));
                $product->offer_end_date    = date('Y-m-d H:i:s', strtotime($request->offer_end_date));
                $product->save();
            });
            app(ProductSectionService::class)->clearHomeSectionsCache();
            return $this->product;
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function categoryWiseProducts(Request $request)
    {
        try {
            $customProductFilter = [
                'name',
                'sku',
                'slug',
            ];

            $customProductFilterMask = [
                'name' => 'products.name',
                'sku'  => 'products.sku',
                'slug' => 'products.slug',
            ];

            $activeStatus = Status::ACTIVE;

            $categoryIds = [];
            if ($request->filled('category') && !blank($request->input('category'))) {
                $categorySlug = (string) $request->input('category');
                // Nested-set expansion is stable; short file-cache avoids repeat tree walks on filter flips.
                $categoryIds = Cache::remember(
                    'frontend_category_descendant_ids_v2_' . md5($categorySlug),
                    300,
                    function () use ($categorySlug) {
                        $category = ProductCategory::where(['slug' => $categorySlug])->first();
                        // pluck ids only — avoid toArray() which serializes cover/thumb media appends.
                        return $category
                            ? $category->descendantsAndSelf->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                            : [];
                    }
                );
                $categoryIds = array_values(array_filter(array_map('intval', $categoryIds)));
            }

            // Facet scope = category + text search only (same as legacy full-catalog facet set).
            $facetBase = Product::query()
                ->where('products.status', $activeStatus)
                ->when(count($categoryIds), fn ($query) => $query->whereIn('product_category_id', $categoryIds))
                ->where(function ($query) use ($request, $customProductFilter, $customProductFilterMask) {
                    foreach ($request->all() as $key => $req) {
                        if (in_array($key, $customProductFilter, true) && !blank($req)) {
                            $query->where($customProductFilterMask[$key], 'like', '%' . $req . '%');
                        }
                    }
                });

            $priceExpression = $this->categoryWiseListPriceExpression();
            $maxListPrice = (float) (clone $facetBase)
                ->selectRaw("MAX({$priceExpression}) as max_list_price")
                ->value('max_list_price');

            $brandIds = (clone $facetBase)
                ->whereNotNull('product_brand_id')
                ->distinct()
                ->pluck('product_brand_id')
                ->filter()
                ->values()
                ->all();

            $brands = count($brandIds)
                ? ProductBrand::query()->whereIn('id', $brandIds)->orderBy('name')->get()
                : collect();

            $variationRows = DB::table('product_variations as pv')
                ->join('product_attributes as pa', 'pa.id', '=', 'pv.product_attribute_id')
                ->leftJoin('product_attribute_options as pao', 'pao.id', '=', 'pv.product_attribute_option_id')
                ->whereIn('pv.product_id', (clone $facetBase)->select('products.id'))
                ->whereNotNull('pv.product_attribute_id')
                ->whereNotNull('pv.product_attribute_option_id')
                ->select([
                    'pa.name as attribute_name',
                    'pao.name as attribute_option_name',
                    'pv.product_attribute_id',
                    'pv.product_attribute_option_id',
                ])
                ->distinct()
                ->get();

            $variationFilters = $this->buildCategoryWiseVariationFiltersFromRows($variationRows);

            $perPage     = (int) $request->input('per_page', 30);
            $sortBy      = $request->input('sort_by');
            $orderColumn = 'products.name';
            $orderType   = 'asc';
            $sortByPrice = in_array($sortBy, ['price_low_to_high', 'price_high_to_low'], true);
            if ($sortBy === 'newest') {
                $orderColumn = 'products.id';
                $orderType   = 'desc';
            } elseif ($sortBy === 'random') {
                $orderColumn = 'random';
            }

            $products = Product::select('products.id', 'products.name', 'products.sku', 'products.slug', 'products.product_category_id', 'products.product_brand_id', 'products.selling_price', 'products.variation_price', 'products.add_to_flash_sale', 'products.offer_start_date', 'products.offer_end_date', 'products.discount', 'products.status', 'products.show_stock_out', 'products.can_purchasable', 'products.maximum_purchase_quantity', 'products.use_random_sale', 'products.shipping_type', 'products.shipping_cost', 'products.is_product_quantity_multiply')
                ->withReviewRating()
                ->withSum('productStocks', 'quantity')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->withSum(
                    ['productOrders as product_orders_last_day_sum_quantity' => fn($q) => $q->where('created_at', '>=', now()->subDay())],
                    'quantity'
                )
                ->withCount(['cartTrackers', 'variations'])
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with('media', 'brand', 'taxes')
                ->where('products.status', $activeStatus)
                ->when(count($categoryIds), fn ($query) => $query->whereIn('product_category_id', $categoryIds))
                ->where(function ($query) use ($request) {
                    $brandIdsFilter = $this->resolveCategoryWiseBrandIds($request->input('brand'));
                    if (count($brandIdsFilter)) {
                        $query->whereIn('product_brand_id', $brandIdsFilter);
                    }
                })->where(function ($query) use ($request, $customProductFilter, $customProductFilterMask) {
                    foreach ($request->all() as $key => $req) {
                        if (in_array($key, $customProductFilter, true) && !blank($req)) {
                            $query->where($customProductFilterMask[$key], 'like', '%' . $req . '%');
                        }
                    }
                })->where(function ($query) use ($request) {
                    $variations = $this->decodeCategoryWiseVariationFilter($request->input('variation'));
                    if (count($variations)) {
                            $arrays = [];
                            foreach ($variations as $variation) {
                                $arrays[$variation->attribute][] = [
                                    'option' => $variation->option
                                ];
                            }

                            foreach ($arrays as $key => $array) {
                                $query->whereHas('variations', function ($q) use ($key, $array) {
                                    $i = 0;
                                    foreach ($array as $a) {
                                        if ($i === 0) {
                                            $q->where('product_attribute_id', $key)->where('product_attribute_option_id', $a['option']);
                                        } else {
                                            $q->orWhere('product_attribute_id', $key)->where('product_attribute_option_id', $a['option']);
                                        }
                                        $i++;
                                    }
                                });
                            }
                    }
                })->when($orderColumn === 'random', function ($query) {
                    $query->inRandomOrder();
                })->when($sortByPrice, function ($query) use ($sortBy, $priceExpression) {
                    $direction = $sortBy === 'price_high_to_low' ? 'desc' : 'asc';
                    $query->orderByRaw($priceExpression . ' ' . $direction)
                        ->orderBy('products.name', 'asc');
                })->when($sortBy === 'top_rated', function ($query) {
                    $query->orderByRaw(
                        'CASE WHEN rating_star_count > 0 THEN (rating_star / rating_star_count) ELSE 0 END DESC'
                    )->orderByDesc('rating_star_count')->orderBy('products.name', 'asc');
                })->when(
                    $orderColumn !== 'random' && $sortBy !== 'top_rated' && !$sortByPrice,
                    function ($query) use ($orderColumn, $orderType) {
                        $query->orderBy($orderColumn, $orderType);
                    }
                )->when(
                    $request->has('min_price') && $request->has('max_price'),
                    function ($query) use ($request, $priceExpression) {
                        $min = (float) $request->input('min_price');
                        $max = (float) $request->input('max_price');
                        $query->whereRaw(
                            $priceExpression . ' BETWEEN ? AND ?',
                            [$min, $max]
                        );
                    }
                )->paginate($perPage, ['*'], 'page', (int) $request->input('page', 1));

            return collect([
                'products'   => $products,
                'brands'     => $brands,
                'variations' => $variationFilters,
                'max_price'  => ceil((float) ($maxListPrice ?? 0) + 50),
            ]);
        } catch (\Throwable $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @param \Illuminate\Support\Collection<int, Product> $products
     * @return array<string, array<int, array<string, int|string>>>
     */
    private function buildCategoryWiseVariationFilters($products): array
    {
        $variationArray = [];
        $productAttributeOption = ProductAttributeOption::pluck('name', 'id')->toArray();

        foreach ($products as $product) {
            foreach ($product->variations as $variation) {
                $attribute = $variation->productAttribute;
                if (!$attribute?->name) {
                    continue;
                }

                $slug = Str::slug($attribute->name, '_');
                $optionId = (int) $variation->product_attribute_option_id;
                $existing = $variationArray[$slug] ?? [];
                $alreadyAdded = collect($existing)->contains(
                    fn ($row) => (int) ($row['product_attribute_option_id'] ?? 0) === $optionId
                );

                if ($alreadyAdded) {
                    continue;
                }

                $variationArray[$slug][] = [
                    'attribute_name'              => $attribute->name,
                    'attribute_option_name'       => $productAttributeOption[$optionId] ?? '',
                    'product_attribute_id'        => (int) $variation->product_attribute_id,
                    'product_attribute_option_id' => $optionId,
                ];
            }
        }

        return $variationArray;
    }

    /**
     * Build listing facet variation map from distinct SQL rows (no full product hydration).
     *
     * @param \Illuminate\Support\Collection<int, object> $rows
     * @return array<string, array<int, array<string, int|string>>>
     */
    private function buildCategoryWiseVariationFiltersFromRows($rows): array
    {
        $variationArray = [];

        foreach ($rows as $row) {
            $attributeName = (string) ($row->attribute_name ?? '');
            if ($attributeName === '') {
                continue;
            }

            $slug = Str::slug($attributeName, '_');
            $optionId = (int) ($row->product_attribute_option_id ?? 0);
            $attributeId = (int) ($row->product_attribute_id ?? 0);
            if ($optionId <= 0 || $attributeId <= 0) {
                continue;
            }

            $existing = $variationArray[$slug] ?? [];
            $alreadyAdded = collect($existing)->contains(
                fn ($item) => (int) ($item['product_attribute_option_id'] ?? 0) === $optionId
            );
            if ($alreadyAdded) {
                continue;
            }

            $variationArray[$slug][] = [
                'attribute_name'              => $attributeName,
                'attribute_option_name'       => (string) ($row->attribute_option_name ?? ''),
                'product_attribute_id'        => $attributeId,
                'product_attribute_option_id' => $optionId,
            ];
        }

        return $variationArray;
    }

    /**
     * SQL expression matching SimpleProductResource list price (lowest variation or selling price).
     */
    private function categoryWiseListPriceExpression(): string
    {
        return '(CASE WHEN EXISTS (
                SELECT 1 FROM product_variations
                WHERE product_variations.product_id = products.id
            ) THEN COALESCE(
                (SELECT MIN(product_variations.price) FROM product_variations
                    WHERE product_variations.product_id = products.id
                    AND product_variations.price IS NOT NULL
                    AND product_variations.price > 0),
                products.variation_price,
                products.selling_price,
                0
            ) ELSE COALESCE(products.selling_price, products.variation_price, 0) END)';
    }

    /**
     * @param Product $product
     */
    private function productListPrice($product): float
    {
        $hasVariations = $product->relationLoaded('variations')
            ? $product->variations->isNotEmpty()
            : $product->variations()->exists();

        if ($hasVariations) {
            $minVariation = $product->relationLoaded('variations')
                ? $product->variations->min('price')
                : $product->variations()->min('price');

            if ($minVariation !== null && (float) $minVariation > 0) {
                return (float) $minVariation;
            }

            return (float) ($product->variation_price ?? $product->selling_price ?? 0);
        }

        return (float) ($product->selling_price ?? $product->variation_price ?? 0);
    }

    /**
     * @param mixed $brand
     * @return array<int>
     */
    private function resolveCategoryWiseBrandIds(mixed $brand): array
    {
        if (blank($brand)) {
            return [];
        }

        $items = is_array($brand) ? $brand : json_decode((string) $brand, true);
        if (!is_array($items)) {
            return [];
        }

        $ids = [];
        foreach ($items as $item) {
            if (is_numeric($item)) {
                $ids[] = (int) $item;
                continue;
            }
            $brandId = ProductBrand::where('slug', $item)->value('id');
            if ($brandId) {
                $ids[] = (int) $brandId;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @param mixed $variation
     * @return array<object>
     */
    private function decodeCategoryWiseVariationFilter(mixed $variation): array
    {
        if (blank($variation)) {
            return [];
        }

        $items = is_array($variation) ? $variation : json_decode((string) $variation, true);
        if (!is_array($items)) {
            return [];
        }

        return array_map(static function ($item) {
            $row = is_object($item) ? $item : (object) $item;

            return (object) [
                'attribute' => (int) ($row->attribute ?? 0),
                'option'    => (int) ($row->option ?? 0),
            ];
        }, $items);
    }

    /**
     * @throws Exception
     */
    public function flashSaleProducts(PaginateRequest $request)
    {
        try {
            $now         = Carbon::now();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 32) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';
            $rand        = $request->get('rand', 0) > 0 ? $request->get('rand') : 0;

            return Product::select('products.id', 'products.name', 'products.sku', 'products.slug', 'products.selling_price', 'products.variation_price', 'products.add_to_flash_sale', 'products.offer_start_date', 'products.offer_end_date', 'products.discount', 'products.status', 'products.show_stock_out', 'products.can_purchasable', 'products.maximum_purchase_quantity', 'products.use_random_sale', 'products.shipping_type', 'products.shipping_cost', 'products.is_product_quantity_multiply', 'products.created_at')
                ->withReviewRating()
                ->withSum('productStocks', 'quantity')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->withCount('cartTrackers')
                ->withSum(
                    ['productOrders as product_orders_last_day_sum_quantity' => fn ($q) => $q->where('created_at', '>=', now()->subDay())],
                    'quantity'
                )
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with('media', 'taxes')
                ->withCount('variations')
                ->active('products.status')
                ->where('products.add_to_flash_sale', Ask::YES)
                ->where('products.offer_start_date', '<=', $now)
                ->where('products.offer_end_date', '>=', $now)
                ->randAndLimitOrOrderBy($rand, $orderColumn, $orderType)
                ->$method($methodValue);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function offerProducts(PaginateRequest $request)
    {
        try {
            $now         = Carbon::now();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 32) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';
            $rand        = $request->get('rand', 0) > 0 ? $request->get('rand') : 0;

            return Product::select('products.id', 'products.name', 'products.sku', 'products.slug', 'products.selling_price', 'products.variation_price', 'products.add_to_flash_sale', 'products.offer_start_date', 'products.offer_end_date', 'products.discount', 'products.status', 'products.show_stock_out', 'products.can_purchasable', 'products.maximum_purchase_quantity', 'products.use_random_sale')
                ->withReviewRating()
                ->withSum('productStocks', 'quantity')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with('media', 'videos', 'variations', 'reviews', 'taxes')
                ->active('products.status')
                ->where('products.offer_start_date', '<=', $now)
                ->where('products.offer_end_date', '>=', $now)
                ->inRandomOrder()
                ->$method($methodValue);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function showWithRelation(Product $product, Request $request)
    {
        try {
            // Reuse the route-bound model id — avoid a second products table scan by slug/id race.
            return Product::with('media', 'videos', 'category', 'unit', 'taxes')
                ->with(['seo' => fn($query) => $query->with('media')])
                ->withSum('productStocks', 'quantity')
                ->withCount('cartTrackers')
                ->withCount('variations')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->withSum(
                    ['productOrders as product_orders_last_day_sum_quantity' => fn($q) => $q->where('created_at', '>=', now()->subDay())],
                    'quantity'
                )
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with(['reviews' => function ($query) use ($request) {
                    $limit = max(1, (int) $request->get('review_limit', 3));
                    $query->with(['user', 'media'])
                        ->withCount(['media as review_media_count' => function ($mediaQuery) {
                            $mediaQuery->where('collection_name', 'product-review');
                        }])
                        ->orderByDesc('review_media_count')
                        ->orderByDesc('id')
                        ->take($limit);
                }])
                ->withReviewRating()
                ->whereKey($product->getKey())
                ->where('status', Status::ACTIVE)
                ->first();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function showWithTrashed(Product $product, Request $request)
    {
        try {
            return Product::with('media', 'videos', 'category', 'unit', 'taxes')
                ->with(['seo' => fn($query) => $query->with('media')])
                ->withSum('productStocks', 'quantity')
                ->withCount('cartTrackers')
                ->withCount('variations')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->withSum(
                    ['productOrders as product_orders_last_day_sum_quantity' => fn($q) => $q->where('created_at', '>=', now()->subDay())],
                    'quantity'
                )
                ->with(['wishlist' => fn($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with(['reviews' => function ($query) use ($request) {
                    $limit = max(1, (int) $request->get('review_limit', 3));
                    $query->with(['user', 'media'])
                        ->withCount(['media as review_media_count' => function ($mediaQuery) {
                            $mediaQuery->where('collection_name', 'product-review');
                        }])
                        ->orderByDesc('review_media_count')
                        ->orderByDesc('id')
                        ->take($limit);
                }])
                ->withReviewRating()
                ->where(['id' => $product->id, 'status' => Status::ACTIVE])
                ->withTrashed()
                ->first();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function relatedProducts(Product $product, PaginateRequest $request)
    {
        try {
            $limit = min(max((int) $request->get('limit', 8), 1), 16);
            // Guest payload is cacheable; logged-in wishlist flags stay uncached.
            $cacheKey = 'frontend_related_products_v3:' . $product->id . ':' . $limit;
            if (! Auth::check()) {
                $cached = Cache::get($cacheKey);
                if ($cached instanceof \Illuminate\Support\Collection) {
                    return $cached;
                }
            }

            $excludeIds  = [$product->id];
            $categoryIds = collect();

            if ($product->product_category_id) {
                $descendantVersion = (int) Cache::get(ProductCategoryService::CATEGORY_DESCENDANT_IDS_VERSION_KEY, 1);
                $categoryIds = Cache::remember(
                    'category_descendant_ids:v' . $descendantVersion . ':' . $product->product_category_id,
                    3600,
                    function () use ($product) {
                        $category = ProductCategory::find($product->product_category_id);
                        if (!$category) {
                            return [];
                        }

                        return $category->descendantsAndSelf->pluck('id')->all();
                    }
                );
                $categoryIds = collect($categoryIds);
            }

            $select = [
                'products.id',
                'products.name',
                'products.sku',
                'products.slug',
                'products.selling_price',
                'products.variation_price',
                'products.add_to_flash_sale',
                'products.offer_start_date',
                'products.offer_end_date',
                'products.discount',
                'products.status',
                'products.show_stock_out',
                'products.can_purchasable',
                'products.maximum_purchase_quantity',
                'products.use_random_sale',
                'products.shipping_type',
                'products.shipping_cost',
                'products.is_product_quantity_multiply',
                'products.created_at',
            ];

            // Lean card query: no RAND(), no cart/24h social aggregates (those made related slow).
            $baseQuery = fn () => Product::select($select)
                ->withReviewRating()
                ->withSum('productStocks', 'quantity')
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->with(['wishlist' => fn ($query) => $query->where('user_id', Auth::check() ? Auth::user()->id : 0)])
                ->with('media', 'taxes')
                ->withCount('variations')
                ->where(['status' => Status::ACTIVE]);

            $related = collect();

            if ($categoryIds->isNotEmpty()) {
                $related = $baseQuery()
                    ->whereIn('product_category_id', $categoryIds)
                    ->whereNotIn('id', $excludeIds)
                    ->orderByDesc('products.id')
                    ->limit($limit)
                    ->get();

                $excludeIds = array_merge($excludeIds, $related->pluck('id')->all());
            }

            if ($related->count() < $limit) {
                $remaining = $limit - $related->count();
                $fallback  = $baseQuery()
                    ->whereNotIn('id', $excludeIds)
                    ->orderByDesc('products.id')
                    ->limit($remaining)
                    ->get();

                $related = $related->merge($fallback);
            }

            $related = $related->unique('id')->values();

            if (! Auth::check()) {
                Cache::put($cacheKey, $related, 300);
            }

            return $related;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function wishlistProducts(PaginateRequest $request)
    {
        try {
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 32) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';
            $rand        = $request->get('rand', 0) > 0 ? $request->get('rand') : 0;

            return Product::select('products.id', 'products.name', 'products.sku', 'products.slug', 'products.selling_price', 'products.variation_price', 'products.add_to_flash_sale', 'products.offer_start_date', 'products.offer_end_date', 'products.discount', 'products.status', 'products.show_stock_out', 'products.can_purchasable', 'products.maximum_purchase_quantity', 'products.use_random_sale')
                ->withReviewRating()
                ->withSum(['productOrders as product_orders_sum_quantity'], 'quantity')
                ->with('media', 'videos', 'variations', 'reviews', 'wishlist', 'taxes')
                ->whereHas('wishlist', function ($query) {
                    return $query->where('user_id', Auth::user()->id);
                })
                ->active('products.status')
                ->randAndLimitOrOrderBy($rand, $orderColumn, $orderType)
                ->$method($methodValue);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function purchasableProducts()
    {
        try {
            // Purchase create needs every active catalog item (not only storefront can_purchasable).
            return Product::select('id', 'name', 'buying_price', 'can_purchasable', 'status', 'sku')
                ->with(['productTaxes', 'variations', 'media'])
                ->where('status', Status::ACTIVE)
                ->orderBy('name', 'asc')
                ->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function simpleProducts()
    {
        try {
            return Product::select('id', 'name', 'buying_price', 'status', 'sku')
                ->with(['productTaxes', 'variations', 'media'])
                ->orderBy('name', 'asc')
                ->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function topProducts()
    {
        try {
            return Product::withCount('orderCountable')->where(['status' => Status::ACTIVE])->orderBy('order_countable_count', 'desc')->limit(12)->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function ancestorCategoryWiseProducts(ProductCategory $category, $rand = null)
    {

        try {
            $categories = [];
            if (!blank($category)) {
                $categories = ProductCategory::where(['id' => $category->id])->first();
                if ($categories) {
                    $categories = $categories->descendantsAndSelf->toArray();
                } else {
                    $categories = [];
                }
            }

            return Product::select('id', 'name', 'sku', 'slug', 'status', 'product_category_id')
                ->where(function ($query) use ($categories) {
                    if (count($categories)) {
                        $i = 0;
                        foreach ($categories as $category) {
                            if ($i === 0) {
                                $query->where('product_category_id', $category['id']);
                            } else {
                                $query->orWhere('product_category_id', $category['id']);
                            }
                            $i++;
                        }
                    }
                })
                ->randAndLimitOrOrderBy($rand, 'id', 'asc')
                ->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function clearOffer(Product $product)
    {
        try {
            DB::transaction(function () use ($product) {
                $this->product              = $product;
                $product->add_to_flash_sale = Ask::NO;
                $product->discount          = 0;
                $product->offer_start_date  = null;
                $product->offer_end_date    = null;
                $product->save();
            });
            return $this->product;
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    private function barcodeValueForSku(string|int $sku, int $barcodeId): string
    {
        $length = $barcodeId === BarcodeType::EAN_13 ? 12 : 11;

        return str_pad((string) $sku, $length, '0', STR_PAD_LEFT);
    }

    private function generateBarcodeImage(string|int $sku, int $barcodeId): ?string
    {
        try {
            $generator = new BarcodeGeneratorJPG();
            $barcodeValue = $this->barcodeValueForSku($sku, $barcodeId);

            if ($barcodeId === BarcodeType::EAN_13) {
                return $generator->getBarcode($barcodeValue, $generator::TYPE_EAN_13);
            }

            return $generator->getBarcode($barcodeValue, $generator::TYPE_UPC_A);
        } catch (\Throwable $exception) {
            Log::warning('Product barcode generation failed.', [
                'sku' => $sku,
                'barcode_id' => $barcodeId,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function ensureProductBarcode(Product $product): void
    {
        if ($product->hasMedia('product-barcode')) {
            return;
        }

        $this->attachProductBarcode($product);
    }

    private function attachProductBarcode(Product $product): void
    {
        $barcode = $this->generateBarcodeImage($product->sku, (int) $product->barcode_id);

        if ($barcode === null) {
            return;
        }

        $tempFilePath = tempnam(sys_get_temp_dir(), 'product_barcode_') . '.jpg';

        if (file_put_contents($tempFilePath, $barcode) === false) {
            @unlink($tempFilePath);

            return;
        }

        if (@filesize($tempFilePath) > 512_000) {
            Log::warning('Product barcode file unexpectedly large; skipping media attach.', [
                'product_id' => $product->id,
                'bytes' => @filesize($tempFilePath),
            ]);
            @unlink($tempFilePath);

            return;
        }

        $product->addMedia($tempFilePath)
            ->usingFileName('barcode-' . $product->id . '.jpg')
            ->toMediaCollection('product-barcode');
    }

    private function applyHasVideoFilter($query, array $requests): void
    {
        if (!isset($requests['has_video']) || $requests['has_video'] === '' || $requests['has_video'] === null) {
            return;
        }

        if ((int) $requests['has_video'] === Ask::YES) {
            $query->whereHas('videos');
            return;
        }

        if ((int) $requests['has_video'] === Ask::NO) {
            $query->whereDoesntHave('videos');
        }
    }
}
