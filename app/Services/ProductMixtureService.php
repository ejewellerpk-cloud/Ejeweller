<?php

namespace App\Services;

use App\Enums\Status;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\ProductMixtureRequest;
use App\Libraries\QueryExceptionLibrary;
use App\Models\Product;
use App\Models\ProductMixture;
use App\Models\ProductMixtureItem;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProductMixtureService
{
    protected array $mixtureFilter = [
        'name',
        'slug',
        'sku',
        'status',
    ];

    public function list(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?: 'id';
            $orderType   = $request->get('order_type') ?: 'desc';

            return ProductMixture::with(['items.product.taxes.tax'])
                ->where(function ($query) use ($requests) {
                    foreach ($requests as $key => $requestValue) {
                        if (in_array($key, $this->mixtureFilter) && $requestValue !== null && $requestValue !== '') {
                            $query->where($key, 'like', '%' . $requestValue . '%');
                        }
                    }
                })
                ->orderBy($orderColumn, $orderType)
                ->$method($methodValue);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function store(ProductMixtureRequest $request): ProductMixture
    {
        try {
            return DB::transaction(function () use ($request) {
                $mixture = ProductMixture::create([
                    'name'        => $request->name,
                    'slug'        => $this->uniqueSlug($request->name),
                    'sku'         => $request->sku,
                    'fixed_price' => $request->fixed_price,
                    'start_at'    => $request->start_at,
                    'end_at'      => $request->end_at,
                    'status'      => $request->status ?? Status::ACTIVE,
                    'description' => $request->description,
                ]);

                $this->syncItems($mixture, $request->items);

                return $mixture->load(['items.product']);
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function show(ProductMixture $productMixture): ProductMixture
    {
        return $productMixture->load(['items.product']);
    }

    public function update(ProductMixtureRequest $request, ProductMixture $productMixture): ProductMixture
    {
        try {
            return DB::transaction(function () use ($request, $productMixture) {
                $productMixture->update([
                    'name'        => $request->name,
                    'slug'        => $this->uniqueSlug($request->name, $productMixture->id),
                    'sku'         => $request->sku,
                    'fixed_price' => $request->fixed_price,
                    'start_at'    => $request->start_at,
                    'end_at'      => $request->end_at,
                    'status'      => $request->status ?? Status::ACTIVE,
                    'description' => $request->description,
                ]);

                $productMixture->items()->delete();
                $this->syncItems($productMixture, $request->items);

                return $productMixture->load(['items.product']);
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function destroy(ProductMixture $productMixture): void
    {
        try {
            $productMixture->items()->delete();
            $productMixture->delete();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function frontendLiveList()
    {
        return ProductMixture::currentlyLive()
            ->with(['items.product.taxes.tax'])
            ->orderByDesc('id')
            ->get()
            ->filter(function (ProductMixture $mixture) {
                if ($mixture->items->count() < 2) {
                    return false;
                }
                foreach ($mixture->items as $item) {
                    $product = $item->product;
                    if (!$product || (int) $product->status !== Status::ACTIVE) {
                        return false;
                    }
                    if ($product->variations()->exists()) {
                        return false;
                    }
                    if ((int) $product->stock < max(1, (int) $item->quantity)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    protected function syncItems(ProductMixture $mixture, array $items): void
    {
        $sort = 0;
        foreach ($items as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $qty       = max(1, (int) ($row['quantity'] ?? 1));
            if ($productId <= 0) {
                continue;
            }
            $product = Product::query()->whereKey($productId)->where('status', Status::ACTIVE)->first();
            if (!$product) {
                throw new Exception('One of the selected products is not available.', 422);
            }
            if ($product->variations()->exists()) {
                throw new Exception($product->name . ' has variations and cannot be used in a mixture.', 422);
            }
            ProductMixtureItem::create([
                'product_mixture_id' => $mixture->id,
                'product_id'         => $productId,
                'quantity'           => $qty,
                'sort_order'         => $sort++,
            ]);
        }

        if ($mixture->items()->count() < 2) {
            throw new Exception('A mixture must include at least 2 products.', 422);
        }
    }

    protected function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'mixture';
        $slug = $base;
        $i    = 1;
        while (
            ProductMixture::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
