<?php

namespace App\Console\Commands;

use App\Services\FcmCredentialStore;
use Illuminate\Console\Command;

class FcmMigrateCredentialsCommand extends Command
{
    protected $signature = 'fcm:migrate-credentials {--purge-public : Delete public Spatie media copy AFTER private copy exists}';

    protected $description = 'Copy Firebase service-account JSON from public media into private storage (does not print secrets)';

    public function handle(FcmCredentialStore $store): int
    {
        $result = $store->migrateFromPublicMediaIfNeeded();
        $this->info('Status: ' . ($result['status'] ?? 'unknown'));

        if (!empty($result['path'])) {
            $this->line('Private relative path: ' . $result['path']);
        }

        if (!empty($result['rotate_needed'])) {
            $this->warn('Public exposure may have occurred. After verifying FCM sends:');
            $this->warn('1) Rotate/recreate the service account key in Google Cloud');
            $this->warn('2) Upload the new JSON via Admin → Settings → Notification');
            $this->warn('3) Re-run with --purge-public to remove the old public media file');
        }

        if ($this->option('purge-public')) {
            if (!$store->exists()) {
                $this->error('Refusing to purge: private credentials missing.');

                return self::FAILURE;
            }

            $setting = \App\Models\NotificationSetting::where(['key' => 'notification_fcm_json_file'])->first();
            if ($setting) {
                $setting->clearMediaCollection('notification-file');
                $this->info('Cleared public notification-file media collection.');
            }
        }

        return self::SUCCESS;
    }
}
