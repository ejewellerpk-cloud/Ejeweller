<?php

namespace App\Support;

class PwaManifest
{
    public static function payload(): array
    {
        $config = config('laravelpwa.manifest', []);

        $icons = [];
        foreach (($config['icons'] ?? []) as $size => $icon) {
            $icons[] = [
                'src' => $icon['path'] ?? '',
                'sizes' => (string) $size,
                'type' => 'image/png',
                'purpose' => $icon['purpose'] ?? 'any',
            ];
        }

        $shortcuts = [];
        foreach (($config['shortcuts'] ?? []) as $shortcut) {
            $item = [
                'name' => $shortcut['name'] ?? '',
                'description' => $shortcut['description'] ?? '',
                'url' => $shortcut['url'] ?? '/',
            ];
            if (!empty($shortcut['icons'])) {
                $item['icons'] = [[
                    'src' => $shortcut['icons']['src'] ?? '',
                    'purpose' => $shortcut['icons']['purpose'] ?? 'any',
                    'type' => 'image/png',
                ]];
            }
            $shortcuts[] = $item;
        }

        return [
            'name' => $config['name'] ?? config('app.name', 'Shopperzz'),
            'short_name' => $config['short_name'] ?? config('app.name', 'Shopperzz'),
            'start_url' => $config['start_url'] ?? '/',
            'display' => $config['display'] ?? 'standalone',
            'background_color' => $config['background_color'] ?? '#ffffff',
            'theme_color' => $config['theme_color'] ?? '#000000',
            'orientation' => $config['orientation'] ?? 'any',
            'status_bar' => $config['status_bar'] ?? 'black',
            'icons' => $icons,
            'shortcuts' => $shortcuts,
        ];
    }

    /** Write public/manifest.json so the web server can serve it without PHP. */
    public static function writeStaticFile(): bool
    {
        $path = public_path('manifest.json');
        $json = json_encode(self::payload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return false;
        }

        return @file_put_contents($path, $json . "\n") !== false;
    }
}
