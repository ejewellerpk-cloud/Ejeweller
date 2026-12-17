<?php

namespace App\Http\Controllers\Admin;

use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationEvent;
use App\Models\UserFcmToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class PushDeliveryMonitorController extends AdminController implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:push-notifications'),
        ];
    }

    public function summary(Request $request): JsonResponse
    {
        $days = max(1, min(90, (int) $request->get('days', 7)));
        $since = now()->subDays($days);

        $events = NotificationEvent::where('created_at', '>=', $since);
        $attempts = NotificationDeliveryAttempt::where('created_at', '>=', $since);

        $totalAttempts = (clone $attempts)->count();
        $accepted = (clone $attempts)->where('status', 'accepted')->count();
        $failed = (clone $attempts)->whereIn('status', ['failed', 'transient_failure'])->count();
        $retried = (clone $attempts)->where('attempt_number', '>', 1)->count();
        $displayed = (clone $attempts)->whereNotNull('client_displayed_at')->count();
        $clicked = (clone $attempts)->whereNotNull('client_clicked_at')->count();

        $staleDevices = UserFcmToken::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('last_used_at')->orWhere('last_used_at', '<', now()->subDays(30));
            })
            ->count();

        $inactiveTokens = UserFcmToken::where('is_active', false)->count();

        $byPlatform = UserFcmToken::where('is_active', true)
            ->select('platform', DB::raw('count(*) as total'))
            ->groupBy('platform')
            ->pluck('total', 'platform');

        $byStatus = NotificationEvent::where('created_at', '>=', $since)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $ackRate = $accepted > 0 ? round(($displayed / $accepted) * 100, 1) : 0.0;

        return response()->json([
            'data' => [
                'window_days' => $days,
                'events_total' => (clone $events)->count(),
                'attempts_total' => $totalAttempts,
                'fcm_accepted' => $accepted,
                'failed' => $failed,
                'retried' => $retried,
                'invalid_or_inactive_tokens' => $inactiveTokens,
                'stale_active_devices_30d' => $staleDevices,
                'client_displayed' => $displayed,
                'client_clicked' => $clicked,
                'display_ack_rate_pct' => $ackRate,
                'note' => 'FCM accepted ≠ confirmed device display. Ack rate uses client acknowledgments only.',
                'events_by_status' => $byStatus,
                'active_tokens_by_platform' => $byPlatform,
            ],
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $perPage = max(5, min(50, (int) $request->get('per_page', 15)));
        $query = NotificationEvent::query()->orderByDesc('id');

        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }
}
