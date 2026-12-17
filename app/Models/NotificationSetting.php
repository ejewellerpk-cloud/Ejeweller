<?php

namespace App\Models;

use App\Services\FcmCredentialStore;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class NotificationSetting extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = "settings";

    /**
     * @deprecated Public URL exposure removed (PN-001). Use hasPrivateCredentials().
     */
    public function getFileAttribute(): string
    {
        // Intentionally empty string — never return a public asset URL for SA JSON.
        return '';
    }

    public function hasPrivateCredentials(): bool
    {
        return app(FcmCredentialStore::class)->exists()
            || $this->getFirstMedia('notification-file') !== null;
    }
}
