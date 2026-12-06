<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingAdInsightDaily extends Model
{
    protected $table = 'marketing_ad_insight_dailies';

    protected $fillable = [
        'meta_ad_account_id',
        'meta_ad_id',
        'meta_ad_name',
        'meta_adset_id',
        'meta_campaign_id',
        'meta_creative_id',
        'marketing_campaign_id',
        'marketing_campaign_adset_id',
        'insight_date',
        'spend',
        'impressions',
        'reach',
        'frequency',
        'clicks',
        'inline_link_clicks',
        'ctr',
        'cpc',
        'cpm',
        'purchases',
        'purchase_value',
        'meta_roas',
        'meta_cpa',
        'store_orders',
        'store_revenue',
        'store_roas',
        'currency',
        'sync_batch',
        'synced_at',
    ];

    protected $casts = [
        'insight_date' => 'date',
        'spend' => 'decimal:4',
        'frequency' => 'decimal:4',
        'ctr' => 'decimal:6',
        'cpc' => 'decimal:4',
        'cpm' => 'decimal:4',
        'purchase_value' => 'decimal:4',
        'meta_roas' => 'decimal:4',
        'meta_cpa' => 'decimal:4',
        'store_revenue' => 'decimal:4',
        'store_roas' => 'decimal:4',
        'impressions' => 'integer',
        'reach' => 'integer',
        'clicks' => 'integer',
        'inline_link_clicks' => 'integer',
        'purchases' => 'integer',
        'store_orders' => 'integer',
        'synced_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    public function adset(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaignAdset::class, 'marketing_campaign_adset_id');
    }
}
