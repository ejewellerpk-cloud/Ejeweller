<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushAckController extends Controller
{
    /**
     * Client acknowledgment that a notification was displayed or clicked.
     * Ownership: attempt must belong to the authenticated user (or event uuid + masked match).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event_uuid'      => ['nullable', 'uuid'],
            'notification_id' => ['nullable', 'string', 'max:120'],
            'action'          => ['required', 'in:displayed,clicked'],
            'attempt_id'      => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $attempt = null;

        if (!empty($data['attempt_id'])) {
            $attempt = NotificationDeliveryAttempt::where('id', (int) $data['attempt_id'])
                ->where('user_id', $user->id)
                ->first();
        }

        if (!$attempt && !empty($data['event_uuid'])) {
            $event = NotificationEvent::where('uuid', $data['event_uuid'])->first();
            if ($event) {
                $attempt = NotificationDeliveryAttempt::where('notification_event_id', $event->id)
                    ->where('user_id', $user->id)
                    ->orderByDesc('id')
                    ->first();
            }
        }

        if (!$attempt) {
            return response()->json(['status' => false, 'message' => 'Delivery attempt not found for this user.'], 404);
        }

        if ($data['action'] === 'displayed' && !$attempt->client_displayed_at) {
            $now = now();
            $attempt->update([
                'client_displayed_at' => $now,
                'device_received_at'  => $attempt->device_received_at ?: $now,
            ]);
        }

        if ($data['action'] === 'clicked' && !$attempt->client_clicked_at) {
            $now = now();
            $attempt->update([
                'client_clicked_at'   => $now,
                'client_displayed_at' => $attempt->client_displayed_at ?: $now,
                'device_received_at'  => $attempt->device_received_at ?: $now,
            ]);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Acknowledged',
            'data'    => [
                'attempt_id' => $attempt->id,
                'action'     => $data['action'],
                'note'       => 'Client ack confirms display/click on this device; FCM acceptance is separate.',
            ],
        ]);
    }
}
