# Performance Optimization Report — Phase 4

**Date:** 3 Dec 2026  
**Site:** https://ejeweller.pk  
**Depends on:** Phase 3 verification + post-verify CLS follow-up (`storefront-B57GxM3E.js` was live at investigation start)

---

## 1. Investigation method

| Source | Result |
|--------|--------|
| Prior reports (Audit → Phase 3 verification) | Read |
| Production HTML (asset hashes, boot chrome, modulepreload) | Recorded |
| Lighthouse 13.7 CLI lab — homepage mobile JSON | `docs/lh-phase4/home-mobile.json` |
| LH `layout-shifts` attribution | Recorded (exact selectors) |
| LH `bootup-time` / unused JS | Recorded |
| Vite `manifest.json` entry import graph | Recorded |
| Source analysis (home / listing / PDP / cart / createShopApp / Pixel) | Recorded |
| Explore agents (home CLS, PDP/listing/cart, JS/Pixel/backend) | In parallel |

**Identical comparison URLs**

| Page | URL |
|------|-----|
| Home | `https://ejeweller.pk/` |
| Listing | `https://ejeweller.pk/product?category=earrings` |
| PDP | `https://ejeweller.pk/product/womens-geometric-minimalist-stud-earrings-trendy-niche-fashion-jewelry` |
| Cart / Checkout | Seeded Vuex (same approach as Phase 3) |

---

## 2. Root causes (evidence)

### A — Homepage CLS / LCP

**Pre-Phase-4 lab (follow-up already live):** Perf **20**, LCP **5.2 s**, CLS **0.556**, TBT **1800 ms**, FCP **2.1 s**, SI **16.2 s**, TTFB ~**430–1350 ms** (metrics mix).

| Rank | LH layout-shift node | Score | Cause |
|------|----------------------|-------|-------|
| 1 | `div.homepage-deferred-section` (`style=""`) | **0.255** | `DeferUntilVisible` cleared `minHeight` on settle → height collapse/grow while LH scrolls |
| 2 | `div.homepage-root` | **0.138** | Aggregate shift from sections + chrome |
| 3 | Flash Sale deferred section (height **781px**) | **0.138** | Floor was **280px** — under-reserved vs real rail |
| 4 | `nav.mobile-bottom-nav` | **0.024** | Fixed nav mounts after Vue |
| 5 | Swiper pagination bullet | ~0 | Negligible |

**Not** the primary CLS driver: hero SSR handoff (already mitigated), fonts (`optional`).

**LCP / TBT:** Hero WebP preload works; main-thread blocked by axios + storefront parse + **Facebook** + **GTM** loading on/`near` `app-ready`. Entry **modulepreload** included `vendor-toast` (~141 KB), `vendor-alert`, `vendor-select` before any user interaction.

### B — Category listing LCP

| Finding | Evidence |
|---------|----------|
| LCP waits on API → first card image | No HTML image preload on `/product?category=` |
| Dual `fetchpriority=high` was over-priority | Phase 3 set high on first **two** cards |
| Outer skeleton already removed | Phase 3 follow-up |
| Lite cover cards already on | Phase 3 follow-up |

### C — PDP LCP

| Finding | Evidence |
|---------|----------|
| Cover preload + `#boot-lcp-product` present | Production HTML |
| Interactive paint still waits on show API + Vue chunk | Boot shell is image-only; name/price/stock empty until JSON |
| Guest show query repeats heavy relations | `ProductController::show` uncached |

### D — Cart

| Finding | Evidence |
|---------|----------|
| Cart drawer sync-imported in `StorefrontShell` | Pulled cart JS into critical graph |
| Cart images lacked width/height | `FrontendCartComponent` |
| Popular products already gated on open | Keep |

### E — JS architecture

| Asset (pre-Phase-4 live) | Bytes |
|--------------------------|-------|
| `storefront-B57GxM3E.js` | **104,684** |
| `vendor-toast-Cm1YhRwr.js` | **141,165** (static entry import) |
| `vendor-alert` + `vendor-select` | ~61 KB static |
| `ProductDetailsComponent` | ~121 KB async |

Static `import Toast / VueSimpleAlert / VueNextSelect` in `createShopApp` forced Vite to modulepreload them on **every** storefront page.

### F — Meta / GTM / Analytics

| Finding | Evidence |
|---------|----------|
| PageView stub + deferred `fbevents.js` | Present; must keep |
| Load hooked to **`app-ready`** | Competes with LCP/TBT window |
| GTM head injection + CI trackers same | LH unused-JS: gtag + fbevents |

### G — Backend

