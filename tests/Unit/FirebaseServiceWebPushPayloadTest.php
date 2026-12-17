<?php

namespace Tests\Unit;

use App\Services\FirebaseService;
use Tests\TestCase;

class FirebaseServiceWebPushPayloadTest extends TestCase
{
    public function test_build_message_includes_webpush_notification_for_closed_pwa(): void
    {
        $svc = new FirebaseService();
        $message = $svc->buildFcmHttpV1Message([
            'token'           => 'test-token-abc',
            'title'           => 'Order confirmed',
            'body'            => 'Your order #42 is confirmed',
            'image'           => 'https://example.com/img.png',
            'icon'            => 'https://example.com/icon.png',
            'click'           => 'https://example.com/account/order-details/42',
            'sound'           => '/audio/notification.mp3',
            'topic_name'      => 'order_status',
            'notification_id' => 'nid-1',
            'order_id'        => '42',
            'event_uuid'      => 'uuid-1',
        ]);

        $this->assertSame('test-token-abc', $message['token']);

        // Data payload for foreground / deep links (all strings).
        $this->assertSame('Order confirmed', $message['data']['title']);
        $this->assertSame('Your order #42 is confirmed', $message['data']['body']);
        $this->assertSame('https://example.com/account/order-details/42', $message['data']['url']);
        $this->assertSame('uuid-1', $message['data']['event_uuid']);
        $this->assertSame('nid-1', $message['data']['notificationId']);

        // Closed-PWA path: browser paints from webpush.notification without page JS.
        $this->assertArrayHasKey('notification', $message['webpush']);
        $this->assertSame('Order confirmed', $message['webpush']['notification']['title']);
        $this->assertSame('Your order #42 is confirmed', $message['webpush']['notification']['body']);
        $this->assertSame('https://example.com/icon.png', $message['webpush']['notification']['icon']);
        $this->assertSame('https://example.com/img.png', $message['webpush']['notification']['image']);
        $this->assertSame('high', $message['webpush']['headers']['Urgency']);
        $this->assertSame(
            'https://example.com/account/order-details/42',
            $message['webpush']['fcm_options']['link']
        );

        $this->assertSame('high', $message['android']['priority']);
    }

    public function test_messaging_sw_skips_duplicate_when_notification_payload_present(): void
    {
        $sw = dirname(__DIR__, 2) . '/public/firebase-messaging-sw.js';
        $this->assertFileExists($sw);
        $source = file_get_contents($sw);

        $this->assertStringContainsString('hasNotificationBlock', $source);
        $this->assertStringContainsString('browser owns tray display', $source);
        $this->assertStringContainsString('onBackgroundMessage', $source);
        $this->assertStringContainsString('showNotification', $source);
        $this->assertStringContainsString('firebasejs/10.14.1', $source);
    }
}
