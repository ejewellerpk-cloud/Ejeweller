<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingAdVerdict extends Model
{
    protected $table = 'marketing_ad_verdicts';

    public const STATUS_TESTING = 'testing';
    public const STATUS_WINNER = 'winner';
    public const STATUS_AVERAGE = 'average';
    public const STATUS_LOSER = 'loser';
    public const STATUS_FATIGUED = 'fatigued';

    public const REC_PAUSE = 'pause';
    public const REC_SCALE = 'scale';
    public const REC_REFRESH = 'refresh';
    public const REC_KEEP = 'keep';

    protected $fillable = [
        'meta_ad_id',
        'meta_ad_name',
        'meta_adset_id',
        'meta_campaign_id',
        'marketing_campaign_id',
        'marketing_campaign_adset_id',
        'window',
        'status',
        'confidence',
        'spend',
        'impressions',
        'clicks',
        'purchases',
        'purchase_value',
        'meta_roas',
        'meta_cpa',
        'store_roas',
        'ctr',
        'frequency',
        'account_median_roas',
        'reasons',
        'scores',
        'recommendation',
        'recommendation_status',
        'synced_at',
        'computed_at',
    ];

    protected $casts = [
        'confidence' => 'decimal:4',
        'spend' => 'decimal:4',
        'impressions' => 'integer',
        'clicks' => 'integer',
        'purchases' => 'integer',
        'purchase_value' => 'decimal:4',
        'meta_roas' => 'decimal:4',
        'meta_cpa' => 'decimal:4',
        'store_roas' => 'decimal:4',
        'ctr' => 'decimal:6',
        'frequency' => 'decimal:4',
        'account_median_roas' => 'decimal:4',
        'reasons' => 'array',
        'scores' => 'array',
        'synced_at' => 'datetime',
        'computed_at' => 'datetime',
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
