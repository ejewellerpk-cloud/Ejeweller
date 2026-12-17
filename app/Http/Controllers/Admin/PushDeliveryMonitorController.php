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
use Illuminate\Support\Facades\Schema;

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
        $fcmAcceptRate = $totalAttempts > 0 ? round(($accepted / $totalAttempts) * 100, 1) : 0.0;

        $pendingJobs = null;
        $failedJobs = null;
        if (Schema::hasTable('jobs')) {
            $pendingJobs = DB::table('jobs')->where('queue', config('fcm.queue_name', 'notifications'))->count();
        }
        if (Schema::hasTable('failed_jobs')) {
            $failedJobs = DB::table('failed_jobs')->where('queue', config('fcm.queue_name', 'notifications'))->count();
        }

        return response()->json([
            'data' => [
                'window_days' => $days,
                'events_total' => (clone $events)->count(),
                'attempts_total' => $totalAttempts,
                'fcm_accepted' => $accepted,
                'fcm_accept_rate_pct' => $fcmAcceptRate,
                'failed' => $failed,
                'retried' => $retried,
                'invalid_or_inactive_tokens' => $inactiveTokens,
                'stale_active_devices_30d' => $staleDevices,
                'client_displayed' => $displayed,
                'client_clicked' => $clicked,
                'display_ack_rate_pct' => $ackRate,
                'latency_seconds' => $this->latencyAverages($since),
                'queue' => [
                    'connection' => config('fcm.queue_connection'),
                    'name' => config('fcm.queue_name'),
                    'pending_jobs' => $pendingJobs,
                    'failed_jobs' => $failedJobs,
                    'worker_mode' => config('fcm.queue_connection') === 'sync'
                        ? 'afterResponse_or_inline'
                        : 'cron_queue_work_every_minute',
                    'expected_cron_delay_worst_case_seconds' => config('fcm.queue_connection') === 'sync' ? 0 : 60,
                ],
                'note' => 'FCM accepted ≠ confirmed device display. Ack rate uses client acknowledgments only. Latency averages exclude null timestamps.',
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
        $items = collect($paginator->items())->map(function (NotificationEvent $event) {
            return [
                'id' => $event->id,
                'uuid' => $event->uuid,
                'type' => $event->type,
                'status' => $event->status,
                'topic_name' => $event->topic_name,
                'title' => $event->title,
                'order_id' => $event->order_id,
                'token_count' => $event->token_count,
                'accepted_count' => $event->accepted_count,
                'failed_count' => $event->failed_count,
                'event_created_at' => optional($event->created_at)?->toIso8601String(),
                'queued_at' => optional($event->queued_at)?->toIso8601String(),
                'worker_started_at' => optional($event->worker_started_at)?->toIso8601String(),
                'fcm_accepted_at' => optional($event->fcm_accepted_at)?->toIso8601String(),
                'finished_at' => optional($event->finished_at)?->toIso8601String(),
                'latency' => [
                    'event_to_queue_seconds' => $this->diffSeconds($event->created_at, $event->queued_at),
                    'queue_wait_seconds' => $this->diffSeconds($event->queued_at, $event->worker_started_at),
                    'queue_to_fcm_seconds' => $this->diffSeconds($event->worker_started_at, $event->fcm_accepted_at),
                    'event_to_fcm_seconds' => $this->diffSeconds($event->created_at, $event->fcm_accepted_at),
                ],
            ];
        });

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    private function latencyAverages($since): array
    {
        $rows = NotificationEvent::where('created_at', '>=', $since)
            ->whereNotNull('queued_at')
            ->get(['created_at', 'queued_at', 'worker_started_at', 'fcm_accepted_at', 'finished_at']);

        $eventToQueue = [];
        $queueWait = [];
        $queueToFcm = [];
        $eventToFcm = [];

        foreach ($rows as $row) {
            $a = $this->diffSeconds($row->created_at, $row->queued_at);
            if ($a !== null) {
                $eventToQueue[] = $a;
            }
            $b = $this->diffSeconds($row->queued_at, $row->worker_started_at);
            if ($b !== null) {
                $queueWait[] = $b;
            }
            $c = $this->diffSeconds($row->worker_started_at, $row->fcm_accepted_at);
            if ($c !== null) {
                $queueToFcm[] = $c;
            }
            $d = $this->diffSeconds($row->created_at, $row->fcm_accepted_at);
            if ($d !== null) {
                $eventToFcm[] = $d;
            }
        }

        $deviceAck = [];
        $ackRows = NotificationDeliveryAttempt::where('created_at', '>=', $since)
            ->whereNotNull('fcm_accepted_at')
            ->whereNotNull('device_received_at')
            ->get(['fcm_accepted_at', 'device_received_at']);
        foreach ($ackRows as $row) {
            $v = $this->diffSeconds($row->fcm_accepted_at, $row->device_received_at);
            if ($v !== null) {
                $deviceAck[] = $v;
            }
        }

        return [
            'event_to_queue_avg' => $this->avg($eventToQueue),
            'queue_wait_avg' => $this->avg($queueWait),
            'queue_to_fcm_avg' => $this->avg($queueToFcm),
            'event_to_fcm_avg' => $this->avg($eventToFcm),
            'device_ack_avg' => $this->avg($deviceAck),
            'sample_events' => count($rows),
            'sample_device_acks' => count($deviceAck),
        ];
    }

    private function diffSeconds($from, $to): ?float
    {
        if (!$from || !$to) {
            return null;
        }

        return round($from->diffInMilliseconds($to) / 1000, 3);
    }

    private function avg(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        return round(array_sum($values) / count($values), 3);
    }
}
