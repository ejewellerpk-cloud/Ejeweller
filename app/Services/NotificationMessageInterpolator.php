<?php

namespace App\Services;

class NotificationMessageInterpolator
{
    /**
     * Replace common placeholders in alert templates (Urdu/English safe).
     */
    public static function interpolate(string $message, array $vars): string
    {
        $replacements = [];
        foreach ($vars as $key => $value) {
            $value = (string) $value;
            $key = strtoupper(trim((string) $key));
            $replacements['{' . $key . '}'] = $value;
            $replacements['{' . strtolower($key) . '}'] = $value;
        }

        // Aliases
        if (isset($vars['ORDER_ID']) || isset($vars['order_id'])) {
            $id = (string) ($vars['ORDER_ID'] ?? $vars['order_id']);
            $replacements['{ORDER_ID}'] = $id;
            $replacements['{order_id}'] = $id;
            $replacements['{Order_Id}'] = $id;
        }

        if (isset($vars['TRACKING']) || isset($vars['tracking_number'])) {
            $t = (string) ($vars['TRACKING'] ?? $vars['tracking_number']);
            $replacements['{TRACKING}'] = $t;
            $replacements['{tracking}'] = $t;
            $replacements['{tracking_number}'] = $t;
            $replacements['{TRACKING_NUMBER}'] = $t;
        }

        return strtr($message, $replacements);
    }
}