| Finding | Evidence |
|---------|----------|
| Guest PDP show uncached | Repeat SQL + media on every hit |
| Settings top-bar arrives via XHR | Header/top-bar can shift after mount |
| Listing first cover unknown to HTML | No LCP preload |

---

## 3. Implementation (what changed)

### A — Homepage

1. **`DeferUntilVisible`**: never clear `minHeight` (permanent floor). Settling-by-removal was the #1 CLS node.
2. **Home floors** set from measured heights (Flash Sale **780px**, rails **420px**, etc.).
3. **`__SETTING_BOOT__`**: top-bar + homepage theme keys inlined from file cache.
4. **CSS var** `--mobile-bottom-nav-height: 73px` on `html.boot-storefront` before Vue.
5. **`contain-intrinsic-size`** raised to match rails.

### B — Listing

1. Only **card 0** gets `fetchpriority="high"`; card 1 stays eager/`auto`.
2. **`listingPreloadImage`**: server resolves first category/brand product cover (file-cached 180s) + `<link rel=preload>`.

### C — PDP

1. **`window.__PRODUCT_BOOT__`**: minimal safe payload (id, name, slug, cover, price, stock, variation_count, empty reviews/taxes).
2. **`ProductDetailsComponent`**: hydrates boot like a cache hit → paints before show API; full show still refreshes.
3. **Guest show JSON** file-cached 120s (`frontend_product_show_guest_v2_{id}`).

### D — Cart

1. **`FrontendCartComponent`** → `defineAsyncComponent` (out of critical graph).
2. Cart line images: `width/height`, `loading=lazy`, fixed box.

### E — JS

1. Toast / SweetAlert / vue-select **dynamic** after `hero-lcp-ready` + idle.
2. `alertService` / `appService` confirms no longer static-import those vendors.
3. Post-build storefront entry: **`storefront-*.js` ~87.8 KB** (was ~104.7 KB); toast/alert/select **removed from entry `imports`**.

### F — Tracking (preserved, rescheduled)

1. Meta Pixel PageView stub **unchanged** (event ID + queue).
2. `fbevents.js`, deferred GTM head, CI trackers: wait for **`hero-lcp-ready`** then idle (hard caps 6–7s). **Not removed.**

### G — Backend

1. Guest product show cache (file).
2. Setting boot cache.
3. Listing LCP cover cache.
4. PDP `withCount('variations')` for boot (no N+1 count query).

---

## 4. Files changed

| File | Role |
|------|------|
| `resources/js/components/frontend/components/DeferUntilVisible.vue` | Permanent min-height floor |
| `resources/js/components/frontend/home/HomeComponent.vue` | Measured deferred floors |
| `resources/js/bootstrap/createShopApp.js` | Deferred UI plugins; boot hydrations |
| `resources/js/services/alertService.js` | Dynamic toast |
| `resources/js/services/appService.js` | Dynamic SweetAlert |
| `resources/js/components/StorefrontShell.vue` | Async cart drawer |
| `resources/js/components/layouts/frontend/FrontendCartComponent.vue` | Image dimensions |
| `resources/js/components/frontend/components/ProductListComponent.vue` | Single high-priority LCP image |
| `resources/js/components/frontend/product/ProductDetailsComponent.vue` | Boot payload hydrate |
| `app/Http/Controllers/Frontend/RootController.php` | PRODUCT_BOOT, SETTING_BOOT, listing preload |
| `app/Http/Controllers/Frontend/ProductController.php` | Guest show file cache |
| `resources/views/master.blade.php` | Preloads; Pixel/GTM/CI after LCP; boot JS |
| `resources/css/app.css` | contain-intrinsic-size |
| `public/build/**` | Vite assets |
| `docs/lh-phase4/home-mobile.json` | Pre-change home lab capture |
| `docs/PERFORMANCE-OPTIMIZATION-REPORT-PHASE-4.md` | This report |

---

## 5. Bundle sizes (local Vite)

| Asset | Phase 3 live | Phase 4 build |
|-------|--------------|---------------|
| `storefront-*.js` | 104,684 B | **~87,850 B** |
| Entry static `vendor-toast` | 141,165 B | **not in entry imports** (dynamic ~18 KB chunk) |
| Entry `vendor-alert` / `vendor-select` | static | **dynamic only** |
| `FrontendCartComponent-*.js` | in sync graph | **async** ~14.5 KB |

---

## 6. Test results

### 6.1 Phase 3 baseline (mobile lab, verification report)

| Page | Perf | LCP | CLS | Notes |
|------|------|-----|-----|-------|
| Home | 17 | 5.4 s | 1.043 | Pre follow-up |
| Listing | 21 | 9.3 s | 0.888 | `/product?category=earrings` |
| PDP | 56 | 9.4 s | 0 | |
| Cart | 58 | 6.1 s | 0.001 | Seeded |
| Checkout | 45 | 6.6 s | 0.122 | Seeded |

