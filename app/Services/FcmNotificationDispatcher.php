<?php

namespace App\Services;

use App\Jobs\SendFcmNotificationJob;
use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationEvent;
use App\Models\UserFcmToken;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FcmNotificationDispatcher
{
    /**
     * Async path for order/checkout events — never blocks the HTTP response when possible.
     *
     * @param  array<int, string>  $tokens
     */
    public function dispatchAsync(
        object $payload,
        array $tokens,
        string $topicName,
        string $type,
        string $triggerSource,
        ?string $idempotencyKey = null,
        array $context = []
    ): NotificationEvent {
        $event = $this->createEvent($payload, $tokens, $topicName, $type, $triggerSource, $idempotencyKey, $context);
        if ($event->status !== 'pending') {
            return $event; // idempotent hit
        }

        $jobPayload = $this->jobPayload($event, $payload, $tokens, $topicName, $context);
        $connection = (string) config('fcm.queue_connection', config('queue.default'));
        $queue      = (string) config('fcm.queue_name', 'notifications');

        $event->update(['queued_at' => now()]);

        if ($connection !== 'sync') {
            SendFcmNotificationJob::dispatch($jobPayload)
                ->onConnection($connection)
                ->onQueue($queue);
        } else {
            // Shared hosting: defer past response; durable row already exists for ops visibility.
            // WARNING: FastCGI may skip afterResponse — prefer database queue on cPanel.
            dispatch(function () use ($jobPayload) {
                try {
                    (new SendFcmNotificationJob($jobPayload))->handle(app(FirebaseService::class));
                } catch (\Throwable $e) {
                    Log::warning('fcm.after_response.failed', ['message' => $e->getMessage()]);
                }
            })->afterResponse();
        }

        return $event->fresh();
    }

    /**
     * Sync path for admin promotion/test — returns FCM acceptance stats immediately.
     *
     * @param  array<int, string>  $tokens
     */
    public function dispatchSync(
        object $payload,
        array $tokens,
        string $topicName,
        string $type,
        string $triggerSource,
        ?string $idempotencyKey = null,
        array $context = []
    ): array|string {
        $event = $this->createEvent($payload, $tokens, $topicName, $type, $triggerSource, $idempotencyKey, $context);
        $event->update([
            'queued_at' => $event->queued_at ?? now(),
        ]);
        $jobPayload = $this->jobPayload($event, $payload, $tokens, $topicName, $context);

        return (new SendFcmNotificationJob($jobPayload))->handle(app(FirebaseService::class));
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function createEvent(
        object $payload,
        array $tokens,
        string $topicName,
        string $type,
        string $triggerSource,
        ?string $idempotencyKey,
        array $context
    ): NotificationEvent {
        $tokens = array_values(array_unique(array_filter(array_map(
            static fn ($t) => is_string($t) ? trim($t) : '',
            $tokens
        ))));

        if ($idempotencyKey) {
            $existing = NotificationEvent::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                Log::info('fcm.dispatch.idempotent_skip', [
                    'idempotency_key' => $idempotencyKey,
                    'event_id'        => $existing->id,
                ]);

                return $existing;
            }
        }

        $event = NotificationEvent::create([
            'uuid'            => (string) Str::uuid(),
            'type'            => $type,
            'trigger_source'  => $triggerSource,
            'idempotency_key' => $idempotencyKey,
            'topic_name'      => $topicName,
            'title'           => (string) ($payload->title ?? ''),
            'body'            => (string) ($payload->description ?? ''),
            'order_id'        => $payload->order_id ?? ($context['order_id'] ?? null),
            'payload'         => [
                'image' => $payload->image ?? null,
                'url'   => $payload->url ?? null,
            ],
            'token_count'     => count($tokens),
            'status'          => 'pending',
        ]);

        $tokenMeta = $this->buildTokenMeta($tokens);
        foreach ($tokens as $token) {
            $meta = $tokenMeta[$token] ?? [];
            NotificationDeliveryAttempt::create([
                'notification_event_id' => $event->id,
                'user_id'               => $meta['user_id'] ?? null,
                'user_fcm_token_id'     => $meta['token_id'] ?? null,
                'token_masked'          => FcmTokenMask::mask($token),
                'attempt_number'        => 1,
                'status'                => 'pending',
            ]);
        }

        return $event;
    }

    private function jobPayload(
        NotificationEvent $event,
        object $payload,
        array $tokens,
        string $topicName,
        array $context
    ): array {
        $tokens = array_values(array_unique(array_filter($tokens)));

        return [
            'event_id'    => $event->id,
            'event_uuid'  => $event->uuid,
            'title'       => (string) ($payload->title ?? ''),
            'description' => (string) ($payload->description ?? ''),
            'image'       => $payload->image ?? null,
            'order_id'    => $payload->order_id ?? ($context['order_id'] ?? null),
            'url'         => $payload->url ?? ($context['url'] ?? null),
            'tokens'      => $tokens,
            'topic_name'  => $topicName,
            'audience'    => $context['audience'] ?? 'customer',
            'token_meta'  => $this->buildTokenMeta($tokens),
        ];
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<string, array{user_id:?int,token_id:?int}>
     */
    public function buildTokenMeta(array $tokens): array
    {
        $meta = [];
        if (blank($tokens)) {
            return $meta;
        }

        $rows = UserFcmToken::query()
            ->whereIn('token', $tokens)
            ->get(['id', 'user_id', 'token']);

        foreach ($rows as $row) {
            $meta[$row->token] = [
                'user_id'  => (int) $row->user_id,
                'token_id' => (int) $row->id,
            ];
        }

        return $meta;
    }
}
