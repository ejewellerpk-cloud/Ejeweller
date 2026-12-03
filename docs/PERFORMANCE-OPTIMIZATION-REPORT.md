# Performance Optimization Report — Ejeweller.pk

**Date:** 3 Dec 2026  
**Basis:** `docs/PERFORMANCE-AUDIT-REPORT.md`  
**Hosting:** cPanel shared (file cache, sync queue — Redis not required)

---

## 1. Summary

Implemented P0 + high-impact P1/P2 optimizations from the audit. Production Vite assets rebuilt locally for cPanel deploy (no npm on server).

**Largest verified first-party win:** storefront no longer ships the admin Vuex graph (`appZone` ~357 KB removed from storefront initial load). Initial storefront entry graph measured locally after build: **~626 KB** (was ~950 KB including `appZone`).

**Post-deploy PSI (home mobile, 3 Dec 2026 10:36 PM):** Performance **17 → 33**. FCP **0.8 s**, TBT **430 ms**, LCP still **8.5 s**, CLS still **1.665**. Optimized build confirmed live (`storefront-BCd0OeYC.js`, no `appZone`).

---

## 2. Changes by priority

### P0 — Critical

| Fix | Files | Result |
|-----|-------|--------|
| **A. Remove admin store from storefront** | `appService.js` (`bindAppStore`), `createShopApp.js`, `storefront.js` | Static `import store from "../store"` removed; store bound at boot. Post-build: **no `appZone` chunk** on storefront; no `posCart`/`administrator` leak in initial graph. |
| **B. `categoryWiseProducts` facets** | `ProductService.php` | Full-catalog `->get()` removed. Brands / max price / variation facets via SQL aggregates + distinct joins. Listing uses `withCount('variations')` without loading reviews/videos/variations trees. |
| **C. Category list eager load** | `ProductCategoryService.php` | Dropped unused `products` relation from `list()`. |

### P1 / frontend

| Fix | Files |
|-----|-------|
| Defer Meta Pixel `fbevents.js` + HEAD analytic/GTM inject until idle/`app-ready` (stable PageView event ID preserved) | `master.blade.php`, `createShopApp.js` (dispatches `app-ready`) |
| Cart drawer: popular products + social proof only when opened | `FrontendCartComponent.vue` |
| PDP: skip `initialVariation` when `allVariation` tree present | `ProductDetailsComponent.vue` |
| Settings in-flight coalesce | `frontendSetting.js` |
| PublicSans/Urbanist **WOFF2** (+ TTF fallback) | `public/themes/default/fonts/{public,urbanist}/*` |
| Defer Font Awesome CSS on storefront | `createShopApp.js`, `storefront.js` (`deferIconFonts: true`) |
| Async mobile side/category/account drawers | `StorefrontShell.vue` |
| Listing filter debounce + skip keep-alive double fetch | `ProductComponent.vue` |
| Hero aspect containment (CLS) | `SliderComponent.vue` |

### Backend / Blade

| Fix | Files |
|-----|-------|
| Guest checkout: empty menu/permission payload (token+user only) | `OrderDetailsResource.php` |
| Theme logos: one batched ThemeSetting query | `SettingResource.php` |
| Cache analytics + favicon + pixel currency + analytics site key | `RootController.php`, `master.blade.php` |
| Favicon without `?v=time()` cache buster | `master.blade.php` |
| ActiveUserTracker: skip static paths; 60s write throttle; avoid roles N+1 | `ActiveUserTracker.php` |
| Frontend `ProductService::list` lite eager loads | `ProductService.php` |

---

## 3. Preserved

- Meta Pixel + CAPI event ID / dedupe contract (`__FB_PIXEL_BOOT_EVENT_ID__`, `pixelService.trackPageView`)
- First-party analytics trackers
- Payment gateways, coupons, shipping, taxes, stock checks
- SEO / JSON-LD / canonical / sitemap
- Admin SPA separate entry + full store
- Design / business logic unchanged

---

## 4. Bundle comparison (local production build)

| Metric | Before (audit) | After (this build) |
|--------|----------------|--------------------|
| Storefront `appZone-*.js` | ~357 KB present | **Removed** from storefront graph |
| Storefront entry+imports+css | ~950 KB | **~626 KB** initial graph |
| `vendor-vuex` on storefront | ~137 KB (bloated shared) | **~15 KB** |

---

## 5. Lab metrics — before (audit baseline)

