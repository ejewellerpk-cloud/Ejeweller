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

    public function __construct($orderId,)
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

            $pushNotification = (object)[
                'title'       => 'New Order Notification',
                'description' => $notificationAlert->push_notification_message,
                'order_id'    => $this->orderId
            ];
            $firebase = new FirebaseService();
            $result   = $firebase->sendNotification($pushNotification, $fcmTokenArray, "new-order-found");

            if (is_string($result)) {
                Log::warning('fcm.order_got.send_aborted', [
                    'order_id' => $this->orderId,
                    'message'  => $result,
                ]);
                return;
            }

            Log::info('fcm.order_got.send_result', [
                'order_id' => $this->orderId,
                'accepted' => $result['accepted'] ?? $result['sent'] ?? 0,
                'failed'   => $result['failed'] ?? 0,
                'tokens'   => $result['tokens'] ?? 0,
            ]);
        } catch (Exception $e) {
            Log::warning('fcm.order_got.send_exception', [
                'order_id' => $this->orderId,
                'message'  => $e->getMessage(),
            ]);
        }
    }
}
