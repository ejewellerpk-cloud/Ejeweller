<?php

namespace App\Console\Commands;

use App\Support\MediaLibrary\ShopperzzPathGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class CategorizeMediaLibraryCommand extends Command
{
    protected $signature = 'media:categorize
                            {--dry-run : Show moves without changing files}
                            {--force : Move even when target already has files (merge)}';

    protected $description = 'Move existing Spatie media into professional Media Manager folders (products, categories, barcodes, sliders, icons, …)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $disk = Storage::disk('public');
        $generator = new ShopperzzPathGenerator();

        $total = Media::query()->where('disk', 'public')->count();
        if ($total === 0) {
            $this->info('No public-disk media records found.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '') . "Categorizing {$total} media record(s)…");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $moved = 0;
        $skipped = 0;
        $missing = 0;
        $failed = 0;

        Media::query()
            ->where('disk', 'public')
            ->orderBy('id')
            ->chunkById(100, function ($items) use (
                $disk,
                $generator,
                $dryRun,
                $force,
                $bar,
                &$moved,
                &$skipped,
                &$missing,
                &$failed
            ) {
                foreach ($items as $media) {
                    try {
                        $result = $this->relocateMedia($media, $disk, $generator, $dryRun, $force);
                        if ($result === 'moved') {
                            $moved++;
                        } elseif ($result === 'missing') {
                            $missing++;
                        } else {
                            $skipped++;
                        }
                    } catch (Throwable $e) {
                        $failed++;
                        $this->newLine();
                        $this->warn("Media #{$media->id}: " . $e->getMessage());
                    }
                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);
        $this->table(
            ['Moved', 'Already OK / skipped', 'Source missing', 'Failed'],
            [[$moved, $skipped, $missing, $failed]]
        );

        if ($dryRun && $moved > 0) {
            $this->warn('Dry run only. Re-run without --dry-run to apply:');
            $this->line('  php artisan media:categorize');
        } elseif ($moved > 0) {
            $this->info('Done. Media Manager folders are now categorized.');
            $this->line('Clear caches if needed: php artisan optimize:clear');
        } else {
            $this->info('Nothing to move.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function relocateMedia(
        Media $media,
        $disk,
        ShopperzzPathGenerator $generator,
        bool $dryRun,
        bool $force
    ): string {
        $targetDir = trim($generator->getPath($media), '/');
        if ($targetDir === '') {
            return 'skipped';
        }

        $sourceDir = $this->findSourceDirectory($media, $disk, $targetDir);
        if ($sourceDir === null) {
            // Already at target (file present) or nothing on disk.
            if ($this->directoryHasMediaFile($disk, $targetDir, $media->file_name)) {
                return 'skipped';
            }

            return 'missing';
        }

        if ($sourceDir === $targetDir) {
            return 'skipped';
        }

        if ($disk->exists($targetDir) && !$force) {
            // Target folder exists — if original already there, skip; else require --force.
            if ($this->directoryHasMediaFile($disk, $targetDir, $media->file_name)) {
                return 'skipped';
            }
        }

        if ($dryRun) {
            $this->newLine();
            $this->line("  would move: {$sourceDir}  →  {$targetDir}");

            return 'moved';
        }

        $this->ensureParentDirectory($disk, $targetDir);
        $this->moveDirectoryContents($disk, $sourceDir, $targetDir);
        $this->cleanupEmptyDirectory($disk, $sourceDir);

        return 'moved';
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function findSourceDirectory(Media $media, $disk, string $targetDir): ?string
    {
        $prefix = trim((string) config('media-library.prefix', ''), '/');
        $id = (string) $media->getKey();
        $fileName = (string) $media->file_name;

        $candidates = array_values(array_unique(array_filter([
            $id,
            $prefix !== '' ? $prefix . '/' . $id : null,
            // Older accidental nests
            'media/' . $id,
            'uploads/' . $id,
        ])));

        foreach ($candidates as $candidate) {
            if ($candidate === $targetDir) {
                continue;
            }
            if ($this->directoryHasMediaFile($disk, $candidate, $fileName)) {
                return $candidate;
            }
        }

        // Fallback: search shallow numeric folders only for this file name (small installs).
        if ($disk->exists($id) && $this->directoryHasMediaFile($disk, $id, $fileName)) {
            return $id;
        }

        return null;
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function directoryHasMediaFile($disk, string $directory, string $fileName): bool
    {
        $directory = trim(str_replace('\\', '/', $directory), '/');
        if ($directory === '' || !$disk->exists($directory)) {
            return false;
        }

        $direct = $directory . '/' . $fileName;
        if ($disk->exists($direct)) {
            return true;
        }

        // Rare: file nested one level deeper
        foreach ($disk->files($directory) as $file) {
            if (basename($file) === $fileName) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function ensureParentDirectory($disk, string $directory): void
    {
        $parent = trim(str_replace('\\', '/', dirname($directory)), '.');
        if ($parent === '' || $parent === '/' || $parent === '\\') {
            return;
        }
        if (!$disk->exists($parent)) {
            $disk->makeDirectory($parent);
        }
    }

    /**
     * Move all files/subdirs from source into target (keeps conversions / responsive-images).
     *
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function moveDirectoryContents($disk, string $source, string $target): void
    {
        $source = trim(str_replace('\\', '/', $source), '/');
        $target = trim(str_replace('\\', '/', $target), '/');

        if (!$disk->exists($target)) {
            $disk->makeDirectory($target);
        }

        // Prefer atomic rename when target is empty (local disk).
        $targetEmpty = count($disk->allFiles($target)) === 0
            && count($disk->directories($target)) === 0;

        if ($targetEmpty && method_exists($disk, 'path')) {
            $fromAbs = $disk->path($source);
            $toAbs = $disk->path($target);
            if (is_dir($fromAbs)) {
                // Remove empty target shell then rename source → target.
                @rmdir($toAbs);
                $parent = dirname($toAbs);
                if (!is_dir($parent)) {
                    mkdir($parent, 0755, true);
                }
                if (@rename($fromAbs, $toAbs)) {
                    return;
                }
                // Fall through to copy/move per file if rename failed (cross-device).
                if (!is_dir($toAbs)) {
                    mkdir($toAbs, 0755, true);
                }
            }
        }

        foreach ($disk->allFiles($source) as $file) {
            $relative = ltrim(substr($file, strlen($source)), '/');
            $destination = $target . '/' . $relative;
            $destDir = trim(str_replace('\\', '/', dirname($destination)), '.');
            if ($destDir !== '' && !$disk->exists($destDir)) {
                $disk->makeDirectory($destDir);
            }
            if ($disk->exists($destination)) {
                $disk->delete($destination);
            }
            $disk->move($file, $destination);
        }

        foreach (array_reverse($disk->allDirectories($source)) as $dir) {
            if (count($disk->allFiles($dir)) === 0) {
                $disk->deleteDirectory($dir);
            }
        }
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     */
    protected function cleanupEmptyDirectory($disk, string $directory): void
    {
        $directory = trim(str_replace('\\', '/', $directory), '/');
        if ($directory === '' || !$disk->exists($directory)) {
            return;
        }
        if (count($disk->allFiles($directory)) === 0 && count($disk->directories($directory)) === 0) {
            $disk->deleteDirectory($directory);
        }
    }
}
