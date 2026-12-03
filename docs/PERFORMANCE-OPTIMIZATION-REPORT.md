# Performance Optimization Report — Ejeweller.pk

**Date:** 3 Dec 2026  
**Basis:** `docs/PERFORMANCE-AUDIT-REPORT.md`  
**Hosting:** cPanel shared (file cache, sync queue — Redis not required)

---

## 1. Summary

Implemented P0 + high-impact P1/P2 optimizations from the audit. Production Vite assets rebuilt locally for cPanel deploy (no npm on server).

**Largest verified first-party win:** storefront no longer ships the admin Vuex graph (`appZone` ~357 KB removed from storefront initial load). Initial storefront entry graph measured locally after build: **~626 KB** (was ~950 KB including `appZone`).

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

## 6. Lab metrics — after

*Filled after deploy + re-measure on the same URLs.*

| Page | Form | Perf | LCP | TBT | CLS | FCP | Notes |
|------|------|------|-----|-----|-----|------|-------|
| Home | Mobile LH | _pending deploy_ | | | | | |
| Home | Desktop LH | | | | | | |
| Listing | Mobile LH | | | | | | |
| PDP | Mobile LH | | | | | | |
| Cart | Mobile LH | | | | | | |
| Checkout | Mobile LH | | | | | | |

**Claim policy:** No “50% faster” claim until after table is populated with measured values.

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
