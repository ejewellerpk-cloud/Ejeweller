# Performance Optimization Report — Phase 3

**Date:** 3 Dec 2026  
**Site:** https://ejeweller.pk  
**Depends on:** Phase 2 verification (`PERFORMANCE-PHASE-2-VERIFICATION-REPORT.md`)

---

## 1. Root causes identified (investigation)

### A — Product Detail (mobile LCP ~12.1 s)

| Finding | Evidence |
|---------|----------|
| No LCP image preload on PDP HTML | Live `/product/{slug}` had `og:image` but **no** `rel=preload as=image` |
| SEO/og image used **original** upload (~105 KB) | `RootController` used `getFirstMediaUrl('product')` path, not cover WebP (~15 KB) |
| Gallery first frame was **preview** (~42 KB) | `SimpleProductDetailsResource` emitted `$this->previews` as-is |
| LCP waited on full Vue + show API | No SSR product shell; skeleton until JS/API |
| Variations already parallel with show | `loadVariationsImmediate` + skip `initialVariation` when tree exists — keep |
| Related products not on critical path | Recently viewed already idle-deferred — keep |

### B — Homepage CLS (1.17–1.63) / LCP (5.4–7.1 s)

| Finding | Evidence |
|---------|----------|
| Below-fold section/promotion APIs raced LCP | `HomeComponent` prefetched sections + promotions in `created()` |
| Deferred placeholders shorter than real rails | `DeferUntilVisible` min-heights under-reserved |
| Category block height unstable while loading | Skeleton/content without shared min-height |
| Fonts already `font-display: optional` | Not primary CLS driver |

### C — Checkout CLS (0.464)

| Finding | Evidence |
|---------|----------|
| Savings banner mounted late with `animate-pulse` | `SummeryComponent` — no reserved slot |
| Address / payment blocks grew after async load | Partial min-heights only on some payment tiles |
| Order summary lacked stable min-height | Summary card height jumped with line items / totals |

### D — Listing LCP (~8.7 s)

| Finding | Evidence |
|---------|----------|
| First card images always `loading=lazy` | `ProductListComponent` |
| Grid had no reserved min-height during load | `ProductComponent` |
| Category nested-set re-walk on every filter | `ProductService::categoryWiseProducts` |
| Facet path already fixed in Phase 1 | No full-catalog product scan for facets — confirmed |

### E / F — JS / backend

| Finding | Evidence |
|---------|----------|
| Storefront entry ~105 KB; axios/navigation still dominate TBT | Phase 2 LH bootup breakdown |
| Cart popular products already gated on drawer open | `FrontendCartComponent.loadCartExtras` — keep |
| Pixel/CAPI/GTM must stay deferred, not removed | Preserved |

---

## 2. Changes implemented

### Phase A — PDP LCP

- **`RootController`**: resolve product **cover** WebP; set `$productPreloadImage` + `seoImage` to absolute cover URL; eager-load `media`.
- **`master.blade.php`**: preload product cover; SSR `#boot-lcp-product` square shell; overlay handoff CSS for gallery until `hero-lcp-ready`.
- **`createShopApp.js`**: treat `#boot-lcp-product` like home hero for overlay failsafe.
- **`SimpleProductDetailsResource`**: first gallery image = cover (LCP); remaining frames stay preview.
- **`ProductDetailsComponent`**: width/height/sizes on gallery LCP image; `signalProductLcpReady()` on load/error; failsafe timeout.

### Phase B — Homepage CLS / LCP

- **`HomeComponent`**: defer section/promotion prefetch + chunk warm until after `app-ready` / LCP handoff; larger `DeferUntilVisible` min-heights.
- **`CategoryComponent`**: reserved `min-h` for skeleton + loaded section.

### Phase C — Checkout CLS

- **`SummeryComponent`**: `min-h` on summary card; reserved savings slot; image width/height; removed pulse animation on savings.
- **`AddressComponent`**: `min-h-[220px]` + skeleton min-height.
- **`CheckoutComponent`**: payment section + credit tile min-heights.

### Phase D — Listing

- **`ProductListComponent`**: first two cards’ primary image `loading=eager` + `fetchpriority=high`.
- **`ProductComponent`**: grid `min-h` while loading.
- **`ProductService::categoryWiseProducts`**: 300s file-cache for category descendants tree by slug.

### Phase E / F

- No tracking removal; Pixel/CAPI paths untouched.
- Safe file-cache only (cPanel-compatible); no Redis requirement.

---

## 3. Files changed

| File | Role |
|------|------|
| `app/Http/Controllers/Frontend/RootController.php` | PDP cover preload + SEO image |
| `app/Http/Resources/SimpleProductDetailsResource.php` | Gallery LCP = cover |
| `app/Services/ProductService.php` | Category descendants cache |
| `resources/views/master.blade.php` | Preload + SSR product boot + CSS |
| `resources/js/bootstrap/createShopApp.js` | Boot LCP detection |
| `resources/js/components/frontend/product/ProductDetailsComponent.vue` | LCP signal + attrs |
| `resources/js/components/frontend/home/HomeComponent.vue` | Prefetch timing + placeholders |
| `resources/js/components/frontend/home/CategoryComponent.vue` | CLS min-height |
| `resources/js/components/frontend/components/ProductListComponent.vue` | Eager first cards |
| `resources/js/components/frontend/product/ProductComponent.vue` | Listing grid reserve |
| `resources/js/components/frontend/checkout/SummeryComponent.vue` | Summary CLS |
| `resources/js/components/frontend/checkout/checkout/AddressComponent.vue` | Address CLS |
| `resources/js/components/frontend/checkout/checkout/CheckoutComponent.vue` | Payment CLS |
| `public/build/**` | Vite production assets |
| `docs/PERFORMANCE-OPTIMIZATION-REPORT-PHASE-3.md` | This report |

