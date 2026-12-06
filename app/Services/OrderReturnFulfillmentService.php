<?php

namespace App\Services;

use App\Enums\Ask;
use App\Enums\OrderStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\Status;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\ReturnAndRefund;
use App\Models\ReturnAndRefundProduct;
use App\Models\ReturnReason;
use App\Models\Stock;
use App\Models\User;
use Dipokhalder\Settings\Facades\Settings;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single professional return path used by:
 * - Admin Accept (customer request)
 * - Admin manual process on an order
 * - PostEx sync when parcel is Returned
 *
 * Idempotent: stock restore + wallet credit run at most once per return record.
 */
class OrderReturnFulfillmentService
{
    public const SOURCE_CUSTOMER = 'customer';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_POSTEX = 'postex';

    /**
     * Admin / customer Accept on an existing Return & Refund request.
     */
    public function fulfillAcceptedRequest(ReturnAndRefund $returnAndRefund, string $source = self::SOURCE_CUSTOMER): ReturnAndRefund
    {
        return DB::transaction(function () use ($returnAndRefund, $source) {
            $locked = ReturnAndRefund::where('id', $returnAndRefund->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['returnProducts', 'order.orderProducts']);

            $locked->source = $locked->source ?: $source;
            $locked->status = ReturnOrderStatus::ACCEPT;
            $locked->save();

            $this->restoreStock($locked);
            $this->creditWallet($locked, skipIfOrderCashbackLikely: false);

            if (!$locked->fulfilled_at) {
                $locked->fulfilled_at = now();
                $locked->save();
            }

            return $locked->fresh(['returnProducts', 'order', 'returnReason', 'user']);
        });
    }

    /**
     * Admin manual: create (or reuse) a full-order return and accept it.
     *
     * @throws Exception
     */
    public function processAdminManualReturn(Order $order, ?string $note = null): ReturnAndRefund
    {
        $order->loadMissing(['orderProducts', 'user']);

        return DB::transaction(function () use ($order, $note) {
            $existing = ReturnAndRefund::where('order_id', $order->id)->lockForUpdate()->first();

            if ($existing && (int) $existing->status === ReturnOrderStatus::ACCEPT && $existing->fulfilled_at) {
                return $existing->load(['returnProducts', 'order', 'returnReason', 'user']);
            }

            if ($existing && (int) $existing->status === ReturnOrderStatus::REJECTED) {
                throw new Exception('This order already has a rejected return request. Create a new flow only after review.', 422);
            }

            $return = $existing ?: $this->createFullOrderReturn(
                $order,
                self::SOURCE_ADMIN,
                $this->reasonIdByTitle('Admin manual return'),
                $note ?: 'Admin processed return manually.'
            );

            if ($existing && (int) $existing->status === ReturnOrderStatus::PENDING) {
                $return->source = self::SOURCE_ADMIN;
                $return->note = trim(($return->note ? $return->note . ' | ' : '') . ($note ?: 'Accepted & fulfilled by admin.'));
                $return->save();
            }

            // RTO / never-delivered: also mark shop order rejected so sales/stock stay consistent.
            if ((int) $order->status !== OrderStatus::DELIVERED
                && (int) $order->status !== OrderStatus::REJECTED
                && (int) $order->status !== OrderStatus::CANCELED
            ) {
                app(OrderService::class)->applyExternalStatus(
                    $order->fresh(),
                    OrderStatus::REJECTED,
                    'Admin manual return'
                );
                // applyExternalStatus already inactivated order stocks + optional cashback
                $return = $return->fresh();
                $return->stock_restored = true;
                $return->wallet_credited = $order->transaction ? true : $return->wallet_credited;
                $return->status = ReturnOrderStatus::ACCEPT;
                $return->fulfilled_at = $return->fulfilled_at ?: now();
                $return->save();

                return $return->fresh(['returnProducts', 'order', 'returnReason', 'user']);
            }

            return $this->fulfillAcceptedRequest($return, self::SOURCE_ADMIN);
        });
    }

