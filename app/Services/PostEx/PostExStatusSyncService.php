<?php

namespace App\Services\PostEx;

use App\Enums\Activity;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\OrderService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class PostExStatusSyncService
{
    /** PostEx get-all-order status ID for Delivered. */
    public const POSTEX_DELIVERED_STATUS_ID = 5;

    public function __construct(
        protected PostExSettingsService $settingsService,
        protected PostExApiClient $apiClient,
        protected PostExStatusMapper $mapper,
        protected OrderService $orderService,
    ) {}

    public function isAutoSyncEnabled(): bool
    {
        if (!$this->settingsService->isEnabled()) {
            return false;
        }

        $settings = $this->settingsService->list();

        return (int) ($settings['postex_auto_sync_status'] ?? Activity::ENABLE) === Activity::ENABLE;
    }

    /**
     * Sync PostEx statuses for open booked orders.
     *
     * 1) Pull PostEx "Delivered" list (fast path for auto-delivered).
     * 2) Track remaining open shipments for ON_THE_WAY / returns / etc.
     * 3) Payment-status API → mark shop Paid when PostEx says settled.
     *
     * @return array{checked: int, updated_postex: int, updated_shop: int, delivered: int, paid: int, payment_checked: int, errors: int}
     */
    public function sync(int $chunkSize = 25, int $deliveredLookbackDays = 30): array
    {
        $stats = [
            'checked'          => 0,
            'updated_postex'   => 0,
            'updated_shop'     => 0,
            'delivered'        => 0,
            'paid'             => 0,
            'payment_checked'  => 0,
            'errors'           => 0,
        ];

        if (!$this->isAutoSyncEnabled() || !$this->apiClient->isConfigured()) {
            return $stats;
        }

        $this->syncDeliveredFromPostExList($stats, $deliveredLookbackDays);
        $this->syncOpenOrdersByTracking($stats, $chunkSize);
        $this->syncSettledPayments($stats, $chunkSize);

        return $stats;
    }

    /**
     * Ask PostEx for Delivered parcels in recent windows and mark matching shop orders delivered.
     *
     * @param  array{checked: int, updated_postex: int, updated_shop: int, delivered: int, errors: int}  $stats
     */
    protected function syncDeliveredFromPostExList(array &$stats, int $lookbackDays): void
    {
        $lookbackDays = max(7, min(60, $lookbackDays));
        $windowDays   = 7;
        $to           = Carbon::today();
        $fromLimit    = Carbon::today()->subDays($lookbackDays);

        while ($to->gte($fromLimit)) {
            $from = $to->copy()->subDays($windowDays - 1);
            if ($from->lt($fromLimit)) {
                $from = $fromLimit->copy();
            }

            try {
                $response = $this->apiClient->listOrders(
                    self::POSTEX_DELIVERED_STATUS_ID,
                    $from->format('Y-m-d'),
                    $to->format('Y-m-d')
                );
                $trackingNumbers = $this->extractTrackingNumbers($response);
            } catch (Exception $exception) {
                // Delivered-list is an optimization; tracking sync still covers Delivered.
                Log::warning('PostEx delivered list sync failed (' . $from->toDateString() . '–' . $to->toDateString() . '): ' . $exception->getMessage());
                $to = $from->copy()->subDay();
                continue;
            }

            $deliveredRows = $this->extractDeliveredRows($response);
            if ($deliveredRows !== []) {
                $orders = $this->findOpenOrdersForDeliveredRows($deliveredRows);

                foreach ($orders as $order) {
                    $stats['checked']++;
                    try {
                        $result = $this->applyToOrder($order, 'Delivered', self::POSTEX_DELIVERED_STATUS_ID);
                        if ($result['postex_changed']) {
                            $stats['updated_postex']++;
                        }
                        if ($result['shop_changed']) {
                            $stats['updated_shop']++;
                            $stats['delivered']++;
                            $this->tryMarkPaidFromPostEx($order->fresh() ?? $order, $stats);
                        }
                    } catch (Exception $exception) {
                        $stats['errors']++;
                        Log::warning('PostEx delivered apply failed for order ' . $order->id . ': ' . $exception->getMessage());
                    }
                }

                if ($orders->isEmpty()) {
                    Log::info('PostEx delivered list had rows but no open shop orders matched', [
                        'from'      => $from->toDateString(),
                        'to'        => $to->toDateString(),
                        'trackings' => array_slice($trackingNumbers, 0, 20),
                        'refs'      => array_slice(array_column($deliveredRows, 'order_ref'), 0, 20),
                    ]);
                }
            }

            $to = $from->copy()->subDay();
        }
    }

    /**
     * @param  array{checked: int, updated_postex: int, updated_shop: int, delivered: int, errors: int}  $stats
     */
    protected function syncOpenOrdersByTracking(array &$stats, int $chunkSize): void
    {
        $terminal = [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED];

        Order::query()
            ->whereNotNull('postex_tracking_number')
            ->where('postex_tracking_number', '!=', '')
            ->whereNotIn('status', $terminal)
            ->orderBy('id')
            ->chunkById($chunkSize, function ($orders) use (&$stats) {
                $trackingMap = [];
                foreach ($orders as $order) {
                    $tn = (string) $order->postex_tracking_number;
                    $trackingMap[$tn] = $order;
                }

                if ($trackingMap === []) {
                    return;
                }

                $statusByTracking = $this->fetchStatuses(array_keys($trackingMap));

                foreach ($trackingMap as $tracking => $order) {
                    $payload = $statusByTracking[$tracking] ?? null;
                    if ($payload === null) {
                        continue;
                    }

                    $stats['checked']++;
                    try {
                        $result = $this->applyToOrder(
                            $order,
                            $payload['status'],
                            $payload['status_id']
                        );
                        if ($result['postex_changed']) {
                            $stats['updated_postex']++;
                        }
                        if ($result['shop_changed']) {
                            $stats['updated_shop']++;
                            $mapped = $this->mapper->mapToShopStatus($payload['status'], $payload['status_id']);
                            if ($mapped === OrderStatus::DELIVERED) {
                                $stats['delivered']++;
                                $this->tryMarkPaidFromPostEx($order->fresh() ?? $order, $stats);
                            }
                        }
                    } catch (Exception $exception) {
                        $stats['errors']++;
                        Log::warning('PostEx status sync failed for order ' . $order->id . ': ' . $exception->getMessage());
                    }
                }
            });
    }

    /**
     * For delivered unpaid PostEx parcels, call payment-status and mark Paid when settled.
     *
     * @param  array{checked: int, updated_postex: int, updated_shop: int, delivered: int, paid: int, payment_checked: int, errors: int}  $stats
     */
    protected function syncSettledPayments(array &$stats, int $chunkSize): void
    {
        Order::query()
            ->whereNotNull('postex_tracking_number')
            ->where('postex_tracking_number', '!=', '')
            ->where('payment_status', PaymentStatus::UNPAID)
            ->where('status', OrderStatus::DELIVERED)
            ->where('updated_at', '>=', Carbon::now()->subDays(120))
            ->orderBy('id')
            ->chunkById($chunkSize, function ($orders) use (&$stats) {
                foreach ($orders as $order) {
                    if ($this->tryMarkPaidFromPostEx($order, $stats)) {
                        // counted inside helper
                    }
                }
            });
    }

    /**
     * @param  array{checked?: int, updated_postex?: int, updated_shop?: int, delivered?: int, paid: int, payment_checked: int, errors: int}  $stats
     */
    protected function tryMarkPaidFromPostEx(Order $order, array &$stats): bool
    {
        $order = $order->fresh() ?? $order;
        if ((int) $order->payment_status === PaymentStatus::PAID) {
            return false;
        }
        if ((int) $order->status !== OrderStatus::DELIVERED) {
            return false;
        }

        $tracking = trim((string) $order->postex_tracking_number);
        if ($tracking === '') {
            return false;
        }

        $stats['payment_checked'] = (int) ($stats['payment_checked'] ?? 0) + 1;

        try {
            $raw = $this->apiClient->paymentStatus($tracking);
            if (!$this->isPaymentSettled($raw)) {
                return false;
            }
            $this->orderService->applyExternalPaid($order);
            $stats['paid'] = (int) ($stats['paid'] ?? 0) + 1;
            Log::info('PostEx auto-paid order ' . $order->id . ' (' . $tracking . ')');

            return true;
        } catch (Exception $exception) {
            $stats['errors'] = (int) ($stats['errors'] ?? 0) + 1;
            Log::info('PostEx payment-status failed for order ' . $order->id . ': ' . $exception->getMessage());

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public function isPaymentSettled(array $response): bool
    {
        $dist = $response['dist'] ?? null;
        if (is_array($dist) && array_is_list($dist)) {
            $dist = $dist[0] ?? [];
        }
        if (!is_array($dist)) {
            return false;
        }

        foreach (['settled', 'isSettled', 'paymentSettled', 'is_settled', 'Settled', 'isPaymentSettled'] as $key) {
            if (!array_key_exists($key, $dist)) {
                continue;
            }
            $value = $dist[$key];
            if ($value === true || $value === 1 || $value === '1') {
                return true;
            }
            if (is_string($value)) {
                $normalized = strtolower(trim($value));
                if (in_array($normalized, ['true', 'yes', 'settled', 'paid', 'payment settled'], true)) {
                    return true;
                }
                if ($normalized === 'false' || $normalized === 'no' || $normalized === 'unsettled' || $normalized === 'pending') {
                    return false;
                }
            }
            if ($value === false || $value === 0 || $value === '0') {
                return false;
            }
        }

        // Prefer explicit settlement/payment fields — do NOT use parcel transactionStatus (Delivered ≠ Paid).
        foreach (['settlementStatus', 'SettlementStatus', 'paymentStatus', 'PaymentStatus', 'payment_status'] as $key) {
            if (!array_key_exists($key, $dist)) {
                continue;
            }
            $status = strtolower(trim((string) $dist[$key]));
            if ($status === '') {
                continue;
            }
            if (
                str_contains($status, 'settled')
                || $status === 'paid'
                || str_contains($status, 'payment completed')
                || str_contains($status, 'payment received')
            ) {
                return true;
            }
            if (
                str_contains($status, 'unsettled')
                || str_contains($status, 'pending')
                || str_contains($status, 'not settled')
            ) {
                return false;
            }
        }

        $cpr = $dist['cprNumber']
            ?? $dist['CPRNumber']
            ?? $dist['cpr']
            ?? $dist['reservePaymentCpr']
            ?? $dist['upfrontPaymentCpr']
            ?? null;
        $paymentDate = $dist['paymentDate']
            ?? $dist['PaymentDate']
            ?? $dist['reservePaymentDate']
            ?? $dist['upfrontPaymentDate']
            ?? null;

        // CPR + payment date is PostEx's practical "money transferred" signal.
        return $cpr !== null && $cpr !== '' && $paymentDate !== null && $paymentDate !== '';
    }

    /**
     * @return array{postex_changed: bool, shop_changed: bool}
     */
    public function applyToOrder(Order $order, string $postexStatus, int|string|null $statusId = null): array
    {
        $result = ['postex_changed' => false, 'shop_changed' => false];

        $previousPostex = (string) ($order->postex_status ?? '');
        if ($this->mapper->normalize($previousPostex) !== $this->mapper->normalize($postexStatus)) {
            $order->postex_status = $postexStatus;
            $order->save();
            $result['postex_changed'] = true;
            $order = $order->fresh();
        }

        $mapped = $this->mapper->mapToShopStatus($postexStatus, $statusId);
        if ($mapped === null) {
            return $result;
        }

        if (!$this->mapper->canApply((int) $order->status, $mapped)) {
            return $result;
        }

        $reason = null;
        if (in_array($mapped, [OrderStatus::CANCELED, OrderStatus::REJECTED], true)) {
            $reason = 'Synced from PostEx: ' . $postexStatus;
        }

        $this->orderService->applyExternalStatus($order, $mapped, $reason);
        $result['shop_changed'] = true;

        if ($mapped === OrderStatus::DELIVERED) {
            Log::info('PostEx auto-delivered order ' . $order->id . ' (' . $order->postex_tracking_number . ')');
        }

        // Professional return: when PostEx marks Returned → create/accept Return & Refund + stock/wallet.
        if ($mapped === OrderStatus::REJECTED && $this->isPostExReturnedStatus($postexStatus, $statusId)) {
            app(\App\Services\OrderReturnFulfillmentService::class)
                ->fulfillFromPostEx($order->fresh(), $postexStatus);
        }

        return $result;
    }

    protected function isPostExReturnedStatus(string $postexStatus, int|string|null $statusId = null): bool
    {
        if ((int) $statusId === 6) {
            return true;
        }
        $key = $this->mapper->normalize($postexStatus);

        return str_contains($key, 'returned') && !str_contains($key, 'out for return');
    }

    /**
     * @param  list<string>  $trackingNumbers
     * @return array<string, array{status: string, status_id: int|null}>
     */
    protected function fetchStatuses(array $trackingNumbers): array
    {
        $out = [];

        try {
            $response = $this->apiClient->trackBulkOrders($trackingNumbers);
            foreach ($this->extractStatusRows($response) as $tracking => $payload) {
                $out[$tracking] = $payload;
            }
        } catch (Exception $exception) {
            Log::info('PostEx track-bulk failed, falling back to single track: ' . $exception->getMessage());
        }

        foreach ($trackingNumbers as $tracking) {
            if (isset($out[$tracking])) {
                continue;
            }
            try {
                $raw = $this->apiClient->trackOrder($tracking);
                $payload = $this->extractSingleStatusPayload($raw);
                if ($payload !== null) {
                    $out[$tracking] = $payload;
                }
            } catch (Exception $exception) {
                Log::info('PostEx track failed for ' . $tracking . ': ' . $exception->getMessage());
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{status: string, status_id: int|null}>
     */
    protected function extractStatusRows(array $response): array
    {
        $dist = $response['dist'] ?? null;
        $rows = [];

        if (is_array($dist) && array_is_list($dist)) {
            $rows = $dist;
        } elseif (is_array($dist)) {
            $rows = [$dist];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $tracking = trim((string) ($row['trackingNumber'] ?? $row['TrackingNumber'] ?? ''));
            $status = (string) (
                $row['transactionStatus']
                ?? $row['orderStatus']
                ?? $row['shipmentStatus']
                ?? $row['status']
                ?? ''
            );
            $statusId = $row['transactionStatusId']
                ?? $row['orderStatusId']
                ?? $row['statusId']
                ?? null;
            if ($tracking !== '' && ($status !== '' || $statusId !== null)) {
                $out[$tracking] = [
                    'status'    => $status !== '' ? $status : (string) $statusId,
                    'status_id' => is_numeric($statusId) ? (int) $statusId : null,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{status: string, status_id: int|null}|null
     */
    protected function extractSingleStatusPayload(array $raw): ?array
    {
        $dist = $raw['dist'] ?? null;
        if (is_array($dist) && array_is_list($dist)) {
            $dist = $dist[0] ?? [];
        }
        if (!is_array($dist)) {
            return null;
        }

        $status = $dist['transactionStatus']
            ?? $dist['orderStatus']
            ?? $dist['shipmentStatus']
            ?? $dist['status']
            ?? null;
        $statusId = $dist['transactionStatusId']
            ?? $dist['orderStatusId']
            ?? $dist['statusId']
            ?? null;

        // Some track payloads only expose the latest step in history.
        if (($status === null || $status === '') && $statusId === null) {
            $history = $dist['transactionStatusHistory']
                ?? $dist['trackingHistory']
                ?? $dist['history']
                ?? [];
            if (is_array($history) && $history !== []) {
                $last = end($history);
                if (is_array($last)) {
                    $status = $last['transactionStatus']
                        ?? $last['transactionStatusMessage']
                        ?? $last['statusMessage']
                        ?? $last['status']
                        ?? null;
                    $statusId = $last['transactionStatusId']
                        ?? $last['orderStatusId']
                        ?? $last['statusId']
                        ?? $last['transactionStatusMessageCode']
                        ?? null;
                }
            }
        }

        if (($status === null || $status === '') && $statusId === null) {
            return null;
        }

        return [
            'status'    => $status !== null && $status !== '' ? (string) $status : (string) $statusId,
            'status_id' => is_numeric($statusId) ? (int) $statusId : null,
        ];
    }

    /**
     * @return list<string>
     */
    protected function extractTrackingNumbers(array $response): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (array $row) => $row['tracking'],
            $this->extractDeliveredRows($response)
        ))));
    }

    /**
     * @return list<array{tracking: string, order_ref: string}>
     */
    protected function extractDeliveredRows(array $response): array
    {
        $rows = $response['dist'] ?? $response;
        if (!is_array($rows)) {
            return [];
        }
        if (isset($rows['trackingNumber']) || isset($rows['TrackingNumber']) || isset($rows['orderRefNumber'])) {
            $rows = [$rows];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $tn = trim((string) ($row['trackingNumber'] ?? $row['TrackingNumber'] ?? ''));
            $ref = trim((string) (
                $row['orderRefNumber']
                ?? $row['OrderRefNumber']
                ?? $row['merchantOrderId']
                ?? $row['orderRef']
                ?? ''
            ));
            if ($tn === '' && $ref === '') {
                continue;
            }
            $out[] = [
                'tracking'  => $tn,
                'order_ref' => $ref,
            ];
        }

        return $out;
    }

    /**
     * Match PostEx delivered rows by tracking number and/or merchant orderRefNumber.
     *
     * @param  list<array{tracking: string, order_ref: string}>  $rows
     * @return \Illuminate\Support\Collection<int, Order>
     */
    protected function findOpenOrdersForDeliveredRows(array $rows)
    {
        $terminal = [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED];
        $trackings = array_values(array_unique(array_filter(array_map(
            static fn (array $r) => $r['tracking'],
            $rows
        ))));
        $refs = array_values(array_unique(array_filter(array_map(
            static fn (array $r) => $r['order_ref'],
            $rows
        ))));

        if ($trackings === [] && $refs === []) {
            return collect();
        }

        return Order::query()
            ->whereNotIn('status', $terminal)
            ->where(function ($q) use ($trackings, $refs) {
                if ($trackings !== []) {
                    $q->orWhereIn('postex_tracking_number', $trackings);
                }
                if ($refs !== []) {
                    $q->orWhereIn('order_serial_no', $refs);
                }
            })
            ->get();
    }
}
