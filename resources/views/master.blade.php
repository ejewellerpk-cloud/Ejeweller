<!DOCTYPE html>
<html dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <!-- REQUIRED META TAGS -->
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="preconnect" href="{{ config('app.url') }}" crossorigin>
    <link rel="dns-prefetch" href="{{ config('app.url') }}">

    <script>
        (function () {
            var path = window.location.pathname || '';
            var isAdmin = path.indexOf('/admin') === 0 || path === '/exception';
            document.documentElement.classList.add(isAdmin ? 'boot-admin' : 'boot-storefront');
        })();
    </script>
    <style>
        html:not(.app-ready) body {
            background: #ffffff;
        }

        html.boot-admin:not(.app-ready) body {
            background: #f7f7fc;
        }

        /*
         * Storefront: paint LCP hero from HTML immediately.
         * Keep #app hidden until Vue is ready so we do not double-paint hero (CLS).
         * Admin: no boot chrome — show blank body until mount.
         */
        html.boot-storefront:not(.app-ready) #app {
            display: none !important;
        }

        #boot-chrome {
            display: none;
        }

        html.boot-storefront:not(.app-ready) #boot-chrome {
            display: block;
        }

        /*
         * After Vue mounts: keep SSR hero as an overlay on the Vue hero slot until
         * SliderComponent signals hero-lcp-ready — avoids "hero alone → then page pops in".
         */
        html.app-ready:not(.hero-lcp-ready) #boot-chrome {
            display: block;
            position: absolute;
            left: 0;
            right: 0;
            top: 0;
            z-index: 40;
            pointer-events: none;
        }

        html.app-ready:not(.hero-lcp-ready) #boot-chrome .boot-header-spacer {
            visibility: hidden; /* real Vue header shows underneath */
        }

        html.app-ready:not(.hero-lcp-ready) #app .hero-banner-section {
            visibility: hidden; /* reserve space; overlay boot hero paints LCP */
        }

        html.app-ready:not(.hero-lcp-ready) #app .gallery-swiper-container,
        html.app-ready:not(.hero-lcp-ready) #app .product-gallery-slide {
            visibility: hidden; /* reserve PDP gallery space; boot product paints LCP */
        }

        html.app-ready.hero-lcp-ready #boot-chrome {
            display: none !important;
        }

        #boot-chrome .boot-header-spacer {
            height: 72px;
            min-height: 72px;
            border-bottom: 1px solid #f3f4f6;
            background: #ffffff;
        }

        /* Reserve mobile bottom nav before Vue mounts (LH shift ~0.024 on nav appear). */
        html.boot-storefront {
            --mobile-bottom-nav-height: 73px;
        }
        @media (min-width: 1024px) {
            html.boot-storefront {
                --mobile-bottom-nav-height: 0px;
            }
        }

        #boot-lcp-hero {
            margin: 1rem auto 2.5rem;
            padding-left: 1rem;
            padding-right: 1rem;
            max-width: 1280px;
        }

        #boot-lcp-hero .boot-lcp-shell {
            aspect-ratio: 1689 / 600;
            width: 100%;
            overflow: hidden;
            border-radius: 1rem;
            background: #f9fafb;
            border: 1px solid #f3f4f6;
        }

        #boot-lcp-hero img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* PDP: SSR square product shell mirrors gallery aspect before Vue mounts */
        #boot-lcp-product {
            margin: 1rem auto 2.5rem;
            padding-left: 1rem;
            padding-right: 1rem;
            max-width: 1280px;
        }

        #boot-lcp-product .boot-lcp-product-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
        }

        #boot-lcp-product .boot-lcp-product-shell {
            aspect-ratio: 1 / 1;
            width: 100%;
            max-width: 42rem;
            overflow: hidden;
            border-radius: 1rem;
            background: #111827;
        }

        #boot-lcp-product img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        @media (min-width: 640px) {
            #boot-chrome .boot-header-spacer {
                height: 88px;
                min-height: 88px;
            }
            #boot-lcp-hero {
                margin-bottom: 3rem;
            }
            #boot-lcp-product .boot-lcp-product-grid {
                grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
                gap: 1.5rem;
            }
        }
    </style>

    {{-- Keep app.css render-blocking so Vue reveal is fully styled (avoids unstyled pop-in). --}}
    @vite('resources/css/app.css')
    <link rel="stylesheet" href="{{ asset('themes/default/css/custom.css') }}" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="{{ asset('themes/default/css/custom.css') }}"></noscript>
    <!-- PAGE TITLE & SEO META -->
    @php
        $siteName = $siteName ?? (config('app.name'));
        $defaultSeoDescription = trim((string) ($seoDescription ?? '')) !== ''
            ? $seoDescription
            : ($siteName . ' — Shop authentic jewelry online with secure checkout and fast delivery across Pakistan.');
    @endphp
    @foreach (($routeModulePreloads ?? []) as $preload)
        @if (($preload['as'] ?? '') === 'script')
            <link rel="modulepreload" href="{{ $preload['href'] }}">
        @elseif (($preload['as'] ?? '') === 'style')
            <link rel="preload" as="style" href="{{ $preload['href'] }}">
        @endif
    @endforeach
    <link rel="canonical" href="{{ $canonicalUrl ?? url()->current() }}">
    @if(!empty($seoKeywords))
        <meta name="keywords" content="{{ $seoKeywords }}">
    @endif
    @if(!empty($seoTitle))
        <title>{{ $seoTitle }} - {{ $siteName }}</title>
        <meta name="description" content="{{ $seoDescription ?: $defaultSeoDescription }}">
        <meta property="og:title" content="{{ $seoTitle }}">
        <meta property="og:description" content="{{ $seoDescription ?: $defaultSeoDescription }}">
        <meta property="og:image" content="{{ $seoImage }}">
        <meta property="og:url" content="{{ $canonicalUrl ?? url()->current() }}">
        <meta property="og:type" content="product">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoTitle }}">
        <meta name="twitter:description" content="{{ $seoDescription ?: $defaultSeoDescription }}">
        <meta name="twitter:image" content="{{ $seoImage }}">
    @else
        <title>{{ $siteName }}</title>
        <meta name="description" content="{{ $defaultSeoDescription }}">
        <meta property="og:title" content="{{ $siteName }}">
        <meta property="og:description" content="{{ $defaultSeoDescription }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ $canonicalUrl ?? url()->current() }}">
        <meta name="twitter:card" content="summary">
        <meta name="twitter:title" content="{{ $siteName }}">
        <meta name="twitter:description" content="{{ $defaultSeoDescription }}">
    @endif

    @if (!empty($jsonLd) && is_array($jsonLd))
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif

    @if (!empty($isHomepage) && !empty($heroPreloadImage))
        <link rel="preload" as="image" href="{{ $heroPreloadImage }}" fetchpriority="high">
    @elseif (!empty($productPreloadImage))
        <link rel="preload" as="image" href="{{ $productPreloadImage }}" fetchpriority="high">
    @elseif (!empty($listingPreloadImage))
        <link rel="preload" as="image" href="{{ $listingPreloadImage }}" fetchpriority="high">
    @endif
    @if (!empty($languageBoot['lists']) && is_array($languageBoot['lists']))
        @foreach (array_slice($languageBoot['lists'], 0, 4) as $langBootItem)
            @if (!empty($langBootItem['image']))
                <link rel="preload" as="image" href="{{ $langBootItem['image'] }}" fetchpriority="low">
            @endif
        @endforeach
    @endif

    <!-- FAV ICON -->
    <link rel="icon" type="image/png" href="{{ $favicon }}">

    {{-- Meta Pixel stub early: queue events with stable IDs; defer fbevents.js until idle/app-ready --}}
    @php
        $fbPixelId = trim((string) ($fbPixelIdCached ?? ''));
        if ($fbPixelId === '') {
            $fbPixelId = trim((string) Settings::group('site')->get('site_facebook_pixel_id'));
        }
        $fbPixelCurrencyRaw = strtoupper(trim((string) (
            \Illuminate\Support\Facades\Cache::remember('frontend_pixel_currency_code_v1', 600, function () {
                return \App\Models\Currency::find(Settings::group('site')->get('site_default_currency'))?->code ?? 'PKR';
            }) ?? 'PKR'
        )));
        // Meta Pixel/CAPI need ISO-4217 (PKR), not store display symbols like "Rs".
        $fbPixelCurrency = in_array($fbPixelCurrencyRaw, ['', 'RS', 'RS.', 'PKR.', 'RUPEE', 'RUPEES'], true)
            || !preg_match('/^[A-Z]{3}$/', $fbPixelCurrencyRaw)
            ? 'PKR'
            : $fbPixelCurrencyRaw;
        $fbBootStorefront = !request()->is('admin')
            && !request()->is('admin/*')
            && !request()->is('exception');
    @endphp
    @if ($fbPixelId !== '' && $fbBootStorefront)
        <script>
            window.FACEBOOK_PIXEL_ID = @json($fbPixelId);
            window.FACEBOOK_PIXEL_CURRENCY = @json($fbPixelCurrency);
            window.__FB_PIXEL_BOOT_EVENT_ID__ = 'pv_boot_' + Date.now() + '_' + Math.floor(Math.random() * 1e6);
            !function(f,b,e,v,n,t,s){
                if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};
                if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];
                // Defer network fetch of fbevents.js until idle / app-ready / timeout.
                f.__loadFbEvents = function(){
                    if(f.__FB_EVENTS_LOADING__)return;f.__FB_EVENTS_LOADING__=true;
                    t=b.createElement(e);t.async=!0;t.src=v;
                    s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s);
                };
            }(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', window.FACEBOOK_PIXEL_ID);
            window.__FB_PIXEL_BOOTED__ = true;
            fbq('track', 'PageView', {}, {eventID: window.__FB_PIXEL_BOOT_EVENT_ID__});
            window.__FB_PIXEL_PV_SENT__ = true;
            (function deferFbEvents(){
                var loaded = false;
                var load = function(){
                    if (loaded) return;
                    loaded = true;
                    if(window.__loadFbEvents) window.__loadFbEvents();
                };
                var afterLcp = function(){
                    if ('requestIdleCallback' in window) {
                        requestIdleCallback(load, {timeout: 4000});
                    } else {
                        setTimeout(load, 1200);
                    }
                };
                // Wait for hero/PDP LCP handoff so fbevents doesn't fight LCP/TBT.
                var watchLcp = function(){
                    if (document.documentElement.classList.contains('hero-lcp-ready')) {
                        afterLcp();
                        return;
                    }
                    var mo = new MutationObserver(function(){
                        if (document.documentElement.classList.contains('hero-lcp-ready')) {
                            mo.disconnect();
                            afterLcp();
                        }
                    });
                    mo.observe(document.documentElement, {attributes:true, attributeFilter:['class']});
                };
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', watchLcp, {once:true});
                } else {
                    watchLcp();
                }
                setTimeout(load, 6000);
            })();
        </script>
        <noscript>
            <img height="1" width="1" style="display:none"
                 src="https://www.facebook.com/tr?id={{ urlencode($fbPixelId) }}&ev=PageView&noscript=1"
                 alt="" />
        </noscript>
    @endif

    {{-- Third-party HEAD tags (often GTM): inject after first paint to reduce TBT --}}
    @if (!blank($analytics))
        <script>
            window.__DEFERRED_ANALYTIC_HEAD__ = @json(
                collect($analytics)->flatMap(function ($analytic) {
                    return collect($analytic->analyticSections ?? [])
                        ->where('section', \App\Enums\AnalyticSection::HEAD)
                        ->pluck('data');
                })->filter()->values()
            );
            (function injectDeferredHeadTags(){
                var run = function(){
                    var chunks = window.__DEFERRED_ANALYTIC_HEAD__ || [];
                    if (!chunks.length || window.__DEFERRED_ANALYTIC_HEAD_DONE__) return;
                    window.__DEFERRED_ANALYTIC_HEAD_DONE__ = true;
                    chunks.forEach(function(html){
                        if (!html) return;
                        var tpl = document.createElement('template');
                        tpl.innerHTML = html;
                        Array.prototype.slice.call(tpl.content.childNodes).forEach(function(node){
                            if (node.nodeName === 'SCRIPT') {
                                var s = document.createElement('script');
                                if (node.src) { s.src = node.src; s.async = true; }
                                else { s.text = node.textContent; }
                                Array.prototype.slice.call(node.attributes || []).forEach(function(attr){
                                    if (attr.name !== 'src') s.setAttribute(attr.name, attr.value);
                                });
                                document.head.appendChild(s);
                            } else {
                                document.head.appendChild(node);
                            }
                        });
                    });
                };
                // Stagger after Meta: wait for LCP, then +700ms idle before GTM head tags.
                var afterLcp = function(){
                    setTimeout(function(){
                        if ('requestIdleCallback' in window) requestIdleCallback(run, {timeout: 4500});
                        else run();
                    }, 700);
                };
                var watchLcp = function(){
                    if (document.documentElement.classList.contains('hero-lcp-ready')) {
                        afterLcp();
                        return;
                    }
                    var mo = new MutationObserver(function(){
                        if (document.documentElement.classList.contains('hero-lcp-ready')) {
                            mo.disconnect();
                            afterLcp();
                        }
                    });
                    mo.observe(document.documentElement, {attributes:true, attributeFilter:['class']});
                };
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', watchLcp, {once:true});
                } else {
                    watchLcp();
                }
                setTimeout(run, 7500);
            })();
        </script>
    @endif

    @php
        $analyticsSite = \Illuminate\Support\Facades\Cache::remember('frontend_analytics_public_key_v1', 600, function () {
            return \App\Analytics\Models\AnalyticsSite::query()
                ->where('is_active', true)
                ->orderByDesc('updated_at')
                ->first(['public_key']);
        });
        $analyticsPublicKey = $analyticsSite?->public_key;
        $pkOk = is_string($analyticsPublicKey)
            && str_starts_with($analyticsPublicKey, 'pk_')
            && strlen($analyticsPublicKey) >= 20
            && !str_contains($analyticsPublicKey, '...');
        if (!$pkOk) {
            $analyticsPublicKey = trim((string) env('ANALYTICS_PUBLIC_KEY', ''));
            $pkOk = is_string($analyticsPublicKey)
                && str_starts_with($analyticsPublicKey, 'pk_')
                && strlen($analyticsPublicKey) >= 20
                && !str_contains($analyticsPublicKey, '...');
        }
    @endphp
    @php
        $bootAdminAppForAnalytics = request()->is('admin') || request()->is('admin/*')
            || request()->is('pos') || request()->is('pos/*')
            || request()->is('exception');
    @endphp
    {{-- Customer behaviour only — never load trackers on admin/POS pages --}}
    @if (config('analytics.enabled', true) && $pkOk && ! $bootAdminAppForAnalytics)
        <script>
            window.__ANALYTICS__ = {
                siteKey: @json($analyticsPublicKey),
                endpoint: @json(config('analytics.tracker.collect_url') ?? url('/api/analytics/v1/collect')),
                userId: @json(auth()->id()),
                batchSize: {{ (int) config('analytics.tracker.batch_size', 20) }},
                flushInterval: {{ (int) config('analytics.tracker.flush_interval_ms', 3000) }},
                sessionTimeoutMinutes: {{ (int) config('analytics.tracker.session_timeout_minutes', 30) }}
            };
            (function deferAnalyticsTrackers(){
                var load = function(){
                    if (window.__ANALYTICS_TRACKERS_LOADING__) return;
                    window.__ANALYTICS_TRACKERS_LOADING__ = true;
                    var a = document.createElement('script');
                    a.async = true;
                    a.src = @json(asset(config('analytics.tracker.cdn_url', '/analytics/tracker.js')) . '?v=' . (@filemtime(public_path('analytics/tracker.js')) ?: time()));
                    document.head.appendChild(a);
                    @if (config('analytics_enterprise.enabled', true) && config('analytics_enterprise.features.heatmaps', true))
                    var b = document.createElement('script');
                    b.async = true;
                    b.src = @json(asset('/analytics/intelligence-tracker.js'));
                    document.head.appendChild(b);
                    @endif
                };
                var afterLcp = function(){
                    if ('requestIdleCallback' in window) requestIdleCallback(load, {timeout: 4500});
                    else setTimeout(load, 1200);
                };
                var watchLcp = function(){
                    if (document.documentElement.classList.contains('hero-lcp-ready')) {
                        afterLcp();
                        return;
                    }
                    var mo = new MutationObserver(function(){
                        if (document.documentElement.classList.contains('hero-lcp-ready')) {
                            mo.disconnect();
                            afterLcp();
                        }
                    });
                    mo.observe(document.documentElement, {attributes:true, attributeFilter:['class']});
                };
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', watchLcp, {once:true});
                } else {
                    watchLcp();
                }
                setTimeout(load, 7000);
            })();
        </script>
    @endif
    @laravelPWA