    /**
     * PostEx Returned (or equivalent): ensure return record + stock/wallet aligned with REJECTED order.
     */
    public function fulfillFromPostEx(Order $order, string $postexStatus = 'Returned'): ?ReturnAndRefund
    {
        try {
            $order->loadMissing(['orderProducts', 'user', 'transaction']);

            return DB::transaction(function () use ($order, $postexStatus) {
                $existing = ReturnAndRefund::where('order_id', $order->id)->lockForUpdate()->first();

                if ($existing && (int) $existing->status === ReturnOrderStatus::ACCEPT && $existing->fulfilled_at) {
                    return $existing;
                }

                if ($existing && (int) $existing->status === ReturnOrderStatus::REJECTED) {
                    // Re-open as accepted courier return
                    $existing->reject_reason = null;
                }

                $return = $existing ?: $this->createFullOrderReturn(
                    $order,
                    self::SOURCE_POSTEX,
                    $this->reasonIdByTitle('PostEx / Courier return'),
                    'Auto-processed from PostEx: ' . $postexStatus
                );

                $return->source = self::SOURCE_POSTEX;
                $return->status = ReturnOrderStatus::ACCEPT;
                $return->note = trim(($return->note ? $return->note . ' | ' : '') . 'PostEx: ' . $postexStatus);
                $return->save();

                // Order stocks usually already inactivated by applyExternalStatus(REJECTED).
                $orderStocksActive = Stock::where('model_type', Order::class)
                    ->where('model_id', $order->id)
                    ->where('status', Status::ACTIVE)
                    ->exists();

                if ($orderStocksActive) {
                    $this->restoreStockViaOrderInactive($order);
                }
                $return->stock_restored = true;

                // Online paid orders already cashBack'd on REJECTED — mark credited, don't double.
                if ($order->transaction) {
                    $return->wallet_credited = true;
                } else {
                    $this->creditWallet($return, skipIfOrderCashbackLikely: true);
                }

                $return->fulfilled_at = $return->fulfilled_at ?: now();
                $return->save();

                Log::info('PostEx return fulfilled for order ' . $order->id, [
                    'return_id' => $return->id,
                    'postex_status' => $postexStatus,
                ]);

                return $return->fresh(['returnProducts', 'order', 'returnReason', 'user']);
            });
        } catch (Exception $e) {
            Log::warning('PostEx return fulfill failed for order ' . $order->id . ': ' . $e->getMessage());

            return null;
        }
    }

    protected function createFullOrderReturn(Order $order, string $source, int $reasonId, string $note): ReturnAndRefund
    {
        $return = ReturnAndRefund::create([
            'return_reason_id' => $reasonId,
            'note'             => $note,
            'order_id'         => $order->id,
            'user_id'          => $order->user_id,
            'order_serial_no'  => $order->order_serial_no,
            'status'           => ReturnOrderStatus::PENDING,
            'source'           => $source,
        ]);

        $subtotal = (float) $order->subtotal;
        $orderDiscountRatio = $subtotal > 0 ? ((float) $order->discount / $subtotal) : 0;

        foreach ($order->orderProducts as $line) {
            if ((int) $line->status !== Status::ACTIVE) {
                continue;
            }
            $qty = abs((int) $line->quantity);
            if ($qty < 1) {
                continue;
            }
            $lineTotal = (float) ($line->total ?: ((float) $line->price * $qty));
            $tax = (float) ($line->tax ?? 0);
            $returnDiscount = $orderDiscountRatio * $lineTotal;
            $returnPrice = max(0, ($lineTotal - $returnDiscount));

            $isVariation = $line->item_type === ProductVariation::class;

            ReturnAndRefundProduct::create([
                'return_and_refund_id' => $return->id,
                'product_id'           => $line->product_id,
                'variation_id'         => $isVariation ? $line->item_id : null,
                'variation_names'      => $line->variation_names ?? null,
                'quantity'             => $qty,
                'price'                => $line->price,
                'total'                => $lineTotal,
                'return_price'         => $returnPrice,
                'user_id'              => $order->user_id,
            ]);
        }

        return $return->fresh(['returnProducts']);
    }

