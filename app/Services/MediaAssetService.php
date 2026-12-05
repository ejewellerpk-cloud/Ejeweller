<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductVariation;
use App\Models\Promotion;
use App\Models\Slider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class MediaAssetService
{
    public const ROOT_FOLDERS = [
        'products' => 'Products',
        'categories' => 'Categories',
        'promotions' => 'Promotions',
        'sliders' => 'Sliders',
        'barcodes' => 'Barcodes',
        'icons' => 'Icons',
        'miscellaneous' => 'Miscellaneous',
    ];

    public const ICON_FOLDER_LABELS = [
        'theme' => 'Theme',
        'pwa' => 'PWA',
        'benefits' => 'Benefits',
        'payment-gateways' => 'Payment Gateways',
        'social-login' => 'Social Login',
        'languages' => 'Languages',
        'notifications' => 'Notifications',
        'outlets' => 'Outlets',
    ];

    public function buildFolderTree(): array
    {
        $disk = Storage::disk('public');
        $tree = [
            [
                'id' => 'all',
                'name' => 'All Assets',
                'children' => [],
            ],
        ];

        foreach (self::ROOT_FOLDERS as $slug => $label) {
            $basePath = 'media/' . $slug;
            $node = [
                'id' => $basePath,
                'name' => $label,
                'children' => [],
            ];

            if ($slug === 'products') {
                $node['children'] = $this->buildProductChildren($disk, $basePath);
            } elseif ($slug === 'categories') {
                $node['children'] = $this->buildCategoryChildren($disk, $basePath);
            } elseif ($slug === 'promotions') {
                $node['children'] = $this->buildNamedChildren(
                    $disk,
                    $basePath,
                    Promotion::class,
                    'name',
                    'Promotion #'
                );
            } elseif ($slug === 'sliders') {
                $node['children'] = $this->buildNamedChildren(
                    $disk,
                    $basePath,
                    Slider::class,
                    'title',
                    'Slider #'
                );
            } elseif ($slug === 'barcodes') {
                $node['children'] = $this->buildBarcodeChildren($disk, $basePath);
            } elseif ($slug === 'icons') {
                $node['children'] = $this->buildIconChildren($disk, $basePath);
            } else {
                if ($disk->exists($basePath)) {
                    foreach ($disk->directories($basePath) as $directory) {
                        $node['children'][] = [
                            'id' => $directory,
                            'name' => basename($directory),
                        ];
                    }
                }
            }

            usort($node['children'], static function (array $a, array $b) {
                return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });

            // Hide empty roots so deleted/orphan sections do not appear.
            if ($node['children'] === []) {
                continue;
            }

            $tree[] = $node;
        }

        return $tree;
    }

    /**
     * Live products that still have media / on-disk folders — labeled by product name.
     */
    protected function buildProductChildren($disk, string $basePath): array
    {
        $liveIds = Product::query()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        if ($liveIds === []) {
            return [];
        }
        $liveSet = array_fill_keys($liveIds, true);

        $fromMedia = Media::query()
            ->where('model_type', Product::class)
            ->whereIn('model_id', $liveIds)
            ->distinct()
            ->pluck('model_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $onDisk = array_values(array_filter(
            $this->collectNumericDirectoryIds($disk, $basePath),
            static fn (int $id) => isset($liveSet[$id])
        ));

        $ids = array_values(array_unique(array_merge($fromMedia, $onDisk)));
        if ($ids === []) {
            return [];
        }

        $names = Product::query()->whereIn('id', $ids)->pluck('name', 'id');

        $children = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $label = trim((string) $names[$id]);
            $children[] = [
                'id' => $basePath . '/' . $id,
                'name' => $label !== '' ? $label : ('Product #' . $id),
            ];
        }

        return $children;
    }

    protected function buildCategoryChildren($disk, string $basePath): array
    {
        $children = [];
        $liveIds = ProductCategory::query()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $liveSet = array_fill_keys($liveIds, true);

        $fromMedia = Media::query()
            ->where('model_type', ProductCategory::class)
            ->whereIn('model_id', $liveIds)
            ->distinct()
            ->pluck('model_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $onDisk = array_values(array_filter(
            $this->collectNumericDirectoryIds($disk, $basePath),
            static fn (int $id) => isset($liveSet[$id])
        ));

        $ids = array_values(array_unique(array_merge($fromMedia, $onDisk)));
        $names = $ids === []
            ? collect()
            : ProductCategory::query()->whereIn('id', $ids)->pluck('name', 'id');

        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $label = trim((string) $names[$id]);
            $children[] = [
                'id' => $basePath . '/' . $id,
                'name' => $label !== '' ? $label : ('Category #' . $id),
            ];
        }

        $brandsPath = $basePath . '/brands';
        $liveBrandIds = ProductBrand::query()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $liveBrandSet = array_fill_keys($liveBrandIds, true);

        $brandFromMedia = Media::query()
            ->where('model_type', ProductBrand::class)
            ->whereIn('model_id', $liveBrandIds)
            ->distinct()
            ->pluck('model_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $brandOnDisk = array_values(array_filter(
            $this->collectNumericDirectoryIds($disk, $brandsPath),
            static fn (int $id) => isset($liveBrandSet[$id])
        ));

        $brandIds = array_values(array_unique(array_merge($brandFromMedia, $brandOnDisk)));

        if ($brandIds !== []) {
            $brandNames = ProductBrand::query()
                ->whereIn('id', $brandIds)
                ->pluck('name', 'id');

            foreach ($brandIds as $id) {
                if (!isset($brandNames[$id])) {
                    continue;
                }
                $label = trim((string) $brandNames[$id]);
                $children[] = [
                    'id' => $brandsPath . '/' . $id,
                    'name' => $label !== '' ? ('Brand · ' . $label) : ('Brand #' . $id),
                ];
            }
        }

        return $children;
    }

    protected function buildBarcodeChildren($disk, string $basePath): array
    {
        $liveIds = Product::query()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $liveSet = array_fill_keys($liveIds, true);

        $ids = array_values(array_filter(
            $this->collectNumericDirectoryIds($disk, $basePath),
            static fn (int $id) => isset($liveSet[$id])
        ));
        if ($ids === []) {
            return [];
        }

        $names = Product::query()->whereIn('id', $ids)->pluck('name', 'id');

        $children = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $label = trim((string) $names[$id]);
            $children[] = [
                'id' => $basePath . '/' . $id,
                'name' => $label !== '' ? ($label . ' · barcode') : ('Barcode #' . $id),
            ];
        }

        return $children;
    }

    protected function buildIconChildren($disk, string $basePath): array
    {
        if (!$disk->exists($basePath)) {
            return [];
        }

        $children = [];
        foreach ($disk->directories($basePath) as $directory) {
            $slug = basename($directory);
            $label = self::ICON_FOLDER_LABELS[$slug] ?? ucwords(str_replace(['-', '_'], ' ', $slug));
            $children[] = [
                'id' => $directory,
                'name' => $label,
            ];
        }

        return $children;
    }

    /**
     * @param  class-string  $modelClass
     */
    protected function buildNamedChildren(
        $disk,
        string $basePath,
        string $modelClass,
        string $nameColumn,
        string $fallbackPrefix
    ): array {
        $ids = $this->collectNumericDirectoryIds($disk, $basePath);

        $fromMedia = Media::query()
            ->where('model_type', $modelClass)
            ->distinct()
            ->pluck('model_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $liveIds = $modelClass::query()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $liveSet = array_fill_keys($liveIds, true);

        $ids = array_values(array_filter(
            array_unique(array_merge($ids, $fromMedia)),
            static fn ($id) => isset($liveSet[(int) $id])
        ));
        if ($ids === []) {
            return [];
        }

        $names = $modelClass::query()
            ->whereIn('id', $ids)
            ->pluck($nameColumn, 'id');

        $children = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $label = trim((string) $names[$id]);
            $children[] = [
                'id' => $basePath . '/' . $id,
                'name' => $label !== '' ? $label : ($fallbackPrefix . $id),
            ];
        }

        return $children;
    }

    /**
     * @return list<int>
     */
    protected function collectNumericDirectoryIds($disk, string $basePath): array
    {
        if (!$disk->exists($basePath)) {
            return [];
        }

        $ids = [];
        foreach ($disk->directories($basePath) as $directory) {
            $basename = basename($directory);
            if ($basename === 'brands') {
                continue;
            }
            if (ctype_digit($basename)) {
                $ids[] = (int) $basename;
            }
        }

        return $ids;
    }

    /**
     * When browsing a product folder, also surface Spatie files that still live
     * on the legacy `{media_id}/` path so older uploads appear under the product.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public function mergeSpatieFilesForFolder(string $folder, array $files): array
    {
        $folder = trim(str_replace('\\', '/', $folder), '/');

        if (!preg_match('#^media/products/(\d+)$#', $folder, $matches)) {
            return $files;
        }

        $productId = (int) $matches[1];
        if (!Product::query()->whereKey($productId)->exists()) {
            return [];
        }

        $existing = array_fill_keys($files, true);

        Media::query()
            ->where('model_type', Product::class)
            ->where('model_id', $productId)
            ->where('disk', 'public')
            ->get()
            ->each(function (Media $media) use (&$files, &$existing) {
                $relative = ltrim(str_replace('\\', '/', $media->getPathRelativeToRoot()), '/');
                if ($relative === '' || isset($existing[$relative])) {
                    return;
                }
                $existing[$relative] = true;
                $files[] = $relative;
            });

        return $files;
    }

    /**
     * Whether a gallery folder path belongs to a still-live entity.
     */
    public function isLiveFolder(string $folder): bool
    {
        $folder = trim(str_replace('\\', '/', $folder), '/');
        if ($folder === '' || $folder === 'all') {
            return true;
        }

        if (preg_match('#^media/products/(\d+)$#', $folder, $m)) {
            return Product::query()->whereKey((int) $m[1])->exists();
        }
        if (preg_match('#^media/categories/brands/(\d+)$#', $folder, $m)) {
            return ProductBrand::query()->whereKey((int) $m[1])->exists();
        }
        if (preg_match('#^media/categories/(\d+)$#', $folder, $m)) {
            return ProductCategory::query()->whereKey((int) $m[1])->exists();
        }
        if (preg_match('#^media/promotions/(\d+)$#', $folder, $m)) {
            return Promotion::query()->whereKey((int) $m[1])->exists();
        }
        if (preg_match('#^media/sliders/(\d+)$#', $folder, $m)) {
            return Slider::query()->whereKey((int) $m[1])->exists();
        }
        if (preg_match('#^media/barcodes/(\d+)$#', $folder, $m)) {
            return Product::query()->whereKey((int) $m[1])->exists();
        }
        if (str_starts_with($folder, 'media/icons')) {
            return true;
        }
        if (str_starts_with($folder, 'media/miscellaneous')) {
            return true;
        }
        foreach (array_keys(self::ROOT_FOLDERS) as $root) {
            if ($folder === 'media/' . $root) {
                return true;
            }
        }

        return false;
    }

    /**
     * Keep only files that belong to live models / allowed live folders.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public function filterLiveAssetPaths(array $files): array
    {
        $liveMediaIds = [];
        Media::query()
            ->where('disk', 'public')
            ->orderBy('id')
            ->chunkById(200, function ($chunk) use (&$liveMediaIds) {
                foreach ($chunk as $media) {
                    if ($this->mediaBelongsToLiveModel($media)) {
                        $liveMediaIds[(int) $media->id] = true;
                    }
                }
            });

        $liveProductIds = array_fill_keys(
            Product::query()->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );
        $liveCategoryIds = array_fill_keys(
            ProductCategory::query()->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );
        $liveBrandIds = array_fill_keys(
            ProductBrand::query()->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );
        $livePromotionIds = array_fill_keys(
            Promotion::query()->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );
        $liveSliderIds = array_fill_keys(
            Slider::query()->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            true
        );

        return array_values(array_filter($files, function (string $file) use (
            $liveMediaIds,
            $liveProductIds,
            $liveCategoryIds,
            $liveBrandIds,
            $livePromotionIds,
            $liveSliderIds
        ) {
            $file = str_replace('\\', '/', $file);

            if (preg_match('#^media/products/(\d+)(?:/|$)#', $file, $m)) {
                return isset($liveProductIds[(int) $m[1]]);
            }
            if (preg_match('#^media/categories/brands/(\d+)(?:/|$)#', $file, $m)) {
                return isset($liveBrandIds[(int) $m[1]]);
            }
            if (preg_match('#^media/categories/(\d+)(?:/|$)#', $file, $m)) {
                return isset($liveCategoryIds[(int) $m[1]]);
            }
            if (preg_match('#^media/promotions/(\d+)(?:/|$)#', $file, $m)) {
                return isset($livePromotionIds[(int) $m[1]]);
            }
            if (preg_match('#^media/sliders/(\d+)(?:/|$)#', $file, $m)) {
                return isset($liveSliderIds[(int) $m[1]]);
            }
            if (preg_match('#^media/barcodes/(\d+)(?:/|$)#', $file, $m)) {
                return isset($liveProductIds[(int) $m[1]]);
            }
            if (str_starts_with($file, 'media/icons/')) {
                return true;
            }
            if (str_starts_with($file, 'media/miscellaneous/')) {
                return true;
            }

            // Legacy `{media_id}/file` — keep only if that media row is still live.
            if (preg_match('#^(\d+)/#', $file, $m)) {
                return isset($liveMediaIds[(int) $m[1]]);
            }

            return false;
        }));
    }

    public function mediaBelongsToLiveModel(Media $media): bool
    {
        try {
            $model = $media->model;
        } catch (Throwable) {
            return false;
        }

        if (!$model instanceof Model) {
            return false;
        }

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true) && method_exists($model, 'trashed') && $model->trashed()) {
            return false;
        }

        if ($model instanceof ProductVariation) {
            $productId = (int) ($model->product_id ?? 0);

            return $productId > 0 && Product::query()->whereKey($productId)->exists();
        }

        return true;
    }

    public function detachMediaRecord(Media $media): void
    {
        $disk = Storage::disk($media->disk);
        $relativePath = trim($media->getPathRelativeToRoot(), '/');

        foreach (['conversions', 'responsive-images'] as $subDirectory) {
            $directory = $relativePath !== ''
                ? dirname($relativePath) . '/' . $subDirectory
                : $subDirectory;
            $directory = trim(str_replace('\\', '/', $directory), '/');
            if ($directory !== '' && $disk->exists($directory)) {
                $disk->deleteDirectory($directory);
            }
        }

        DB::table('media')->where('id', $media->id)->delete();
    }

    public function purgeSpatieRecordsForPath(string $path): void
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $directory = trim(str_replace('\\', '/', dirname($normalizedPath)), '.');
        $directory = $directory === '' ? '' : $directory . '/';
        $fileName = basename($normalizedPath);

        Media::query()
            ->where('disk', 'public')
            ->where('file_name', $fileName)
            ->get()
            ->filter(function (Media $media) use ($directory) {
                return str_starts_with(str_replace('\\', '/', $media->getPathRelativeToRoot()), $directory);
            })
            ->each(function (Media $media) {
                DB::table('media')->where('id', $media->id)->delete();
            });
    }

    public function deleteGalleryAsset(string $path): bool
    {
        $disk = Storage::disk('public');

        if (!$disk->exists($path)) {
            return false;
        }

        $this->purgeSpatieRecordsForPath($path);
        $disk->delete($path);

        $directory = trim(str_replace('\\', '/', dirname($path)), '.');
        if ($directory !== '') {
            foreach (['conversions', 'responsive-images'] as $subDirectory) {
                $subPath = $directory . '/' . $subDirectory;
                if ($disk->exists($subPath)) {
                    $disk->deleteDirectory($subPath);
                }
            }
        }

        return true;
    }

    public function normalizeFolder(?string $folder): string
    {
        $folder = trim(str_replace('\\', '/', (string) $folder), '/');

        if ($folder === '') {
            return 'media/miscellaneous';
        }

        if (!str_starts_with($folder, 'media/')) {
            $folder = 'media/' . $folder;
        }

        foreach (array_keys(self::ROOT_FOLDERS) as $allowedRoot) {
            if ($folder === 'media/' . $allowedRoot || str_starts_with($folder, 'media/' . $allowedRoot . '/')) {
                return $folder;
            }
        }

        return 'media/miscellaneous';
    }
}
