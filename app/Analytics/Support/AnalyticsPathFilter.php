<?php

namespace App\Analytics\Support;

/**
 * Keep analytics focused on customer/storefront behaviour — skip admin/POS tooling.
 */
class AnalyticsPathFilter
{
    /** @var list<string> */
    private const INTERNAL_PREFIXES = [
        '/admin',
        '/pos',
        '/exception',
        '/horizon',
        '/telescope',
        '/log-viewer',
        '/api/admin',
    ];

    public static function isInternal(?string $urlOrPath): bool
    {
        $path = self::normalizePath($urlOrPath);
        if ($path === '') {
            return false;
        }

        foreach (self::INTERNAL_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    public static function normalizePath(?string $urlOrPath): string
    {
        $raw = trim((string) $urlOrPath);
        if ($raw === '') {
            return '';
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            $parsed = parse_url($raw, PHP_URL_PATH);
            $raw = is_string($parsed) ? $parsed : '/';
        }

        $path = '/' . ltrim(strtolower($raw), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }
}
