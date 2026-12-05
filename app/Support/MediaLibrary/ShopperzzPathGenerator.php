<?php

namespace App\Support\MediaLibrary;

use App\Models\Benefit;
use App\Models\Language;
use App\Models\NotificationSetting;
use App\Models\Outlet;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductVariation;
use App\Models\Promotion;
use App\Models\PWA;
use App\Models\Slider;
use App\Models\SocialLogin;
use App\Models\ThemeSetting;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Store Spatie media under Media Manager roots so gallery folders stay professional:
 * media/products/{product_id}/{media_id}/…
 */
class ShopperzzPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return $this->getBasePath($media) . '/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getBasePath($media) . '/conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getBasePath($media) . '/responsive-images/';
    }

    protected function getBasePath(Media $media): string
    {
        $prefix = trim((string) config('media-library.prefix', ''), '/');
        $folder = $this->resolveFolder($media);
        $base = $folder . '/' . $media->getKey();

        return $prefix !== '' ? $prefix . '/' . $base : $base;
    }

    public function resolveFolder(Media $media): string
    {
        $modelType = (string) $media->model_type;
        $modelId = (int) $media->model_id;
        $collection = (string) $media->collection_name;

        if ($modelId <= 0) {
            return 'media/miscellaneous';
        }

        if (str_contains($collection, 'barcode')) {
            return 'media/barcodes/' . $modelId;
        }

        return match ($modelType) {
            Product::class => 'media/products/' . $modelId,
            ProductCategory::class => 'media/categories/' . $modelId,
            ProductBrand::class => 'media/categories/brands/' . $modelId,
            ProductVariation::class => 'media/products/' . $this->parentProductId($media) . '/variations/' . $modelId,
            Promotion::class => 'media/promotions/' . $modelId,
            Slider::class => 'media/sliders/' . $modelId,
            ThemeSetting::class => 'media/icons/theme/' . $modelId,
            PWA::class => 'media/icons/pwa/' . $modelId,
            Benefit::class => 'media/icons/benefits/' . $modelId,
            PaymentGateway::class => 'media/icons/payment-gateways/' . $modelId,
            SocialLogin::class => 'media/icons/social-login/' . $modelId,
            Language::class => 'media/icons/languages/' . $modelId,
            NotificationSetting::class => 'media/icons/notifications/' . $modelId,
            Outlet::class => 'media/icons/outlets/' . $modelId,
            default => 'media/miscellaneous/' . class_basename($modelType) . '/' . $modelId,
        };
    }

    protected function parentProductId(Media $media): int
    {
        $variation = $media->model;
        if ($variation instanceof ProductVariation && $variation->product_id) {
            return (int) $variation->product_id;
        }

        return (int) $media->model_id;
    }
}
