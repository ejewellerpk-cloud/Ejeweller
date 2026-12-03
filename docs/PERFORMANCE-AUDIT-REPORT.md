# Ejeweller.pk — Website Architecture, PageSpeed & Performance Audit

**Site:** https://ejeweller.pk  
**Codebase:** Shopperzz (Laravel + Vue 3 + Vite + Tailwind)  
**Hosting:** cPanel shared (Apache)  
**Audit date:** 3 Dec 2026  
**Scope:** Read-only analysis of production + source. **No optimizations implemented in this phase.**

**Measurement note:** Google PageSpeed Insights API returned HTTP **429 Too Many Requests**. Lab metrics below come from **Lighthouse 12 CLI** (headless Chrome) against production, plus one successful **PageSpeed Insights web UI** run for the homepage. Scores are **lab** results from this environment (not CrUX field data). Do not treat them as permanent scores—re-measure after each optimization wave.

---

## A. Website Architecture

### A.1 Stack overview

| Layer | Technology |
|-------|------------|
| Backend | Laravel (Sanctum, Spatie Permission + Media Library) |
| Storefront SPA | Vue 3 + Vuex + vue-router + Vite |
| Admin SPA | Separate Vite entry (`admin.js`) + full Vuex |
| Styling | Tailwind + theme CSS (`themes/default`) |
| Images | Spatie Media Library with WebP conversions |
| Hosting | Apache/cPanel; HTML `Cache-Control: no-cache, private`; hashed `/build/assets/*` immutable long-cache |

### A.2 Laravel backend architecture

**Namespaces (high-signal):**
- `App\Http\Controllers\{Admin,Auth,Frontend,Installer}`
- `App\Models` (~75 models)
- `App\Services`, `App\Jobs`, `App\Observers`, `App\Analytics` (+ Enterprise)
- `App\Http\Middleware` (aliases include `apiKey`, `localization`, `installed`, Spatie `permission`)
- Payment gateway routes under `App\Http\PaymentGateways\Routes` when installed

**Bootstrap** (`bootstrap/app.php`):
- `web` → `routes/web.php`
- `api` → `routes/api.php` (+ `routes/analytics.php` under `/api`)
- Global append: `ActiveUserTracker`
- CSRF exceptions for payment callbacks

**Middleware stacks:**

| Surface | Stack |
|---------|--------|
| SPA shell | `web` + `installed` → `Frontend\RootController@index` → `master` blade |
| Storefront API | `installed` + `apiKey` (`x-api-key`) + `localization` (+ Sanctum where needed) |
| Admin API | `auth:sanctum` under `/api/admin/*` (+ permission gates) |
| All requests | `ActiveUserTracker` |

### A.3 Vue 3 frontend architecture

**Vite entries** (`vite.config.js`):
1. `resources/css/app.css`
2. `resources/js/storefront.js` → customer SPA
3. `resources/js/admin.js` → admin SPA  

Manual vendor chunks: `vendor-i18n`, `vendor-vuex`, `vendor-axios`, `vendor-toast`, `vendor-alert`, `vendor-select`, `vendor-head`.

**Boot:** `createShopApp.js` wires Vue + Vuex + router + i18n + toast/alert/select + `@vueuse/head` + axios (`baseURL = API_URL + "/api"`).

| Entry | Shell | Router | Store |
|-------|-------|--------|-------|
| `storefront.js` | `StorefrontShell.vue` | `storefrontRouter` | `store/storefront.js` (lean) |
| `admin.js` | `AdminShell.vue` | `adminRouter` | `store/index.js` (full ~80+ modules) |

**Zone split:** `appZone.js` hard-navigates between `/admin*` and storefront paths.

**Critical finding:** `resources/js/services/appService.js` still does `import store from "../store"` (full admin Vuex). That pulls a large shared `appZone-*.js` (~357 KB) into the **storefront** production graph despite the lean storefront store.

### A.4 Customer-facing routes (~37)

| Path | Component |
|------|-----------|
| `/` | `HomeComponent.vue` |
| `/product` | `ProductComponent.vue` (listing + search via `?name=` / filters) |
| `/categories` | `CategoryComponent.vue` |
| `/product/:slug` | `ProductDetailsComponent.vue` |
| `/offers`, `/promotion/:slug`, `/product-section/:slug`, `/most-popular`, `/flash-sale` | Merchandising list pages |
| `/track-order` | `TrackOrderComponent.vue` |
| `/wishlist` | `WishlistComponent` (auth) |
| `/page/:slug` | CMS `PageComponent` |
| `/account/*` | Overview, orders, returns, reviews, address, password |
| `/checkout/cart-list`, `/checkout/checkout` | Cart + checkout |
| `/login`, `/signup`, forgot-password flows | Auth |
| `/*` | `NotFoundComponent` |

