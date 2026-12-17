<?php

namespace Tests\Unit;

use App\Libraries\AppLibrary;
use PHPUnit\Framework\TestCase;

class AppLibraryFcmDataBindTest extends TestCase
{
    public function test_fcm_data_bind_is_noop(): void
    {
        $sw = dirname(__DIR__, 2) . '/public/firebase-messaging-sw.js';
        $before = file_exists($sw) ? file_get_contents($sw) : null;

        $request = (object) [
            'notification_fcm_api_key' => '"><script>alert(1)</script>',
            'notification_fcm_auth_domain' => 'x',
            'notification_fcm_project_id' => 'x',
            'notification_fcm_storage_bucket' => 'x',
            'notification_fcm_messaging_sender_id' => 'x',
            'notification_fcm_app_id' => 'x',
            'notification_fcm_measurement_id' => 'x',
        ];

        AppLibrary::fcmDataBind($request);

        if ($before !== null) {
            $this->assertSame($before, file_get_contents($sw));
            $this->assertStringNotContainsString('<script>alert(1)</script>', file_get_contents($sw));
        } else {
            $this->assertTrue(true);
        }
    }
}
