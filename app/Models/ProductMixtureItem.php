<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductMixtureItem extends Model
{
    protected $table = 'product_mixture_items';

    protected $fillable = [
        'product_mixture_id',
        'product_id',
        'quantity',
        'sort_order',
    ];

    protected $casts = [
        'quantity'   => 'int',
        'sort_order' => 'int',
    ];

    public function mixture(): BelongsTo
    {
        return $this->belongsTo(ProductMixture::class, 'product_mixture_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
