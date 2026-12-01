<?php

namespace App\Http\Controllers\Admin;

use Exception;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Models\PushNotification;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Requests\PaginateRequest;
use App\Exports\PushNotificationExport;
use App\Services\PushNotificationService;
use App\Http\Requests\PushNotificationRequest;
use App\Http\Requests\TestPushNotificationRequest;
use App\Http\Resources\UserFcmTokenResource;
use Illuminate\Routing\Controllers\Middleware;
use App\Http\Resources\PushNotificationResource;
use Illuminate\Routing\Controllers\HasMiddleware;

class PushNotificationController extends AdminController implements HasMiddleware
{
    private PushNotificationService $pushNotificationService;

    public function __construct(PushNotificationService $pushNotificationService)
    {
        parent::__construct();
        $this->pushNotificationService = $pushNotificationService;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:push-notifications', only: ['index', 'userDevices']),
            new Middleware('permission:push-notifications', only: ['export']),
            new Middleware('permission:push-notifications_create', only: ['store', 'test']),
            new Middleware('permission:push-notifications_delete', only: ['destroy']),
            new Middleware('permission:push-notifications_show', only: ['show']),

        ];
    }

    /**
     * Active FCM devices for a selected user (send/test modal).
     */
    public function userDevices(User $user): \Illuminate\Http\JsonResponse|\Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $tokens = UserFcmToken::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->get();

            $legacyExtras = 0;
            if (! blank($user->web_token) && ! $tokens->contains('token', $user->web_token)) {
                $legacyExtras++;
            }
            if (! blank($user->device_token)
                && $user->device_token !== $user->web_token
                && ! $tokens->contains('token', $user->device_token)
            ) {
                $legacyExtras++;
            }

            return response()->json([
                'status'         => true,
                'user_id'        => (int) $user->id,
                'user_name'      => (string) $user->name,
                'total_devices'  => $tokens->count() + $legacyExtras,
                'active_tokens'  => $tokens->count(),
                'legacy_tokens'  => $legacyExtras,
                'data'           => UserFcmTokenResource::collection($tokens),
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function test(
        TestPushNotificationRequest $request
    ): \Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory|\Illuminate\Http\JsonResponse {
        try {
            $result = $this->pushNotificationService->sendTest($request, $request->user());

            return response()->json([
                'status'  => true,
                'message' => $result['message'],
                'data'    => $result,
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }
    public function index(PaginateRequest $request): \Illuminate\Http\Response | \Illuminate\Http\Resources\Json\AnonymousResourceCollection | \Illuminate\Contracts\Foundation\Application | \Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            return PushNotificationResource::collection($this->pushNotificationService->list($request));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function store(PushNotificationRequest $request): \Illuminate\Http\Response | PushNotificationResource | \Illuminate\Contracts\Foundation\Application | \Illuminate\Contracts\Routing\ResponseFactory | \Illuminate\Http\JsonResponse
    {
        try {
            $notification = $this->pushNotificationService->store($request);
            $delivery = $notification->getAttribute('delivery') ?? [];
            $resource = (new PushNotificationResource($notification))->resolve();

            return response()->json([
                'status'  => true,
                'message' => sprintf(
                    'FCM accepted %d of %d token(s) (%d failed). Confirm tray display on the device.',
                    (int) ($delivery['accepted'] ?? $delivery['sent'] ?? 0),
                    (int) ($delivery['tokens'] ?? 0),
                    (int) ($delivery['failed'] ?? 0)
                ),
                'data'    => $resource,
                'delivery'=> $delivery,
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function show(PushNotification $pushNotification): \Illuminate\Http\Response | PushNotificationResource | \Illuminate\Contracts\Foundation\Application | \Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            return new PushNotificationResource($this->pushNotificationService->show($pushNotification));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function destroy(PushNotification $pushNotification): \Illuminate\Http\Response | \Illuminate\Contracts\Foundation\Application | \Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $this->pushNotificationService->destroy($pushNotification);
            return response('', 202);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function export(PaginateRequest $request): \Illuminate\Http\Response | \Symfony\Component\HttpFoundation\BinaryFileResponse | \Illuminate\Contracts\Foundation\Application | \Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            return Excel::download(new PushNotificationExport($this->pushNotificationService, $request), 'Push-Notification.xlsx');
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }
}