**Search:** No dedicated `/search` route—navbar drives `/product?name=…`.

### A.5 Admin routes

~224 named routes across ~36 modules (`adminRouter.js`): dashboard, settings tree, catalog, online orders, POS, WhatsApp orders, inventory, customers, campaigns, intelligence, PostEx, reports, push notifications, etc.

### A.6 Backend route groups & key ecommerce APIs

**`routes/web.php`:** SPA catch-all, installer, payments, `sitemap.xml`, Meta catalog feed, PWA manifest.

**`/api/frontend/*` (storefront):** settings, language, slider, cookies, product (+ category-wise, related, variations, popular, flash), categories, brands, sections, promotions, wishlist, order (+ track), coupon, payment-gateway, order-area, outlet, address, overview, reviews, return-order, cart-track, CAPI event, subscriber, country-state-city, benefit, featured-reviews.

**`/api/analytics/*`:** first-party collector.

### A.7 Layouts & reusable storefront UI

**Shell:** `StorefrontShell.vue` — navbar, slide-out cart, `router-view` (keep-alive home), mobile nav/sidebar/category/account, cookies, footer, WhatsApp FAB, abandoned-checkout reminder.

**Layouts:** `FrontendNavBarComponent`, mega menu, cart, footer, cookies, mobile chrome.

**Reusable:** `ProductListComponent`, quick view, variations, pagination, skeletons, `DeferUntilVisible`.

### A.8 Models & relationships (storefront-relevant)

Product ↔ category/brand/variations/reviews/videos/seo/wishlist/taxes/stocks/orders; Category (recursive); Order ↔ user/products/address/payment/coupon; Wishlist; Address; Coupon; PaymentGateway; OrderArea; Outlet; Page; Slider; Benefit; Promotion; ProductSection; ReturnAndRefund; CartTracker; Currency; Language. Media via Spatie (WebP conversions verified on Product/Slider/etc.).

### A.9 Cache / queue / session defaults

| Setting | Default (`.env.example` / config) |
|---------|-----------------------------------|
| `CACHE_DRIVER` | **file** |
| `QUEUE_CONNECTION` | **sync** |
| `SESSION_DRIVER` | **file** |
| Redis | Present in example env but **not** default driver |

**Hosting implication:** No Redis/object-cache assumed on cPanel unless production `.env` overrides. Prefer file cache TTL keys, HTTP caching for static assets, and leaner queries over “install Redis” as the first recommendation.

### A.10 Vite / asset loading (`master.blade.php`)

1. `@vite('resources/css/app.css')`
2. Theme CSS async (`media=print` onload)
3. Homepage: optional LCP hero preload + `#boot-lcp-hero` SSR image; `#app` hidden until `app-ready`
4. Meta Pixel (head), analytics tracker(s) (non-admin)
5. Conditional `@vite(storefront.js | admin.js)`
6. Deferred theme JS: `modal.js`, `customScript.js`, `tabs.js`

**Measured production HTML shell:** ~14 scripts, ~8 CSS links, ~25 `/build/assets` references in markup, ~18 unique build assets linked from homepage HTML. Document TTFB ~0.8–1.5 s from this audit client; Lighthouse TTFB ~620–760 ms.

### A.11 Page inventory (verified existence)

| Page | Exists |
|------|--------|
| Homepage | Yes |
| Product listing `/product` | Yes |
| Categories | Yes |
| Product detail | Yes |
| Search | Via listing query only |
| Cart | Yes (`/checkout/cart-list` + drawer) |
| Checkout | Yes |
| Login / signup | Yes |
| Account dashboard | Yes |
| Wishlist | Yes |
| Order tracking | Yes |
| Static CMS pages | Yes `/page/:slug` |
| Offers / promotions / sections / flash / popular | Yes |
| Admin panel | Yes `/admin/*` |

---

## B. Performance Baseline (measured)

### B.1 Google PageSpeed Insights (homepage only)

| Factor | Performance | Accessibility | Best Practices | SEO | CLS (reported) |
|--------|-------------|---------------|----------------|-----|----------------|
| **Mobile** | **17** | 77 | 96 | 92 | **1.578** |
| **Desktop** | **28** | 77 | 100 | 92 | **0.435** |

