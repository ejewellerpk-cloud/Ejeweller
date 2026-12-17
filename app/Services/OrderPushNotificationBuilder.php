<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\SwitchBox;
use App\Models\NotificationAlert;
use App\Models\Order;
use Exception;
use Illuminate\Support\Facades\Log;

class OrderPushNotificationBuilder
{
    public int $orderId;
    public mixed $status;
    public object $order;

    public function __construct($orderId, $status)
    {
        $this->orderId = $orderId;
        $this->status  = $status;
        $this->order   = Order::find($orderId);
    }

    public function send(): void
    {
        if (blank($this->order)) {
            Log::warning('fcm.order.skip', [
                'order_id' => $this->orderId,
                'reason'   => 'order_not_found',
                'status'   => $this->status,
            ]);
            return;
        }

        $fcmTokenArray = app(UserFcmTokenService::class)->getSendableTokenStrings([(int) $this->order->user_id]);

        Log::info('fcm.order.customer_event', [
            'order_id'    => $this->orderId,
            'status'      => $this->status,
            'user_id'     => $this->order->user_id,
            'token_count' => count($fcmTokenArray),
        ]);

        if (!blank($fcmTokenArray)) {
            $this->message($fcmTokenArray, $this->status, $this->orderId);
        }
    }

    private function message($fcmTokenArray, $status, $orderId): void
    {
        if ($status == OrderStatus::PENDING) {
            $this->pending($fcmTokenArray, $orderId);
        } elseif ($status == OrderStatus::CONFIRMED) {
            $this->confirmation($fcmTokenArray, $orderId);
        } elseif ($status == OrderStatus::ON_THE_WAY) {
            $this->onTheWay($fcmTokenArray, $orderId);
        } elseif ($status == OrderStatus::DELIVERED) {
            $this->delivered($fcmTokenArray, $orderId);
        } elseif ($status == OrderStatus::CANCELED) {
            $this->canceled($fcmTokenArray, $orderId);
        } elseif ($status == OrderStatus::REJECTED) {
            $this->rejected($fcmTokenArray, $orderId);
        }
    }

    private function notification($fcmTokenArray, $orderId, $message, string $alertKey): void
    {
        try {
            $message = NotificationMessageInterpolator::interpolate($message, [
                'ORDER_ID' => $orderId,
                'order_id' => $orderId,
            ]);

            $pushNotification = (object) [
                'title'       => 'Order Notification',
                'description' => $message,
                'order_id'    => $orderId,
            ];

            app(FcmNotificationDispatcher::class)->dispatchAsync(
                $pushNotification,
                $fcmTokenArray,
                'Order Notification',
                'order_status',
                'OrderPushNotificationBuilder',
                'order:' . $orderId . ':status:' . (string) $this->status . ':' . $alertKey,
                [
                    'order_id' => $orderId,
                    'audience' => 'customer',
                ]
            );
        } catch (Exception $e) {
            Log::warning('fcm.order.send_exception', [
                'order_id' => $orderId,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    private function pending($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_pending_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'pending');
        }
    }

    private function confirmation($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_confirmation_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'confirmed');
        }
    }

    private function onTheWay($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_on_the_way_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'on_the_way');
        }
    }

    private function delivered($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_delivered_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'delivered');
        }
    }

    private function canceled($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_canceled_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'canceled');
        }
    }

    private function rejected($fcmTokenArray, $orderId): void
    {
        $notificationAlert = NotificationAlert::where(['language' => 'order_rejected_message'])->first();
        if ($notificationAlert && $notificationAlert->push_notification == SwitchBox::ON) {
            $this->notification($fcmTokenArray, $orderId, $notificationAlert->push_notification_message, 'rejected');
        }
    }
}
