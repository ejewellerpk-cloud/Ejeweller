<?php

namespace App\Services;

use App\Http\Requests\NotificationRequest;
use App\Libraries\QueryExceptionLibrary;
use Exception;
use Illuminate\Support\Facades\Log;
use Dipokhalder\EnvEditor\EnvEditor;
use Dipokhalder\Settings\Facades\Settings;

class NotificationService
{
    public $envService;

    public function __construct(
        EnvEditor $envEditor,
        private FcmCredentialStore $credentialStore
    ) {
        $this->envService = $envEditor;
    }

    /**
     * @throws Exception
     */
    public function list()
    {
        try {
            return Settings::group('notification')->all();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @param NotificationRequest $request
     * @throws Exception
     */
    public function update(NotificationRequest $request)
    {
        try {
            if (!$this->envService->getValue('DEMO')) {
                // Do NOT regenerate firebase-messaging-sw.js (PN-002 / PN-012).
                // Canonical SW is the static DigiMap file in public/.

                $validated = $request->validated();
                unset($validated['notification_fcm_json_file']);
                Settings::group('notification')->set($validated);
                SettingService::clearCache();

                if ($request->hasFile('notification_fcm_json_file')) {
                    $this->credentialStore->storeUploadedJson(
                        $request->file('notification_fcm_json_file')
                    );
                } elseif (!$this->credentialStore->exists()) {
                    // Attempt one-time migrate from legacy public media.
                    $this->credentialStore->migrateFromPublicMediaIfNeeded();
                }

                return $this->list();
            }

            throw new Exception(trans('all.message.feature_disable'), 422);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(
                $exception->getCode() === 422 ? $exception->getMessage() : QueryExceptionLibrary::message($exception),
                422
            );
        }
    }
}
