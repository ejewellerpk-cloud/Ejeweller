<?php

namespace App\Listeners;


use App\Events\SendOrderGotPush;
use App\Services\OrderGotPushNotificationBuilder;
use Illuminate\Support\Facades\Log;

class SendOrderGotPushNotification
{
    public function handle(SendOrderGotPush $event)
    {
        try {
            Log::info('fcm.listener.order_got_push', [
                'order_id' => $event->info['order_id'] ?? null,
            ]);
            $orderPushNotificationBuilderService = new OrderGotPushNotificationBuilder($event->info['order_id']);
            $orderPushNotificationBuilderService->send();
        } catch (\Exception $e) {
            Log::warning('fcm.listener.order_got_push_failed', ['message' => $e->getMessage()]);
        }
    }
}
