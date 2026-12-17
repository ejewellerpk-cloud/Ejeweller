<?php

namespace App\Services;

use App\Models\NotificationSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Exception;

/**
 * Stores and resolves the Firebase service-account JSON on a private disk path.
 * Never exposes file contents or public URLs.
 */
class FcmCredentialStore
{
    public function relativePath(): string
    {
        return (string) config('fcm.credentials_relative_path', 'private/fcm/service-account.json');
    }

    public function absolutePath(): string
    {
        return storage_path('app/' . ltrim($this->relativePath(), '/'));
    }

    public function exists(): bool
    {
        return is_file($this->absolutePath()) && is_readable($this->absolutePath());
    }

    /**
     * Admin UI / validation status only — never a downloadable URL.
     */
    public function statusPayload(): array
    {
        return [
            'configured' => $this->exists(),
            'storage'    => 'private',
            'hint'       => $this->exists()
                ? 'Service account is stored privately (not web-accessible).'
                : 'Upload a Firebase service-account JSON file.',
        ];
    }

    /**
     * @throws Exception
     */
    public function storeUploadedJson(UploadedFile $file): string
    {
        $contents = File::get($file->getRealPath());
        $decoded  = json_decode($contents, true);

        if (!is_array($decoded) || blank($decoded['private_key'] ?? null) || blank($decoded['client_email'] ?? null)) {
            throw new Exception('Invalid Firebase service-account JSON (missing private_key or client_email).', 422);
        }

        // Never log key material.
        $path = $this->absolutePath();
        File::ensureDirectoryExists(dirname($path), 0750);
        if (File::put($path, $contents) === false) {
            throw new Exception('Failed to write private FCM credentials.', 422);
        }
        @chmod($path, 0640);

        $this->rememberPrivateMarker();

        Log::info('fcm.credentials.stored_private', [
            'path'         => $this->relativePath(),
            'client_email' => $decoded['client_email'] ?? null,
            'project_id'   => $decoded['project_id'] ?? null,
        ]);

        return $this->relativePath();
    }

    /**
     * Copy an existing public Spatie media JSON into private storage (migration).
     * Does not delete the public copy — operator must rotate + purge after verify.
     */
    public function migrateFromPublicMediaIfNeeded(): array
    {
        if ($this->exists()) {
            $this->rememberPrivateMarker();

            return ['status' => 'already_private', 'path' => $this->relativePath()];
        }

        $setting = NotificationSetting::where(['key' => 'notification_fcm_json_file'])->first();
        if (!$setting) {
            return ['status' => 'no_setting_row'];
        }

        $media = $setting->getFirstMedia('notification-file');
        if (!$media) {
            return ['status' => 'no_public_media'];
        }

        $publicPath = $media->getPath();
        if (!is_file($publicPath)) {
            return ['status' => 'public_file_missing', 'tried' => $publicPath];
        }

        $contents = File::get($publicPath);
        $decoded  = json_decode($contents, true);
        if (!is_array($decoded) || blank($decoded['private_key'] ?? null)) {
            return ['status' => 'public_file_invalid'];
        }

        $path = $this->absolutePath();
        File::ensureDirectoryExists(dirname($path), 0750);
        File::put($path, $contents);
        @chmod($path, 0640);
        $this->rememberPrivateMarker();

        Log::warning('fcm.credentials.migrated_from_public', [
            'from_media_id' => $media->id,
            'to'            => $this->relativePath(),
            'action'        => 'VERIFY_SEND_THEN_ROTATE_KEY_AND_DELETE_PUBLIC_COPY',
        ]);

        return [
            'status'        => 'migrated',
            'path'          => $this->relativePath(),
            'public_media'  => $media->id,
            'rotate_needed' => true,
        ];
    }

    /**
     * Resolve readable absolute path for OAuth. Prefers private; falls back to legacy public once.
     *
     * @throws Exception
     */
    public function resolveReadablePath(): string
    {
        if ($this->exists()) {
            return $this->absolutePath();
        }

        // Temporary fallback during migration — log loudly; do not expose URL.
        $setting = NotificationSetting::where(['key' => 'notification_fcm_json_file'])->first();
        $media   = $setting?->getFirstMedia('notification-file');
        if ($media) {
            $legacy = $media->getPath();
            if (is_file($legacy)) {
                Log::warning('fcm.credentials.using_legacy_public_path', [
                    'media_id' => $media->id,
                    'action'   => 'run php artisan fcm:migrate-credentials then rotate key',
                ]);

                return $legacy;
            }
        }

        throw new Exception('FCM service account JSON is not configured in private storage.');
    }

    private function rememberPrivateMarker(): void
    {
        try {
            \Dipokhalder\Settings\Facades\Settings::group('notification')->set([
                'notification_fcm_json_file' => 'private:' . $this->relativePath(),
            ]);
        } catch (\Throwable) {
            // Settings package / DB optional during early boot/tests — file on disk is source of truth.
        }
    }
}
