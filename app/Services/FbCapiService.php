<?php

namespace App\Services;

use App\Jobs\SendFbCapiEvent;
use App\Models\Order;
use Illuminate\Support\Facades\Request;

class FbCapiService
{
    private function hashData($data)
    {
        if ($data === null || $data === '') {
            return null;
        }

        return hash('sha256', trim(strtolower((string) $data)));
    }

    public function dispatchEvent($eventName, $userData, $customData = [], $eventId = null, $eventSourceUrl = null, string $actionSource = 'website')
    {
        $formattedUserData = [
            'client_ip_address' => Request::ip(),
            'client_user_agent' => Request::header('User-Agent'),
        ];

        if (!empty($userData['email']) || !empty($userData['em'])) {
            $formattedUserData['em'] = $this->hashData($userData['email'] ?? $userData['em']);
        }
        if (!empty($userData['phone']) || !empty($userData['ph'])) {
            $phone = $userData['phone'] ?? $userData['ph'];
            $formattedUserData['ph'] = $this->hashData(preg_replace('/[^0-9]/', '', (string) $phone));
        }
        if (!empty($userData['first_name']) || !empty($userData['fn'])) {
            $formattedUserData['fn'] = $this->hashData($userData['first_name'] ?? $userData['fn']);
        }
        if (!empty($userData['last_name']) || !empty($userData['ln'])) {
            $formattedUserData['ln'] = $this->hashData($userData['last_name'] ?? $userData['ln']);
        }
        if (!empty($userData['city'])) {
            $formattedUserData['ct'] = $this->hashData($userData['city']);
        }
        if (!empty($userData['state'])) {
            $formattedUserData['st'] = $this->hashData($userData['state']);
        }
        if (!empty($userData['country'])) {
            $formattedUserData['country'] = $this->hashData($userData['country']);
        }
        if (!empty($userData['external_id']) || !empty($userData['user_id'])) {
            $formattedUserData['external_id'] = $this->hashData((string) ($userData['external_id'] ?? $userData['user_id']));
        }

        // Click IDs must NOT be hashed — Meta requires raw _fbp / _fbc values.
        $fbp = $userData['fbp'] ?? Request::cookie('_fbp');
        $fbc = $userData['fbc'] ?? Request::cookie('_fbc');
        if (!empty($fbp)) {
            $formattedUserData['fbp'] = (string) $fbp;
        }
        if (!empty($fbc)) {
            $formattedUserData['fbc'] = (string) $fbc;
        }

        if (is_array($customData)) {
            if (isset($customData['content_ids']) && is_array($customData['content_ids'])) {
                $customData['content_ids'] = array_values(array_map(
                    static fn ($id) => (string) $id,
                    array_filter($customData['content_ids'], static fn ($id) => $id !== null && $id !== '')
                ));
            }
            if (isset($customData['value'])) {
                $customData['value'] = (float) $customData['value'];
            }
        }

        $eventData = [
            'event_source_url' => $eventSourceUrl ?: (Request::header('Referer') ?: Request::url()),
            'action_source' => $actionSource ?: 'website',
        ];

        if ($eventId) {
            $eventData['event_id'] = $eventId;
        }

        SendFbCapiEvent::dispatch($eventName, $eventData, $formattedUserData, $customData);
    }

    public function sendPurchaseEvent(Order $order, array $clickIds = [], string $actionSource = 'website'): void
    {
        $order->loadMissing(['user', 'orderProducts', 'shippingAddress']);

        $userData = [];
        $user = $order->user;
        $shipping = $order->shippingAddress;

        if ($user) {
            $userData['email'] = $user->email;
            $userData['phone'] = $user->phone;
            $userData['user_id'] = $user->id;

            $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
            $userData['first_name'] = $nameParts[0] ?? null;
            if (count($nameParts) > 1) {
                $userData['last_name'] = end($nameParts);
            }
        }

        // Prefer shipping contact when guest/user fields are blank.
        if ($shipping) {
            if (empty($userData['email']) && !empty($shipping->email)) {
                $userData['email'] = $shipping->email;
            }
            if (empty($userData['phone']) && !empty($shipping->phone)) {
                $userData['phone'] = $shipping->phone;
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
            if (!empty($shipping->country_code)) {
                $userData['country'] = $shipping->country_code;
            }
        }

        if (!empty($clickIds['fbp'])) {
            $userData['fbp'] = $clickIds['fbp'];
        }
        if (!empty($clickIds['fbc'])) {
            $userData['fbc'] = $clickIds['fbc'];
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
                'item_price' => (float) $item->price,
            ];
        }

        $currencyId = \Dipokhalder\Settings\Facades\Settings::group('site')->get('site_default_currency');
        $currency = \App\Models\Currency::find($currencyId);
        $currencyCode = $currency ? $currency->code : 'PKR';

        $customData = [
            'value' => (float) $order->total,
            'currency' => $currencyCode,
            'content_type' => 'product',
            'content_ids' => $contentIds,
            'contents' => $contents,
            'num_items' => array_sum(array_column($contents, 'quantity')) ?: count($contentIds),
            'order_id' => $order->order_serial_no,
        ];

        $eventId = 'purchase_' . $order->order_serial_no;
        $sourceUrl = url('/');

        $this->dispatchEvent('Purchase', $userData, $customData, $eventId, $sourceUrl, $actionSource);
    }
}
