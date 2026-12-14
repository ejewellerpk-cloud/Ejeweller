<?php

namespace App\Services;


use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Http\Requests\PaginateRequest;
use App\Libraries\QueryExceptionLibrary;
use App\Http\Requests\ProductCategoryRequest;

class ProductCategoryService
{
    private const CATEGORY_TREE_CACHE_KEY = 'product_categories_tree_with_media_v1';
    public const CATEGORY_DESCENDANT_IDS_VERSION_KEY = 'category_descendant_ids_version';

    protected array $productCateFilter = [
        'name',
        'slug',
        'description',
        'status',
        'parent_id'
    ];

    protected array $exceptFilter = [
        'excepts'
    ];


    /**
     * @throws Exception
     */
    public function ancestorsAndSelf(ProductCategory $productCategory)
    {
        try {
            return $productCategory->ancestorsAndSelf->reverse();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function depthTree()
    {
        try {
            return ProductCategory::tree()->depthFirst()->get();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function tree()
    {
        try {
            return Cache::remember(self::CATEGORY_TREE_CACHE_KEY, 3600, function () {
                // Eager-load media so cover/thumb appends do not N+1 after cache hit.
                return ProductCategory::active()->with('media')->tree()->get();
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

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

            // Do not eager-load products — ProductCategoryResource never returns them.
            return ProductCategory::tree()->depthFirst()->with('parent_category', 'media')->where(function ($query) use ($requests) {
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->productCateFilter)) {
                        $query->where($key, 'like', '%' . $request . '%');
                    }

                    if (in_array($key, $this->exceptFilter)) {
                        $explodes = explode('|', $request);
                        if (is_array($explodes)) {
                            foreach ($explodes as $explode) {
                                $query->where('id', '!=', $explode);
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
    public function store(ProductCategoryRequest $request)
    {
        try {
            $parentId = $this->normalizeParentId($request->parent_id);
            $categorySlug = $this->uniqueCategorySlug($request->name, $parentId);
            $productCategory = ProductCategory::create(
                Arr::except($request->validated(), 'parent_id') + [
                    'slug' => $categorySlug,
                    'parent_id' => $parentId,
                ]
            );
            if ($request->image) {
                $productCategory->addMediaFromRequest('image')->toMediaCollection('product-category');
            }
            $this->forgetCategoryTreeCache();

            return $productCategory;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function update(ProductCategoryRequest $request, ProductCategory $productCategory): ProductCategory
    {
        try {
            $parentId = $this->normalizeParentId($request->parent_id);
            $categorySlug = $this->uniqueCategorySlug($request->name, $parentId, (int) $productCategory->id);
            $productCategory->update(
                Arr::except($request->validated(), 'parent_id') + [
                    'slug' => $categorySlug,
                    'parent_id' => $parentId,
                ]
            );
            if ($request->image) {
                $productCategory->clearMediaCollection('product-category');
                $productCategory->addMediaFromRequest('image')->toMediaCollection('product-category');
            }
            $this->forgetCategoryTreeCache();

            return $productCategory;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Admin FormData sends the string "NULL" for root categories.
     */
    private function normalizeParentId(mixed $parentId): ?int
    {
        if ($parentId === null || $parentId === '' || $parentId === 'NULL' || $parentId === 'null') {
            return null;
        }

        return (int) $parentId;
    }

    /**
     * Build a unique slug. Never append the literal "NULL" string (root FormData sentinel).
     */
    private function uniqueCategorySlug(string $name, ?int $parentId, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;

        $exists = function (string $candidate) use ($ignoreId): bool {
            $query = ProductCategory::where('slug', $candidate);
            if ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            }

            return $query->exists();
        };

        if ($exists($slug)) {
            $suffix = $parentId !== null ? (string) $parentId : Str::lower(Str::random(4));
            $slug = $base . '-' . $suffix;
        }

        $i = 0;
        while ($exists($slug) && $i < 20) {
            $i++;
            $slug = $base . '-' . ($parentId !== null ? $parentId . '-' : '') . Str::lower(Str::random(4));
        }

        return $slug;
    }

    /**
     * @throws Exception
     */
    public function destroy(ProductCategory $productCategory): void
    {
        try {
            $productSubCategory = ProductCategory::find($productCategory->id)->children()->get();
            if (!blank($productSubCategory)) {
                throw new Exception(trans('all.message.resource_already_used'), 422);
            } else {
                $checkProduct = $productCategory->products->whereNull('deleted_at');
                if (!blank($checkProduct)) {
                    $productCategory->delete();
                } else {
                    DB::statement('SET FOREIGN_KEY_CHECKS=0');
                    $productCategory->delete();
                    DB::statement('SET FOREIGN_KEY_CHECKS=1');
                }
            }
            $this->forgetCategoryTreeCache();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function show(ProductCategory $productCategory): ProductCategory
    {
        try {
            return $productCategory;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    private function forgetCategoryTreeCache(): void
    {
        Cache::forget(self::CATEGORY_TREE_CACHE_KEY);
        Cache::put(
            self::CATEGORY_DESCENDANT_IDS_VERSION_KEY,
            (int) Cache::get(self::CATEGORY_DESCENDANT_IDS_VERSION_KEY, 1) + 1,
            86400 * 30
        );
    }
}
