<?php

namespace App\Services;

use App\Enums\Ask;
use Exception;
use App\Models\User;
use App\Enums\Status;
use App\Models\Order;
use App\Models\Stock;
use App\Models\Product;
use App\Enums\OrderType;
use App\Models\StockTax;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Source;
use App\Models\OrderAddress;
use App\Enums\AddressType;
use App\Events\SendOrderSms;
use Illuminate\Http\Request;
use App\Events\SendOrderMail;
use App\Events\SendOrderPush;
use App\Libraries\AppLibrary;
use App\Models\ProductVariation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\PosOrderRequest;
use App\Http\Requests\WhatsappOrderRequest;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\PaymentStatusRequest;
use App\Libraries\QueryExceptionLibrary;
use App\Models\CapturePaymentNotification;
use App\Models\SwichPayinTransaction;
use Illuminate\Support\Facades\Schema;
use App\Services\PostEx\PostExOrderService;
use App\Services\PostEx\PostExSettingsService;
use App\Services\FbCapiService;
use App\Enums\Activity;
use App\Enums\DiscountType;
use Carbon\Carbon;

class OrderService
{
    public object $order;
    protected array $orderFilter = [
        'order_serial_no',
        'user_id',
        'total',
        'order_type',
        'order_datetime',
        'payment_method',
        'payment_status',
        'status',
        'active',
        'source'
    ];

