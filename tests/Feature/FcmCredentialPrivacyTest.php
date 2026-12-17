<?php

namespace Tests\Feature;

use App\Http\Resources\NotificationResource;
use App\Services\FcmCredentialStore;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FcmCredentialPrivacyTest extends TestCase
{
    public function test_resource_never_exposes_public_credential_url(): void
    {
        $resource = (new NotificationResource([
            'notification_fcm_public_vapid_key' => 'vapid',
            'notification_fcm_api_key' => 'key',
            'notification_fcm_auth_domain' => 'domain',
            'notification_fcm_project_id' => 'project',
            'notification_fcm_storage_bucket' => 'bucket',
            'notification_fcm_messaging_sender_id' => 'sender',
            'notification_fcm_app_id' => 'app',
            'notification_fcm_measurement_id' => 'm',
        ]))->toArray(request());

        $this->assertIsArray($resource['notification_fcm_credentials'] ?? null);
        $this->assertArrayHasKey('configured', $resource['notification_fcm_credentials']);
        $this->assertStringNotContainsString('/storage/', (string) $resource['notification_fcm_json_file']);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', json_encode($resource));
    }

    public function test_store_writes_private_path_only(): void
    {
        $store = app(FcmCredentialStore::class);
        $path = $store->absolutePath();
        if (is_file($path)) {
            @unlink($path);
        }

        $json = json_encode([
            'type' => 'service_account',
            'project_id' => 'demo',
            'private_key_id' => 'x',
            'private_key' => "-----BEGIN PRIVATE KEY-----\nMIIE\n-----END PRIVATE KEY-----\n",
            'client_email' => 'demo@demo.iam.gserviceaccount.com',
            'client_id' => '1',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);

        $tmp = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($tmp, $json);
        $upload = new UploadedFile($tmp, 'service-account-file.json', 'application/json', null, true);

        $store->storeUploadedJson($upload);

        $this->assertTrue($store->exists());
        $this->assertStringContainsString(storage_path('app'), $store->absolutePath());
        $this->assertStringNotContainsString(
            public_path('storage'),
            $store->absolutePath()
        );

        @unlink($path);
        @unlink($tmp);
    }
}
