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
        'queued_at',
        'worker_started_at',
        'fcm_accepted_at',
        'finished_at',
    ];

    protected $casts = [
        'payload'            => 'array',
        'queued_at'          => 'datetime',
        'worker_started_at'  => 'datetime',
        'fcm_accepted_at'    => 'datetime',
        'finished_at'        => 'datetime',
    ];

    /**
     * event_created_at alias — created_at is the event creation timestamp.
     */
    public function getEventCreatedAtAttribute()
    {
        return $this->created_at;
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationDeliveryAttempt::class);
    }
}
