<?php

namespace App\Console\Commands;

use App\Services\MarketingCampaignService;
use Illuminate\Console\Command;
use ReflectionClass;

/**
 * Replace only the image on existing Meta ads (same ad_id / copy / link).
 * Usage:
 *   php artisan meta:replace-ad-images 52599916124872 public/tmp-creatives/duo-dark.jpg public/tmp-creatives/duo-silk.jpg public/tmp-creatives/duo-cream.jpg
 */
class ReplaceMetaAdImagesCommand extends Command
{
    protected $signature = 'meta:replace-ad-images
        {adset_id : Meta ad set ID}
        {images* : Local JPEG/PNG paths (FIFO → existing ACTIVE/PAUSED ads)}
        {--dry-run : List ads and planned mapping only}';

    protected $description = 'Replace creative images in-place on Meta ads (keep same ad IDs)';

    public function handle(MarketingCampaignService $svc): int
    {
        $adSetId = preg_replace('/\D+/', '', (string) $this->argument('adset_id')) ?: '';
        $imageArgs = array_values($this->argument('images') ?: []);
        if ($adSetId === '' || $imageArgs === []) {
            $this->error('adset_id and at least one image path required.');

            return self::FAILURE;
        }

        $paths = [];
        foreach ($imageArgs as $arg) {
            $path = $arg;
            if (!is_file($path)) {
                $alt = base_path($arg);
                if (is_file($alt)) {
                    $path = $alt;
                } elseif (is_file(public_path(ltrim($arg, '/')))) {
                    $path = public_path(ltrim($arg, '/'));
                }
            }
            if (!is_file($path) || !is_readable($path)) {
                $this->error('Unreadable image: ' . $arg);

                return self::FAILURE;
            }
            $paths[] = $path;
        }

        $ref = new ReflectionClass($svc);
        $creds = $ref->getMethod('metaCredentials');
        $creds->setAccessible(true);
        [$token, $accountId] = $creds->invoke($svc);
        if (!$token || !$accountId) {
            $this->error('Meta token / ad account not configured.');

            return self::FAILURE;
        }

        $http = $ref->getMethod('metaHttp');
        $http->setAccessible(true);
        $client = $http->invoke($svc);

        $upload = $ref->getMethod('uploadLocalImageToMetaAdImages');
        $upload->setAccessible(true);
        $fmt = $ref->getMethod('formatMetaError');
        $fmt->setAccessible(true);

        $list = $client->get("https://graph.facebook.com/v21.0/{$adSetId}/ads", [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,creative{id,name,object_story_spec,url_tags}',
            'limit' => 50,
        ]);
        if (!$list->successful()) {
            $this->error($fmt->invoke($svc, $list));

            return self::FAILURE;
        }

        $ads = [];
        foreach (($list->json('data') ?? []) as $row) {
            $status = strtoupper((string) ($row['status'] ?? ''));
            $effective = strtoupper((string) ($row['effective_status'] ?? $status));
            if (in_array($status, ['DELETED', 'ARCHIVED'], true)
                || in_array($effective, ['DELETED', 'ARCHIVED'], true)) {
                continue;
            }
            $ads[] = $row;
        }

        // Oldest first so FIFO maps stably.
        usort($ads, static function ($a, $b) {
            return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
        });

        $this->info('Present ads: ' . count($ads) . ' | Images: ' . count($paths));
        if ($ads === []) {
            $this->warn('No ACTIVE/PAUSED ads in this ad set.');

            return self::FAILURE;
        }

        $pairs = min(count($ads), count($paths));
        for ($i = 0; $i < $pairs; $i++) {
            $this->line(sprintf(
                '  %s (%s) ← %s',
                $ads[$i]['id'],
                $ads[$i]['name'] ?? '',
                basename($paths[$i])
            ));
        }
        if (count($ads) > $pairs) {
            $this->warn('Extra ads left unchanged: ' . (count($ads) - $pairs));
        }
        if (count($paths) > $pairs) {
            $this->warn('Extra images unused: ' . (count($paths) - $pairs));
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $updated = 0;
        for ($i = 0; $i < $pairs; $i++) {
            $ad = $ads[$i];
            $adId = (string) $ad['id'];
            $spec = $ad['creative']['object_story_spec'] ?? null;
            if (!is_array($spec) || empty($spec['page_id']) || empty($spec['link_data'])) {
                $this->error("{$adId}: missing object_story_spec.link_data — skip");
                continue;
            }

            $errors = [];
            $hash = $upload->invokeArgs($svc, [$token, $accountId, $paths[$i], &$errors]);
            if (!$hash) {
                $this->error("{$adId}: upload failed — " . ($errors[0] ?? 'unknown'));
                continue;
            }

            $linkData = $spec['link_data'];
            unset($linkData['picture'], $linkData['image_hash'], $linkData['image_crops']);
            $linkData['image_hash'] = $hash;

            $newSpec = [
                'page_id' => (string) $spec['page_id'],
                'link_data' => $linkData,
            ];

            $creativePayload = [
                'access_token' => $token,
                'name' => $this->truncate((string) ($ad['name'] ?? 'Creative'), 100),
                'object_story_spec' => json_encode($newSpec, JSON_UNESCAPED_SLASHES),
            ];
            $urlTags = trim((string) ($ad['creative']['url_tags'] ?? ''));
            if ($urlTags !== '') {
                $creativePayload['url_tags'] = $urlTags;
            }

            $creativeRes = $client->asForm()->post(
                "https://graph.facebook.com/v21.0/{$accountId}/adcreatives",
                $creativePayload
            );
            if (!$creativeRes->successful()) {
                $this->error("{$adId}: creative — " . $fmt->invoke($svc, $creativeRes));
                continue;
            }
            $creativeId = (string) ($creativeRes->json('id') ?? '');
            if ($creativeId === '') {
                $this->error("{$adId}: empty creative id");
                continue;
            }

            $adRes = $client->asForm()->post("https://graph.facebook.com/v21.0/{$adId}", [
                'access_token' => $token,
                'creative' => json_encode(['creative_id' => $creativeId]),
            ]);
            if (!$adRes->successful()) {
                $this->error("{$adId}: attach — " . $fmt->invoke($svc, $adRes));
                continue;
            }

            $this->info("Updated {$adId} ← " . basename($paths[$i]) . " (creative {$creativeId})");
            $updated++;
            usleep(400000);
        }

        $this->info("Done. Updated {$updated}/{$pairs} ad(s).");

        return $updated > 0 ? self::SUCCESS : self::FAILURE;
    }

    private function truncate(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?: '');

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) : $text;
    }
}
