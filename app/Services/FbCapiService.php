<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Jobs\SendFbCapiEvent;
use App\Models\MetaCapiEvent;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;

class FbCapiService
{
    /**
     * Normalize + hash PII for Meta CAPI (never hash fbp/fbc/ip/ua).
     */
    public function hashData(?string $data): ?string
    {
        if ($data === null) {
            return null;
        }
        $trimmed = trim($data);
        if ($trimmed === '') {
            return null;
        }
        // Already hashed (64 hex chars)
        if (preg_match('/^[a-f0-9]{64}$/i', $trimmed)) {
            return strtolower($trimmed);
        }

        return hash('sha256', mb_strtolower($trimmed, 'UTF-8'));
    }

    /**
     * Pakistan-friendly phone normalization → digits with country code (no +).
     */
    public function normalizePhone(?string $phone, ?string $countryCode = null): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if ($digits === '') {
            return null;
        }

        $cc = preg_replace('/\D+/', '', (string) ($countryCode ?: '92')) ?: '92';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && !str_starts_with($digits, $cc)) {
            $digits = $cc . substr($digits, 1);
        }
        if ($cc === '92' && strlen($digits) === 10 && str_starts_with($digits, '3')) {
            $digits = '92' . $digits;
        }
        if (!str_starts_with($digits, $cc) && strlen($digits) <= 11) {
            $digits = $cc . ltrim($digits, '0');
        }

        return $digits !== '' ? $digits : null;
    }

    public function buildUserData(array $userData): array
    {
        $formatted = [
            'client_ip_address' => Request::ip(),
            'client_user_agent' => Request::header('User-Agent'),
        ];

        $email = $userData['email'] ?? $userData['em'] ?? null;
        if ($email) {
            $formatted['em'] = $this->hashData(trim(mb_strtolower((string) $email, 'UTF-8')));
        }

        $phone = $userData['phone'] ?? $userData['ph'] ?? null;
        $normalizedPhone = $this->normalizePhone(
            $phone !== null ? (string) $phone : null,
            $userData['country_code'] ?? null
        );
        if ($normalizedPhone) {
            $formatted['ph'] = $this->hashData($normalizedPhone);
        }

        foreach (['first_name' => 'fn', 'fn' => 'fn', 'last_name' => 'ln', 'ln' => 'ln'] as $in => $out) {
            if (!empty($userData[$in]) && empty($formatted[$out])) {
                $formatted[$out] = $this->hashData((string) $userData[$in]);
            }
        }

        if (!empty($userData['city'])) {
            $formatted['ct'] = $this->hashData((string) $userData['city']);
        }
        if (!empty($userData['state'])) {
            $formatted['st'] = $this->hashData((string) $userData['state']);
        }
        if (!empty($userData['zip']) || !empty($userData['zip_code']) || !empty($userData['zp'])) {
            $formatted['zp'] = $this->hashData((string) ($userData['zip'] ?? $userData['zip_code'] ?? $userData['zp']));
        }
        if (!empty($userData['country']) || !empty($userData['country_code'])) {
            $country = strtolower(trim((string) ($userData['country'] ?? $userData['country_code'])));
            if (strlen($country) > 2) {
                // Prefer ISO2 when only calling code / name present — map common PK
                $country = ($country === 'pakistan' || $country === '92') ? 'pk' : substr($country, 0, 2);
            }
            $formatted['country'] = $this->hashData($country);
        }
        if (!empty($userData['external_id']) || !empty($userData['user_id'])) {
            $formatted['external_id'] = $this->hashData((string) ($userData['external_id'] ?? $userData['user_id']));
        }

        $fbp = $userData['fbp'] ?? Request::cookie('_fbp');
        $fbc = $userData['fbc'] ?? Request::cookie('_fbc');
        if (!empty($fbp) && is_string($fbp)) {
            $formatted['fbp'] = $fbp;
        }
        if (!empty($fbc) && is_string($fbc)) {
            $formatted['fbc'] = $fbc;
        }

        return array_filter($formatted, static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Queue a non-Purchase (or generic) CAPI event. Not idempotent beyond Meta's event_id.
     */
    public function dispatchEvent(
        $eventName,
        $userData,
        $customData = [],
        $eventId = null,
        $eventSourceUrl = null,
        string $actionSource = 'website'
    ): void {
        $eventName = (string) $eventName;
        if ($eventName === '') {
            return;
        }

        // Purchase must go through sendPurchaseEvent / outbox — never trust browser Purchase payloads.
        if (strcasecmp($eventName, 'Purchase') === 0) {
            Log::info('FB CAPI: ignored browser Purchase mirror; server outbox is authoritative');
            return;
        }

        $formattedUserData = $this->buildUserData(is_array($userData) ? $userData : []);
        $customData = $this->normalizeCustomData(is_array($customData) ? $customData : []);

        $eventData = [
            'event_source_url' => $eventSourceUrl ?: (Request::header('Referer') ?: url()->current()),
            'action_source' => $actionSource ?: 'website',
            'event_id' => $eventId,
        ];

        // Never use dispatchAfterResponse — FastCGI/cPanel often never runs terminating callbacks,
        // which leaves Pixel events without a matching CAPI mirror (Meta "event coverage" diagnostic).
        $this->dispatchCapiJob($eventName, $eventData, $formattedUserData, $customData, null);
    }

    /**
     * Queue/send a CAPI job in a way that actually runs on shared hosting.
     * sync driver → inline; async → normal queue dispatch (not afterResponse).
     */
    public function dispatchCapiJob(
        string $eventName,
        array $eventData,
        array $formattedUserData,
        $customData,
        ?int $outboxId = null
    ): void {
        if (config('queue.default') === 'sync') {
            SendFbCapiEvent::dispatchSync($eventName, $eventData, $formattedUserData, $customData, $outboxId);
            return;
        }

        SendFbCapiEvent::dispatch($eventName, $eventData, $formattedUserData, $customData, $outboxId);
    }

    /**
     * Run Purchase outbox work without afterResponse (FastCGI-safe).
     */
    public function runPurchaseReliably(callable $callback): void
    {
        if (config('queue.default') === 'sync') {
            $callback();
            return;
        }

        dispatch($callback);
    }

    /**
     * Meta requires ISO-4217 currency codes (e.g. PKR). Store display codes like "Rs" must be mapped.
     */
    public function metaCurrencyCode(?string $code): string
    {
        $raw = strtoupper(trim((string) $code));
        if ($raw === '' || $raw === 'RS' || $raw === 'RS.' || $raw === 'PKR.' || $raw === 'RUPEE' || $raw === 'RUPEES') {
            return 'PKR';
        }
        // Already ISO-ish (3 letters)
        if (preg_match('/^[A-Z]{3}$/', $raw)) {
            return $raw;
        }

        return 'PKR';
    }

    public function normalizeCustomData(array $customData): array
    {
        if (isset($customData['content_ids']) && is_array($customData['content_ids'])) {
            $customData['content_ids'] = array_values(array_map(
                static fn ($id) => (string) $id,
                array_filter($customData['content_ids'], static fn ($id) => $id !== null && $id !== '')
            ));
        }
        if (isset($customData['value'])) {
            $customData['value'] = round((float) $customData['value'], 2);
        }
        if (isset($customData['num_items'])) {
            $customData['num_items'] = (int) $customData['num_items'];
        }
        if (array_key_exists('currency', $customData)) {
            $customData['currency'] = $this->metaCurrencyCode(
                $customData['currency'] !== null ? (string) $customData['currency'] : null
            );
        }

        return $customData;
    }

    /**
     * Authoritative Purchase for an order. Idempotent via meta_capi_events outbox.
     * Only call when the conversion is legitimate (COD placed, or online paid, POS paid, etc.).
     */
    public function sendPurchaseEvent(Order $order, array $clickIds = [], string $actionSource = 'website'): void
    {
        $order->loadMissing(['user', 'orderProducts', 'shippingAddress']);

        if (!$order->order_serial_no) {
            Log::warning('FB CAPI Purchase skipped: missing order_serial_no', ['order_id' => $order->id]);
            return;
        }

        $eventId = 'purchase_' . $order->order_serial_no;

        $userData = [];
        $user = $order->user;
        $shipping = $order->shippingAddress;

        if ($user) {
            $userData['email'] = $user->email;
            $userData['phone'] = $user->phone;
            $userData['country_code'] = $user->country_code ?? null;
            $userData['user_id'] = $user->id;
            $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
            $userData['first_name'] = $nameParts[0] ?? null;
            if (count($nameParts) > 1) {
                $userData['last_name'] = end($nameParts);
            }
        }

        if ($shipping) {
            if (empty($userData['email']) && !empty($shipping->email)) {
                $userData['email'] = $shipping->email;
            }
            if (empty($userData['phone']) && !empty($shipping->phone)) {
                $userData['phone'] = $shipping->phone;
            }
            if (empty($userData['country_code']) && !empty($shipping->country_code)) {
                $userData['country_code'] = $shipping->country_code;
            }
            if (empty($userData['first_name']) && !empty($shipping->full_name)) {
                $nameParts = preg_split('/\s+/', trim((string) $shipping->full_name)) ?: [];
                $userData['first_name'] = $nameParts[0] ?? null;
                if (count($nameParts) > 1) {
                    $userData['last_name'] = end($nameParts);
                }
            }
            if (!empty($shipping->city)) {
                $userData['city'] = $shipping->city;
            }
            if (!empty($shipping->state)) {
                $userData['state'] = $shipping->state;
            }
            if (!empty($shipping->zip_code)) {
                $userData['zip_code'] = $shipping->zip_code;
            }
            if (!empty($shipping->country_code)) {
                $userData['country'] = $shipping->country_code;
            } elseif (!empty($shipping->country)) {
                $userData['country'] = $shipping->country;
            }
        }

        $fbp = $clickIds['fbp'] ?? $order->meta_fbp ?? null;
        $fbc = $clickIds['fbc'] ?? $order->meta_fbc ?? null;
        if ($fbp) {
            $userData['fbp'] = $fbp;
        }
        if ($fbc) {
            $userData['fbc'] = $fbc;
        }

        $contentIds = [];
        $contents = [];
        foreach ($order->orderProducts as $item) {
            if ($item->product_id === null) {
                continue;
            }
            $pid = (string) $item->product_id;
            $contentIds[] = $pid;
            $contents[] = [
                'id' => $pid,
                'quantity' => (int) abs($item->quantity ?: 1),
                'item_price' => round((float) $item->price, 2),
            ];
        }

        $currencyId = \Dipokhalder\Settings\Facades\Settings::group('site')->get('site_default_currency');
        $currency = \App\Models\Currency::find($currencyId);
        $currencyCode = $this->metaCurrencyCode($currency?->code);

        $customData = $this->normalizeCustomData([
            'value' => (float) $order->total,
            'currency' => $currencyCode,
            'content_type' => 'product',
            'content_ids' => $contentIds,
            'contents' => $contents,
            'num_items' => array_sum(array_column($contents, 'quantity')) ?: count($contentIds),
            'order_id' => $order->order_serial_no,
        ]);

        $formattedUserData = $this->buildUserData($userData);
        $eventData = [
            // Prefer live request URL / referer so CAPI aligns with the browser Purchase page.
            'event_source_url' => Request::header('Referer')
                ?: (Request::fullUrl() ?: url('/checkout')),
            'action_source' => $actionSource ?: 'website',
            'event_id' => $eventId,
        ];

        $payload = [
            'event_name' => 'Purchase',
            'event_data' => $eventData,
            'user_data' => $formattedUserData,
            'custom_data' => $customData,
        ];

        $record = null;
        DB::transaction(function () use ($eventId, $order, $actionSource, $payload, &$record) {
            $record = MetaCapiEvent::query()
                ->where('event_name', 'Purchase')
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($record && $record->isDelivered()) {
                return;
            }

            if (!$record) {
                $record = MetaCapiEvent::create([
                    'event_name' => 'Purchase',
                    'event_id' => $eventId,
                    'action_source' => $actionSource ?: 'website',
                    'order_id' => $order->id,
                    'status' => MetaCapiEvent::STATUS_PENDING,
                    'attempts' => 0,
                    'payload' => $payload,
                ]);
            } else {
                // Refresh payload for retries (e.g. products loaded later) but keep event_id.
                $record->payload = $payload;
                $record->action_source = $actionSource ?: $record->action_source;
                $record->order_id = $order->id;
                if ($record->status === MetaCapiEvent::STATUS_DELIVERED) {
                    return;
                }
                if ($record->status !== MetaCapiEvent::STATUS_PROCESSING) {
                    $record->status = MetaCapiEvent::STATUS_PENDING;
                }
                $record->save();
            }
        });

        if (!$record || $record->isDelivered()) {
            return;
        }

        $this->dispatchCapiJob('Purchase', $eventData, $formattedUserData, $customData, $record->id);
    }

    /**
     * Fire Purchase when an order first becomes a legitimate conversion.
     */
    public function sendPurchaseForPaidOrCodOrder(Order $order, array $clickIds = [], string $actionSource = 'website'): void
    {
        $this->sendPurchaseEvent($order, $clickIds, $actionSource);
    }
}