### 6.2 Investigation snapshot (follow-up live, pre-Phase-4 code)

| Page | Perf | LCP | FCP | TBT | CLS | SI | TTFB |
|------|------|-----|-----|-----|-----|----|------|
| Home mobile | **20** | **5.2 s** | 2.1 s | 1800 ms | **0.556** | 16.2 s | ~430 ms doc |

*Lab only. CLS improved vs Phase 3 1.043 after follow-up, still failing ≤0.1.*

### 6.3 Phase 4 post-deploy lab

> **Pending production `git pull`.** Re-run identical URLs after deploy and paste below. Do not treat estimated gains as measured.

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | TTFB | Notes |
|------|------|------|-----|-----|-----|-----|----|------|-------|
| Home | Mobile | _TBD_ | | | | | | | |
| Home | Desktop | _TBD_ | | | | | | | |
| Listing | Mobile | _TBD_ | | | | | | | same URL as §1 |
| PDP | Mobile | _TBD_ | | | | | | | same slug as §1 |
| Cart seeded | Mobile | _TBD_ | | | | | | | |
| Checkout seeded | Mobile | _TBD_ | | | | | | | |

### 6.4 Estimated vs measured

| Change | Estimated impact | Measured? |
|--------|------------------|-----------|
| Permanent deferred floors | Large CLS cut on home | **Not until post-deploy LH** |
| Remove toast/alert/select from entry | TBT / SI | Bundle size **measured** locally; runtime **TBD** |
| Pixel/GTM after `hero-lcp-ready` | TBT during LCP | **TBD** |
| `__PRODUCT_BOOT__` + guest show cache | PDP LCP / TTFB | **TBD** |
| Listing cover preload | Listing LCP | **TBD** |

---

## 7. Regressions / unresolved

1. **CWV targets not claimed** without post-deploy numbers.
2. Homepage may still CLS when deferred content **exceeds** floors (growth below fold during LH scroll).
3. Swiper / axios main-thread cost remains.
4. Facebook + GTM still load (required) — only later.
5. Admin shares `createShopApp` deferred UI plugins — toasts may lag ~0.5–2.5 s after admin mount (acceptable).
6. Logged-in PDP show still uncached (wishlist correctness).
7. PSI field data not collected (prior 429).

**Preserved:** Pixel PageView / ViewContent / ATC / IC / Purchase, event IDs, CAPI dedup, UTM, GTM, Customer Intelligence, payments, coupons, taxes, shipping, SEO, admin.

---

## 8. Follow-up from JS/Meta/backend audit

From [Phase 4 JS/Meta/backend audit](880ed714-cd5e-4207-b03a-f38ceaa92cd0) (implemented after main Phase 4 push):

| ID | Change |
|----|--------|
| E2 | Removed unused `vue-inner-image-zoom` (was pulling Vue compiler / `index-*.js` into PDP graph) |
| E1 | `modulepreload` home / PDP / listing route chunks (+ swiper/variation deps) from Vite manifest |
| G1 | Cached `company_name` + pixel id (`frontend_html_boot_meta_v1`); blade uses cached pixel id |
| F1 | `SendFbCapiEvent::dispatchAfterResponse` for mirrors + Purchase outbox send |
| F2 | GTM head inject staggered +700 ms after `hero-lcp-ready` (after Meta) |
| G5 | `showWithRelation` uses `whereKey($product)` (bound model) |

Deferred (higher risk / larger): Tailwind storefront CSS split (E3), HTML full-page cache (G3), guest list API caches (G4), Swiper hydrate split (E4).

---

## 9. Deploy

```bash
cd public_html && git pull origin main && php artisan optimize:clear
```

Optional after product/category/settings edits: `php artisan cache:clear` (guest show + listing LCP + setting/html boot keys).

Confirm HTML serves new `storefront-*.js` (not `storefront-B57GxM3E.js`), `__PRODUCT_BOOT__` on PDP, listing preload on `/product?category=earrings`, route `modulepreload` for Home/PDP chunks, and no `vendor-toast` modulepreload on home.

---

## 10. Recommended next measurements

1. Deploy → LH mobile home / listing / PDP / seeded cart / checkout (same URLs).
2. Confirm CLS layout-shifts no longer dominated by `.homepage-deferred-section` with empty `style=""`.
3. Confirm home network: no early `vendor-toast|alert|select` modulepreload; fbevents after `hero-lcp-ready`.
4. Paste results into §6.3; only then claim score deltas.