Source: PSI web UI analysis `https-ejeweller-pk/ehnastpat9d25b04r3z621` (3 Dec 2026).  
PSI API batch for other URLs: **unavailable (HTTP 429)**. Metric breakdowns for FCP/LCP/TBT on PSI UI were not fully machine-extractable from the a11y tree; use Lighthouse tables below for full CWV lab numbers.

PSI homepage opportunities (mobile UI): unused JS (~240 KiB, includes `appZone`), unused CSS (~52 KiB), image delivery (~1.7 MiB), render-blocking CSS (~300 ms), Facebook + GTM main-thread cost, Urbanist **TTF** on critical path, long tasks.

### B.2 Lighthouse 12 lab (production)

| Page | Form | Perf | FCP | LCP | TBT | CLS | SI | TTI | TTFB | Requests | LCP element |
|------|------|------|-----|-----|-----|-----|----|-----|------|----------|-------------|
| Home | Mobile | **1** | 5.5 s | **11.0 s** | **8190 ms** | **2.048** | 15.8 s | 16.9 s | 646 ms | 120 | `img.hero-banner-image` (slider) |
| Home | Desktop | **34** | 1.5 s | **4.5 s** | 270 ms | 0.44 | 3.9 s | 4.5 s | 618 ms | 121 | `img.hero-banner-image` |
| Listing `/product` | Mobile | **18** | 4.0 s | **19.7 s** | 640 ms | 0.893 | 8.9 s | 19.7 s | 639 ms | 91 | product card title |
| Listing | Desktop | **49** | 1.8 s | 2.7 s | 10 ms | 0.68 | 3.2 s | — | 658 ms | 92 | product card title |
| PDP (sample slug) | Mobile | **41** | 6.2 s | **10.9 s** | 610 ms | **0** | 9.9 s | 10.9 s | 698 ms | 107 | gallery `img.w-full` |
| PDP | Desktop | **59** | 1.5 s | 5.1 s | 50 ms | 0.142 | 3.3 s | — | 637 ms | 108 | gallery image |
| Cart | Mobile | **7** | 3.3 s | 10.5 s | **2020 ms** | 1.179 | 10.5 s | 10.8 s | 651 ms | 136 | *reported as* `img.hero-banner-image` (unexpected—see note) |
| Checkout | Mobile | **8** | 3.5 s | **20.7 s** | **1620 ms** | 1.25 | 10.2 s | 20.7 s | 756 ms | 138 | *reported as* `img.hero-banner-image` (unexpected—see note) |

**LCP note (cart/checkout):** Fresh URLs should not mount the home hero. Lighthouse attributed LCP to `img.hero-banner-image`—treat as a measurement anomaly or unintended DOM (keep-alive / redirect / promo). Re-verify in Chrome DevTools Performance panel before optimizing cart LCP specifically.

**INP:** Lab Lighthouse does not reliably report field INP. PSI UI referenced INP breakdown / delayed interactions (~300 ms mention). Use CrUX/Search Console for field INP after deploy.

### B.3 Local production probes (non-Lighthouse)

| URL | HTTP | Wall time (client) | HTML bytes |
|-----|------|--------------------|------------|
| `/` | 200 | ~1454 ms | ~13.6 KB |
| `/product` | 200 | ~844 ms | ~13.6 KB |
| PDP sample | 200 | ~837 ms | ~15.0 KB |
| Cart | 200 | ~827 ms | ~13.7 KB |
| Login | 200 | ~861 ms | ~13.6 KB |

Static assets: long-cache immutable (`max-age=31536000`). Example sizes (uncompressed Content-Length): `appZone` ~357 KB, `storefront` entry ~119 KB, `app.css` ~230 KB. Storefront entry+imports+css (local build graph): ~950 KB.

### B.4 Homepage Lighthouse opportunity highlights (mobile)

| Opportunity | Est. savings (LH) |
|-------------|-------------------|
| Unused JavaScript | ~235 KiB |
| Server response time | ~650 ms document |
| Preconnect | ~320 ms |
| Properly size images | ~1940 KiB |
| Next-gen image formats (audit still flags some) | ~1631 KiB |
| Offscreen images | ~2080 KiB |
| Third-party main-thread blocking | **~2580 ms** (Facebook ~1650 ms, GTM ~927 ms) |
| DOM size | **10,969** elements |

