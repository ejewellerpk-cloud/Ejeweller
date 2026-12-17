<?php

namespace App\Services;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;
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
     * - tokens / accepted / sent / failed / deactivated / errors
     * - display_note
     * - circuit_open (bool) when mass-deactivation was blocked
     */
    public function sendNotification($data, $fcmTokens, $topicName, ?array $context = null): array|string
    {
        $result = [
            'tokens'       => 0,
            'accepted'     => 0,
            'sent'         => 0,
            'failed'       => 0,
            'deactivated'  => 0,
            'errors'       => [],
            'circuit_open' => false,
            'display_note' => 'accepted means FCM accepted the message; closed-PWA tray uses webpush.notification (browser-side, not measurable here)',
            'per_token'    => [],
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
            $click   = $this->resolveClickUrl($data, $context);
            $orderId = isset($data->order_id) ? (string) $data->order_id : (string) ($context['order_id'] ?? '');

            $url         = 'https://fcm.googleapis.com/v1/projects/' . $projectId . '/messages:send';
            $accessToken = $this->getAccessToken();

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
                'event_uuid' => $context['event_uuid'] ?? null,
            ]);

            $client  = new Client();
            $headers = [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type'  => 'application/json',
            ];

            $unregisteredHits = 0;
            $senderMismatchHits = 0;
            $circuitOpen = false;
            $timeout = (int) config('fcm.http_timeout', 12);

            $tokenMeta = $context['token_meta'] ?? [];

            foreach ($fcmTokens as $fcmToken) {
                $notificationId = (string) (int) round(microtime(true) * 1000) . '-' . substr(md5($fcmToken), 0, 6);
                $soundUrl = '/audio/notification.mp3';

                $payload = [
                    'message' => $this->buildFcmHttpV1Message([
                        'token'           => $fcmToken,
                        'title'           => $title,
                        'body'            => $body,
                        'image'           => $image,
                        'icon'            => (string) $iconUrl,
                        'click'           => $click,
                        'sound'           => $soundUrl,
                        'topic_name'      => (string) $topicName,
                        'notification_id' => $notificationId,
                        'order_id'        => $orderId,
                        'event_uuid'      => (string) ($context['event_uuid'] ?? ''),
                    ]),
                ];

                $tokenResult = [
                    'token_masked' => FcmTokenMask::mask($fcmToken),
                    'status'       => 'failed',
                    'http_status'  => null,
                    'error_code'   => null,
                    'error_message'=> null,
                    'fcm_name'     => null,
                    'deactivated'  => false,
                ];

                try {
                    $response = $client->post($url, [
                        'headers' => $headers,
                        'body'    => json_encode($payload),
                        'timeout' => $timeout,
                    ]);
                    $responseBody = (string) $response->getBody();
                    $decoded      = json_decode($responseBody, true);
                    if (isset($decoded['error'])) {
                        throw new Exception($this->formatFcmError($decoded['error'], $fcmToken));
                    }

                    $result['accepted']++;
                    $result['sent']++;
                    $tokenResult['status'] = 'accepted';
                    $tokenResult['http_status'] = $response->getStatusCode();
                    $tokenResult['fcm_name'] = $decoded['name'] ?? null;
                } catch (\Throwable $th) {
                    $result['failed']++;
                    $message = $this->extractExceptionMessage($th, $fcmToken);
                    if (count($result['errors']) < 5) {
                        $result['errors'][] = $message;
                    }

                    $tokenResult['error_message'] = mb_substr($message, 0, 500);
                    $tokenResult['error_code'] = $this->extractErrorCode($message, $th);
                    if ($th instanceof RequestException && $th->hasResponse()) {
                        $tokenResult['http_status'] = $th->getResponse()->getStatusCode();
                    }

                    $classification = $this->classifyTokenError($message);

                    if ($classification === 'sender_mismatch') {
                        $senderMismatchHits++;
                        // Never mass-deactivate on project/SA mismatch (PN-007).
                        $tokenResult['error_code'] = $tokenResult['error_code'] ?: 'SENDER_ID_MISMATCH';
                    } elseif ($classification === 'unregistered' && !$circuitOpen) {
                        $unregisteredHits++;
                        $pctThreshold = (float) config('fcm.deactivate_circuit_pct', 40);
                        $minThreshold = (int) config('fcm.deactivate_circuit_min', 5);
                        $pct = ($unregisteredHits / max(1, $result['tokens'])) * 100;

                        if ($unregisteredHits >= $minThreshold && $pct >= $pctThreshold) {
                            $circuitOpen = true;
                            $result['circuit_open'] = true;
                            Log::error('fcm.deactivate.circuit_open', [
                                'unregistered_hits' => $unregisteredHits,
                                'tokens'            => $result['tokens'],
                                'pct'               => round($pct, 1),
                                'topic'             => (string) $topicName,
                            ]);
                        } else {
                            app(UserFcmTokenService::class)->deactivateByToken($fcmToken);
                            $result['deactivated']++;
                            $tokenResult['deactivated'] = true;
                        }
                    } elseif ($classification === 'transient') {
                        // Caller / job may retry the whole batch or per-token.
                        $tokenResult['status'] = 'transient_failure';
                    }

                    Log::warning('fcm.send.token_failed', [
                        'message' => $message,
                        'topic'   => (string) $topicName,
                        'code'    => $tokenResult['error_code'],
                    ]);
                }

                if ($senderMismatchHits > 0 && $senderMismatchHits === $result['tokens']) {
                    Log::error('fcm.send.likely_misconfigured_project', [
                        'project_id' => $projectId,
                        'tokens'     => $result['tokens'],
                    ]);
                }

                $meta = $tokenMeta[$fcmToken] ?? [];
                $tokenResult['user_id'] = $meta['user_id'] ?? null;
                $tokenResult['user_fcm_token_id'] = $meta['token_id'] ?? null;
                $result['per_token'][] = $tokenResult;
            }

            Log::info('fcm.send.finished', [
                'topic'       => (string) $topicName,
                'tokens'      => $result['tokens'],
                'accepted'    => $result['accepted'],
                'failed'      => $result['failed'],
                'deactivated' => $result['deactivated'],
                'circuit'     => $result['circuit_open'],
            ]);

            return $result;
        } catch (Exception $e) {
            Log::warning('fcm.send.aborted', ['message' => $e->getMessage()]);

            return $e->getMessage();
        }
    }

    /**
     * Build one FCM HTTP v1 `message` object for a web (or hybrid) token.
     *
     * Closed-PWA reliability requires `webpush.notification` so Chrome can paint
     * the system tray without an open page. Data fields remain for deep links,
     * foreground onMessage, and SW click handling.
     *
     * @param  array{
     *     token:string,
     *     title:string,
     *     body:string,
     *     image?:string,
     *     icon?:string,
     *     click?:string,
     *     sound?:string,
     *     topic_name?:string,
     *     notification_id?:string,
     *     order_id?:string,
     *     event_uuid?:string
     * }  $parts
     * @return array<string, mixed>
     */
    public function buildFcmHttpV1Message(array $parts): array
    {
        $title = (string) ($parts['title'] ?? '');
        $body  = (string) ($parts['body'] ?? '');
        $image = (string) ($parts['image'] ?? '');
        $icon  = (string) ($parts['icon'] ?? '');
        $click = (string) ($parts['click'] ?? '/');
        $sound = (string) ($parts['sound'] ?? '/audio/notification.mp3');

        // FCM data values MUST be strings.
        $data = [
            'title'          => $title,
            'body'           => $body,
            'sound'          => $sound,
            'image'          => $image,
            'icon'           => $icon,
            'topicName'      => (string) ($parts['topic_name'] ?? ''),
            'url'            => $click,
            'notificationId' => (string) ($parts['notification_id'] ?? ''),
            'order_id'       => (string) ($parts['order_id'] ?? ''),
            'event_uuid'     => (string) ($parts['event_uuid'] ?? ''),
        ];

        $webNotification = [
            'title' => $title,
            'body'  => $body,
            'icon'  => $icon !== '' ? $icon : url('/images/required/theme-favicon-logo.png'),
        ];
        if ($image !== '') {
            $webNotification['image'] = $image;
        }

        $androidNotification = [
            'title' => $title,
            'body'  => $body,
            'sound' => 'default',
        ];
        if ($image !== '') {
            $androidNotification['image'] = $image;
        }

        $message = [
            'token' => (string) ($parts['token'] ?? ''),
            'data'  => $data,
            // Native Android tokens (if any); ignored by Chrome Web Push.
            'android' => [
                'priority'     => 'high',
                'notification' => $androidNotification,
            ],
            'webpush' => [
                'headers' => [
                    'Urgency' => 'high',
                    'TTL'     => '86400',
                ],
                // Critical for closed / background PWA: browser paints without page JS.
                'notification' => $webNotification,
                'fcm_options'  => [
                    'link' => $click,
                ],
            ],
        ];

        return $message;
    }

    /**
     * Classify FCM error for retry / deactivate decisions.
     */
    public function classifyTokenError(string $message): string
    {
        $haystack = strtoupper($message);

        if (str_contains($haystack, 'SENDER_ID_MISMATCH')) {
            return 'sender_mismatch';
        }

        if (
            str_contains($haystack, 'UNREGISTERED')
            || str_contains($haystack, 'REGISTRATION-TOKEN-NOT-REGISTERED')
            || (str_contains($haystack, 'NOT_FOUND') && str_contains($haystack, 'TOKEN'))
        ) {
            return 'unregistered';
        }

        // Broad NOT_FOUND without token context may be project misconfig — do not deactivate.
        if (str_contains($haystack, 'NOT_FOUND')) {
            return 'config';
        }

        if (
            str_contains($haystack, 'UNAVAILABLE')
            || str_contains($haystack, 'INTERNAL')
            || str_contains($haystack, 'QUOTA_EXCEEDED')
            || str_contains($haystack, 'RESOURCE_EXHAUSTED')
            || str_contains($haystack, 'TIMED OUT')
            || str_contains($haystack, 'TIMEOUT')
            || str_contains($haystack, 'CONNECTION')
        ) {
            return 'transient';
        }

        return 'permanent';
    }

    private function resolveClickUrl(object $data, ?array $context): string
    {
        $explicit = trim((string) ($data->url ?? $context['url'] ?? ''));
        if ($explicit !== '' && filter_var($explicit, FILTER_VALIDATE_URL)) {
            return $explicit;
        }

        if ($explicit !== '' && str_starts_with($explicit, '/')) {
            return rtrim((string) config('app.url'), '/') . $explicit;
        }

        $orderId = $data->order_id ?? $context['order_id'] ?? null;
        $audience = $context['audience'] ?? 'customer';

        if ($orderId) {
            $template = $audience === 'admin'
                ? (string) config('fcm.admin_order_path', '/admin/online-orders/show/{id}')
                : (string) config('fcm.customer_order_path', '/account/order-details/{id}');
            $path = str_replace('{id}', (string) $orderId, $template);

            return rtrim((string) config('app.url'), '/') . $path;
        }

        return rtrim((string) config('app.url'), '/') . '/';
    }

    private function isUnregisteredTokenError(string $message): bool
    {
        return $this->classifyTokenError($message) === 'unregistered';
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

    private function extractErrorCode(string $message, \Throwable $th): ?string
    {
        if (preg_match('/^([A-Z0-9_]+):/', $message, $m)) {
            return $m[1];
        }

        if ($th instanceof RequestException && $th->hasResponse()) {
            $json = json_decode((string) $th->getResponse()->getBody(), true);

            return $json['error']['status'] ?? null;
        }

        return null;
    }

    private function formatFcmError(array $error, string $token): string
    {
        $status  = $error['status'] ?? 'UNKNOWN';
        $message = $error['message'] ?? 'FCM error';
        $tokenHint = FcmTokenMask::mask($token);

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
            // fall through
        }

        return url('/images/required/theme-favicon-logo.png');
    }

    public function getAccessToken()
    {
        $cacheKey = 'fcm.oauth.access_token';
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $this->filePath = app(FcmCredentialStore::class)->resolveReadablePath();

        $SCOPES = ['https://www.googleapis.com/auth/firebase.messaging'];

        if (!file_exists($this->filePath)) {
            throw new Exception('Service account key file not found.');
        }

        $credentials = new ServiceAccountCredentials($SCOPES, $this->filePath);
        $token = $credentials->fetchAuthToken();

        if (isset($token['access_token'])) {
            $ttl = (int) config('fcm.oauth_cache_seconds', 3300);
            Cache::put($cacheKey, $token['access_token'], now()->addSeconds(max(60, $ttl)));

            return $token['access_token'];
        }

        throw new Exception('Failed to fetch FCM access token from service account JSON.');
    }
}