---

## 4. Bundle sizes (local Vite build)

| Asset | Before (Phase 2 live) | After Phase 3 build |
|-------|------------------------|---------------------|
| `storefront-*.js` | `storefront-CvQhOiWk.js` **104,684** B | `storefront-CJz8Pd4S.js` **104,680** B (~same) |
| `app-*.css` | `app-D1U-8oq3.css` **235,999** B | `app-y2POtmsU.css` **236,310** B (~same) |
| `ProductDetailsComponent-*.js` | (prior chunk) | `ProductDetailsComponent-BrmwsOOc.js` **121,040** B |

Phase 3 did not aim for a large storefront entry cut; gains are LCP path + CLS reserves + API cache.

---

## 5. API / database improvements

- Category listing: **descendantsAndSelf** result cached 300s per slug (file cache).
- PDP HTML: uses cover conversion instead of original for social/LCP URLs.
- PDP JSON: first `images[]` entry aligned with cover for browser LCP = preload URL.
- No change to variations, stock, cart, checkout, or payment business logic.

---

## 6. Lighthouse / PSI results

**Post-deploy lab re-measure: pending.**

Production still served Phase 2 assets until `git pull` + optimize clear. Do **not** treat Phase 2 verification numbers as Phase 3 after-scores.

| Page | Form | Perf | LCP | CLS | Notes |
|------|------|------|-----|-----|-------|
| Home | Mobile LH | _pending_ | | | Re-run after deploy |
| Home | Desktop LH | _pending_ | | | |
| Listing | Mobile LH | _pending_ | | | |
| PDP | Mobile LH | _pending_ | | | Expect largest relative LCP win |
| Cart | Mobile LH | _pending_ | | | Seed cart for valid URL |
| Checkout | Mobile LH | _pending_ | | | Seed cart |
| Home | Mobile/Desktop PSI | _pending_ | | | API was 429 earlier |

**Phase 2 baseline (for comparison after re-measure):**

| Page | Mobile Perf | LCP | CLS |
|------|-------------|-----|-----|
| Home | 16 | 5.4–7.1 s | 1.17–1.63 |
| Listing | 27 | 8.7 s | 0.143 |
| PDP | 26 | 12.1 s | 0 |
| Cart (seeded) | 60 | 4.7 s | 0.001 |
| Checkout (seeded) | 39 | 4.1 s | 0.464 |

---

## 6b. Follow-up from exploration agents (same day)

Applied after [PDP LCP explore](a4e57d36-dfaa-4d0f-a710-cbe688f26580) and [checkout/JS/backend explore](e692f6e6-ec66-4434-abe3-a0f3132b1e15):

- Checkout: skeleton starts `isActive: true` and **replaces** content (`v-else-if`) — fixes content→skeleton→content CLS.
- PDP: removed post-API `preloadHeroImage()` race (SSR preload + gallery img already own LCP).
- Category tree cache: `with('media')` + new cache key (stops cover/thumb N+1 after hit).
- Listing category scope: cache **ids only** via `pluck('id')` (no media append serialization).
- Settings theme logos: `ThemeSetting::with('media')` in `SettingResource`.

Still deferred (larger follow-ups): inline `__PRODUCT_SHOW__` SSR payload, show-query aggregate cache, slim offer/wishlist eager loads, lazy sweetalert/select.

---

## 7. Regressions / unresolved / remaining bottlenecks

**Not claimed achieved:** LCP ≤ 2.5 s or CLS ≤ 0.1 without post-deploy evidence.

**Remaining (expected):**

1. Main-thread JS (axios / navigation / storefront parse) still dominates TBT.
2. Facebook + GTM after defer still cost main-thread (must keep tracking).
3. Homepage DOM size (~11k) and product-rail Swipers below fold.
4. PDP still needs Vue + show/variations APIs for interactivity (boot only accelerates LCP paint).
5. Shared-hosting TTFB (~400–900 ms).
6. Empty-cart checkout LH still invalid without Vuex seed.

**Preserved:** Meta Pixel PageView / event IDs / CAPI dedup, payments, coupons, taxes, shipping, SEO JSON-LD, admin panel.

---

## 8. Deploy

```bash
cd public_html && git pull origin main && php artisan optimize:clear
```

Optional if category cache looks stale after category edits: `php artisan cache:clear`.

After deploy, re-run Lighthouse/PSI on Home, Listing, PDP, seeded Cart, seeded Checkout and paste results into §6.

---

## 9. Quick verification checklist (post-deploy)

1. View-source `/product/{slug}` → `preload as="image"` to `…-cover.webp` + `#boot-lcp-product`.
2. View-source `/` still has `#boot-lcp-hero` (unchanged).
3. PDP gallery first image matches cover; variations + Add to Cart / Buy Now work.
4. Checkout address + payment + place order still work; Pixel Purchase + CAPI event_id unchanged.
5. No console errors on home / PDP / checkout.