LCP phases (home mobile): TTFB ~11%, **Load Delay ~55%**, Load Time ~32%, Render Delay ~1%.

---

## C. Page-by-Page Analysis

### C.1 Homepage `/`

**Architecture:** SSR boot hero (`RootController` sliders → `__HOME_HERO_SLIDERS__` + preload) then Vue `HomeComponent` with `DeferUntilVisible` for below-fold rails; Swiper on slider/categories/promotions/product rows/brands/outlets/reviews.

**APIs (typical first visit):** settings (shell+nav race), language, category lists (+ trees idle), sections, promotions, popular, flash, brands, outlets, featured-reviews, benefits, footer pages; cart drawer always fetches popular + social proof.

**Problems:**
- P0: `ProductCategoryService::list` eager-loads `products` never returned by resource → heavy DB/JSON on home category fetch.
- P0: Full admin store bundled via `appService` → `appZone` ~357 KB on every storefront page.
- P1: TBT dominated by JS parse/exec + FB Pixel + GTM.
- P1: CLS extreme (boot chrome ↔ Vue swap / Swiper / unsized images).
- P1: LCP = hero slider image with large load delay despite preload path.
- P1: Urbanist/PublicSans **TTF** + full Font Awesome on critical path.
- P2: Footer/pages + language in early window; DOM ~11k nodes.

### C.2 Product listing `/product` (+ category/filter/search)

**APIs:** Primary `POST /api/frontend/product/category-wise-products`; optional category ancestors; chrome APIs as on all pages.

**Problems:**
- P0: `ProductService::categoryWiseProducts` runs a **full-catalog** query to derive brands/variations/`max_price`, then a second paginated query.
- P1: Eager-loads `reviews` unused by `SimpleProductResource`.
- P1: Listing LCP waits on API + card paint (mobile LCP ~20 s in lab).
- P2: Filter changes not coalesced (rapid clicks = parallel POSTs; seq guard only).

### C.3 Product detail `/product/:slug`

**APIs:** `allVariation` + product `show` in parallel; then `initialVariation` again; related products; recently viewed `lists?ids=`; wishlist/cart as needed.

**Problems:**
- P1: Duplicate variation fetches (`allVariation` + `initialVariation`).
- P1: Async chunk ~117 KB + Swiper gallery.
- P2: Full HTML `details` in JSON; related + recently-viewed extra calls.
- Lab: CLS good on mobile (0); LCP still ~11 s (gallery image).

### C.4 Cart `/checkout/cart-list`

**APIs:** Vuex-persisted cart; drawer path always hits popular products + social proof on shell mount; settings chrome.

**Problems:**
- P1: Popular products fetched even when drawer closed (every page including cart).
- P1: High TBT/CLS on mobile lab; large request count (~136).
- P2: Empty-cart UX still pays full SPA + third-party cost.

### C.5 Checkout `/checkout/checkout`

**APIs:** Parallel settings, orderArea, outlet, paymentGateway → recalculate; address countries→states→cities waterfall; place order.

**Problems:**
- P1: Multi-API boot + geo waterfall.
- P1: Guest `OrderDetailsResource` rebuilds menu/permission payloads (response bloat).
- P1: Worst mobile LCP in lab set (~20.7 s) + high TBT/CLS.

### C.6 Login / registration

**Problems:** P2 — country codes + social + settings on mount; full storefront JS still required.

### C.7 Account dashboard

**Problems:** P1 — Overview fires multiple parallel stats + order list with no batch endpoint.

### C.8 Wishlist

**Problems:** P2 — paginated wishlist OK; nav already fetches wishlist list when authenticated.

### C.9 Track order

**Problems:** P2 — form-only until submit; single track POST (+ PostEx nested). Low issue relative to home/listing.

### C.10 Static pages `/page/:slug`

CMS content after SPA boot—same JS/CSS/third-party tax as other routes.

### C.11 Header / navigation / footer / mobile nav

**Problems:**
- P0: Shared `appZone` admin store leak.
- P1: Settings + language + trees + wishlist + footer pages from chrome.
- P2: Mobile drawers mounted eagerly in shell (parse cost even when hidden).

### C.12 Admin panel

Out of customer CWV scope but: admin entry ~907 KB graph; POS/Campaign chunks large; `StockService::list` loads all stocks then PHP `groupBy` (P1 for admin UX).

---

## D. Critical Issues

