<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class StockAdjustment extends Model
{
    protected $table = 'stock_adjustments';

    protected $fillable = [
        'user_id',
        'reference_no',
        'note',
    ];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'reference_no' => 'string',
        'note' => 'string',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stocks(): MorphMany
    {
        return $this->morphMany(Stock::class, 'model');
    }
};
