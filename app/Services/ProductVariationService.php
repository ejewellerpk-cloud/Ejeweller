<?php

namespace App\Services;


use Exception;
use App\Models\Product;
use App\Enums\BarcodeType;
use Illuminate\Http\Request;
use App\Libraries\AppLibrary;
use App\Models\ProductVariation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\PaginateRequest;
use App\Http\Resources\ProductAllVariationResource;
use Picqer\Barcode\BarcodeGeneratorJPG;
use App\Http\Requests\ProductVariationRequest;
use App\Libraries\QueryExceptionLibrary;
use Illuminate\Support\Str;



class ProductVariationService
{
    public object $productVariation;
    protected array $productVariationFilter = [
        'product_attribute_id',
        'product_attribute_option_id',
        'price',
        'sku',
        'parent_id',
        'order'
    ];

    private function variationChild($arrays, $filters): void
    {
        if (count($arrays)) {
            foreach ($arrays as $array) {
                $array->selected = in_array($array->id, $filters);
                $this->variationChild($array->children, $filters);
            }
        }
    }

    private function filterChild(&$arrays, $variations): void
    {
        if (count($variations)) {
            foreach ($variations as $variation) {
                $arrays[] = $variation->id;
                if (count($variation->children) > 0) {
                    $this->filterChild($arrays, $variation->children);
                }
            }
        }
    }

    public function treeWithSelected(Request $request, Product $product)
    {
        $filters = [];
        $this->filterChild($filters, ProductVariation::find($request->id)->bloodline()->get()->toTree());

        $variations = ProductVariation::with(['productAttribute', 'productAttributeOption'])->where([
            'product_id' => $product->id
        ])->tree()->get()->toTree();

        if ($variations) {
            $this->variationChild($variations, $filters);
        }

        return $variations;
    }

    public function tree(Request $request, Product $product)
    {
        if ($request->id) {
            return ProductVariation::find($request->id)->bloodline()->get()->toTree();
        } else {
            return ProductVariation::with(['productAttribute', 'productAttributeOption'])->where(
                ['product_id' => $product->id]
            )->tree()->get()->toTree();
        }
    }

    public function singleTree(Product $product)
    {
        $productVariations = ProductVariation::with('media')->where('product_id', $product->id)->where('sku', '!=', null)->orderBy('parent_id', 'asc')->get();
        if (count($productVariations)) {
            foreach ($productVariations as $productVariation) {
                $productVariation->options = $this->nested(ProductVariation::find($productVariation->id)->ancestorsAndSelf->load('productAttribute', 'productAttributeOption')->reverse());
            }
        }

        return $productVariations;
    }

    private function nested($variations): array
    {
        $array = [];
        if (count($variations)) {
            foreach ($variations as $variation) {
                $array[$variation->productAttribute?->name] = $variation->productAttributeOption?->name;
            }
        }
        return $array;
    }


