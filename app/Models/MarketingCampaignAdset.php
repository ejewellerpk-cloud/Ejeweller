<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingCampaignAdset extends Model
{
    protected $table = 'marketing_campaign_adsets';

    protected $fillable = [
        'marketing_campaign_id',
        'product_id',
        'name',
        'external_adset_id',
        'external_ad_id',
        'external_creative_id',
        'status',
        'meta_effective_status',
        'daily_budget',
        'selling_price',
        'discount_percent',
        'effective_price',
        'buying_price',
        'shipping_cost',
        'margin',
        'max_cpa',
        'margin_share_pct',
        'budget_reason',
        'last_error',
        'last_synced_at',
    ];

    protected $casts = [
        'daily_budget' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'effective_price' => 'decimal:2',
        'buying_price' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'margin' => 'decimal:2',
        'max_cpa' => 'decimal:2',
        'margin_share_pct' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isActive(): bool
    {
        return strtoupper((string) $this->status) === 'ACTIVE';
    }
}
