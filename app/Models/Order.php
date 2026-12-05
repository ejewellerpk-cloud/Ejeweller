<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Order extends Model
{
    use HasFactory;

    protected $table = "orders";
    protected $fillable = [
        'order_serial_no',
        'idempotency_key',
        'user_id',
        'tax',
        'discount',
        'subtotal',
        'total',
        'shipping_charge',
        'order_type',
        'order_datetime',
        'payment_method',
        'payment_status',
        'status',
        'reason',
        'source',
        'pos_payment_method',
        'pos_payment_note',
        'pos_received_amount',
        'note',
        'meta_fbp',
        'meta_fbc',
        'postex_tracking_number',
        'postex_status',
        'postex_booked_at',
        'active'
    ];

    protected $casts = [
        'id'                  => 'integer',
        'order_serial_no'     => 'string',
        'idempotency_key'     => 'string',
        'user_id'             => 'integer',
        'tax'                 => 'decimal:6',
        'discount'            => 'decimal:6',
        'subtotal'            => 'decimal:6',
        'total'               => 'decimal:6',
        'shipping_charge'     => 'decimal:6',
        'order_type'          => 'integer',
        'order_datetime'      => 'datetime',
        'payment_method'      => 'integer',
        'payment_status'      => 'integer',
        'status'              => 'integer',
        'reason'              => 'string',
        'source'              => 'integer',
        'pos_payment_method'  => 'integer',
        'pos_payment_note'    => 'string',
        'pos_received_amount' => 'decimal:6',
        'note'                     => 'string',
        'postex_tracking_number'   => 'string',
        'postex_status'            => 'string',
        'postex_booked_at'         => 'datetime',
        'active'                   => 'integer'
    ];

    public function transaction(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Transaction::class);
    }

    public function orderProducts(): \Illuminate\Database\Eloquent\Relations\morphMany
    {
        return $this->morphMany(Stock::class, 'model');
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function address(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrderAddress::class);
    }

    public function shippingAddress(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderAddress::class)->where('address_type', \App\Enums\AddressType::SHIPPING);
    }

    public function billingAddress(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderAddress::class)->where('address_type', \App\Enums\AddressType::BILLING);
    }

    public function outletAddress(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderOutletAddress::class);
    }

    public function paymentMethod(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_method');
    }

    public function scopePending($query)
    {
        return $query->where('status', OrderStatus::PENDING);
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', OrderStatus::CONFIRMED);
    }

    public function scopeOngoing($query)
    {
        return $query->where('status', OrderStatus::ON_THE_WAY);
    }

    public function scopeDelivered($query)
    {
        return $query->where('status', OrderStatus::DELIVERED);
    }

    public function scopeCanceled($query)
    {
        return $query->where('status', OrderStatus::CANCELED);
    }

    public function scopeRejected($query)
    {
        return $query->where('status', OrderStatus::REJECTED);
    }

    public function returnAndRefund(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ReturnAndRefund::class);
    }

    public function orderCoupon(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderCoupon::class);
    }

    public function swichPayinTransactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SwichPayinTransaction::class);
    }

    public function latestSwichPayin(): ?SwichPayinTransaction
    {
        if ($this->relationLoaded('swichPayinTransactions')) {
            return $this->swichPayinTransactions->sortByDesc('id')->first();
        }

        return $this->swichPayinTransactions()->latest('id')->first();
    }

    public function swichMethodLabel(): ?string
    {
        $record = $this->latestSwichPayin();
        if (!$record) {
            return null;
        }

        return match ($record->method) {
            'jazzcash' => 'JazzCash',
            'easypaisa' => 'EasyPaisa',
            'biller' => '1Bill',
            default => 'Swich',
        };
    }

    /**
     * Stable order number: DDMMYY-###### (always same shape).
     * Old format was date('dmy').$id which jumped length at id 100 (05122699 vs 051226100).
     */
    public static function makeSerialNo(int $orderId, ?\DateTimeInterface $at = null): string
    {
        $stamp = $at ? $at->format('dmy') : date('dmy');

        return $stamp . '-' . str_pad((string) max(0, $orderId), 6, '0', STR_PAD_LEFT);
    }
}