    /**
     * Put returned qty back into inventory as positive Stock rows linked to the return.
     */
    protected function restoreStock(ReturnAndRefund $return): void
    {
        if ($return->stock_restored) {
            return;
        }

        $return->loadMissing(['returnProducts', 'order']);
        $order = $return->order;
        if (!$order) {
            return;
        }

        $orderStocks = Stock::where('model_type', Order::class)
            ->where('model_id', $order->id)
            ->get();

        foreach ($return->returnProducts as $rp) {
            $qty = abs((int) $rp->quantity);
            if ($qty < 1) {
                continue;
            }

            $match = $orderStocks->first(function ($s) use ($rp) {
                if ((int) $s->product_id !== (int) $rp->product_id) {
                    return false;
                }
                if ($rp->variation_id) {
                    return (int) $s->item_id === (int) $rp->variation_id
                        || str_contains((string) $s->variation_names, (string) $rp->variation_names);
                }

                return true;
            });

            $itemType = $match?->item_type
                ?: ($rp->variation_id ? ProductVariation::class : Product::class);
            $itemId = $match?->item_id ?: ($rp->variation_id ?: $rp->product_id);

            Stock::create([
                'model_type'      => ReturnAndRefund::class,
                'model_id'        => $return->id,
                'item_type'       => $itemType,
                'item_id'         => $itemId,
                'variation_names' => $rp->variation_names,
                'product_id'      => $rp->product_id,
                'price'           => $rp->price,
                'quantity'        => $qty, // positive = back in stock
                'discount'        => 0,
                'tax'             => 0,
                'subtotal'        => (float) $rp->price * $qty,
                'total'           => (float) $rp->return_price,
                'sku'             => $match?->sku,
                'status'          => Status::ACTIVE,
            ]);
        }

        $return->stock_restored = true;
        $return->save();
    }

    protected function restoreStockViaOrderInactive(Order $order): void
    {
        $stocks = Stock::where(['model_type' => Order::class, 'model_id' => $order->id])->get();
        foreach ($stocks as $stock) {
            if ((int) $stock->status === Status::ACTIVE) {
                $stock->status = Status::INACTIVE;
                $stock->save();
            }
        }
    }

    /**
     * Credit customer wallet for return_price (non-COD) once.
     */
    protected function creditWallet(ReturnAndRefund $return, bool $skipIfOrderCashbackLikely = false): void
    {
        if ($return->wallet_credited) {
            return;
        }

        $return->loadMissing(['returnProducts', 'order']);
        $order = $return->order;
        if (!$order) {
            return;
        }

        // COD: no auto money movement
        if ((int) $order->payment_method === 1) {
            $return->wallet_credited = true;
            $return->save();

            return;
        }

        if (Settings::group('site')->get('site_is_return_product_price_add_to_credit') !== Ask::YES) {
            return;
        }

        // When PostEx/reject already ran cashBack on full order, skip partial credit.
        if ($skipIfOrderCashbackLikely && $order->transaction) {
            $return->wallet_credited = true;
            $return->save();

            return;
        }

        $amount = (float) $return->returnProducts->sum('return_price');
        if ($amount <= 0) {
            $return->wallet_credited = true;
            $return->save();

            return;
        }

        $user = User::find($return->user_id);
        if ($user) {
            $user->balance = (float) $user->balance + $amount;
            $user->save();
        }

        $return->wallet_credited = true;
        $return->save();
    }

    protected function reasonIdByTitle(string $title): int
    {
        $reason = ReturnReason::query()->where('title', $title)->first();
        if ($reason) {
            return (int) $reason->id;
        }

        $reason = ReturnReason::query()->orderBy('id')->first();
        if ($reason) {
            return (int) $reason->id;
        }

        $reason = ReturnReason::create([
            'title'   => $title,
            'status'  => Status::ACTIVE,
            'details' => null,
        ]);

        return (int) $reason->id;
    }
}
