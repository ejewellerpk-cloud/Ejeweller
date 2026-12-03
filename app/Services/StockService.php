<?php

namespace App\Services;

use Exception;
use App\Models\Stock;
use App\Models\StockTax;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockAdjustment;
use App\Enums\Status;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Pagination\Paginator;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\StockAdjustRequest;
use App\Libraries\QueryExceptionLibrary;
use Illuminate\Pagination\LengthAwarePaginator;

class StockService
{
    public $items;
    public $links;
    protected $stockFilter = [
        'product_name',
        'status',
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

            $stocks =  Stock::with('product')->where('status', Status::ACTIVE)->where(function ($query) use ($requests) {
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->stockFilter)) {
                        if ($key == "product_name") {
                            $query->whereHas('product', function ($query) use ($request) {
                                $query->where('name', 'like', '%' . $request . '%');
                            })->get();
                        } else {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                    }
                }
            })->orderBy($orderColumn, $orderType)->get();

            if (!blank($stocks)) {
                $stocks->groupBy('product_id')?->map(function ($product) {
                    $product->groupBy('item_id')?->map(function ($item) {
                        $first = $item->first();
                        $this->items[] = [
                            'product_id'         => $first['product_id'],
                            'item_id'            => $first['item_id'],
                            'item_type'          => $first['item_type'],
                            'product_name'       => $first['product']['name'] ?? '',
                            'variation_names'    => $first['variation_names'],
                            'status'             => $first['product']['status'] ?? null,
                            'stock'              => $item->sum('quantity'),
                        ];
                    });
                });
            } else {
                $this->items = [];
            }

            if ($method == 'paginate') {
                return $this->paginate($this->items, $methodValue, null, URL::to('/') . '/api/admin/stock');
            }

            return $this->items;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Manual ledger adjustment (signed quantity). Positive adds stock; negative removes.
     *
     * @throws Exception
     */
    public function adjust(StockAdjustRequest $request): array
    {
        try {
            return DB::transaction(function () use ($request) {
                $productId = (int) $request->input('product_id');
                $product = Product::query()->findOrFail($productId);

                $itemTypeIn = $request->input('item_type', 'product');
                $itemId = (int) ($request->input('item_id') ?: $productId);
                $isVariation = $itemTypeIn === 'variation'
                    || $itemTypeIn === ProductVariation::class;

                if ($isVariation) {
                    $variation = ProductVariation::query()->findOrFail($itemId);
                    if ((int) $variation->product_id !== $productId) {
                        throw new Exception('Variation does not belong to this product.', 422);
                    }
                    $itemType = ProductVariation::class;
                    $variationNames = (string) ($variation->name ?? $variation->sku ?? '');
                } else {
                    $itemType = Product::class;
                    $itemId = $productId;
                    $variationNames = '';
                }

                $qty = (int) $request->input('quantity');
                $note = trim((string) ($request->input('note') ?? ''));

                $adjustment = StockAdjustment::create([
                    'user_id' => Auth::id(),
                    'reference_no' => 'ADJ-' . now()->format('YmdHis') . '-' . $productId,
                    'note' => $note !== '' ? $note : 'Manual stock adjustment',
                ]);

                $unitPrice = (float) ($product->buying_price ?: $product->selling_price ?: 0);
                $absQty = abs($qty);

                Stock::create([
                    'model_type' => StockAdjustment::class,
                    'model_id' => $adjustment->id,
                    'item_type' => $itemType,
                    'item_id' => $itemId,
                    'variation_names' => $variationNames,
                    'product_id' => $productId,
                    'price' => $unitPrice,
                    'quantity' => $qty,
                    'discount' => 0,
                    'tax' => 0,
                    'sku' => $product->sku,
                    'status' => Status::ACTIVE,
                    'subtotal' => $unitPrice * $absQty,
                    'total' => $unitPrice * $absQty,
                ]);

                $available = (int) Stock::query()
                    ->where('status', Status::ACTIVE)
                    ->where('product_id', $productId)
                    ->where('item_id', $itemId)
                    ->sum('quantity');

                return [
                    'adjustment_id' => $adjustment->id,
                    'reference_no' => $adjustment->reference_no,
                    'product_id' => $productId,
                    'item_id' => $itemId,
                    'quantity_delta' => $qty,
                    'available' => $available,
                    'note' => $adjustment->note,
                ];
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Wipe the stock ledger so every product/variation available qty becomes 0.
     *
     * @throws Exception
     */
    public function resetAllToZero(): int
    {
        try {
            return (int) DB::transaction(function () {
                $count = (int) Stock::query()->count();
                StockTax::query()->delete();
                Stock::query()->delete();

                return $count;
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function paginate(
        $items,
        $perPage = 15,
        $page = null,
        $baseUrl = null,
        $options = []
    ) {
        $page = $page ?: (Paginator::resolveCurrentPage() ?: 1);

        $items = $items instanceof Collection ?
            $items : Collection::make($items);

        $lap = new LengthAwarePaginator(
            $items->forPage($page, $perPage),
            $items->count(),
            $perPage,
            $page,
            $options
        );

        if ($baseUrl) {
            $lap->setPath($baseUrl);
        }

        return $lap;
    }
}