From audit Lighthouse 12 / PSI (3 Dec 2026), production:

| Page | Form | Perf | LCP | TBT | CLS | FCP |
|------|------|------|-----|-----|-----|-----|
| Home | Mobile LH | 1 | 11.0 s | 8190 ms | 2.048 | 5.5 s |
| Home | Desktop LH | 34 | 4.5 s | 270 ms | 0.44 | 1.5 s |
| Home | Mobile PSI | **17** | — | — | 1.578 | — |
| Home | Desktop PSI | **28** | — | — | 0.435 | — |
| Listing | Mobile LH | 18 | 19.7 s | 640 ms | 0.893 | 4.0 s |
| PDP | Mobile LH | 41 | 10.9 s | 610 ms | 0 | 6.2 s |
| Cart | Mobile LH | 7 | 10.5 s | 2020 ms | 1.179 | 3.3 s |
| Checkout | Mobile LH | 8 | 20.7 s | 1620 ms | 1.25 | 3.5 s |

---

## 6. Lab metrics — after (measured)

### Homepage — PageSpeed Insights mobile (user report, 3 Dec 2026 10:36 PM GMT+5)

Emulated Moto G Power · Lighthouse 13.6.0 · Slow 4G · HeadlessChromium 157.

| Metric | Before (PSI mobile) | After (PSI mobile) | Delta |
|--------|---------------------|--------------------|-------|
| **Performance** | **17** | **33** | **+16** (~94% score lift; still “poor” band) |
| **FCP** | (LH lab 5.5 s) | **0.8 s** | Large improvement vs prior LH lab |
| **LCP** | (LH lab 11.0 s) | **8.5 s** | ~**23%** faster vs prior LH LCP — **not yet 50%** |
| **TBT** | (LH lab 8190 ms) | **430 ms** | ~**95%** lower vs prior LH TBT |
| **CLS** | 1.578 (PSI) / 2.048 (LH) | **1.665** | Still critical — little/no CLS win |
| **Speed Index** | (LH lab 15.8 s) | **6.4 s** | ~**59%** faster vs prior LH SI |
| Accessibility | 77 | 77 | — |
| Best Practices | 96 | 100 | +4 |
| SEO | 92 | 92 | — |

**Production asset check (same session):** `storefront-BCd0OeYC.js`, no `appZone`, deferred Pixel/GTM stubs present.

### Remaining PSI insights (home mobile)

- Improve image delivery (~1775 KiB) — primary LCP drag
- Render-blocking requests (~990 ms)
- Unused JS (~188 KiB) / unused CSS (~50 KiB)
- CLS culprits + missing width/height on some images
- 3rd parties still on the page after deferred load
- Cache lifetimes (~240 KiB est.) for third-party scripts

| Page | Form | Perf | LCP | TBT | CLS | FCP | Notes |
|------|------|------|-----|-----|-----|------|-------|
| Home | Mobile PSI | **33** | **8.5 s** | **430 ms** | **1.665** | **0.8 s** | Measured 10:36 PM |
| Home | Desktop PSI | _not in this report_ | | | | | |
| Listing / PDP / Cart / Checkout | — | _not re-measured yet_ | | | | | |

**50% loading-time claim:** **Not met for LCP** yet (8.5 s vs 11.0 s lab ≈ 23%). **SI and TBT** show large measured gains vs prior Lighthouse lab. Next wave should target hero/image LCP + CLS.

---

## 7. Regression checklist

| Area | Status |
|------|--------|
| Homepage / listing / PDP / cart / checkout code paths | Updated; smoke after deploy |
| Variations (tree preferred) | Fallback `initialVariation` retained |
| Pixel PageView event ID | Preserved |
| Guest checkout auth shape | Keys retained, menus empty |
| Admin store / permissions | `bindAppStore` on admin boot via `createShopApp` |
| Build artifacts | `public/build` + manifest included |

---

## 8. Remaining issues

- Third-party Pixel/GTM still cost main-thread after deferred load (expected).
- Homepage DOM size / many Swipers still heavy.
- Listing LCP still depends on API + card paint.
- Optional later: stronger image CDN/resize, facet file-cache TTL, further FA icon subset.
- Redis still optional — file cache used for public blade/settings fragments.

---

## 9. Deploy

```bash
cd public_html && git pull origin main && php artisan optimize:clear
```

If file caches should reset explicitly: `php artisan cache:clear` (optional; `optimize:clear` covers common cases).
