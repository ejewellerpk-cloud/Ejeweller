<?php

namespace App\Listeners;


use App\Events\SendOrderPush;
use App\Services\OrderPushNotificationBuilder;
use Illuminate\Support\Facades\Log;

class SendOrderPushNotification
{
    public function handle(SendOrderPush $event)
    {
        try {
            Log::info('fcm.listener.order_push', [
                'order_id' => $event->info['order_id'] ?? null,
                'status'   => $event->info['status'] ?? null,
            ]);
            $orderPushNotificationBuilderService = new OrderPushNotificationBuilder($event->info['order_id'], $event->info['status']);
            $orderPushNotificationBuilderService->send();
        } catch (\Exception $e) {
            Log::warning('fcm.listener.order_push_failed', ['message' => $e->getMessage()]);
        }
    }
}
