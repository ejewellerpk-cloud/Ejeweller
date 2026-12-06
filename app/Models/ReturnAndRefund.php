<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class ReturnAndRefund extends Model implements HasMedia
{
    use InteractsWithMedia;
    protected $table = "return_and_refunds";
    protected $fillable = [
        'return_reason_id',
        'note',
        'reject_reason',
        'order_id',
        'user_id',
        'order_serial_no',
        'status',
        'source',
        'stock_restored',
        'wallet_credited',
        'fulfilled_at',
    ];
    protected $casts = [
        'id'               => 'integer',
        'return_reason_id' => 'integer',
        'note'             => 'string',
        'reject_reason'    => 'string',
        'order_id'         => 'integer',
        'user_id'          => 'integer',
        'order_serial_no'  => 'string',
        'status'           => 'integer',
        'source'           => 'string',
        'stock_restored'   => 'boolean',
        'wallet_credited'  => 'boolean',
        'fulfilled_at'     => 'datetime',
    ];

    public function getImagesAttribute(): array
    {
        $response = [];
        if (!empty($this->getFirstMediaUrl('return'))) {
            $images = $this->getMedia('return');
            foreach ($images as $image) {
                $response[] = $image->getUrl('thumb') ?: $image->getUrl();
            }
        }
        return $response;
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->width(168)->height(180)->format('webp')->quality(70)->nonOptimized();
    }

    public function returnProducts(): \Illuminate\Database\Eloquent\Relations\hasMany
    {
        return $this->hasMany(ReturnAndRefundProduct::class, 'return_and_refund_id');
    }

    public function order(): \Illuminate\Database\Eloquent\Relations\belongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function returnReason(): \Illuminate\Database\Eloquent\Relations\belongsTo
    {
        return $this->belongsTo(ReturnReason::class, 'return_reason_id');
    }
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
