<?php

namespace App\Services\PostEx;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Exceptions\PostExApiException;
use App\Models\Order;
use App\Services\OrderTrackingNotificationBuilder;
use Exception;
use Illuminate\Support\Facades\Log;

class PostExOrderService
{
    public function __construct(
        protected PostExSettingsService $settingsService,
        protected PostExApiClient $apiClient
    ) {}

    /**
     * @throws Exception
     */
    public function createShipment(Order $order): array
    {
        $this->assertEnabled();

        $orderStatus = (int) ($order->status ?? 0);
        if (in_array($orderStatus, [
            OrderStatus::DELIVERED,
            OrderStatus::CANCELED,
            OrderStatus::REJECTED,
        ], true)) {
            throw new Exception('PostEx booking is not allowed for delivered, canceled, or rejected orders.', 422);
        }

        $postexStatus = strtolower(trim((string) ($order->postex_status ?? '')));
        $isCancelled  = $postexStatus !== '' && (
            str_contains($postexStatus, 'cancel') || str_contains($postexStatus, 'cancelled')
        );

        if (!empty($order->postex_tracking_number) && !$isCancelled) {
            throw new Exception('This order is already booked with PostEx.', 422);
        }

        // Previous PostEx cancel left tracking on the row — clear before rebook.
        if (!empty($order->postex_tracking_number) && $isCancelled) {
            $order->forceFill([
                'postex_tracking_number' => null,
                'postex_booked_at'       => null,
            ])->save();
        }

        $order->loadMissing(['shippingAddress', 'orderProducts.product']);

        if ($order->order_type !== OrderType::DELIVERY) {
            throw new Exception('PostEx shipment is only available for delivery orders.', 422);
        }

        $address = $order->shippingAddress;
        if (!$address) {
            throw new Exception('Shipping address is required to book with PostEx.', 422);
        }

        $settings = $this->settingsService->list();
        $payload  = $this->buildCreateOrderPayload($order, $address, $settings);

        try {
            $response = $this->apiClient->createOrder($payload);
        } catch (PostExApiException $exception) {
            throw new Exception($exception->getMessage(), 422);
        }

        $dist = $response['dist'] ?? [];
        $order->update([
            'postex_tracking_number' => $dist['trackingNumber'] ?? null,
            'postex_status'          => $dist['orderStatus'] ?? null,
            'postex_booked_at'       => now(),
        ]);

        $freshOrder = $order->fresh([
            'user',
            'address',
            'shippingAddress',
            'outletAddress',
            'orderProducts.product',
            'paymentMethod',
            'returnAndRefund',
        ]);

        // Never block the HTTP response on mail/push — SMTP hangs show up as
        // browser ERR_HTTP2_PROTOCOL_ERROR / failed network requests.
        if (!empty($freshOrder?->postex_tracking_number)) {
            $orderId = (int) $freshOrder->id;
            dispatch(function () use ($orderId) {
                try {
                    $booked = Order::query()
                        ->with(['shippingAddress', 'user'])
                        ->find($orderId);
                    if ($booked && !empty($booked->postex_tracking_number)) {
                        (new OrderTrackingNotificationBuilder($booked))->send();
                    }
                } catch (\Throwable $exception) {
                    Log::info('PostEx tracking notification failed: '.$exception->getMessage());
                }
            })->afterResponse();
        }

        return [
            'order'  => $freshOrder,
            'postex' => $response,
        ];
    }

    /**
     * @throws Exception
     */
    public function track(Order $order): array
    {
        $this->assertEnabled();
        $tracking = $this->trackingNumber($order);

        try {
            return $this->apiClient->trackOrder($tracking);
        } catch (PostExApiException $exception) {
            throw new Exception($exception->getMessage(), 422);
        }
    }

