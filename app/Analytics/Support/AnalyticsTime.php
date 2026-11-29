<?php

namespace App\Analytics\Support;

use Carbon\CarbonInterface;

class AnalyticsTime
{
    /**
     * Consistent API timestamps for the Analytics dashboard.
     *
     * @return array{at:?string, local:?string, timezone:string}
     */
    public static function payload(?CarbonInterface $dt): array
    {
        $tz = (string) config('app.timezone', 'Asia/Karachi');
        if (!$dt) {
            return ['at' => null, 'local' => null, 'timezone' => $tz];
        }

        return [
            // Always UTC with Z so browsers parse relative time correctly.
            'at' => $dt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'local' => $dt->copy()->timezone($tz)->format('d M Y, h:i A'),
            'timezone' => $tz,
        ];
    }
}
