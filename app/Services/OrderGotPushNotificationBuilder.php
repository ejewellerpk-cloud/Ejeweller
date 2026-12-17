<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\SwitchBox;
use App\Models\NotificationAlert;
use App\Models\Order;
use Exception;
use Illuminate\Support\Facades\Log;

class OrderGotPushNotificationBuilder
{
    public int $orderId;
    public object $order;

    public function __construct($orderId)
    {
        $this->orderId = $orderId;
        $this->order   = Order::find($orderId);
    }

    public function send(): void
    {
        if (blank($this->order)) {
            Log::warning('fcm.order_got.skip', [
                'order_id' => $this->orderId,
                'reason'   => 'order_not_found',
            ]);
            return;
        }

        $fcmTokenArray = app(UserFcmTokenService::class)->getSendableTokenStringsForRoles([
            Role::ADMIN,
            Role::MANAGER,
        ]);

        Log::info('fcm.order_got.event', [
            'order_id'    => $this->orderId,
            'token_count' => count($fcmTokenArray),
        ]);

        if (count($fcmTokenArray) < 1) {
            return;
        }

        try {
            $notificationAlert = NotificationAlert::where(['language' => 'admin_and_manager_new_order_message'])->first();
            if (!$notificationAlert || $notificationAlert->push_notification != SwitchBox::ON) {
                Log::info('fcm.order_got.skip', [
                    'order_id' => $this->orderId,
                    'reason'   => 'alert_disabled_or_missing',
                ]);
                return;
            }

            $message = NotificationMessageInterpolator::interpolate(
                (string) $notificationAlert->push_notification_message,
                ['ORDER_ID' => $this->orderId, 'order_id' => $this->orderId]
            );

            $pushNotification = (object) [
                'title'       => 'New Order Notification',
                'description' => $message,
                'order_id'    => $this->orderId,
            ];

            app(FcmNotificationDispatcher::class)->dispatchAsync(
                $pushNotification,
                $fcmTokenArray,
                'new-order-found',
                'new_order_admin',
                'OrderGotPushNotificationBuilder',
                'order:' . $this->orderId . ':new_order_admin',
                [
                    'order_id' => $this->orderId,
                    'audience' => 'admin',
                ]
            );
        } catch (Exception $e) {
            Log::warning('fcm.order_got.send_exception', [
                'order_id' => $this->orderId,
                'message'  => $e->getMessage(),
            ]);
        }
    }
}
