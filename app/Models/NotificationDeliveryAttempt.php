<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDeliveryAttempt extends Model
{
    protected $fillable = [
        'notification_event_id',
        'user_id',
        'user_fcm_token_id',
        'token_masked',
        'attempt_number',
        'fcm_message_name',
        'http_status',
        'error_code',
        'error_message',
        'status',
        'attempted_at',
        'fcm_accepted_at',
        'device_received_at',
        'client_displayed_at',
        'client_clicked_at',
    ];

    protected $casts = [
        'attempted_at'         => 'datetime',
        'fcm_accepted_at'      => 'datetime',
        'device_received_at'   => 'datetime',
        'client_displayed_at'  => 'datetime',
        'client_clicked_at'    => 'datetime',
    ];

    /** Alias for reporting: notification_clicked_at === client_clicked_at */
    public function getNotificationClickedAtAttribute()
    {
        return $this->client_clicked_at;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(NotificationEvent::class, 'notification_event_id');
    }
}
