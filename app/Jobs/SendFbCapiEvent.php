<?php

namespace App\Jobs;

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

    protected $eventName;
    protected $eventData;
    protected $userData;
    protected $customData;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($eventName, $eventData, $userData, $customData)
    {
        $this->eventName = $eventName;
        $this->eventData = $eventData;
        $this->userData = $userData;
        $this->customData = $customData;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $settings = \Dipokhalder\Settings\Facades\Settings::group('site')->all();
        
        $pixelId = $settings['site_facebook_pixel_id'] ?? null;
        $token = $settings['site_facebook_capi_token'] ?? null;
        $status = $settings['site_facebook_capi_status'] ?? \App\Enums\Activity::DISABLE;

        if ($status != \App\Enums\Activity::ENABLE || empty($pixelId) || empty($token)) {
            return;
        }

        // Drop empty user_data keys so Meta does not reject the payload.
        $userData = array_filter(
            is_array($this->userData) ? $this->userData : [],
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
                ]
            ]
        ];

        if (isset($this->eventData['event_id'])) {
            $payload['data'][0]['event_id'] = $this->eventData['event_id'];
        }
        if (isset($this->eventData['event_source_url'])) {
            $payload['data'][0]['event_source_url'] = $this->eventData['event_source_url'];
        }

        $testCode = $settings['site_facebook_capi_test_code'] ?? null;
        if (!empty($testCode)) {
            $payload['test_event_code'] = $testCode;
        }

        try {
            $response = Http::asJson()->post(
                "https://graph.facebook.com/v19.0/{$pixelId}/events?access_token={$token}",
                $payload
            );

            if (!$response->successful()) {
                Log::error('FB CAPI Error', [
                    'event' => $this->eventName,
                    'event_id' => $this->eventData['event_id'] ?? null,
                    'response' => $response->json(),
                ]);
            }
        } catch (\Exception $e) {
            Log::error('FB CAPI Exception', ['message' => $e->getMessage()]);
        }
    }
}
