<?php

namespace App\Services;


use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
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
            $projectId    = $notification['notification_fcm_project_id'] ?? null;
            if (blank($projectId)) {
                return 'FCM project id is missing in notification settings.';
            }

            $iconUrl = $this->resolveNotificationIconUrl($data->image ?? null);
            $title   = (string) ($data->title ?? '');
            $body    = (string) ($data->description ?? '');
            $image   = (string) ($data->image ?? '');
            $click   = rtrim((string) config('app.url'), '/') . '/';

            $url         = 'https://fcm.googleapis.com/v1/projects/' . $projectId . '/messages:send';
            $accessToken = $this->getAccessToken();

            // Deduplicate tokens so the same device never gets two identical pushes.
            $fcmTokens = array_values(array_unique(array_filter(array_map(
                static fn ($token) => is_string($token) ? trim($token) : '',
                is_array($fcmTokens) ? $fcmTokens : []
            ))));

            $result['tokens'] = count($fcmTokens);
            if ($result['tokens'] < 1) {
                return 'No FCM tokens provided.';
            }

            $client  = new Client();
            $headers = [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type'  => 'application/json',
            ];

            foreach ($fcmTokens as $fcmToken) {
                // Include both `notification` + `data`:
                // - notification: browser/OS can show tray even if SW is wrong/old
                // - data: foreground onMessage + SW handlers still work
                $payload = [
                    'message' => [
                        'token' => $fcmToken,
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                            'image' => $image !== '' ? $image : null,
                        ],
                        'data'  => [
                            'title'     => $title,
                            'body'      => $body,
                            'sound'     => 'default',
                            'image'     => $image,
                            'icon'      => (string) $iconUrl,
                            'topicName' => (string) $topicName,
                            'url'       => $click,
                        ],
                        'android' => [
                            'priority'     => 'high',
                            'notification' => [
                                'title' => $title,
                                'body'  => $body,
                                'image' => $image !== '' ? $image : null,
                                'sound' => 'default',
                            ],
                        ],
                        'webpush' => [
                            'headers' => [
                                'Urgency' => 'high',
                            ],
                            'notification' => [
                                'title' => $title,
                                'body'  => $body,
                                'icon'  => $iconUrl,
                            ],
                            'fcm_options' => [
                                'link' => $click,
                            ],
                        ],
                    ],
                ];

                // FCM rejects null image fields — strip empties.
                if (empty($payload['message']['notification']['image'])) {
                    unset($payload['message']['notification']['image']);
                }
                if (empty($payload['message']['android']['notification']['image'])) {
                    unset($payload['message']['android']['notification']['image']);
                }

                try {
                    $response = $client->post($url, [
                        'headers' => $headers,
                        'body'    => json_encode($payload),
                        'timeout' => 12,
                    ]);
                    $responseBody = (string) $response->getBody();
                    $decoded      = json_decode($responseBody, true);
                    if (isset($decoded['error'])) {
                        throw new Exception($this->formatFcmError($decoded['error'], $fcmToken));
                    }
                    $result['sent']++;
                } catch (\Throwable $th) {
                    $result['failed']++;
                    $message = $this->extractExceptionMessage($th, $fcmToken);
                    if (count($result['errors']) < 5) {
                        $result['errors'][] = $message;
                    }
                    if (
                        str_contains($message, 'NOT_FOUND')
                        || str_contains($message, 'UNREGISTERED')
                        || str_contains($message, 'Unregistered')
                        || str_contains($message, 'invalid-argument')
                        || str_contains($message, 'INVALID_ARGUMENT')
                    ) {
                        app(UserFcmTokenService::class)->deactivateByToken($fcmToken);
                    }
                    Log::warning('FCM send failed', ['message' => $message]);
                }
            }

            return $result;
        } catch (Exception $e) {
            Log::warning('FCM send aborted', ['message' => $e->getMessage()]);
            return $e->getMessage();
        }
    }

    private function extractExceptionMessage(\Throwable $th, string $token): string
    {
        if ($th instanceof RequestException && $th->hasResponse()) {
            $body = (string) $th->getResponse()->getBody();
            $json = json_decode($body, true);
            if (isset($json['error'])) {
                return $this->formatFcmError($json['error'], $token);
            }
            if ($body !== '') {
                return 'HTTP ' . $th->getResponse()->getStatusCode() . ': ' . mb_substr($body, 0, 300);
            }
        }

        return $th->getMessage();
    }

    private function formatFcmError(array $error, string $token): string
    {
        $status  = $error['status'] ?? 'UNKNOWN';
        $message = $error['message'] ?? 'FCM error';
        $tokenHint = strlen($token) > 12 ? substr($token, 0, 8) . '…' . substr($token, -4) : $token;

        return "{$status}: {$message} (token {$tokenHint})";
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
        $setting = NotificationSetting::where(['key' => 'notification_fcm_json_file'])->first();
        if (!$setting || blank($setting->file)) {
            throw new Exception('FCM service account JSON file is not configured in notification settings.');
        }

        $keyFilePath = $setting->file;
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

        $SCOPES = ['https://www.googleapis.com/auth/firebase.messaging'];

        if (!file_exists($this->filePath)) {
            throw new Exception('Service account key file not found at: ' . $this->filePath);
        }

        $credentials = new ServiceAccountCredentials($SCOPES, $this->filePath);
        $token = $credentials->fetchAuthToken();

        if (isset($token['access_token'])) {
            return $token['access_token'];
        }

        throw new Exception('Failed to fetch FCM access token from service account JSON.');
    }
}
