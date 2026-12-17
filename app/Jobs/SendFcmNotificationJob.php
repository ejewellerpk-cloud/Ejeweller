<?php

namespace App\Jobs;

use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationEvent;
use App\Services\FirebaseService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendFcmNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public function __construct(public array $payload)
    {
        $this->tries = max(1, (int) config('fcm.max_retries', 3) + 1);
        $this->onConnection((string) config('fcm.queue_connection', config('queue.default')));
        $this->onQueue((string) config('fcm.queue_name', 'notifications'));
    }

    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function handle(FirebaseService $firebase): array|string
    {
        $event = null;
        if (!empty($this->payload['event_id'])) {
            $event = NotificationEvent::find($this->payload['event_id']);
            if ($event && in_array($event->status, ['accepted', 'partial', 'failed', 'completed'], true)) {
                // Already finished (idempotent job re-run).
                return [
                    'tokens'    => $event->token_count,
                    'accepted'  => $event->accepted_count,
                    'sent'      => $event->accepted_count,
                    'failed'    => $event->failed_count,
                    'deactivated' => $event->deactivated_count,
                ];
            }
            if ($event) {
                $event->update([
                    'status'             => 'sending',
                    'worker_started_at'  => $event->worker_started_at ?? now(),
                ]);
            }
        }

        $data = (object) [
            'title'       => $this->payload['title'] ?? '',
            'description' => $this->payload['description'] ?? '',
            'image'       => $this->payload['image'] ?? null,
            'order_id'    => $this->payload['order_id'] ?? null,
            'url'         => $this->payload['url'] ?? null,
        ];

        $context = [
            'event_uuid' => $this->payload['event_uuid'] ?? $event?->uuid,
            'order_id'   => $this->payload['order_id'] ?? null,
            'audience'   => $this->payload['audience'] ?? 'customer',
            'url'        => $this->payload['url'] ?? null,
            'token_meta' => $this->payload['token_meta'] ?? [],
        ];

        $result = $firebase->sendNotification(
            $data,
            $this->payload['tokens'] ?? [],
            (string) ($this->payload['topic_name'] ?? 'notification'),
            $context
        );

        if (is_string($result)) {
            if ($event) {
                $event->update([
                    'status'      => 'failed',
                    'finished_at' => now(),
                ]);
                NotificationDeliveryAttempt::where('notification_event_id', $event->id)
                    ->where('status', 'pending')
                    ->update([
                        'status'         => 'failed',
                        'error_message'  => mb_substr($result, 0, 500),
                        'attempted_at'   => now(),
                        'attempt_number' => $this->attempts(),
                    ]);
            }

            $transient = app(FirebaseService::class)->classifyTokenError($result) === 'transient';
            if ($transient && $this->attempts() < $this->tries) {
                throw new \RuntimeException('Transient FCM failure: ' . $result);
            }

            return $result;
        }

        $this->persistAttemptResults($event, $result);

        $hasTransient = collect($result['per_token'] ?? [])->contains(
            fn ($row) => ($row['status'] ?? '') === 'transient_failure'
        );

        if ($hasTransient && ($result['accepted'] ?? 0) < 1 && $this->attempts() < $this->tries) {
            throw new \RuntimeException('Transient FCM token failures; retrying job');
        }

        return $result;
    }

    private function persistAttemptResults(?NotificationEvent $event, array $result): void
    {
        if (!$event) {
            return;
        }

        $accepted = (int) ($result['accepted'] ?? 0);
        $failed   = (int) ($result['failed'] ?? 0);
        $deactivated = (int) ($result['deactivated'] ?? 0);

        $status = 'completed';
        if ($accepted > 0 && $failed > 0) {
            $status = 'partial';
        } elseif ($accepted < 1) {
            $status = 'failed';
        } elseif ($failed < 1) {
            $status = 'accepted';
        }

        $now = now();
        $event->update([
            'accepted_count'    => $accepted,
            'failed_count'      => $failed,
            'deactivated_count' => $deactivated,
            'status'            => $status,
            'fcm_accepted_at'   => $accepted > 0 ? ($event->fcm_accepted_at ?? $now) : $event->fcm_accepted_at,
            'finished_at'       => $now,
        ]);

        $attempts = NotificationDeliveryAttempt::where('notification_event_id', $event->id)
            ->orderBy('id')
            ->get();

        foreach ($result['per_token'] ?? [] as $index => $row) {
            $attempt = $attempts[$index] ?? null;
            if (!$attempt) {
                continue;
            }

            $isAccepted = ($row['status'] ?? '') === 'accepted';
            $attempt->update([
                'attempt_number'   => $this->job ? $this->attempts() : 1,
                'fcm_message_name' => $row['fcm_name'] ?? null,
                'http_status'      => $row['http_status'] ?? null,
                'error_code'       => $row['error_code'] ?? null,
                'error_message'    => $row['error_message'] ?? null,
                'status'           => $isAccepted ? 'accepted' : ($row['status'] ?? 'failed'),
                'attempted_at'     => $now,
                'fcm_accepted_at'  => $isAccepted ? ($attempt->fcm_accepted_at ?? $now) : $attempt->fcm_accepted_at,
                'user_id'          => $row['user_id'] ?? $attempt->user_id,
                'user_fcm_token_id'=> $row['user_fcm_token_id'] ?? $attempt->user_fcm_token_id,
            ]);
        }

        Log::info('fcm.job.persisted', [
            'event_id' => $event->id,
            'status'   => $status,
            'accepted' => $accepted,
            'failed'   => $failed,
        ]);
    }
}