    /**
     * @throws Exception
     */
    public function initialVariation(Product $product)
    {
        try {
            $variations = $product->variations()
                ->with([
                    'productAttribute:id,name',
                    'productAttributeOption:id,name',
                    'product:id,offer_start_date,offer_end_date,discount,show_stock_out,can_purchasable,maximum_purchase_quantity',
                ])
                ->withSum('stockItems', 'quantity')
                ->get();

            if ($variations->isEmpty()) {
                return $variations;
            }

            return $variations->groupBy('product_attribute_id')->first() ?? collect();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function childrenVariation(ProductVariation $productVariation): \Illuminate\Database\Eloquent\Collection
    {
        try {
            return $productVariation->children()->with(['productAttribute:id,name', 'productAttributeOption:id,name', 'product:id,offer_start_date,offer_end_date,discount,show_stock_out,can_purchasable,maximum_purchase_quantity'])->withSum('stockItems', 'quantity')->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public static function frontendAllVariationCacheKey(int $productId): string
    {
        return 'frontend_product_all_variation_v2:' . $productId;
    }

    public function forgetFrontendAllVariationCache(int $productId): void
    {
        Cache::forget(self::frontendAllVariationCacheKey($productId));
    }

    /**
     * Storefront variation tree as resolved JSON arrays (cached).
     * Avoids recursive CTE (tree()->depthFirst) + per-node product joins.
     *
     * @throws Exception
     */
    public function allVariation(Product $product): array
    {
        try {
            return Cache::remember(
                self::frontendAllVariationCacheKey((int) $product->id),
                90,
                function () use ($product) {
                    $tree = $this->buildFrontendVariationTree($product);

                    return ProductAllVariationResource::collection($tree)->resolve();
                }
            );
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Flat indexed query + in-memory nest (same shape as adjacency toTree()).
     */
    private function buildFrontendVariationTree(Product $product): Collection
    {
        $flat = ProductVariation::query()
            ->select([
                'product_variations.id',
                'product_variations.product_id',
                'product_variations.product_attribute_id',
                'product_variations.product_attribute_option_id',
                'product_variations.price',
                'product_variations.sku',
                'product_variations.parent_id',
                'product_variations.order',
                'product_variations.image',
            ])
            ->where('product_variations.product_id', $product->id)
            ->with([
                'productAttribute:id,name',
                'productAttributeOption:id,name',
            ])
            ->withSum('stockItems', 'quantity')
            ->orderBy('product_variations.order')
            ->orderBy('product_variations.id')
            ->get();

        if ($flat->isEmpty()) {
            return collect();
        }

        // One shared product relation for offer/stock flags (no N× product eager load).
        $productLite = new Product();
        $productLite->forceFill([
            'id'                         => $product->id,
            'offer_start_date'           => $product->offer_start_date,
            'offer_end_date'             => $product->offer_end_date,
            'discount'                   => $product->discount,
            'show_stock_out'             => $product->show_stock_out,
            'can_purchasable'            => $product->can_purchasable,
            'maximum_purchase_quantity'  => $product->maximum_purchase_quantity,
        ]);
        $productLite->exists = true;

        $byParent = [];
        foreach ($flat as $row) {
            $row->setRelation('product', $productLite);
            $row->setRelation('children', collect());
            $parentKey = $row->parent_id ? (int) $row->parent_id : 0;
            $byParent[$parentKey][] = $row;
        }

        $nest = function (int $parentId) use (&$nest, &$byParent): Collection {
            $nodes = collect($byParent[$parentId] ?? []);
            foreach ($nodes as $node) {
                $node->setRelation('children', $nest((int) $node->id));
            }

            return $nodes->values();
        };

        return $nest(0);
    }

    /**
     * @throws Exception
     */
    public function ancestorsAndSelf(ProductVariation $productVariation)
    {
        try {
            return $productVariation->ancestorsAndSelf->load('productAttribute', 'productAttributeOption')->reverse();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function ancestorsAndSelfId(ProductVariation $productVariation)
    {
        try {
            $productVariations = $productVariation->ancestorsAndSelf->reverse();
            if (count($productVariations)) {
                return $productVariation->ancestorsAndSelf->reverse()->pluck('id')->toArray();
            }
            return [];
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function ancestorsToString(ProductVariation $productVariation): string
    {
        try {
            $string = '';
            $arrays = $this->ancestorsAndSelf($productVariation);
            if (count($arrays)) {
                $i = 1;
                foreach ($arrays as $array) {
                    if (isset($array['productAttributeOption']['name'])) {
                        $string .= Str::ucfirst($array['productAttributeOption']['name']) . ($i != count($arrays) ? ' | ' : '');
                    }
                    $i++;
                }
            }
            return $string;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }


    /**
     * @throws Exception
     */
    public function list(PaginateRequest $request, Product $product)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';

            return ProductVariation::with(['product', 'productAttribute', 'productAttributeOption'])->where([
                'product_id' => $product->id
            ])->where(function ($query) use ($requests) {
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->productVariationFilter)) {
                        $query->where($key, 'like', '%' . $request . '%');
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
    public function store(ProductVariationRequest $request, Product $product): object
    {
        try {
            DB::transaction(function () use ($request, $product) {
                $order           = 1;
                $parentId        = null;
                $collection      = [];
                $variations      = json_decode($request->attribute);
                $variationsCount = (count($variations) - 1);

                if (is_array($variations)) {
                    foreach ($variations as $key => $variation) {
                        $productVariationExistCheck = ProductVariation::where([
                            'product_id'                  => $product->id,
                            'product_attribute_id'        => $variation->product_attribute_id,
                            'product_attribute_option_id' => $variation->product_attribute_option_id,
                            'parent_id'                   => $parentId
                        ])->orderBy('id', 'desc')->first();

                        $productVariationOrderCheck = ProductVariation::where([
                            'product_id'           => $product->id,
                            'product_attribute_id' => $variation->product_attribute_id,
                        ])->orderBy('id', 'desc')->first();

                        if ($productVariationOrderCheck) {
                            $order = $productVariationOrderCheck->order + 1;
                        }

                        if ($productVariationExistCheck) {
                            $updateData = ['price' => $variation->price];
                            if ($key != $variationsCount) {
                                $updateData['sku'] = null;
                                $updateData['image'] = null;
                            } else {
                                if (isset($variation->image)) {
                                    $updateData['image'] = $variation->image;
                                }
                            }
                            $productVariationExistCheck->update($updateData);

                            $parentId     = $productVariationExistCheck->id;
                            $collection[] = $productVariationExistCheck;
                            continue;
                        }

                        $productVariationArray = [
                            'product_id'                  => $product->id,
                            'product_attribute_id'        => $variation->product_attribute_id,
                            'product_attribute_option_id' => $variation->product_attribute_option_id,
                            'price'                       => $variation->price,
                            'sku'                         => ($key == $variationsCount ? $variation->sku : null),
                            'image'                       => ($key == $variationsCount && isset($variation->image) ? $variation->image : null),
                            'parent_id'                   => $parentId,
                            'order'                       => $order
                        ];
                        $productVariation      = ProductVariation::create($productVariationArray);
                        $parentId              = $productVariation->id;
                        $collection[]          = $productVariation;

                        if ($key == $variationsCount) {
                            $generator = new BarcodeGeneratorJPG();

                            if ($product->barcode_id === BarcodeType::EAN_13) {
                                $barcode_value = str_pad($variation->sku, 12, '0', STR_PAD_LEFT);
                                $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_EAN_13);
                            }
                            if ($product->barcode_id === BarcodeType::UPC_A) {
                                $barcode_value = str_pad($variation->sku, 11, '0', STR_PAD_LEFT);
                                $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_UPC_A);
                            }

                            if ($barcode) {
                                $tempFilePath = storage_path('app/public/barcode.jpg');
                                file_put_contents($tempFilePath, $barcode);
                                $productVariation->addMedia($tempFilePath)->toMediaCollection('product-variation-barcode');
                            }
                        }
                    }

                    $this->productVariation = collect($collection);

                    $productData   = Product::find($product->id);
                    $checkMinPrice = $product->variations->min('price');
                    if ($checkMinPrice) {
                        $productData->variation_price = $checkMinPrice;
                        $productData->save();
                    }
                }
            });
            $this->forgetFrontendAllVariationCache((int) $product->id);
            return $this->productVariation;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }


    private function recursiveDelete($variation): void
    {
        if ($variation->sku == null && count($variation->children) == 0) {
            $productId = $variation->product_id;
            $variation->delete();

            $treeVariations = ProductVariation::where(['product_id' => $productId])->tree()->get()->toTree();
            foreach ($treeVariations as $treeVariation) {
                $this->recursiveDelete($treeVariation);
            }
        }
    }


    /**
     * @throws Exception
     */
    public function update(ProductVariationRequest $request, Product $product, ProductVariation $productVariation): object
    {
        try {
            DB::transaction(function () use ($request, $product, $productVariation) {
                $order           = 1;
                $parentId        = null;
                $collection      = [];
                $variations      = json_decode($request->attribute);
                $variationsCount = (count($variations) - 1);

                if (is_array($variations)) {
                    $oldProductVariationsCount = ProductVariation::find($productVariation->id)->bloodline()->get()->count();

                    foreach ($variations as $key => $variation) {
                        $productVariationExistCheck = ProductVariation::where([
                            'product_id'                  => $product->id,
                            'product_attribute_id'        => $variation->product_attribute_id,
                            'product_attribute_option_id' => $variation->product_attribute_option_id,
                            'parent_id'                   => $parentId
                        ])->orderBy('id', 'desc')->first();

                        $productVariationOrderCheck = ProductVariation::where([
                            'product_id'           => $product->id,
                            'product_attribute_id' => $variation->product_attribute_id,
                        ])->orderBy('id', 'desc')->first();

                        if ($productVariationOrderCheck) {
                            $order = $productVariationOrderCheck->order + 1;
                        }

                        if ($productVariationExistCheck) {
                            $productVariationExistCheck->update(['price' => $variation->price]);

                            if ($key != $variationsCount) {
                                $productVariationExistCheck->update(['sku' => null, 'image' => null]);
                            } else {
                                $updateData = ['sku' => $variation->sku];
                                if (isset($variation->image)) {
                                    $updateData['image'] = $variation->image;
                                }
                                $productVariationExistCheck->update($updateData);

                                $generator = new BarcodeGeneratorJPG();
                                if ($product->barcode_id === BarcodeType::EAN_13) {
                                    $barcode_value = str_pad($variation->sku, 12, '0', STR_PAD_LEFT);
                                    $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_EAN_13);
                                }
                                if ($product->barcode_id === BarcodeType::UPC_A) {
                                    $barcode_value = str_pad($variation->sku, 11, '0', STR_PAD_LEFT);
                                    $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_UPC_A);
                                }

                                if ($barcode) {
                                    $tempFilePath = storage_path('app/public/barcode.jpg');
                                    file_put_contents($tempFilePath, $barcode);
                                    $productVariation->clearMediaCollection('product-variation-barcode');
                                    $productVariationExistCheck->addMedia($tempFilePath)->toMediaCollection('product-variation-barcode');
                                }
                            }

                            $parentId     = $productVariationExistCheck->id;
                            $collection[] = $productVariationExistCheck;
                            continue;
                        } else {
                            if ($key == $variationsCount && ($variationsCount + 1) == $oldProductVariationsCount) {
                                $productVariation->update([
                                    'product_attribute_id'        => $variation->product_attribute_id,
                                    'product_attribute_option_id' => $variation->product_attribute_option_id,
                                    'price'                       => $variation->price,
                                    'parent_id'                   => $parentId,
                                    'order'                       => $order,
                                    'sku'                         => $variation->sku,
                                    'image'                       => isset($variation->image) ? $variation->image : null
                                ]);
                                $collection[] = $productVariation;
                                continue;
                            }
                        }

                        $sku = AppLibrary::sku(rand(1000000, 9999999));
                        $createProductVariation = ProductVariation::create([
                            'product_id'                  => $product->id,
                            'product_attribute_id'        => $variation->product_attribute_id,
                            'product_attribute_option_id' => $variation->product_attribute_option_id,
                            'price'                       => $variation->price,
                            'sku'                         => ($key == $variationsCount ? $sku : null),
                            'image'                       => ($key == $variationsCount && isset($variation->image) ? $variation->image : null),
                            'parent_id'                   => $parentId,
                            'order'                       => $order
                        ]);
                        $parentId               = $createProductVariation->id;
                        $collection[]           = $createProductVariation;

                        if ($key == $variationsCount) {
                            $generator = new BarcodeGeneratorJPG();

                            if ($product->barcode_id === BarcodeType::EAN_13) {
                                $barcode_value = str_pad($sku, 12, '0', STR_PAD_LEFT);
                                $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_EAN_13);
                            }
                            if ($product->barcode_id === BarcodeType::UPC_A) {
                                $barcode_value = str_pad($sku, 11, '0', STR_PAD_LEFT);
                                $barcode = $generator->getBarcode($barcode_value, $generator::TYPE_UPC_A);
                            }

                            if ($barcode) {
                                $tempFilePath = storage_path('app/public/barcode.jpg');
                                file_put_contents($tempFilePath, $barcode);
                                $productVariation->clearMediaCollection('product-variation-barcode');
                                $createProductVariation->addMedia($tempFilePath)->toMediaCollection('product-variation-barcode');
                            }
                        }
                    }

                    $treeVariations = ProductVariation::where(['product_id' => $product->id])->tree()->get()->toTree();
                    foreach ($treeVariations as $treeVariation) {
                        $this->recursiveDelete($treeVariation);
                    }

                    $this->productVariation = collect($collection);
                    $productData            = Product::find($product->id);
                    $checkMinPrice          = $product->variations->min('price');
                    if ($checkMinPrice) {
                        $productData->variation_price = $checkMinPrice;
                        $productData->save();
                    }
                }
            });
            $this->forgetFrontendAllVariationCache((int) $product->id);
            return $this->productVariation;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(Product $product, ProductVariation $productVariation): void
    {
        try {
            DB::transaction(function () use ($product, $productVariation) {
                if ($productVariation->product_id == $product->id && $productVariation->sku != null) {

                    $productVariation->delete();
                    $this->parentDelete($productVariation->parent_id);

                    $productData   = Product::find($product->id);
                    $checkMinPrice = $product->variations->min('price');
                    if ($checkMinPrice) {
                        $productData->variation_price = $checkMinPrice;
                        $productData->save();
                    }
                }
            });
            $this->forgetFrontendAllVariationCache((int) $product->id);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    private function parentDelete($id): void
    {
        $parentVariation = ProductVariation::where(['id' => $id])->orderBy('id', 'desc')->first();
        if ($parentVariation && blank($parentVariation->children()->get())) {
            $parentVariation->delete();
            $this->parentDelete($parentVariation->parent_id);
        }
    }

    /**
     * @throws Exception
     */
    public function show(Product $product, ProductVariation $productVariation)
    {
        try {
            return ProductVariation::where(['product_id' => $product->id, 'id' => $productVariation->id])->first();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function barcodeVariationProduct(ProductVariation $productVariation)
    {
        try {
            return ProductVariation::where('id', $productVariation->id)->with(['productAttribute:id,name', 'productAttributeOption:id,name', 'product:id,offer_start_date,offer_end_date,discount,show_stock_out,can_purchasable'])->withSum('stockItems', 'quantity')->first();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function downloadBarcode(ProductVariation $productVariation)
    {
        return $productVariation->getMedia('product-variation-barcode')->first();
    }
}
