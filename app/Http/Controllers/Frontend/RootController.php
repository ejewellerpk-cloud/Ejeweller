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
        $productBoot    = null;
        $settingBoot    = null;
        $languageBoot   = null;
        $listingPreloadImage = null;
        $isProductPage = (bool) preg_match('/^product\/([^\/]+)$/', $path, $productPathMatches);
        $isProductListing = ($path === 'product') && ! $isProductPage;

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
                ->withCount('variations')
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

                // Minimal safe PDP boot payload — enough for first paint before show API.
                // Full gallery/reviews/taxes still come from the JSON show endpoint.
                $hasVariations = (int) ($product->variations_count ?? 0) > 0;
                $basePrice = (float) ($hasVariations
                    ? ($product->variation_price ?: $product->selling_price)
                    : $product->selling_price);
                $cover = (string) ($product->cover ?? '');
                $productBoot = [
                    'id'              => $product->id,
                    'name'            => $product->name,
                    'slug'            => $product->slug,
                    'image'           => $cover,
                    'images'          => ($cover !== '' && !str_contains($cover, 'default/product'))
                        ? [$cover]
                        : [],
                    'price'           => $basePrice,
                    'old_price'       => $basePrice,
                    'currency_price'  => number_format($basePrice, (int) (env('CURRENCY_DECIMAL_POINT') ?: 2), '.', ''),
                    'stock'           => (int) ($product->stock ?? 0),
                    'sku'             => $product->sku,
                    'variation_count' => (int) ($product->variations_count ?? 0),
                    'wishlist'        => false,
                    'details'         => null,
                    'reviews'         => [],
                    'videos'          => [],
                    'seo'             => null,
                    'taxes'           => [],
                    'flash_sale'      => false,
                    'is_offer'        => false,
                    'discount_percentage' => 0,
                    '_boot'           => true,
                ];
            }
        }

        // Listing LCP: preload the first visible product cover for ?category= / ?brand=.
        if ($isProductListing) {
            $categorySlug = trim((string) request()->query('category', ''));
            $brandSlug = trim((string) request()->query('brand', ''));
            if ($categorySlug !== '' || $brandSlug !== '') {
                // Match categoryWiseProducts default sort (products.name ASC), not newest-id.
                $listingPreloadImage = Cache::remember(
                    'frontend_listing_lcp_v2_' . md5($categorySlug . '|' . $brandSlug),
                    180,
                    function () use ($categorySlug, $brandSlug) {
                        $q = Product::query()
                            ->where('status', Status::ACTIVE)
                            ->with('media')
                            ->orderBy('name', 'asc');
                        if ($categorySlug !== '') {
                            $cat = \App\Models\ProductCategory::query()
                                ->where('slug', $categorySlug)
                                ->first();
                            if (! $cat) {
                                return null;
                            }
                            $ids = method_exists($cat, 'descendantsAndSelf')
                                ? $cat->descendantsAndSelf()->pluck('id')->all()
                                : [$cat->id];
                            $q->whereIn('product_category_id', $ids);
                        }
                        if ($brandSlug !== '') {
                            $q->whereHas('brand', fn ($b) => $b->where('slug', $brandSlug));
                        }
                        $first = $q->first();
                        $cover = (string) ($first?->cover ?? '');
                        if ($cover === '' || str_contains($cover, 'default/product')) {
                            return null;
                        }
                        return preg_match('#^https?://#i', $cover) ? $cover : url($cover);
                    }
                );
            }
        }

        // Top-bar = group `top_bar`; homepage theme = `site`; logo from ThemeSetting media.
        // Partial boot must stay marked so the full /frontend/setting XHR still runs.
        $settingBoot = Cache::remember('frontend_setting_boot_v4', 300, function () {
            $defaults = [
                'top_bar_status'         => 'inactive',
                'top_bar_text'           => '',
                'top_bar_link'           => '',
                'top_bar_bg_color'       => '#ff5c00',
                'top_bar_text_color'     => '#ffffff',
                'site_homepage_theme'    => 'default',
                'theme_logo'             => asset('images/required/theme-logo.png'),
                'company_name'           => (string) config('app.name'),
                'site_language_switch'   => Status::ACTIVE,
                'site_default_language'  => 1,
            ];
            try {
                $topBar = \Dipokhalder\Settings\Facades\Settings::group('top_bar');
                $site   = \Dipokhalder\Settings\Facades\Settings::group('site');
                $company = \Dipokhalder\Settings\Facades\Settings::group('company');
                $logoRow = \App\Models\ThemeSetting::query()
                    ->where('key', 'theme_logo')
                    ->with('media')
                    ->first();

                return [
                    'top_bar_status'        => (string) ($topBar->get('top_bar_status') ?? 'inactive'),
                    'top_bar_text'          => (string) ($topBar->get('top_bar_text') ?? ''),
                    'top_bar_link'          => (string) ($topBar->get('top_bar_link') ?? ''),
                    'top_bar_bg_color'      => (string) ($topBar->get('top_bar_bg_color') ?? '#ff5c00'),
                    'top_bar_text_color'    => (string) ($topBar->get('top_bar_text_color') ?? '#ffffff'),
                    'site_homepage_theme'   => (string) ($site->get('site_homepage_theme') ?? 'default'),
                    'theme_logo'            => (string) ($logoRow?->logo ?: $defaults['theme_logo']),
                    'company_name'          => (string) ($company->get('company_name') ?: $defaults['company_name']),
                    'site_language_switch'  => (int) ($site->get('site_language_switch') ?? Status::ACTIVE),
                    'site_default_language' => (int) ($site->get('site_default_language') ?? 1),
                ];
            } catch (\Throwable $e) {
                return $defaults;
            }
        });

        // Active languages + flag URLs so header icons paint before language XHR.
        $languageBoot = Cache::remember('frontend_language_boot_v1', 300, function () {
            try {
                $defaultId = (int) (
                    \Dipokhalder\Settings\Facades\Settings::group('site')->get('site_default_language') ?? 0
                );
                $rows = \App\Models\Language::query()
                    ->with('media')
                    ->where('status', Status::ACTIVE)
                    ->orderBy('id')
                    ->get()
                    ->map(fn ($lang) => [
                        'id'           => (int) $lang->id,
                        'name'         => (string) $lang->name,
                        'code'         => (string) $lang->code,
                        'status'       => (int) $lang->status,
                        'display_mode' => (int) $lang->display_mode,
                        'image'        => (string) $lang->image,
                    ])
                    ->values()
                    ->all();

                return [
                    'default_id' => $defaultId,
                    'lists'      => $rows,
                ];
            } catch (\Throwable $e) {
                return [
                    'default_id' => 0,
                    'lists'      => [],
                ];
            }
        });

        // Company + pixel for HTML head — one file-cache hit instead of per-request Settings queries.
        $htmlBootMeta = Cache::remember('frontend_html_boot_meta_v1', 300, function () {
            try {
                return [
                    'company_name'       => (string) (
                        \Dipokhalder\Settings\Facades\Settings::group('company')->get('company_name')
                        ?: config('app.name')
                    ),
                    'facebook_pixel_id'  => trim((string) (
                        \Dipokhalder\Settings\Facades\Settings::group('site')->get('site_facebook_pixel_id') ?? ''
                    )),
                ];
            } catch (\Throwable $e) {
                return [
                    'company_name'      => (string) config('app.name'),
                    'facebook_pixel_id' => '',
                ];
            }
        });

        $routeModulePreloads = [];
        if ($isHomepage) {
            $routeModulePreloads = $this->viteDynamicEntryPreloads(
                'resources/js/components/frontend/home/HomeComponent.vue'
            );
        } elseif ($isProductPage) {
            $routeModulePreloads = $this->viteDynamicEntryPreloads(
                'resources/js/components/frontend/product/ProductDetailsComponent.vue'
            );
        } elseif ($isProductListing) {
            $routeModulePreloads = $this->viteDynamicEntryPreloads(
                'resources/js/components/frontend/product/ProductComponent.vue'
            );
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
            'listingPreloadImage'  => $listingPreloadImage,
            'productBoot'          => $productBoot,
            'settingBoot'          => $settingBoot,
            'languageBoot'         => $languageBoot,
            'siteName'             => $htmlBootMeta['company_name'] ?? config('app.name'),
            'fbPixelIdCached'      => $htmlBootMeta['facebook_pixel_id'] ?? '',
            'routeModulePreloads'  => $routeModulePreloads,
        ]);
    }

    /**
     * Resolve Vite dynamic-entry JS (+ CSS) URLs for early modulepreload.
     *
     * @return list<array{as:string,href:string}>
     */
    private function viteDynamicEntryPreloads(string $src): array
    {
        static $manifest = null;
        if ($manifest === null) {
            $path = public_path('build/manifest.json');
            $manifest = is_file($path)
                ? (json_decode((string) file_get_contents($path), true) ?: [])
                : [];
        }

        $entry = $manifest[$src] ?? null;
        if (!is_array($entry) || empty($entry['file'])) {
            return [];
        }

        $out = [
            ['as' => 'script', 'href' => asset('build/' . ltrim((string) $entry['file'], '/'))],
        ];

        // Only the primary scoped CSS — secondary shared CSS (e.g. swiper pagination)
        // often trips "preloaded but not used" when the async chunk paints later.
        $cssList = array_values(array_filter($entry['css'] ?? [], static fn ($css) => is_string($css) && $css !== ''));
        if ($cssList !== []) {
            $primaryCss = $cssList[0];
            foreach ($cssList as $css) {
                // Prefer the route component stylesheet when present.
                if (str_contains($css, 'ProductDetailsComponent')
                    || str_contains($css, 'HomeComponent')
                    || str_contains($css, 'ProductComponent')) {
                    $primaryCss = $css;
                    break;
                }
            }
            $out[] = ['as' => 'style', 'href' => asset('build/' . ltrim($primaryCss, '/'))];
        }

        // Preload route-unique heavy deps not already in the storefront entry graph.
        foreach ($entry['imports'] ?? [] as $importKey) {
            if (!is_string($importKey) || $importKey === '' || str_contains($importKey, 'storefront')) {
                continue;
            }
            if (
                !str_contains($importKey, 'swiper-vue')
                && !str_contains($importKey, 'VariationComponent')
                && !str_contains($importKey, 'homepageSwiper')
            ) {
                continue;
            }
            $chunk = $manifest[$importKey] ?? null;
            if (is_array($chunk) && !empty($chunk['file'])) {
                $out[] = ['as' => 'script', 'href' => asset('build/' . ltrim((string) $chunk['file'], '/'))];
            }
        }

        return $out;
    }
}
