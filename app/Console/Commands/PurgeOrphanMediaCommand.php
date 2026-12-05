<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\Slider;
use App\Services\MediaAssetService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class PurgeOrphanMediaCommand extends Command
{
    protected $signature = 'media:purge-orphans
                            {--dry-run : Show what would be deleted without deleting}
                            {--force : Required to actually delete}';

    protected $description = 'Delete media (DB + disk) that does not belong to live products, categories, sliders, promotions, etc.';

    public function handle(MediaAssetService $mediaAssetService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (!$dryRun && !$force) {
            $this->error('Refusing to delete without --force. Preview with --dry-run, then run:');
            $this->line('  php artisan media:purge-orphans --force');

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $prefix = $dryRun ? '[DRY RUN] ' : '';

        $deletedMedia = 0;
        $deletedDirs = 0;

        $this->info($prefix . 'Purging orphan Spatie media records…');
        Media::query()
            ->where('disk', 'public')
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use ($mediaAssetService, $dryRun, &$deletedMedia) {
                foreach ($chunk as $media) {
                    if ($mediaAssetService->mediaBelongsToLiveModel($media)) {
                        continue;
                    }
                    $this->line("  media #{$media->id} ({$media->model_type} #{$media->model_id})");
                    if (!$dryRun) {
                        try {
                            $media->delete();
                        } catch (Throwable $e) {
                            // Fallback: detach DB + best-effort files
                            $mediaAssetService->detachMediaRecord($media);
                        }
                    }
                    $deletedMedia++;
                }
            });

        $this->info($prefix . 'Purging orphan on-disk folders…');
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/products',
            fn (int $id) => Product::query()->whereKey($id)->exists(),
            $dryRun
        );
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/categories',
            fn (int $id) => ProductCategory::query()->whereKey($id)->exists(),
            $dryRun,
            skip: ['brands']
        );
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/categories/brands',
            fn (int $id) => ProductBrand::query()->whereKey($id)->exists(),
            $dryRun
        );
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/promotions',
            fn (int $id) => Promotion::query()->whereKey($id)->exists(),
            $dryRun
        );
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/sliders',
            fn (int $id) => Slider::query()->whereKey($id)->exists(),
            $dryRun
        );
        $deletedDirs += $this->purgeNumericChildren(
            $disk,
            'media/barcodes',
            fn (int $id) => Product::query()->whereKey($id)->exists(),
            $dryRun
        );

        // Legacy root `{media_id}/` folders no longer referenced by live media.
        $liveMediaIds = array_fill_keys(
            Media::query()->where('disk', 'public')->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );
        foreach ($disk->directories('') as $directory) {
            $base = basename($directory);
            if (!ctype_digit($base)) {
                continue;
            }
            $id = (int) $base;
            if (isset($liveMediaIds[$id])) {
                continue;
            }
            $this->line("  legacy dir: {$directory}");
            if (!$dryRun) {
                $disk->deleteDirectory($directory);
            }
            $deletedDirs++;
        }

        $this->newLine();
        $this->table(
            ['Orphan media rows', 'Orphan directories'],
            [[$deletedMedia, $deletedDirs]]
        );

        if ($dryRun) {
            $this->warn('Dry run only. Apply with: php artisan media:purge-orphans --force');
        } else {
            $this->info('Purge complete. Media Manager will only show live entities.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     * @param  callable(int):bool  $isLive
     * @param  list<string>  $skip
     */
    protected function purgeNumericChildren($disk, string $basePath, callable $isLive, bool $dryRun, array $skip = []): int
    {
        if (!$disk->exists($basePath)) {
            return 0;
        }

        $deleted = 0;
        foreach ($disk->directories($basePath) as $directory) {
            $base = basename($directory);
            if (in_array($base, $skip, true)) {
                continue;
            }
            if (!ctype_digit($base)) {
                continue;
            }
            $id = (int) $base;
            if ($isLive($id)) {
                continue;
            }
            $this->line("  dir: {$directory}");
            if (!$dryRun) {
                $disk->deleteDirectory($directory);
            }
            $deleted++;
        }

        return $deleted;
    }
}
