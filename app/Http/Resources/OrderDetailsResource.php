<?php

namespace App\Http\Resources;


use App\Libraries\AppLibrary;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderDetailsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $guestPayload = [];
        // Only auto-login freshly created guest customers on order create — never staff,
        // never registered accounts, and never via track-order / unrelated POSTs.
        if (
            $request->isMethod('post')
            && !auth('sanctum')->check()
            && $request->has('guest_info')
            && $request->has('products')
        ) {
            $user = $this->user;
            if (
                $user
                && (int) $user->is_guest === \App\Enums\Ask::YES
                && $user->hasRole(\App\Enums\Role::CUSTOMER)
            ) {
                $token = app(\App\Services\AuthTokenService::class)->issueToken($user, $request);

                // Storefront guests do not need admin menu/permission trees — keep empty
                // shapes so authLogin still works without heavy Menu/Permission services.
                $guestPayload = [
                    'guest_token'             => $token,
                    'guest_user'              => new \App\Http\Resources\UserResource($user),
                    'guest_menu'              => [],
                    'guest_permission'        => [],
                    'guest_defaultPermission' => [],
                    'guest_defaultMenu'       => (object) [],
                ];
            }
        }

        return [
            'id'                             => $this->id,
            'order_serial_no'                => $this->order_serial_no,
            'user_id'                        => $this->user_id,
            "subtotal_currency_price"        => AppLibrary::currencyAmountFormat($this->subtotal),
            "tax_currency_price"             => AppLibrary::currencyAmountFormat($this->tax),
            "discount_currency_price"        => AppLibrary::currencyAmountFormat($this->discount),
            "total_currency_price"           => AppLibrary::currencyAmountFormat($this->total),
            "total_amount_price"             => AppLibrary::flatAmountFormat($this->total),
            "shipping_charge_currency_price" => AppLibrary::currencyAmountFormat($this->shipping_charge),
            'order_type'                     => $this->order_type,
            'order_date'                     => AppLibrary::date($this->order_datetime),
            'order_time'                     => AppLibrary::time($this->order_datetime),
            'order_datetime'                 => AppLibrary::datetime($this->order_datetime),
            'payment_method'                 => $this->payment_method,
            'payment_method_name'            => $this->swichMethodLabel() ?: $this->paymentMethod?->name,
            'payment_method_slug'            => $this->paymentMethod?->slug,
            'payment_status'                 => $this->payment_status,
            'payment_status_label'           => $this->paymentStatusLabel(),
            'swich_payin'                    => $this->swichPayinSummary(),
            'status'                         => $this->status,
            'reason'                         => $this->reason,
            'source'                         => $this->source,
            'note'                           => $this->note,
            'active'                         => (int) $this->active,
            'return_and_refund'              => !$this->returnAndRefund,
            'user'                           => [
                'name'         => $this->shippingAddress ? $this->shippingAddress->full_name : ($this->user ? $this->user->name : ''),
                'email'        => $this->shippingAddress ? $this->shippingAddress->email : ($this->user ? $this->user->email : ''),
                'phone'        => $this->shippingAddress ? $this->shippingAddress->phone : ($this->user ? $this->user->phone : ''),
                'country_code' => $this->cleanDialCode(
                    $this->shippingAddress?->country_code ?? $this->user?->country_code
                ),
                'image'        => $this->user ? $this->user->image : ''
            ],
            'order_address'                  => AddressResource::collection($this->address),
            'outlet_address'                 => new OutletResource($this?->outletAddress),
            'order_products'                 => OrderProductResource::collection($this->orderProducts),
            'products'                       => OrderProductResource::collection($this->orderProducts),
            'order_timeline'                 => AppLibrary::buildOrderTimeline($this->resource),
            'pos_payment_method'             => $this->pos_payment_method,
            'pos_payment_method_name'        => trans("posPaymentMethod." . $this->pos_payment_method),
            'pos_payment_note'               => $this->pos_payment_note,
            "pos_received_amount"            => AppLibrary::flatAmountFormat($this->pos_received_amount),
            "pos_currency_received_amount"   => AppLibrary::currencyAmountFormat($this->pos_received_amount),
            "change_currency_amount"         => AppLibrary::currencyAmountFormat($this->pos_received_amount-$this->total),
            "is_cod"                         => $this->is_cod ?? false,
            'postex_tracking_number'         => $this->postex_tracking_number,
            'postex_status'                  => $this->postex_status,
            'postex_booked_at'               => $this->postex_booked_at ? AppLibrary::datetime($this->postex_booked_at) : null,
        ] + $guestPayload;
    }

    private function cleanDialCode(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, 'null') === 0 || strcasecmp($text, 'undefined') === 0) {
            return '';
        }

        return $text;
    }

    protected function paymentStatusLabel(): string
    {
        if ((int) $this->payment_status === \App\Enums\PaymentStatus::PAID) {
            return 'Paid';
        }

        $record = $this->latestSwichPayin();
        if ($record && !in_array(strtolower((string) $record->status), ['cancelled', 'canceled', 'failed', 'success', 'paid'], true)) {
            return 'Pending payment';
        }

        return 'Unpaid';
    }

    protected function swichPayinSummary(): ?array
    {
        $record = $this->latestSwichPayin();
        if (!$record) {
            return null;
        }

        $inquireAt = data_get($record->payload, 'inquire') ? $record->updated_at : null;

        return [
            'method' => $record->method,
            'method_label' => $this->swichMethodLabel(),
            'status' => $record->status,
            'msisdn' => $record->msisdn,
            'consumer_number' => $record->consumer_number,
            'customer_transaction_id' => $record->customer_transaction_id,
            'swich_order_id' => $record->swich_order_id,
            'swich_transaction_id' => $record->swich_transaction_id,
            'amount' => $record->amount,
            'last_inquired_at' => $inquireAt ? AppLibrary::datetime($inquireAt) : null,
            'updated_at' => AppLibrary::datetime($record->updated_at),
        ];
    }
}
