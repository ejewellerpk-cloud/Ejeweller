<?php

namespace App\Services;

use Exception;
use App\Enums\Ask;
use App\Models\User;
use App\Enums\Status;
use App\Models\Order;
use App\Models\Stock;
use App\Enums\OrderStatus;
use App\Models\Transaction;
use App\Enums\PaymentStatus;
use App\Events\SendOrderSms;
use App\Events\SendOrderMail;
use App\Events\SendOrderPush;
use App\Events\SendOrderGotSms;
use App\Events\SendOrderGotMail;
use App\Events\SendOrderGotPush;
use App\Libraries\QueryExceptionLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{

    public object $transaction;
    private ?int $pendingPushOrderId = null;

    /**
     * @throws Exception
     */
    public function payment($order, $gatewaySlug, $transactionNo): object
    {
        try {
            $this->pendingPushOrderId = null;

            DB::transaction(function () use ($order, $gatewaySlug, $transactionNo) {
                // Serialize concurrent callbacks / double submits for the same order.
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();

                $transaction = Transaction::where(['order_id' => $order->id])->first();

                // Idempotency: already paid -> return existing transaction, no re-activation / notifications.
                if ($lockedOrder && (int) $lockedOrder->payment_status === PaymentStatus::PAID) {
                    $order->payment_status = PaymentStatus::PAID;
                    $order->active         = $lockedOrder->active;
                    if (!$transaction) {
                        $transaction = Transaction::create([
                            'order_id'       => $order->id,
                            'transaction_no' => $transactionNo,
                            'amount'         => $lockedOrder->total,
                            'payment_method' => $gatewaySlug,
                            'sign'           => '+',
                            'type'           => 'payment'
                        ]);
                    }
                    $this->transaction = $transaction;
                    return;
                }

                if (!$transaction) {
                    $transaction = Transaction::create([
                        'order_id'       => $order->id,
                        'transaction_no' => $transactionNo,
                        'amount'         => $order->total,
                        'payment_method' => $gatewaySlug,
                        'sign'           => '+',
                        'type'           => 'payment'
                    ]);
                }
                $this->transaction     = $transaction;
                $order->active         = Ask::YES;
                $order->payment_status = PaymentStatus::PAID;
                $order->save();
                Stock::where(['model_id' => $order->id, 'model_type' => Order::class, 'status' => Status::INACTIVE])?->update(['status' => Status::ACTIVE]);
                app(ProductSectionService::class)->clearHomeSectionsCache();

                // Mark for post-commit notify — never call FCM inside the DB transaction.
                $this->pendingPushOrderId = (int) $order->id;
            });

            if (!empty($this->pendingPushOrderId)) {
                $orderId = $this->pendingPushOrderId;
                $this->pendingPushOrderId = null;

                try {
                    SendOrderPush::dispatch(['order_id' => $orderId, 'status' => OrderStatus::PENDING]);
                    SendOrderGotPush::dispatch(['order_id' => $orderId]);
                } catch (\Exception $e) {
                    Log::error('Payment push notification error: ' . $e->getMessage());
                }

                // Mail/SMS can stay deferred; Purchase CAPI must run reliably (not afterResponse).
                dispatch(function () use ($orderId) {
                    try {
                        SendOrderMail::dispatch(['order_id' => $orderId, 'status' => OrderStatus::PENDING]);
                        SendOrderSms::dispatch(['order_id' => $orderId, 'status' => OrderStatus::PENDING]);
                        SendOrderGotMail::dispatch(['order_id' => $orderId]);
                        SendOrderGotSms::dispatch(['order_id' => $orderId]);
                    } catch (\Exception $e) {
                        Log::error('Payment notification dispatch error: ' . $e->getMessage());
                    }
                })->afterResponse();

                // Authoritative website Purchase only after first successful online payment.
                app(FbCapiService::class)->runPurchaseReliably(function () use ($orderId) {
                    try {
                        $paidOrder = Order::with(['user', 'orderProducts', 'shippingAddress'])->find($orderId);
                        if ($paidOrder) {
                            app(FbCapiService::class)->sendPurchaseEvent($paidOrder, [
                                'fbp' => $paidOrder->meta_fbp,
                                'fbc' => $paidOrder->meta_fbc,
                            ], 'website');
                        }
                    } catch (\Exception $e) {
                        Log::error('FB CAPI paid Purchase Error: ' . $e->getMessage());
                    }
                });
            }

            return $this->transaction;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function cashBack($order, $gatewaySlug, $transactionNo)
    {
        $transaction = Transaction::where(['order_id' => $order->id])->first();
        if ($transaction) {
            $transaction = Transaction::create([
                'order_id'       => $order->id,
                'transaction_no' => $transactionNo,
                'amount'         => $order->total,
                'payment_method' => $gatewaySlug,
                'sign'           => '-',
                'type'           => 'cash_back'
            ]);

            $user = User::find($order->user_id);
            if ($user) {
                $user->balance = ($user->balance + $order->total);
                $user->save();
            }
        }

        return $transaction;
    }
}
