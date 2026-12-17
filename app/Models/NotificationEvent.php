<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationEvent extends Model
{
    protected $fillable = [
        'uuid',
        'type',
        'trigger_source',
        'idempotency_key',
        'topic_name',
        'title',
        'body',
        'order_id',
        'payload',
        'token_count',
        'accepted_count',
        'failed_count',
        'deactivated_count',
        'status',
        'finished_at',
    ];

    protected $casts = [
        'payload'     => 'array',
        'finished_at' => 'datetime',
    ];

    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationDeliveryAttempt::class);
    }
}
