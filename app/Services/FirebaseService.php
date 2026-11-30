<?php

namespace App\Services;


use Exception;
use GuzzleHttp\Client;
use App\Models\NotificationSetting;
use Illuminate\Support\Facades\Log;
use Dipokhalder\Settings\Facades\Settings;
use Google\Auth\Credentials\ServiceAccountCredentials;

class FirebaseService
{
    public $filePath;

    public function sendNotification($data, $fcmTokens, $topicName): array|string
    {
        $result = [
            'tokens'  => 0,
            'sent'    => 0,
            'failed'  => 0,
            'errors'  => [],
        ];

        try {
            $notification = Settings::group('notification')->all();
            $iconUrl      = $this->resolveNotificationIconUrl($data->image ?? null);

            $url = 'https://fcm.googleapis.com/v1/projects/' . $notification['notification_fcm_project_id'] . '/messages:send';
            $accessToken = $this->getAccessToken();

            // Deduplicate tokens so the same device never gets two identical pushes.
            $fcmTokens = array_values(array_unique(array_filter(array_map(
                static fn ($token) => is_string($token) ? trim($token) : '',
                is_array($fcmTokens) ? $fcmTokens : []
            ))));

            $result['tokens'] = count($fcmTokens);

            $client  = new Client();
            $headers = [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type'  => 'application/json',
            ];
            foreach ($fcmTokens as $fcmToken) {

                // Data-only payload (README pattern): SW / onMessage own the tray UI.
                // Avoid top-level `notification` to prevent duplicate browser toasts.
                $payload = [
                    'message' => [
                        'token' => $fcmToken,
                        'data'  => [
                            'title'     => (string) $data->title,
                            'body'      => (string) $data->description,
                            'sound'     => 'default',
                            'image'     => (string) ($data->image ?? ''),
                            'icon'      => (string) $iconUrl,
                            'topicName' => (string) $topicName,
                        ],
                        'android' => [
                            'priority'     => 'high',
                            'notification' => [
                                'title' => (string) $data->title,
                                'body'  => (string) $data->description,
                                'image' => $data->image ?? null,
                                'sound' => 'default',
                            ],
                        ],
                        'webpush' => [
                            'headers' => [
                                'Urgency' => 'high',
                            ],
                            'fcm_options' => [
                                'link' => rtrim((string) config('app.url'), '/') . '/',
                            ],
                        ],
                    ],
                ];

                try {
                    $client->post($url, [
                        'headers' => $headers,
                        'body'    => json_encode($payload),
                        'timeout' => 8,
                    ]);
                    $result['sent']++;
                } catch (\Throwable $th) {
                    $result['failed']++;
                    $message = $th->getMessage();
                    if (count($result['errors']) < 5) {
                        $result['errors'][] = $message;
                    }
                    if (str_contains($message, 'NOT_FOUND') || str_contains($message, 'Unregistered') || str_contains($message, 'invalid-argument')) {
                        app(UserFcmTokenService::class)->deactivateByToken($fcmToken);
                    }
                    Log::info($message);
                }
            }

            return $result;
        } catch (Exception $e) {
            Log::info($e->getMessage());
            return $e->getMessage();
        }
    }

    private function resolveNotificationIconUrl(?string $image = null): string
    {
        if (!blank($image) && filter_var($image, FILTER_VALIDATE_URL)) {
            return $image;
        }

        try {
            $favicon = \App\Models\ThemeSetting::where('key', 'theme_favicon_logo')->first();
            $url     = $favicon?->faviconLogo ?? null;
            if (!blank($url) && is_string($url)) {
                return str_starts_with($url, 'http') ? $url : url($url);
            }
        } catch (\Throwable) {
            // fall through to default asset
        }

        return url('/images/required/theme-favicon-logo.png');
    }

    function getAccessToken()
    {

        $keyFilePath = NotificationSetting::where(['key' => 'notification_fcm_json_file'])->first()->file;
        $parsed_url = parse_url($keyFilePath);

        if (isset($parsed_url['path'])) {
            $relative_path = preg_replace('#^/?storage/#', '', ltrim($parsed_url['path'], '/'));
            $candidates = [
                public_path('storage/' . $relative_path),
                storage_path('app/public/' . $relative_path),
            ];
            $this->filePath = $candidates[0];
            foreach ($candidates as $candidate) {
                if (file_exists($candidate)) {
                    $this->filePath = $candidate;
                    break;
                }
            }
        } else {
            throw new Exception('No file found in the URL');
        }

        $SCOPES = ['https://www.googleapis.com/auth/cloud-platform'];

        if (!file_exists($this->filePath)) {
            throw new Exception('Service account key file not found');
        }

        $credentials = new ServiceAccountCredentials($SCOPES, $this->filePath);
        $token = $credentials->fetchAuthToken();

        if (isset($token['access_token'])) {
            return $token['access_token'];
        } else {
            throw new Exception('Failed to fetch access token');
        }
    }
}
