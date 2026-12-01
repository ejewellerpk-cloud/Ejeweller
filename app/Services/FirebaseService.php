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

    /**
     * Send FCM HTTP v1 messages.
     *
     * Result keys:
     * - tokens: attempted unique token count
     * - accepted: FCM HTTP 200 without error body (NOT proof of tray display)
     * - sent: alias of accepted (backward compatible)
     * - failed: rejected by FCM / transport
     * - errors: sample error strings
     * - deactivated: tokens soft-revoked as unregistered
     */
    public function sendNotification($data, $fcmTokens, $topicName): array|string
    {
        $result = [
            'tokens'       => 0,
            'accepted'     => 0,
            'sent'         => 0,
            'failed'       => 0,
            'deactivated'  => 0,
            'errors'       => [],
            'display_note' => 'accepted means FCM accepted the message; browser tray display is not measurable server-side',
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
            $image   = $this->normalizeAbsoluteUrl((string) ($data->image ?? ''));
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

            Log::info('fcm.send.start', [
                'project_id' => $projectId,
                'topic'      => (string) $topicName,
                'tokens'     => $result['tokens'],
                'title'      => mb_substr($title, 0, 80),
                'has_image'  => $image !== '',
            ]);

            $client  = new Client();
            $headers = [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type'  => 'application/json',
            ];

            foreach ($fcmTokens as $fcmToken) {
                // DigiMap-aligned web strategy: DATA-ONLY for web.
                // - No top-level / webpush `notification` block, so Chrome does not
                //   auto-paint (and skip our SW) or silently suppress focused-tab toasts.
                // - SW (background) + fcmClient (foreground) always call showNotification.
                // - Android still gets a native notification block for mobile trays.
                // All `data` values MUST be strings for FCM HTTP v1.
                $notificationId = (string) (int) round(microtime(true) * 1000);
                $soundUrl = rtrim((string) config('app.url'), '/') . '/audio/notification.mp3';

                $payload = [
                    'message' => [
                        'token' => $fcmToken,
                        'data'  => [
                            'title'          => $title,
                            'body'           => $body,
                            // Web cannot use FCM "default" sound; page plays this mp3.
                            'sound'          => $soundUrl,
                            'image'          => $image,
                            'icon'           => (string) $iconUrl,
                            'topicName'      => (string) $topicName,
                            'url'            => $click,
                            'notificationId' => $notificationId,
                        ],
                        'android' => [
                            'priority'     => 'high',
                            'notification' => [
                                'title' => $title,
                                'body'  => $body,
                                'sound' => 'default',
                            ],
                        ],
                        'webpush' => [
                            'headers' => [
                                'Urgency' => 'high',
                            ],
                            // Intentionally NO webpush.notification — SW owns display.
                            'fcm_options' => [
                                'link' => $click,
                            ],
                        ],
                    ],
                ];

                if ($image !== '') {
                    $payload['message']['android']['notification']['image'] = $image;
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
                    $result['accepted']++;
                    $result['sent']++;
                } catch (\Throwable $th) {
                    $result['failed']++;
                    $message = $this->extractExceptionMessage($th, $fcmToken);
                    if (count($result['errors']) < 5) {
                        $result['errors'][] = $message;
                    }

                    // Only revoke tokens that FCM says are gone — NOT INVALID_ARGUMENT
                    // (payload/config bugs must not wipe the token table).
                    if ($this->isUnregisteredTokenError($message)) {
                        app(UserFcmTokenService::class)->deactivateByToken($fcmToken);
                        $result['deactivated']++;
                    }

                    Log::warning('fcm.send.token_failed', [
                        'message' => $message,
                        'topic'   => (string) $topicName,
                    ]);
                }
            }

            Log::info('fcm.send.finished', [
                'topic'       => (string) $topicName,
                'tokens'      => $result['tokens'],
                'accepted'    => $result['accepted'],
                'failed'      => $result['failed'],
                'deactivated' => $result['deactivated'],
            ]);

            return $result;
        } catch (Exception $e) {
            Log::warning('fcm.send.aborted', ['message' => $e->getMessage()]);
            return $e->getMessage();
        }
    }

    private function isUnregisteredTokenError(string $message): bool
    {
        $haystack = strtoupper($message);

        return str_contains($haystack, 'NOT_FOUND')
            || str_contains($haystack, 'UNREGISTERED')
            || str_contains($haystack, 'REGISTRATION-TOKEN-NOT-REGISTERED')
            || str_contains($haystack, 'SENDER_ID_MISMATCH');
    }

    private function normalizeAbsoluteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        if (filter_var($url, FILTER_VALIDATE_URL)) {
            return $url;
        }

        if (str_starts_with($url, '/')) {
            $absolute = url($url);
            return filter_var($absolute, FILTER_VALIDATE_URL) ? $absolute : '';
        }

        return '';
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
        $normalized = $this->normalizeAbsoluteUrl((string) ($image ?? ''));
        if ($normalized !== '') {
            return $normalized;
        }

        try {
            $favicon = \App\Models\ThemeSetting::where('key', 'theme_favicon_logo')->first();
            $url     = $favicon?->faviconLogo ?? null;
            if (!blank($url) && is_string($url)) {
                $candidate = str_starts_with($url, 'http') ? $url : url($url);
                if (filter_var($candidate, FILTER_VALIDATE_URL)) {
                    return $candidate;
                }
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
