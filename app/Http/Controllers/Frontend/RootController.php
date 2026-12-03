<?php

namespace App\Http\Controllers\Frontend;


use App\Enums\Status;
use App\Models\Analytic;
use App\Models\Product;
use App\Models\Slider;
use App\Models\ThemeSetting;
use App\Http\Controllers\Controller;
use App\Http\Resources\SliderResource;
use Illuminate\Support\Facades\Cache;

class RootController extends Controller
{
    public function index(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View|\Illuminate\Contracts\Foundation\Application
    {
        $analytics = Cache::remember('frontend_active_analytics_v1', 300, function () {
            return Analytic::with('analyticSections')->where(['status' => Status::ACTIVE])->get();
        });
        $favIcon = Cache::remember('frontend_theme_favicon_v1', 600, function () {
            return ThemeSetting::where(['key' => 'theme_favicon_logo'])->first()?->faviconLogo
                ?: asset('images/default/favicon.png');
        });

        $seoTitle       = null;
        $seoDescription = null;
        $seoImage       = null;
        $seoKeywords    = null;
        $jsonLd         = null;
        $canonicalUrl   = url()->current();
        $path           = trim((string) request()->path(), '/');
        // Laravel path() is "/" on home (not "") — previous check skipped SSR hero entirely.
        $isHomepage     = request()->routeIs('home')
            || $path === ''
            || $path === '/'
            || $path === 'home'
            || request()->is('/');
        $heroSliders    = [];
        $heroPreloadImage = null;
        $productPreloadImage = null;
        $isProductPage = (bool) preg_match('/^product\/([^\/]+)$/', $path, $productPathMatches);

        if ($isHomepage) {
            $heroSliders = Cache::remember('frontend_home_hero_sliders_v1', 120, function () {
                return SliderResource::collection(
                    Slider::with('media')
                        ->where('status', Status::ACTIVE)
                        ->orderByDesc('id')
                        ->get()
                )->resolve();
            });

            $heroPreloadImage = $heroSliders[0]['mobile_image']
                ?? $heroSliders[0]['image']
                ?? null;

            // Absolute URL helps preload discovery across CDNs / Service Workers.
            if (is_string($heroPreloadImage) && $heroPreloadImage !== '' && !preg_match('#^https?://#i', $heroPreloadImage)) {
                $heroPreloadImage = url($heroPreloadImage);
            }
        }

        if ($isProductPage) {
            $slug    = $productPathMatches[1];
            $product = Product::with(['seo', 'brand', 'category', 'media'])
                ->withReviewRating()
                ->where('slug', $slug)
                ->first();

            if ($product) {
                $seoTitle       = $product->seo?->title ?: $product->name;
                $seoDescription = $product->seo?->description
                    ?: (!blank($product->description) ? strip_tags(substr($product->description, 0, 160)) : '');
                $seoKeywords    = $product->seo?->meta_keyword;

                // Prefer WebP cover conversion for LCP preload + social image (not original upload).
                $coverUrl = (string) ($product->cover ?? '');
                if ($coverUrl !== '' && !str_contains($coverUrl, 'default/product')) {
                    $productPreloadImage = preg_match('#^https?://#i', $coverUrl)
                        ? $coverUrl
                        : url($coverUrl);
                    $seoImage = $productPreloadImage;
                } else {
                    $seoImage = request()->getSchemeAndHttpHost() . '/images/default/product/thumb.png';
                }

                $price = (float) ($product->selling_price ?: $product->variation_price ?: 0);
                $ratingCount = (int) ($product->rating_star_count ?? 0);
                $ratingValue = $ratingCount > 0
                    ? round(((float) $product->rating_star) / $ratingCount, 1)
                    : null;

                $jsonLd = [
                    '@context'    => 'https://schema.org',
                    '@type'       => 'Product',
                    'name'        => $product->name,
                    'description' => $seoDescription,
                    'image'       => [$seoImage],
                    'sku'         => $product->sku,
                    'brand'       => $product->brand?->name ? [
                        '@type' => 'Brand',
                        'name'  => $product->brand->name,
                    ] : null,
                    'offers'      => [
                        '@type'         => 'Offer',
                        'url'           => $canonicalUrl,
                        'priceCurrency' => env('CURRENCY', 'PKR'),
                        'price'         => number_format($price, (int) (env('CURRENCY_DECIMAL_POINT') ?: 2), '.', ''),
                        'availability'  => 'https://schema.org/InStock',
                    ],
                ];

                if ($ratingValue !== null && $ratingCount > 0) {
                    $jsonLd['aggregateRating'] = [
                        '@type'       => 'AggregateRating',
                        'ratingValue' => $ratingValue,
                        'reviewCount' => $ratingCount,
                    ];
                }

                $jsonLd = array_filter($jsonLd, fn ($v) => $v !== null);
            }
        }

        return view('master', [
            'analytics'            => $analytics,
            'favicon'              => $favIcon,
            'seoTitle'             => $seoTitle,
            'seoDescription'       => $seoDescription,
            'seoImage'             => $seoImage,
            'seoKeywords'          => $seoKeywords,
            'canonicalUrl'         => $canonicalUrl,
            'jsonLd'               => $jsonLd,
            'isHomepage'           => $isHomepage,
            'isProductPage'        => $isProductPage,
            'heroSliders'          => $heroSliders,
            'heroPreloadImage'     => $heroPreloadImage,
            'productPreloadImage'  => $productPreloadImage,
        ]);
    }
}