    protected array $exceptFilter = [
        'excepts'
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
            $orderType   = $request->get('order_by') ?? 'desc';

            return Order::with('transaction', 'orderProducts')->where(function ($query) use ($requests) {
                if (!empty($requests['from_date']) && !empty($requests['to_date'])) {
                    $first_date = Date('Y-m-d', strtotime($requests['from_date']));
                    $last_date  = Date('Y-m-d', strtotime($requests['to_date']));
                    $query->whereDate('order_datetime', '>=', $first_date)->whereDate(
                        'order_datetime',
                        '<=',
                        $last_date
                    );
                }
                foreach ($requests as $key => $request) {
                    if ($request !== null && $request !== '') {
                        if (in_array($key, $this->orderFilter)) {
                            if ($key === "status") {
                                $query->where($key, (int)$request);
                            } else if ($key === 'payment_method' && (int)$request < 0) {
                                $query->where('pos_payment_method', abs($request));
                            } else if ($key === 'source') {
                                $query->where($key, $request);
                            } else {
                                $query->where($key, 'like', '%' . $request . '%');
                            }
                        }

                        if (in_array($key, $this->exceptFilter)) {
                            $explodes = explode('|', $request);
                            if (is_array($explodes)) {
                                foreach ($explodes as $explode) {
                                    $query->where('order_type', '!=', $explode);
                                }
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
    public function myOrder(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_by') ?? 'desc';

            return Order::where('order_type', "!=", OrderType::POS)->where(function ($query) use ($requests) {
                $query->where('user_id', auth()->user()->id);
                foreach ($requests as $key => $request) {
                    if ($request !== null && $request !== '') {
                        if (in_array($key, $this->orderFilter)) {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                        if (in_array($key, $this->exceptFilter)) {
                            $explodes = explode('|', $request);
                            if (is_array($explodes)) {
                                foreach ($explodes as $explode) {
                                    $query->where('status', '!=', $explode);
                                }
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
    public function userOrder(PaginateRequest $request, User $user)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_by') ?? 'desc';

            return Order::where(function ($query) use ($requests, $user) {
                $query->where('user_id', $user->id);
                foreach ($requests as $key => $request) {
                    if ($request !== null && $request !== '') {
                        if (in_array($key, $this->orderFilter)) {
                            $query->where($key, 'like', '%' . $request . '%');
                        }
                        if (in_array($key, $this->exceptFilter)) {
                            $explodes = explode('|', $request);
                            if (is_array($explodes)) {
                                foreach ($explodes as $explode) {
                                    $query->where('status', '!=', $explode);
                                }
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
    public function posOrderStore(PosOrderRequest $request): object
    {
        try {
            DB::transaction(function () use ($request) {
                $this->order = Order::create(
                    $request->validated() + [
                        'user_id'        => $request->customer_id,
                        'status'         => OrderStatus::CONFIRMED,
                        'payment_status' => PaymentStatus::PAID,
                        'order_datetime' => date('Y-m-d H:i:s'),
                        'active'         => Ask::YES,
                    ]
                );

                $products = json_decode($request->products);
                if (!blank($products)) {
                    foreach ($products as $product) {
                        $stockId = Stock::create([
                            'product_id'      => $product->product_id,
                            'model_type'      => Order::class,
                            'model_id'        => $this->order->id,
                            'item_type'       => $product->variation_id > 0 ? ProductVariation::class : Product::class,
                            'item_id'         => $product->variation_id > 0 ? $product->variation_id : $product->product_id,
                            'variation_names' => $product->variation_names,
                            'sku'             => $product->sku ?? null,
                            'price'           => $product->price,
                            'quantity'        => -$product->quantity,
                            'discount'        => $product->discount,
                            'tax'             => number_format($product->total_tax, (int)env('CURRENCY_DECIMAL_POINT'), '.', ''),
                            'subtotal'        => $product->subtotal,
                            'total'           => $product->total,
                            'status'          => Status::ACTIVE,
                        ]);
                        if ($product->taxes) {
                            $j               = 0;
                            $productTaxArray = [];
                            foreach ($product->taxes as $tax) {
                                $productTaxArray[$j] = [
                                    'stock_id'   => $stockId->id,
                                    'product_id' => $product->product_id,
                                    'tax_id'     => $tax->id,
                                    'name'       => $tax->name,
                                    'code'       => $tax->code,
                                    'tax_rate'   => $tax->tax_rate,
                                    'tax_amount' => $tax->tax_amount,
                                    'created_at' => now(),
                                    'updated_at' => now()
                                ];
                                $j++;
                            }
                            StockTax::insert($productTaxArray);
                        }
                    }
                }

                $this->order->order_serial_no = Order::makeSerialNo((int) $this->order->id);
                $this->order->save();
            });

            $orderId = (int) $this->order->id;
            dispatch(function () use ($orderId) {
                try {
                    $order = Order::with(['user', 'orderProducts', 'shippingAddress'])->find($orderId);
                    if ($order) {
                        app(FbCapiService::class)->sendPurchaseEvent($order, [], 'physical_store');
                    }
                } catch (\Exception $e) {
                    Log::error('FB CAPI POS Purchase Error: ' . $e->getMessage());
                }
            })->afterResponse();

            return $this->order;
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function whatsappOrderStore(WhatsappOrderRequest $request): object
    {
        try {
            DB::transaction(function () use ($request) {
                $shippingCharge = (float) ($request->shipping_charge ?? 0);
                $countryCode = $this->normalizeDialCode($request->shipping_country_code);
                $paymentStatus = (int) ($request->payment_status ?? PaymentStatus::UNPAID);
                if (! in_array($paymentStatus, [PaymentStatus::PAID, PaymentStatus::UNPAID], true)) {
                    $paymentStatus = PaymentStatus::UNPAID;
                }
                $paymentNote = trim((string) ($request->payment_note ?? ''));

                $this->order = Order::create([
                    'user_id'          => $request->customer_id,
                    'subtotal'         => $request->subtotal,
                    'discount'         => $request->discount ?? 0,
                    'tax'              => $request->tax,
                    'shipping_charge'  => $shippingCharge,
                    'total'            => $request->total,
                    'order_type'       => OrderType::DELIVERY,
                    'source'           => Source::WHATSAPP,
                    'payment_method'   => $request->payment_method,
                    'payment_status'   => $paymentStatus,
                    'pos_payment_note' => $paymentNote !== '' ? $paymentNote : null,
                    'status'           => OrderStatus::PENDING,
                    'order_datetime'   => date('Y-m-d H:i:s'),
                    'active'           => Ask::YES,
                    'note'             => $request->note,
                ]);

                $products = json_decode($request->products);
                if (!blank($products)) {
                    foreach ($products as $product) {
                        $stockId = Stock::create([
                            'product_id'      => $product->product_id,
                            'model_type'      => Order::class,
                            'model_id'        => $this->order->id,
                            'item_type'       => $product->variation_id > 0 ? ProductVariation::class : Product::class,
                            'item_id'         => $product->variation_id > 0 ? $product->variation_id : $product->product_id,
                            'variation_names' => $product->variation_names,
                            'sku'             => $product->sku ?? null,
                            'price'           => $product->price,
                            'quantity'        => -$product->quantity,
                            'discount'        => $product->discount,
                            'tax'             => number_format($product->total_tax, (int)env('CURRENCY_DECIMAL_POINT'), '.', ''),
                            'subtotal'        => $product->subtotal,
                            'total'           => $product->total,
                            'status'          => Status::ACTIVE,
                        ]);
                        if ($product->taxes) {
                            $j               = 0;
                            $productTaxArray = [];
                            foreach ($product->taxes as $tax) {
                                $productTaxArray[$j] = [
                                    'stock_id'   => $stockId->id,
                                    'product_id' => $product->product_id,
                                    'tax_id'     => $tax->id,
                                    'name'       => $tax->name,
                                    'code'       => $tax->code,
                                    'tax_rate'   => $tax->tax_rate,
                                    'tax_amount' => $tax->tax_amount,
                                    'created_at' => now(),
                                    'updated_at' => now()
                                ];
                                $j++;
                            }
                            StockTax::insert($productTaxArray);
                        }
                    }
                }

                $dial = \App\Libraries\AppLibrary::cleanDialCode($countryCode) ?: '+92';
                $nationalPhone = \App\Libraries\AppLibrary::nationalPhone((string) $request->shipping_phone, $dial);

                OrderAddress::create([
                    'order_id'     => $this->order->id,
                    'user_id'      => $request->customer_id,
                    'address_type' => AddressType::SHIPPING,
                    'full_name'    => $request->shipping_full_name,
                    'email'        => $request->shipping_email,
                    'country_code' => $dial,
                    'phone'        => $nationalPhone,
                    'country'      => $request->shipping_country,
                    'address'      => $request->shipping_address,
                    'state'        => $request->shipping_state,
                    'city'         => $request->shipping_city,
                    'zip_code'     => $request->shipping_zip_code,
                    'latitude'     => null,
                    'longitude'    => null,
                ]);

                OrderAddress::create([
                    'order_id'     => $this->order->id,
                    'user_id'      => $request->customer_id,
                    'address_type' => AddressType::BILLING,
                    'full_name'    => $request->shipping_full_name,
                    'email'        => $request->shipping_email,
                    'country_code' => $dial,
                    'phone'        => $nationalPhone,
                    'country'      => $request->shipping_country,
                    'address'      => $request->shipping_address,
                    'state'        => $request->shipping_state,
                    'city'         => $request->shipping_city,
                    'zip_code'     => $request->shipping_zip_code,
                    'latitude'     => null,
                    'longitude'    => null,
                ]);

                $this->order->order_serial_no = Order::makeSerialNo((int) $this->order->id);
                $this->order->save();
            });

            $orderId = (int) $this->order->id;
            dispatch(function () use ($orderId) {
                try {
                    $order = Order::with(['user', 'orderProducts', 'shippingAddress'])->find($orderId);
                    if ($order) {
                        app(FbCapiService::class)->sendPurchaseEvent($order, [], 'chat');
                    }
                } catch (\Exception $e) {
                    Log::error('FB CAPI WhatsApp Purchase Error: ' . $e->getMessage());
                }
            })->afterResponse();

            return $this->order;
        } catch (Exception $exception) {
            DB::rollBack();
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    private function normalizeDialCode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, 'null') === 0 || strcasecmp($text, 'undefined') === 0) {
            return null;
        }

        return $text;
    }

    /**
     * @throws Exception
     */
    public function show(Order $order, $auth = false): Order|array
    {
        try {
            if ($auth) {
                if ($order->user_id == Auth::user()->id) {
                    return $order;
                } else {
                    return [];
                }
            } else {
                return $order;
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Update shipping/billing address snapshot on an existing order.
     *
     * @throws Exception
     */
    public function updateAddress(Order $order, \App\Http\Requests\OrderAddressUpdateRequest $request): Order
    {
        try {
            if ((int) $order->order_type !== OrderType::DELIVERY) {
                throw new Exception('Address can only be edited on delivery orders.', 422);
            }

            $type = (int) ($request->input('address_type') ?: AddressType::SHIPPING);
            if (!in_array($type, [AddressType::SHIPPING, AddressType::BILLING], true)) {
                $type = AddressType::SHIPPING;
            }

            $dial = \App\Libraries\AppLibrary::cleanDialCode($request->input('country_code', '')) ?: '+92';
            $payload = [
                'full_name'    => trim((string) $request->input('full_name')),
                'email'        => trim((string) $request->input('email', '')),
                'country_code' => $dial,
                'phone'        => \App\Libraries\AppLibrary::nationalPhone(
                    trim((string) $request->input('phone')),
                    $dial
                ),
                'country'      => trim((string) $request->input('country', '')),
                'address'      => trim((string) $request->input('address')),
                'state'        => trim((string) $request->input('state', '')),
                'city'         => trim((string) $request->input('city')),
                'zip_code'     => trim((string) $request->input('zip_code', '')),
            ];

            if ($payload['city'] === '') {
                throw new Exception('City is required for the order address.', 422);
            }

            DB::transaction(function () use ($order, $type, $payload, $request) {
                $address = OrderAddress::query()
                    ->where('order_id', $order->id)
                    ->where('address_type', $type)
                    ->first();

                if ($address) {
                    $address->update($payload);
                } else {
                    OrderAddress::create(array_merge($payload, [
                        'order_id'     => $order->id,
                        'user_id'      => $order->user_id,
                        'address_type' => $type,
                    ]));
                }

                $syncBilling = filter_var($request->input('sync_billing', false), FILTER_VALIDATE_BOOLEAN);
                if ($syncBilling && $type === AddressType::SHIPPING) {
                    $billing = OrderAddress::query()
                        ->where('order_id', $order->id)
                        ->where('address_type', AddressType::BILLING)
                        ->first();

                    if ($billing) {
                        $billing->update($payload);
                    } else {
                        OrderAddress::create(array_merge($payload, [
                            'order_id'     => $order->id,
                            'user_id'      => $order->user_id,
                            'address_type' => AddressType::BILLING,
                        ]));
                    }
                }
            });

            return $order->fresh([
                'user',
                'address',
                'shippingAddress',
                'outletAddress',
                'orderProducts.product',
                'paymentMethod',
                'returnAndRefund',
            ]) ?? $order;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(
                $exception->getCode() === 422 ? $exception->getMessage() : QueryExceptionLibrary::message($exception),
                422
            );
        }
    }

    /**
     * Apply a per-line admin discount (percentage or fixed) and refresh order totals.
     *
     * @throws Exception
     */
    public function applyLineDiscount(Order $order, int $stockId, \App\Http\Requests\OrderLineDiscountRequest $request): Order
    {
        $status = (int) $order->status;
        if (in_array($status, [OrderStatus::CANCELED, OrderStatus::REJECTED], true)) {
            throw new Exception('Discount cannot be changed on a canceled or rejected order.', 422);
        }

        $type  = (int) $request->input('discount_type', 0);
        $value = (float) $request->input('discount_value', 0);
        if ($type === 0 || $value <= 0) {
            $type  = 0;
            $value = 0;
        }

        $decimals = (int) env('CURRENCY_DECIMAL_POINT', 2);

        DB::transaction(function () use ($order, $stockId, $type, $value, $decimals) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if (!$locked) {
                throw new Exception('Order not found.', 422);
            }

            $previousLineSum = round((float) Stock::query()
                ->where('model_type', Order::class)
                ->where('model_id', $locked->id)
                ->sum('discount'), $decimals);

            $line = Stock::query()
                ->where('id', $stockId)
                ->where('model_type', Order::class)
                ->where('model_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if (!$line) {
                throw new Exception('Order product not found.', 422);
            }

            $qty   = abs((int) $line->quantity) ?: 1;
            $gross = round((float) $line->price * $qty, $decimals);
            if ($gross < 0) {
                $gross = 0;
            }

            $amount = 0.0;
            if ($type === DiscountType::PERCENTAGE) {
                if ($value > 100) {
                    throw new Exception('Percentage discount cannot exceed 100%.', 422);
                }
                $amount = round($gross * ($value / 100), $decimals);
            } elseif ($type === DiscountType::FIXED) {
                $amount = round(min($value, $gross), $decimals);
            }

            $line->discount = $amount;
            if (Schema::hasColumn('stocks', 'admin_discount_type')) {
                $line->admin_discount_type  = $type > 0 ? $type : null;
                $line->admin_discount_value = $value;
            }
            $line->total = round(max(0, ((float) $line->subtotal) - $amount + (float) $line->tax), $decimals);
            $line->save();

            $this->recalculateOrderDiscountTotals($locked, $decimals, $previousLineSum);
        });

        return $order->fresh([
            'user',
            'address',
            'shippingAddress',
            'outletAddress',
            'orderProducts.product',
            'paymentMethod',
            'returnAndRefund',
        ]) ?? $order;
    }

    protected function recalculateOrderDiscountTotals(Order $order, int $decimals, float $previousLineSum): void
    {
        $lines = Stock::query()
            ->where('model_type', Order::class)
            ->where('model_id', $order->id)
            ->get();

        $lineDiscountSum = round((float) $lines->sum(fn ($row) => (float) $row->discount), $decimals);
        $couponPart      = round(max(0, (float) $order->discount - $previousLineSum), $decimals);

        $order->discount = round($couponPart + $lineDiscountSum, $decimals);
        $order->total    = round(
            (float) $order->subtotal
            - (float) $order->discount
            + (float) $order->tax
            + (float) $order->shipping_charge,
            $decimals
        );
        if ($order->total < 0) {
            $order->total = 0;
        }
        $order->save();
    }

    /**
     * @throws Exception
     */
    public function orderDetails(User $user, Order $order): Order|array
    {
        try {
            if ($order->user_id == $user->id) {
                return $order;
            } else {
                return [];
            }
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Pending (unconfirmed) online orders for admin sidebar badge + dashboard prompt.
     *
     * @return array{count:int, oldest_minutes:?int, recent:list<array<string,mixed>>}
     */
    public function pendingOnlineSummary(int $recentLimit = 5): array
    {
        $base = Order::query()
            ->where('status', OrderStatus::PENDING)
            ->where('order_type', '!=', OrderType::POS);

        $count = (clone $base)->count();
        $oldestAt = (clone $base)->orderBy('order_datetime')->value('order_datetime');
        $oldestMinutes = null;
        if ($oldestAt) {
            try {
                $oldestMinutes = max(0, (int) Carbon::parse($oldestAt)->diffInMinutes(now()));
            } catch (\Throwable) {
                $oldestMinutes = null;
            }
        }

        $recentLimit = max(1, min(10, $recentLimit));
        $recent = (clone $base)
            ->with(['user:id,name,phone', 'shippingAddress'])
            ->orderByDesc('id')
            ->limit($recentLimit)
            ->get()
            ->map(function (Order $order) {
                return [
                    'id' => (int) $order->id,
                    'order_serial_no' => (string) $order->order_serial_no,
                    'customer_name' => (string) (
                        $order->shippingAddress?->full_name
                        ?: $order->user?->name
                        ?: 'Guest'
                    ),
                    'total' => AppLibrary::currencyAmountFormat($order->total),
                    'order_datetime' => AppLibrary::datetime($order->order_datetime),
                    'source' => (int) ($order->source ?? 0),
                ];
            })
            ->values()
            ->all();

        return [
            'count' => $count,
            'oldest_minutes' => $oldestMinutes,
            'recent' => $recent,
        ];
    }

    /**
     * @throws Exception
     */
    public function changeStatus(Order $order, OrderStatusRequest $request, $auth = false): Order|array
    {
        try {
            $currentStatus = (int) ($order->status ?? 0);
            $nextStatus = (int) ($request->status ?? 0);
            $terminal = [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED];
            if (in_array($currentStatus, $terminal, true) && $nextStatus !== $currentStatus) {
                throw new Exception(
                    'This order is already delivered/canceled/rejected and its status cannot be changed.',
                    422
                );
            }

            if ($auth) {
                if ($order->user_id == Auth::user()->id) {
                    if ($request->reason) {
                        $order->reason = $request->reason;
                    }

                    if ($request->status == OrderStatus::REJECTED || $request->status == OrderStatus::CANCELED) {
                        if ($order->transaction) {
                            app(PaymentService::class)->cashBack(
                                $order,
                                'credit',
                                rand(111111111111111, 99999999999999)
                            );
                        }

                        $stocks = Stock::where(['model_type' => Order::class, 'model_id' => $order->id])->get();
                        foreach ($stocks as $stock) {
                            $stock->status = Status::INACTIVE;
                            $stock->save();
                        }
                    }
                    SendOrderMail::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                    SendOrderSms::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                    SendOrderPush::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                    $order->status = $request->status;
                    $order->save();
                }
            } else {
                if ($request->status == OrderStatus::REJECTED || $request->status == OrderStatus::CANCELED) {
                    $request->validate([
                        'reason' => 'required|max:700',
                    ]);

                    if ($request->reason) {
                        $order->reason = $request->reason;
                    }

                    if ($order->transaction) {
                        app(PaymentService::class)->cashBack(
                            $order,
                            'credit',
                            rand(111111111111111, 99999999999999)
                        );
                    }

                    $stocks = Stock::where(['model_type' => Order::class, 'model_id' => $order->id])->get();
                    foreach ($stocks as $stock) {
                        $stock->status = Status::INACTIVE;
                        $stock->save();
                    }
                }
                SendOrderMail::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                SendOrderSms::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                SendOrderPush::dispatch(['order_id' => $order->id, 'status' => $request->status]);
                $order->status = $request->status;
                $order->save();
                $this->autoBookPostExShipment($order, (int) $request->status);
            }
            return $order;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Apply an order status change from an external system (e.g. PostEx sync).
     * Skips FormRequest validation; still handles stock, cashback, and notifications.
     *
     * @throws Exception
     */
    public function applyExternalStatus(Order $order, int $status, ?string $reason = null): Order
    {
        try {
            if ($status === OrderStatus::REJECTED || $status === OrderStatus::CANCELED) {
                if ($reason) {
                    $order->reason = $reason;
                }

                if ($order->transaction) {
                    app(PaymentService::class)->cashBack(
                        $order,
                        'credit',
                        rand(111111111111111, 99999999999999)
                    );
                }

                $stocks = Stock::where(['model_type' => Order::class, 'model_id' => $order->id])->get();
                foreach ($stocks as $stock) {
                    $stock->status = Status::INACTIVE;
                    $stock->save();
                }
            }

            // Persist status first — notifications must never block courier sync.
            $order->status = $status;
            $order->save();

            try {
                SendOrderMail::dispatch(['order_id' => $order->id, 'status' => $status]);
                SendOrderSms::dispatch(['order_id' => $order->id, 'status' => $status]);
                SendOrderPush::dispatch(['order_id' => $order->id, 'status' => $status]);
            } catch (Exception $notifyException) {
                Log::warning('Order status notify failed after external status apply: ' . $notifyException->getMessage(), [
                    'order_id' => $order->id,
                    'status'   => $status,
                ]);
            }

            return $order->fresh();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    protected function autoBookPostExShipment(Order $order, int $status): void
    {
        if ($status !== OrderStatus::CONFIRMED || !empty($order->postex_tracking_number)) {
            return;
        }

        try {
            $settings = app(PostExSettingsService::class)->list();
            if ((int) ($settings['postex_auto_ship'] ?? Activity::DISABLE) !== Activity::ENABLE) {
                return;
            }

            app(PostExOrderService::class)->createShipment($order->fresh());
        } catch (Exception $exception) {
            Log::warning('PostEx auto-book failed for order ' . $order->id . ': ' . $exception->getMessage());
        }
    }

    /**
     * @throws Exception
     */
    public function changePaymentStatus(Order $order, PaymentStatusRequest $request, $auth = false): Order|array
    {
        try {
            $wasPaid = (int) $order->payment_status === PaymentStatus::PAID;
            $nextPaid = (int) $request->payment_status === PaymentStatus::PAID;

            if ($auth) {
                if ($order->user_id == Auth::user()->id) {
                    $order->payment_status = $request->payment_status;
                    $order->save();
                } else {
                    return [];
                }
            } else {
                $order->payment_status = $request->payment_status;
                $order->save();
            }

            // Admin/manual mark-paid → fire Purchase once (outbox idempotent).
            if (!$wasPaid && $nextPaid && !$auth) {
                $this->dispatchPaidPurchaseEvent((int) $order->id);
            }

            return $order;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * Mark order Paid from an external system (e.g. PostEx settlement sync).
     * Fires the same Purchase CAPI path as admin mark-paid.
     */
    public function applyExternalPaid(Order $order): Order
    {
        if ((int) $order->payment_status === PaymentStatus::PAID) {
            return $order;
        }

        $order->payment_status = PaymentStatus::PAID;
        $order->save();
        $this->dispatchPaidPurchaseEvent((int) $order->id);

        return $order->fresh() ?? $order;
    }

    protected function dispatchPaidPurchaseEvent(int $orderId): void
    {
        $send = function () use ($orderId) {
            try {
                $paidOrder = Order::with(['user', 'orderProducts', 'shippingAddress'])->find($orderId);
                if ($paidOrder) {
                    app(FbCapiService::class)->sendPurchaseEvent($paidOrder, [
                        'fbp' => $paidOrder->meta_fbp,
                        'fbc' => $paidOrder->meta_fbc,
                    ], 'website');
                }
            } catch (\Exception $e) {
                Log::error('FB CAPI external-paid Purchase Error: ' . $e->getMessage());
            }
        };

        // Shared hosting often skips afterResponse; sync queue → run inline.
        if (config('queue.default') === 'sync') {
            $send();
        } else {
            dispatch($send);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(Order $order): void
    {
        try {
            DB::transaction(function () use ($order) {
                if ($order?->orderProducts) {
                    $stockIds = $order?->orderProducts->pluck('id');
                    if (!blank($stockIds)) {
                        StockTax::whereIn('stock_id', $stockIds)->delete();
                    }
                    $order?->orderProducts()->delete();
                }
                $order->transaction()?->delete();
                $order->address()?->delete();
                $order->outletAddress()?->delete();
                $order->orderCoupon()?->delete();
                CapturePaymentNotification::where('order_id', $order->id)->delete();
                if (Schema::hasTable('swich_payin_transactions')) {
                    SwichPayinTransaction::where('order_id', $order->id)->delete();
                }
                $order->delete();
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function salesReportOverview(Request $request)
    {
        try {
            $requests    = $request->all();
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_by') ?? 'desc';

            $orders = Order::with('transaction', 'orderProducts')->where(function ($query) use ($requests) {
                if (!empty($requests['from_date']) && !empty($requests['to_date'])) {
                    $first_date = Date('Y-m-d', strtotime($requests['from_date']));
                    $last_date  = Date('Y-m-d', strtotime($requests['to_date']));
                    $query->whereDate('order_datetime', '>=', $first_date)->whereDate(
                        'order_datetime',
                        '<=',
                        $last_date
                    );
                }
                foreach ($requests as $key => $request) {
                    if ($request !== null && $request !== '') {
                        if (in_array($key, $this->orderFilter)) {
                            if ($key === "status") {
                                $query->where($key, (int)$request);
                            } else if ($key === 'payment_method' && (int)$request < 0) {
                                $query->where('pos_payment_method', abs($request));
                            } else if ($key === 'source') {
                                $query->where($key, $request);
                            } else {
                                $query->where($key, 'like', '%' . $request . '%');
                            }
                        }

                        if (in_array($key, $this->exceptFilter)) {
                            $explodes = explode('|', $request);
                            if (is_array($explodes)) {
                                foreach ($explodes as $explode) {
                                    $query->where('order_type', '!=', $explode);
                                }
                            }
                        }
                    }
                }
            })->orderBy($orderColumn, $orderType)->get();
            $salesReportArray = [];

            $salesReportArray['total_orders'] = $orders->count();
            $salesReportArray['total_earnings'] = AppLibrary::currencyAmountFormat($orders->sum('total'));
            $salesReportArray['total_discounts'] = AppLibrary::currencyAmountFormat($orders->sum('discount'));
            $salesReportArray['total_shipping_charges'] = AppLibrary::currencyAmountFormat($orders->sum('shipping_charge'));

            // Profitability: COGS from products.buying_price × |line qty| (current catalog cost).
            $orderIds = $orders->pluck('id')->all();
            $cogs = 0.0;
            $lineRevenue = 0.0;
            if ($orderIds !== []) {
                $lines = Stock::query()
                    ->where('model_type', Order::class)
                    ->whereIn('model_id', $orderIds)
                    ->where('status', Status::ACTIVE)
                    ->get(['product_id', 'price', 'quantity', 'total']);

                $buyingByProduct = Product::query()
                    ->whereIn('id', $lines->pluck('product_id')->unique()->filter()->all())
                    ->pluck('buying_price', 'id');

                foreach ($lines as $line) {
                    $qty = abs((int) $line->quantity);
                    $unitBuy = (float) ($buyingByProduct[$line->product_id] ?? 0);
                    $cogs += $unitBuy * $qty;
                    $lineRevenue += (float) ($line->total ?: ((float) $line->price * $qty));
                }
            }

            $grossSales = (float) $orders->sum('total');
            $estimatedProfit = $grossSales - $cogs;
            $marginPct = $grossSales > 0 ? round(($estimatedProfit / $grossSales) * 100, 2) : null;

            $salesReportArray['estimated_cogs'] = AppLibrary::currencyAmountFormat($cogs);
            $salesReportArray['estimated_cogs_raw'] = round($cogs, 2);
            $salesReportArray['estimated_profit'] = AppLibrary::currencyAmountFormat($estimatedProfit);
            $salesReportArray['estimated_profit_raw'] = round($estimatedProfit, 2);
            $salesReportArray['estimated_margin_pct'] = $marginPct;
            $salesReportArray['line_revenue_raw'] = round($lineRevenue, 2);
            $salesReportArray['profit_note'] = 'COGS uses current product buying_price (not historical purchase cost).';

            return $salesReportArray;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }
}
