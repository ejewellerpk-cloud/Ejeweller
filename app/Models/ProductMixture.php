<?php

namespace App\Models;

use App\Enums\Status;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductMixture extends Model
{
    use SoftDeletes;

    protected $table = 'product_mixtures';

    protected $fillable = [
        'name',
        'slug',
        'sku',
        'fixed_price',
        'start_at',
        'end_at',
        'status',
        'description',
        'creator_type',
        'creator_id',
        'editor_type',
        'editor_id',
    ];

    protected $casts = [
        'fixed_price' => 'float',
        'start_at'    => 'datetime',
        'end_at'      => 'datetime',
        'status'      => 'int',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ProductMixtureItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', Status::ACTIVE);
    }

    public function scopeCurrentlyLive($query)
    {
        $now = Carbon::now();

        return $query->active()
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            });
    }

    public function isCurrentlyLive(): bool
    {
        if ((int) $this->status !== Status::ACTIVE) {
            return false;
        }
        $now = Carbon::now();
        if ($this->start_at && $this->start_at->gt($now)) {
            return false;
        }
        if ($this->end_at && $this->end_at->lt($now)) {
            return false;
        }

        return true;
    }
}