</head>

<body>
    @if (!blank($analytics))
        @foreach ($analytics as $analytic)
            @if (!blank($analytic->analyticSections))
                @foreach ($analytic->analyticSections as $section)
                    @if ($section->section == \App\Enums\AnalyticSection::BODY)
                        {!! $section->data !!}
                    @endif
                @endforeach
            @endif
        @endforeach
    @endif

    <div id="boot-chrome" aria-hidden="true">
        <div class="boot-header-spacer"></div>
        @if (!empty($isHomepage) && !empty($heroPreloadImage))
            <div id="boot-lcp-hero">
                <div class="boot-lcp-shell">
                    <img
                        src="{{ $heroPreloadImage }}"
                        alt=""
                        width="900"
                        height="320"
                        fetchpriority="high"
                        decoding="async"
                    >
                </div>
            </div>
        @elseif (!empty($productPreloadImage))
            <div id="boot-lcp-product">
                <div class="boot-lcp-product-grid">
                    <div class="boot-lcp-product-shell">
                        <img
                            src="{{ $productPreloadImage }}"
                            alt=""
                            width="800"
                            height="800"
                            fetchpriority="high"
                            decoding="async"
                        >
                    </div>
                    <div class="boot-lcp-product-copy" aria-hidden="true"></div>
                </div>
            </div>
        @endif
    </div>

    <div id="app"></div>

    @if (!blank($analytics))
        @foreach ($analytics as $analytic)
            @if (!blank($analytic->analyticSections))
                @foreach ($analytic->analyticSections as $section)
                    @if ($section->section == \App\Enums\AnalyticSection::FOOTER)
                        {!! $section->data !!}
                    @endif
                @endforeach
            @endif
        @endforeach
    @endif

    <script>
        window.APP_URL = "{{ config('app.url') }}";
        window.APP_DEMO = "{{ config('app.demo') }}";
        window.APP_KEY = "{{ config('app.api_key') }}";
        window.FACEBOOK_PIXEL_ID = window.FACEBOOK_PIXEL_ID || @json($fbPixelId ?? '');
        window.FACEBOOK_PIXEL_CURRENCY = window.FACEBOOK_PIXEL_CURRENCY || @json($fbPixelCurrency ?? 'PKR');
        @if (!empty($heroSliders))
        window.__HOME_HERO_SLIDERS__ = @json($heroSliders);
        @endif
        @if (!empty($productBoot))
        window.__PRODUCT_BOOT__ = @json($productBoot);
        @endif
        @if (!empty($settingBoot))
        window.__SETTING_BOOT__ = @json($settingBoot);
        @endif
        @if (!empty($languageBoot))
        window.__LANGUAGE_BOOT__ = @json($languageBoot);
        @endif
    </script>
    @php
        $bootAdminApp = request()->is('admin') || request()->is('admin/*') || request()->is('exception');
    @endphp
    @vite($bootAdminApp ? 'resources/js/admin.js' : 'resources/js/storefront.js')



    <script src="{{ asset('themes/default/js/modal.js') }}" defer></script>
    <script src="{{ asset('themes/default/js/customScript.js') }}" defer></script>
    <script src="{{ asset('themes/default/js/tabs.js') }}" defer></script>

</body>

</html>