    /**
     * Safe customer-facing PostEx tracking (null if not booked / PostEx off / API error).
     */
    public function publicTrackingForOrder(Order $order): ?array
    {
        if (empty($order->postex_tracking_number)) {
            return null;
        }

        if (!$this->settingsService->isEnabled() || !$this->apiClient->isConfigured()) {
            return [
                'tracking_number' => (string) $order->postex_tracking_number,
                'status'          => $order->postex_status,
                'history'         => [],
                'available'       => false,
                'message'         => 'Courier live tracking is temporarily unavailable.',
            ];
        }

        try {
            $raw = $this->apiClient->trackOrder((string) $order->postex_tracking_number);

            return $this->normalizePublicTracking($raw, (string) $order->postex_tracking_number, $order->postex_status);
        } catch (Exception $exception) {
            Log::info('PostEx public track failed: ' . $exception->getMessage());

            return [
                'tracking_number' => (string) $order->postex_tracking_number,
                'status'          => $order->postex_status,
                'history'         => [],
                'available'       => false,
                'message'         => 'Courier live tracking is temporarily unavailable.',
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{tracking_number: string, status: ?string, history: array<int, array{status: string, date: ?string, code: ?string}>, available: bool, message: ?string}
     */
    protected function normalizePublicTracking(array $raw, string $fallbackTracking, ?string $fallbackStatus): array
    {
        $dist = $raw['dist'] ?? null;
        if (is_array($dist) && array_is_list($dist)) {
            $dist = $dist[0] ?? [];
        }
        if (!is_array($dist)) {
            $dist = [];
        }

        $status = $dist['transactionStatus']
            ?? $dist['orderStatus']
            ?? $dist['shipmentStatus']
            ?? $fallbackStatus;

        $tracking = $dist['trackingNumber'] ?? $fallbackTracking;

        $historyRaw = $dist['transactionStatusHistory']
            ?? $dist['trackingHistory']
            ?? $dist['history']
            ?? [];

        if (!is_array($historyRaw)) {
            $historyRaw = [];
        }

        $history = [];
        foreach ($historyRaw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $message = $row['transactionStatusMessage']
                ?? $row['statusMessage']
                ?? $row['message']
                ?? $row['status']
                ?? null;
            if ($message === null || $message === '') {
                continue;
            }
            $history[] = [
                'status' => (string) $message,
                'date'   => isset($row['transactionStatusDate'])
                    ? (string) $row['transactionStatusDate']
                    : (isset($row['date']) ? (string) $row['date'] : null),
                'code'   => isset($row['transactionStatusMessageCode'])
                    ? (string) $row['transactionStatusMessageCode']
                    : (isset($row['code']) ? (string) $row['code'] : null),
            ];
        }

        return [
            'tracking_number' => (string) $tracking,
            'status'          => $status !== null && $status !== '' ? (string) $status : null,
            'history'         => $history,
            'available'       => true,
            'message'         => null,
        ];
    }

    /**
     * @throws Exception
     */
    public function cancel(Order $order): array
    {
        $this->assertEnabled();
        $tracking = $this->trackingNumber($order);

        $response = [];
        try {
            $response = $this->apiClient->cancelOrder($tracking);
        } catch (PostExApiException $exception) {
            // Already cancelled on PostEx portal — still clear local booking so we can rebook.
            $msg = strtolower($exception->getMessage());
            $alreadyGone = str_contains($msg, 'cancel')
                || str_contains($msg, 'not found')
                || str_contains($msg, 'already');
            if (!$alreadyGone) {
                throw new Exception($exception->getMessage(), 422);
            }
            $response = ['statusMessage' => $exception->getMessage()];
        }

        $this->clearLocalBooking($order);

        return $response;
    }

    /**
     * Drop local PostEx fields only (no PostEx API). Use when cancelled on PostEx portal already.
     */
    public function clearLocalBooking(Order $order): Order
    {
        $order->update([
            'postex_tracking_number' => null,
            'postex_status'          => 'Cancelled',
            'postex_booked_at'       => null,
        ]);

        return $order->fresh([
            'user',
            'address',
            'shippingAddress',
            'outletAddress',
            'orderProducts.product',
            'paymentMethod',
            'returnAndRefund',
        ]) ?? $order;
    }

    /**
     * @throws Exception
     */
    public function paymentStatus(Order $order): array
    {
        $this->assertEnabled();
        $tracking = $this->trackingNumber($order);

        try {
            return $this->apiClient->paymentStatus($tracking);
        } catch (PostExApiException $exception) {
            throw new Exception($exception->getMessage(), 422);
        }
    }

    /**
     * @throws Exception
     */
    public function airwayBill(Order $order): \Illuminate\Http\Client\Response
    {
        $this->assertEnabled();
        $tracking = $this->trackingNumber($order);

        return $this->apiClient->getAirwayBill([$tracking]);
    }

    /**
     * Bulk PostEx airway bill PDF (PostEx lays out ~3 labels per A4 page).
     * Accepts up to 10 tracking numbers per PostEx API call.
     *
     * @param  array<int>  $orderIds
     * @return array{response: \Illuminate\Http\Client\Response, tracking_numbers: array<int, string>, skipped: int}
     *
     * @throws Exception
     */
    public function bulkAirwayBill(array $orderIds): array
    {
        $this->assertEnabled();

        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if ($ids === []) {
            throw new Exception('Select at least one order.', 422);
        }

        $orders = Order::query()
            ->whereIn('id', $ids)
            ->whereNotNull('postex_tracking_number')
            ->where('postex_tracking_number', '!=', '')
            ->get(['id', 'postex_tracking_number', 'order_serial_no']);

        $trackingNumbers = $orders
            ->pluck('postex_tracking_number')
            ->map(static fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $skipped = count($ids) - $orders->count();

        if ($trackingNumbers === []) {
            throw new Exception(
                'None of the selected orders have a PostEx tracking number. Book PostEx first, then print airway bills.',
                422
            );
        }

        if (count($trackingNumbers) > 10) {
            throw new Exception(
                'PostEx allows at most 10 airway bills per print. Selected booked orders: '
                .count($trackingNumbers)
                .'. Print in batches of 10.',
                422
            );
        }

        return [
            'response'          => $this->apiClient->getAirwayBill($trackingNumbers),
            'tracking_numbers'  => $trackingNumbers,
            'skipped'           => max(0, $skipped),
        ];
    }

    protected function buildCreateOrderPayload(Order $order, $address, array $settings): array
    {
        $items = max(1, (int) $order->orderProducts->sum(fn ($line) => abs((int) $line->quantity)));

        $orderType = (string) ($settings['postex_default_order_type'] ?? 'Normal');
        if ($orderType === 'Reversed') {
            $orderType = 'Reverse';
        }

        $cityName = $this->resolveCityName($address);
        if ($cityName === '') {
            throw new Exception(
                'Shipping city is missing. Edit the order address and set a city before booking PostEx.',
                422
            );
        }

        $cityName = $this->matchOperationalCityName($cityName);

        $payload = [
            'orderRefNumber'  => (string) $order->order_serial_no,
            // Prepaid orders must not be collected as COD by the courier.
            'invoicePayment'  => (int) $order->payment_status === \App\Enums\PaymentStatus::PAID ? '0' : (string) $order->total,
            'orderDetail'     => $this->buildOrderDetail($order),
            'customerName'    => (string) $address->full_name,
            'customerPhone'   => $this->normalizePhone((string) $address->phone, (string) $address->country_code),
            // Include city in the street line too — PostEx airway bill often prints this block.
            'deliveryAddress' => trim(implode(', ', array_filter([
                $address->address,
                $cityName,
                $address->state,
                $address->zip_code,
            ]))),
            'cityName'        => $cityName,
            'invoiceDivision' => (int) ($settings['postex_invoice_division'] ?? 1),
            'items'           => $items,
            'orderType'       => $orderType,
        ];

        if (!empty($settings['postex_pickup_address_code'])) {
            $payload['pickupAddressCode'] = (string) $settings['postex_pickup_address_code'];
        }

        if (!empty($order->note)) {
            $payload['transactionNotes'] = (string) $order->note;
        }

        if (!empty($settings['postex_booking_weight'])) {
            $payload['bookingWeight'] = (float) $settings['postex_booking_weight'];
        }

        return $payload;
    }

    /**
     * Prefer dedicated city field; fall back to parsing free-text address.
     */
    protected function resolveCityName($address): string
    {
        $city = trim((string) ($address->city ?? ''));
        if ($city !== '') {
            return $city;
        }

        $haystack = trim(implode(' ', array_filter([
            $address->address ?? '',
            $address->state ?? '',
        ])));

        if ($haystack === '') {
            return '';
        }

        // Last comma-separated token often holds the city when city field was left blank.
        $parts = array_values(array_filter(array_map('trim', explode(',', $haystack))));
        if (count($parts) >= 2) {
            $candidate = $parts[count($parts) - 1];
            if ($candidate !== '' && !preg_match('/^\d+$/', $candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Map storefront city names onto PostEx operational city labels when possible.
     */
    protected function matchOperationalCityName(string $cityName): string
    {
        try {
            $raw = $this->apiClient->getOperationalCities();
        } catch (\Throwable $e) {
            Log::info('PostEx operational cities unavailable: '.$e->getMessage());

            return $cityName;
        }

        $names = $this->extractCityNames($raw);
        if ($names === []) {
            return $cityName;
        }

        $needle = mb_strtolower(trim($cityName));
        foreach ($names as $name) {
            if (mb_strtolower(trim($name)) === $needle) {
                return $name;
            }
        }

        foreach ($names as $name) {
            $hay = mb_strtolower(trim($name));
            if ($hay !== '' && (str_contains($hay, $needle) || str_contains($needle, $hay))) {
                return $name;
            }
        }

        return $cityName;
    }

    /**
     * @param  mixed  $raw
     * @return array<int, string>
     */
    protected function extractCityNames($raw): array
    {
        $rows = [];
        if (is_array($raw)) {
            if (isset($raw['dist']) && is_array($raw['dist'])) {
                $rows = $raw['dist'];
            } elseif (array_is_list($raw)) {
                $rows = $raw;
            }
        }

        $names = [];
        foreach ($rows as $row) {
            if (is_string($row) && trim($row) !== '') {
                $names[] = trim($row);
                continue;
            }
            if (!is_array($row)) {
                continue;
            }
            foreach (['cityName', 'CityName', 'operationalCityName', 'name', 'city'] as $key) {
                if (!empty($row[$key]) && is_string($row[$key])) {
                    $names[] = trim($row[$key]);
                    break;
                }
            }
        }

        return array_values(array_unique(array_filter($names)));
    }

    protected function buildOrderDetail(Order $order): string
    {
        $parts = $order->orderProducts->map(function ($line) {
            $name = $line->product?->name ?? 'Item';
            $qty  = abs((int) $line->quantity);

            return $qty . ' x ' . $name;
        })->filter()->values()->all();

        $detail = implode(', ', $parts);

        return $detail !== '' ? $detail : 'Order #' . $order->order_serial_no;
    }

    protected function normalizePhone(string $phone, string $countryCode = ''): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '92') && strlen($digits) >= 12) {
            $digits = '0' . substr($digits, 2);
        }

        if ($digits !== '' && $digits[0] !== '0' && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        return $digits !== '' ? $digits : $phone;
    }

    /**
     * @throws Exception
     */
    protected function trackingNumber(Order $order): string
    {
        if (empty($order->postex_tracking_number)) {
            throw new Exception('No PostEx tracking number found for this order.', 422);
        }

        return (string) $order->postex_tracking_number;
    }

    /**
     * @throws Exception
     */
    protected function assertEnabled(): void
    {
        if (!$this->settingsService->isEnabled()) {
            throw new Exception('PostEx integration is disabled or not configured.', 422);
        }

        if (!$this->apiClient->isConfigured()) {
            throw new Exception('PostEx API token is missing.', 422);
        }
    }
}