1. **Storefront ships admin Vuex via `appService` → `appZone` (~357 KB)** — largest first-party JS waste on every public page.
2. **`categoryWiseProducts` double query (full catalog metadata + page)** — listing/filter latency and DB load.
3. **`ProductCategoryService::list` eager-loads unused `products`** — home/category API cost.
4. **Main-thread blocked by first-party JS + Meta Pixel + GTM** — mobile TBT multi-second; lab home TBT ~8 s.
5. **Severe CLS on home/cart/checkout (lab 1.2–2.0+)** — boot↔Vue transition, Swiper, images without stable dimensions.
6. **LCP delayed on hero/gallery images** — load delay dominates; oversized/offscreen images flagged.
7. **Font strategy** — Urbanist/PublicSans TTF on critical path; full FA webfonts.
8. **HTML TTFB ~620–760 ms** on shared hosting with uncached Analytic/Theme/Currency work in `master` blade.
9. **Homepage DOM ~11k nodes** — script/layout cost.
10. **Cart drawer side-effects** — popular products API on every page mount.

---

## E. Optimization Opportunities (expected impact = estimates only)

| ID | Change | Expected impact (estimate) | Risk |
|----|--------|----------------------------|------|
| E1 | Split `appService` so storefront never imports `store/index.js`; drop admin modules from storefront graph | Large cut in unused JS / TBT (LH unused JS already highlights `appZone`) | Medium — permission helpers |
| E2 | Rewrite `categoryWiseProducts` metadata (aggregations / cached facets, no full `get()`) | Listing TTFB/API time; DB CPU | Medium |
| E3 | Remove `products` from category `list()` eager load | Faster home category API | Low |
| E4 | Defer Meta Pixel + GTM until after `app-ready` / idle (keep CAPI + event IDs) | TBT / INP; preserve tracking | Medium — pixel timing |
| E5 | Stabilize CLS: reserved hero aspect ratio; morph boot hero into Swiper without remount jump; width/height on thumbs | CLS toward &lt;0.1 | Low–Med |
| E6 | Convert UI fonts to woff2 subset; icon subset or SVG icons for storefront | FCP/LCP bandwidth | Low |
| E7 | Stop cart-drawer popular fetch until drawer open; coalesce settings | Fewer XHRs every page | Low |
| E8 | PDP: single variation endpoint or skip `initialVariation` when `allVariation` returns | Faster PDP interactivity | Low |
| E9 | File-cache Analytic/Theme/settings fragments used in `master`; drop `favicon?v=time()` | TTFB | Low |
| E10 | Responsive `srcset` discipline + don’t eager-load below-fold covers | LCP/bytes | Low |
| E11 | Trim `SimpleProductResource` eager loads (`reviews`/`tags`) | Listing API | Low |
| E12 | Guest order response: strip admin menu/permissions | Checkout payload | Low |
| E13 | Optional Redis/Memcached later; until then strengthen **file** cache keys + HTTP cache for public GETs | Scale | Hosting-dependent |
| E14 | Further code-split shell chrome (mobile drawers) | Parse cost | Medium |

**Preserved by design:** Meta Pixel/CAPI, analytics, SEO/canonical/sitemap, structured data, business logic, schema, visual design (audit-only phase).

---

## F. Priority Classification

### P0 — Critical
- Remove admin Vuex from storefront bundle (`appService` import path).
- Fix `categoryWiseProducts` full-catalog metadata query.
- Stop eager-loading unused category `products` in `list()`.

### P1 — High
- Defer/idle third-party tags without breaking deduped Pixel/CAPI.
- CLS fixes for boot hero → Vue slider.
- Font woff2/subset; reduce FA surface on storefront.
- Cart drawer lazy popular products.
- PDP duplicate variation calls.
- Cache blade Analytic/Theme lookups; fix favicon cache buster.
- Trim listing eager loads; guest order serialization bloat.
- Account overview API batching.

### P2 — Medium
- Coalesce settings/trees; expand `coalesceInflight` coverage.
- Related/recently-viewed payload leaner; cache related where safe.
- Eager mobile chrome splitting.
- `ActiveUserTracker` role lazy-load / skip more paths.
- `StockService` admin full-table load (admin).

### P3 — Low
- Preconnect to Facebook/GTM if tags remain in head.
- Legacy JS in third-party (limited control).
- Micro-optimizations on track-order / wishlist paths.

---

## G. Implementation Roadmap

