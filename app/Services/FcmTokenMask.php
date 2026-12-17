<?php

namespace App\Services;

class FcmTokenMask
{
    public static function mask(?string $token): string
    {
        $token = (string) $token;
        if ($token === '') {
            return '';
        }

        if (strlen($token) <= 12) {
            return str_repeat('*', strlen($token));
        }

        return substr($token, 0, 8) . '…' . substr($token, -4);
    }
}
