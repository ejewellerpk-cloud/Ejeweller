<?php

namespace App\Jobs;

use App\Models\MetaCapiEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendFbCapiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int */
    public $tries = 5;

    /** @var array<int, int> */
    public $backoff = [30, 60, 120, 300];

    protected string $eventName;
    protected array $eventData;
    protected array $userData;
    protected $customData;
    protected ?int $outboxId;

    public function __construct($eventName, $eventData, $userData, $customData, $outboxId = null)
    {
        $this->eventName = (string) $eventName;
        $this->eventData = is_array($eventData) ? $eventData : [];
        $this->userData = is_array($userData) ? $userData : [];
        $this->customData = $customData;
        $this->outboxId = $outboxId !== null ? (int) $outboxId : null;
    }

    public function handle(): void
    {
        $settings = \Dipokhalder\Settings\Facades\Settings::group('site')->all();

        $pixelId = $settings['site_facebook_pixel_id'] ?? null;
        $token = $settings['site_facebook_capi_token'] ?? null;
        $status = $settings['site_facebook_capi_status'] ?? \App\Enums\Activity::DISABLE;

        // Load outbox first so skipped/failed attempts are never left as silent "pending".
        $outbox = null;
        if ($this->outboxId) {
            $outbox = MetaCapiEvent::query()->find($this->outboxId);
            if ($outbox && $outbox->isDelivered()) {
                return;
            }
            if ($outbox) {
                $outbox->status = MetaCapiEvent::STATUS_PROCESSING;
                $outbox->attempts = (int) $outbox->attempts + 1;
                $outbox->save();

                // Prefer stored payload for Purchase retries (stable event_id).
                $payloadStored = $outbox->payload ?: [];
                if (!empty($payloadStored['event_name'])) {
                    $this->eventName = $payloadStored['event_name'];
                }
                if (!empty($payloadStored['event_data']) && is_array($payloadStored['event_data'])) {
                    $this->eventData = $payloadStored['event_data'];
                }
                if (!empty($payloadStored['user_data']) && is_array($payloadStored['user_data'])) {
                    $this->userData = $payloadStored['user_data'];
                }
                if (array_key_exists('custom_data', $payloadStored)) {
                    $this->customData = $payloadStored['custom_data'];
                }
            }
        }

        if ($status != \App\Enums\Activity::ENABLE || empty($pixelId) || empty($token)) {
            if ($outbox) {
                $reason = $status != \App\Enums\Activity::ENABLE
                    ? 'CAPI disabled in settings'
                    : (empty($pixelId) ? 'Missing pixel id' : 'Missing CAPI token');
                $outbox->status = MetaCapiEvent::STATUS_FAILED;
                $outbox->last_error = $reason;
                $outbox->save();
            }
            return;
        }

        $userData = array_filter(
            $this->userData,
            static fn ($v) => $v !== null && $v !== ''
        );

        $actionSource = $this->eventData['action_source'] ?? 'website';

        $payload = [
            'data' => [
                [
                    'event_name' => $this->eventName,
                    'event_time' => time(),
                    'action_source' => $actionSource,
                    'user_data' => $userData,
                    'custom_data' => $this->customData ?: new \stdClass(),
                ],
            ],
        ];

        if (!empty($this->eventData['event_id'])) {
            $payload['data'][0]['event_id'] = $this->eventData['event_id'];
        }
        if (!empty($this->eventData['event_source_url'])) {
            $payload['data'][0]['event_source_url'] = $this->eventData['event_source_url'];
        }

        $testCode = $settings['site_facebook_capi_test_code'] ?? null;
        if (!empty($testCode)) {
            $payload['test_event_code'] = $testCode;
        }

        try {
            $response = Http::asJson()
                ->timeout(12)
                ->connectTimeout(5)
                ->post("https://graph.facebook.com/v19.0/{$pixelId}/events?access_token={$token}", $payload);

            $statusCode = $response->status();
            $body = $response->json();

            if ($response->successful()) {
                if ($outbox) {
                    $outbox->status = MetaCapiEvent::STATUS_DELIVERED;
                    $outbox->delivered_at = now();
                    $outbox->last_error = null;
                    $outbox->save();
                }
                return;
            }

            $safeError = [
                'event' => $this->eventName,
                'event_id' => $this->eventData['event_id'] ?? null,
                'http_status' => $statusCode,
                'error_message' => is_array($body) ? ($body['error']['message'] ?? null) : null,
                'error_code' => is_array($body) ? ($body['error']['code'] ?? null) : null,
            ];
            Log::error('FB CAPI Error', $safeError);

            $permanent = in_array($statusCode, [400, 401, 403], true);
            if ($outbox) {
                $outbox->last_error = substr(($safeError['error_message'] ?: 'HTTP ' . $statusCode), 0, 500);
                $outbox->status = $permanent
                    ? MetaCapiEvent::STATUS_FAILED
                    : MetaCapiEvent::STATUS_PENDING;
                $outbox->save();
            }

            if ($permanent) {
                return;
            }

            // Retryable: 429 / 5xx / other
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        } catch (\Throwable $e) {
            Log::error('FB CAPI Exception', [
                'event' => $this->eventName,
                'event_id' => $this->eventData['event_id'] ?? null,
                'message' => $e->getMessage(),
            ]);
            if ($outbox) {
                $outbox->last_error = substr($e->getMessage(), 0, 500);
                $outbox->status = MetaCapiEvent::STATUS_PENDING;
                $outbox->save();
            }
            throw $e;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        if (!$this->outboxId) {
            return;
        }
        $outbox = MetaCapiEvent::query()->find($this->outboxId);
        if ($outbox && !$outbox->isDelivered()) {
            $outbox->status = MetaCapiEvent::STATUS_FAILED;
            $outbox->last_error = substr($exception?->getMessage() ?: 'job failed', 0, 500);
            $outbox->save();
        }
    }
}