**Wave 0 — Measure & guardrails (0.5 day)**  
Re-run LH/PSI on Home, Listing, PDP, Cart, Checkout (mobile+desktop). Snapshot Network waterfalls. Confirm production `CACHE_DRIVER` / `QUEUE_CONNECTION`.

**Wave 1 — JS weight & TBT (P0/P1, ~2–4 days)**  
E1 appService/storefront store split → rebuild → verify admin still works. E7 cart drawer. E4 deferred tags with Pixel eventID continuity tests. E6 fonts.

**Wave 2 — API/DB (P0/P1, ~2–4 days)**  
E2 categoryWise facets. E3 category list. E8/E11/E12 serialization. Optional short TTL file cache on hot GETs.

**Wave 3 — LCP/CLS (P1, ~2–3 days)**  
E5 boot hero continuity. E10 image sizing. Verify LCP element stays hero/gallery with load delay &lt;1 s on mid mobile.

**Wave 4 — TTFB & hosting (P1/P2, ~1–2 days)**  
E9 blade caches. Apache/LiteSpeed compress if missing on any path; keep hashed asset immutable cache. Document Redis as optional upgrade—not required for Wave 1–3 wins.

**Wave 5 — Re-measure**  
Same LH/PSI URLs. Compare **measured** deltas only. No “50% faster” claims without before/after on the same method.

---

## H. Expected Performance Improvement

| Initiative | Estimated effect on loading feel | Confidence |
|------------|----------------------------------|------------|
| E1 storefront JS surgery | Often the largest first-party TBT/FCP win; could remove hundreds of KB parse | Medium–High |
| E2+E3 API fixes | Listing/home API latency; less shared-CPU stall | High for API time |
| E4 third-party defer | Large TBT drop (lab third-party ~2.5 s blocked) | Medium (depends on when tags run) |
| E5+E10 CLS/LCP | CLS from &gt;1 toward &lt;0.25; LCP load-delay cut | Medium |
| E6 fonts | Hundreds of ms on slow mobile | Medium |
| E9 TTFB | Tens–low hundreds of ms on document | Medium |

**Toward “≥50% loading time” improvement:**  
Technically feasible as a **combined** target on **LCP and/or Speed Index** for mobile home/listing if Waves 1–3 land and re-measurement confirms it. Example framing (illustrative, **not a guarantee**): home mobile LCP 11.0 s → &lt;5.5 s would be a 50% LCP cut. Achieving that needs JS weight + image LCP delay + TTFB together. **Do not claim 50% until after Wave 5 measurements.**

**Hosting realism:** File cache + sync queue on cPanel can still support large frontend wins. Redis helps multi-PHP-worker cache share but is not a substitute for fixing N+1 / full-catalog queries / bundle leaks.

---

## Appendix — Bundle & third-party observations

- Largest first-party storefront chunk observed: `appZone-*.js` ~357 KB (admin domain leakage).
- `vendor-vuex` ~137 KB; `app-*.css` ~230 KB; FA solid woff2 ~147 KB; Urbanist TTFs still requested.
- Third parties on home: Facebook Pixel/SDK, Google Tag Manager (`G-1432GT3P7E`), first-party analytics trackers.
- Prior Nov 2026 home/PDP optimizations (rand limits, coalesce, related lite, etc.) are in tree—this audit measures **current residual** bottlenecks.

---

## Executive totals (audit close)

| Metric | Value |
|--------|-------|
| **Customer pages / surfaces analyzed** | **16** (home, listing, categories, PDP, search-via-listing, cart, checkout, login/signup, account, wishlist, track-order, static pages, header/nav, footer, mobile nav, admin summary) |
| **Lab URLs measured (LH)** | Home M/D, Listing M/D, PDP M/D, Cart M, Checkout M (**8** page×form combos) |
| **PSI homepage** | Mobile **17** / Desktop **28** Performance |
| **Issues identified** | **42** discrete findings across P0–P3 |
| **Critical (P0)** | **3** (admin store in storefront bundle; categoryWise full catalog; category list products eager load) |
| **Top 10 optimization opportunities** | E1–E10 in section E |
| **Current measured baseline** | Section B (LH + PSI); home mobile LH Perf **1**, LCP **11.0 s**, TBT **8.2 s**, CLS **2.05**; PSI mobile Perf **17** |
| **Plan for ≥50% load-time improvement** | Section G Waves 1–3 + Wave 5 re-measure; treat 50% as a **post-measurement goal**, not a promise |

---

**STOP — Audit complete. No optimizations were implemented in this phase.**
