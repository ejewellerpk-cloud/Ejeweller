<?php

namespace App\Services;


use Exception;
use App\Models\User;
use GuzzleHttp\Client;
use App\Models\PushNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\PaginateRequest;
use App\Http\Requests\PushNotificationRequest;
use App\Libraries\QueryExceptionLibrary;

class PushNotificationService
{
    public object $pushNotification;
    protected array $pushNotificationFilter = [
        'title',
        'role_id',
        'user_id'
    ];

    /**
     * @throws Exception
     */
    public function list(PaginateRequest $request)
    {
        try {
            $requests    = $request->all();
            $method      = $request->get('paginate', 0) == 1 ? 'paginate' : 'get';
            $methodValue = $request->get('paginate', 0) == 1 ? $request->get('per_page', 10) : '*';
            $orderColumn = $request->get('order_column') ?? 'id';
            $orderType   = $request->get('order_type') ?? 'desc';

            return PushNotification::where(function ($query) use ($requests) {
                foreach ($requests as $key => $request) {
                    if (in_array($key, $this->pushNotificationFilter)) {
                        $query->where($key, 'like', '%' . $request . '%');
                    }
                }
            })->orderBy($orderColumn, $orderType)->$method(
                $methodValue
            );
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function store(PushNotificationRequest $request): PushNotification
    {
        try {
            $pushNotification              = new PushNotification();
            $pushNotification->title       = $request->title;
            $pushNotification->description = strip_tags($request->description);
            $pushNotification->role_id     = $request->role_id ?? 0;
            $pushNotification->user_id     = $request->user_id ?? 0;
            $pushNotification->save();

            if ($request->hasFile('image') && $request->file('image')->isValid()) {
                $pushNotification->clearMediaCollection('pushNotifications');
                $pushNotification->addMediaFromRequest('image')->toMediaCollection('pushNotifications');
            }

            $tokenService = app(UserFcmTokenService::class);
            if ((int) $pushNotification->role_id === 0 && (int) $pushNotification->user_id === 0) {
                // Everyone: prefer structured tokens, then legacy columns as last resort.
                $fcmTokenArray = $tokenService->getActiveTokenStrings();
                if (blank($fcmTokenArray)) {
                    $fcmWebDeviceToken    = User::whereNotNull('web_token')->pluck('web_token')->toArray();
                    $fcmMobileDeviceToken = User::whereNotNull('device_token')->pluck('device_token')->toArray();
                    $fcmTokenArray        = array_values(array_unique(array_merge($fcmWebDeviceToken, $fcmMobileDeviceToken)));
                }
            } elseif ((int) $pushNotification->user_id > 0) {
                $userId = (int) $pushNotification->user_id;
                $fcmTokenArray = $tokenService->getActiveTokenStrings([$userId]);
                if (blank($fcmTokenArray)) {
                    $user = User::find($userId);
                    $fcmTokenArray = array_values(array_filter([
                        $user?->web_token,
                        $user?->device_token,
                    ]));
                }
            } else {
                // Role-targeted: never fall back to all users.
                $fcmTokenArray = $tokenService->getActiveTokenStrings(null, (int) $pushNotification->role_id);
            }

            $fcmTokenArray = array_values(array_unique(array_filter($fcmTokenArray)));
            if (blank($fcmTokenArray)) {
                throw new Exception('No active FCM devices found for the selected audience.', 422);
            }

            $firebase = new FirebaseService();
            $result   = $firebase->sendNotification($pushNotification, $fcmTokenArray, 'promotion');
            if (is_string($result)) {
                throw new Exception($result, 422);
            }
            if (($result['sent'] ?? 0) < 1) {
                $detail = ! empty($result['errors']) ? ' '.implode(' | ', array_slice($result['errors'], 0, 2)) : '';
                throw new Exception('Push failed for all '.$result['tokens'].' device(s).'.$detail, 422);
            }

            // Attach delivery stats for the API resource/message.
            $pushNotification->setAttribute('delivery', [
                'tokens' => (int) ($result['tokens'] ?? 0),
                'sent'   => (int) ($result['sent'] ?? 0),
                'failed' => (int) ($result['failed'] ?? 0),
            ]);

            return $pushNotification;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(
                $exception->getCode() === 422 ? $exception->getMessage() : QueryExceptionLibrary::message($exception),
                422
            );
        }
    }

    /**
     * Send a one-off test push without saving a promotion record.
     *
     * @throws Exception
     */
    public function sendTest(\App\Http\Requests\TestPushNotificationRequest $request, User $admin): array
    {
        try {
            $target = $request->input('target');
            $tokens = [];

            if ($target === 'me') {
                $tokens = app(UserFcmTokenService::class)->getActiveTokenStrings([$admin->id]);
                if (blank($tokens)) {
                    if (!blank($admin->web_token)) {
                        $tokens[] = $admin->web_token;
                    }
                    if (!blank($admin->device_token)) {
                        $tokens[] = $admin->device_token;
                    }
                }
            } elseif ($target === 'user') {
                $userId = (int) $request->input('user_id');
                $tokens = app(UserFcmTokenService::class)->getActiveTokenStrings([$userId]);
                if (blank($tokens)) {
                    $user = User::find($userId);
                    if ($user) {
                        if (!blank($user->web_token)) {
                            $tokens[] = $user->web_token;
                        }
                        if (!blank($user->device_token)) {
                            $tokens[] = $user->device_token;
                        }
                    }
                }
            } else {
                $tokenString = trim((string) $request->input('fcm_token'));
                if ($request->filled('token_id')) {
                    $record = \App\Models\UserFcmToken::query()
                        ->where('id', (int) $request->input('token_id'))
                        ->where('is_active', true)
                        ->first();
                    if ($record) {
                        $tokenString = $record->token;
                    }
                }
                if ($tokenString !== '') {
                    $tokens[] = $tokenString;
                }
            }

            $tokens = array_values(array_unique(array_filter($tokens)));

            if (blank($tokens)) {
                throw new Exception('No active FCM tokens found for the selected target.', 422);
            }

            $payload              = new \stdClass();
            $payload->title       = $request->input('title');
            $payload->description = strip_tags((string) $request->input('description'));
            $payload->image       = null;

            $firebase = new FirebaseService();
            $result   = $firebase->sendNotification($payload, $tokens, 'test');

            if (is_string($result)) {
                throw new Exception($result, 422);
            }

            $sent   = (int) ($result['sent'] ?? 0);
            $failed = (int) ($result['failed'] ?? 0);
            $total  = (int) ($result['tokens'] ?? count($tokens));
            $errors = $result['errors'] ?? [];

            if ($sent < 1) {
                $detail = ! empty($errors) ? ' '.implode(' | ', array_slice($errors, 0, 2)) : '';
                throw new Exception('Test push failed for all '.$total.' device(s).'.$detail, 422);
            }

            return [
                'target'      => $target,
                'user_id'     => $target === 'user' ? (int) $request->input('user_id') : ($target === 'me' ? $admin->id : null),
                'tokens'      => $total,
                'sent'        => $sent,
                'failed'      => $failed,
                'errors'      => $errors,
                'message'     => sprintf(
                    'Test push sent to %d device(s) (%d ok, %d failed).%s',
                    $total,
                    $sent,
                    $failed,
                    $failed > 0 && ! empty($errors) ? ' '.($errors[0] ?? '') : ''
                ),
            ];
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(
                $exception->getCode() === 422 ? $exception->getMessage() : QueryExceptionLibrary::message($exception),
                422
            );
        }
    }

    /**
     * @throws Exception
     */
    public function show(PushNotification $pushNotification): PushNotification
    {
        try {
            return $pushNotification;
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function destroy(PushNotification $pushNotification)
    {
        try {
            DB::transaction(function () use ($pushNotification) {
                $pushNotification->delete();
            });
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            DB::rollBack();
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function sendPushNotification($data, $fcmToken, $topicName): Exception | string
    {
        if (!empty($topicName)) {
            $topic = env('FCM_TOPIC') . '_' . str_replace(['@', '.', '+'], ['_', '_', ''], $topicName);
        } else {
            $topic = env('FCM_TOPIC');
        }

        $final = [
            'registration_ids' => $fcmToken,
            'priority'         => 'high',
            'notification'     => [
                'title' => $data->title,
                'body'  => $data->description,
                'sound' => 'Default',
                'image' => $data->image,
            ],
            'data'             => [
                'title' => $data->title,
                'body'  => $data->description,
                'sound' => 'Default',
                'image' => $data->image
            ]
        ];

        $url = 'https://fcm.googleapis.com/fcm/send';

        $client  = new Client();
        $headers = [
            'Authorization' => "key=" . env('FCM_SECRET_KEY'),
            'Content-Type'  => 'application/json',
        ];

        try {
            $result = $client->post($url, [
                'headers' => $headers,
                "body"    => json_encode($final)
            ]);
            return $result->getBody()->getContents();
        } catch (Exception $e) {
            return $e;
        }
    }
}
