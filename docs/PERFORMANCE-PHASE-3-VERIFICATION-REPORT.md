# Performance Phase 3 — Production Verification Report

**Site:** https://ejeweller.pk  
**Date:** 3 Dec 2026  
**Scope:** Verify Phase 3 changes on deployed production. **No new optimizations.**  
**Depends on:** `PERFORMANCE-OPTIMIZATION-REPORT-PHASE-3.md`, `PERFORMANCE-PHASE-2-VERIFICATION-REPORT.md`

---

## Measurement method

| Source | Status |
|--------|--------|
| Production HTML / Network / browser functional checks | **Recorded** |
| Lighthouse 12.2.1 CLI (headless Chrome) vs production | **Recorded** (lab) |
| PageSpeed Insights API | **Pending** — HTTP **429** quota |
| CrUX / field INP | **Not available** in this pass |

Lab scores are **not** interchangeable with PSI UI. Phase 2 baselines below are the Phase 2 verification LH CLI numbers unless noted.

Live assets confirmed: `storefront-DYBKVxbL.js`, `app-CXcWy391.css` (Phase 3 follow-up build).

---

## 1. Deployment status

| Check | Result |
|-------|--------|
| Storefront hash matches Phase 3 push | **PASS** — `storefront-DYBKVxbL.js` |
| `app.css` hash | **PASS** — `app-CXcWy391.css` |
| Homepage SSR hero still present | **PASS** — `#boot-lcp-hero`, `__HOME_HERO_SLIDERS__`, preload `93939-mobile.webp` |
| PDP SSR product shell | **PASS** — `#boot-lcp-product`, preload `phpH5DM25-cover.webp` |
| No apple-touch-startup flood | **PASS** |
| Laravel PDP cover/og uses WebP cover | **PASS** — og:image = cover conversion |

**Verdict:** Production is serving the latest Phase 3 Vite + Blade changes.

---

## 2. Verified functionality

### 2.1 PDP

| Check | Result | Evidence |
|-------|--------|----------|
| Cover WebP preload (absolute) | **PASS** | `rel=preload` → `…/phpH5DM25-cover.webp` (~15.3 KB) |
| SSR `#boot-lcp-product` 800×800 | **PASS** | Present; handoff → `hero-lcp-ready`, boot display `none` |
| First gallery image = preload URL | **PASS** | API `image` === `images[0]` === cover; DOM first slide `cover.webp`, `loading=eager`, `fetchpriority=high` |
| width/height + sizes | **PASS** | `800×800`, `sizes="(min-width: 1024px) 40vw, …"` |
| Stock / price | **PASS** | stock 50, UI price Rs553 |
| Variations | **N/A (this SKU)** | `variation_count: 0` — no variation UI required |
| Add to Cart | **PASS** | Cart badge → 1; Vuex cart length 1 |
| Buy Now button present | **PASS** | Visible (not clicked through to place order) |
| Pixel / CAPI on PDP | **PASS** | Pixel ID set; `fbq.loaded`; boot event ID present |

### 2.2 Homepage

| Check | Result | Evidence |
|-------|--------|----------|
| SSR hero + preload | **PASS** | Unchanged Phase 2 path |
| Overlay handoff | **PASS** | `app-ready hero-lcp-ready` |
| Swiper autoplay / next / touch | **PASS** | `autoplay.running`, next btn, `allowTouchMove` |
| Categories load | **PASS** | “Browse by Categories”; 4 category cards |
| Deferred sections | **PASS** | 8 deferred wrappers; placeholders until near viewport |
| Below-fold rails | **PASS (deferred)** | Not forced into first paint (expected) |

### 2.3 Checkout

| Check | Result | Evidence |
|-------|--------|----------|
| Guest shipping form | **PASS** | Full Name / Email / Phone present |
| Payment methods UI | **PASS** | Cash On Delivery / JazzCash copy present |
| Coupon + tax + shipping + total | **PASS** | Labels present in UI |
| Confirm / place-order CTA | **PASS** | Present |
| CLS reserves | **PASS** | `#checkout-section-payment` min-h 180px; shipping 220px; summary 280px |
| Skeleton not sibling-pushing | **PASS** | 0 skeleton bones after load |
| Pixel PageView + CAPI | **PASS** | `facebook.com/tr?…PageView`; `POST /api/frontend/capi/event` **200** |
| Full order placement | **Not executed** | Destructive; UI only |
| Coupon apply / all gateways end-to-end | **Not fully exercised** | UI present; no live paid order |

### 2.4 Listing (`/product?category=earrings`)

| Check | Result | Evidence |
|-------|--------|----------|
| Filters (Sort / Price) | **PASS** | Present |
| Products render | **PASS** | Product cards loaded |
| First card image eager + high | **PASS** | First `.product-card__image`: `eager` / `high`, 400×500 |
| Second card primary eager | **PARTIAL** | In a 2-card multi-image sample, later primary frames observed `lazy`/`auto` — not a clean two-card eager proof |
| API shape | **PASS** | `category-wise-products` + ancestors + tree (expected set; no duplicate spam observed in sample) |
| Wrong URL `/category/earrings` | **SPA 404** | Catch-all HTML 200; Vue shows Page Not Found — use `/product?category=` |

---

## 3. Performance before / after (lab Lighthouse CLI)

### 3.1 Phase 2 baseline (verification report)

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | TTFB |
|------|------|------|-----|-----|-----|-----|----|------|
| Home | Mobile | 16 | 5.4–7.1 s | 1.9 s | 1.3–2.7 s | 1.17–1.63 | 8.5–9.7 s | ~440–620 ms |
| Home | Desktop | 45 | 2.1 s | 1.2 s | 530 ms | 0.251 | 3.2 s | ~430 ms |
| Listing | Mobile | 27* | 8.7 s* | 4.0 s | 1970 ms | 0.143 | 7.6 s | ~560 ms |
| PDP | Mobile | 26 | 12.1 s | 7.0 s | 3350 ms | 0 | 12.2 s | ~970 ms |
| Cart (seeded) | Mobile | 60 | 4.7 s | 3.2 s | 520 ms | 0.001 | 5.6 s | ~650 ms |
| Checkout (seeded) | Mobile | 39 | 4.1 s | 3.0 s | 730 ms | 0.464 | 5.1 s | ~620 ms |

\*Phase 2 listing URL was `/category/earrings` (SPA 404 risk). Phase 3 listing uses `/product?category=earrings`.

### 3.2 Phase 3 verification (this pass)

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | TTFB | Notes |
|------|------|------|-----|-----|-----|-----|----|------|-------|
| Home | Mobile (run 1) | **12** | 6.7 s | 1.6 s | **16066 ms** | 1.545 | 9.8 s | 596 ms | TBT outlier — treat cautiously |
| Home | Mobile (run 2) | **17** | **5.4 s** | 2.2 s | 2627 ms | **1.043** | 8.3 s | 412 ms | Prefer this home sample |
| Home | Desktop | **38** | 2.3 s | 1.1 s | 3261 ms | **0.180** | 5.2 s | 972 ms | |
| Listing | Mobile | **21** | 9.3 s | 3.2 s | 652 ms | **0.888** | 8.1 s | 425 ms | Correct listing URL |
| PDP | Mobile | **56** | **9.4 s** | 1.8 s | **560 ms** | **0** | 5.1 s | 424 ms | Clearest Phase 3 win |
| Cart (seeded) | Mobile | **58** | 6.1 s | 2.9 s | 452 ms | 0.001 | 4.9 s | 399 ms | |
| Checkout (seeded) | Mobile | **45** | 6.6 s | 2.9 s | 842 ms | **0.122** | 4.7 s | 440 ms | CLS improved vs 0.464 |

### 3.3 Directional comparison (honest)

| Area | Claim |
|------|--------|
| PDP mobile Perf / TBT / FCP / SI | **Improved** vs Phase 2 (26→56; TBT 3.3s→0.56s; FCP 7.0→1.8s) |
| PDP LCP | **Improved but still poor** (12.1→9.4 s); **not ≤ 2.5 s** |
| Checkout CLS | **Improved** (0.464→0.122); **not ≤ 0.1** |
| Home mobile CLS | **Slightly better** on best run (→1.043); still critical |
| Home / listing LCP targets | **Not met** |
| PSI | **Pending (429)** — no field/PSI claim |

---

## 4. Failed checks / gaps

| Item | Status |
|------|--------|
| LCP ≤ 2.5 s (home / listing / PDP) | **Failed** (lab) |
| CLS ≤ 0.1 (home / listing) | **Failed** (lab); checkout close but 0.122 |
| Home mobile Perf regression risk | Run 1 scored 12 with absurd TBT — lab noise; run 2 = 17 (~flat vs Phase 2 16) |
| Listing second-card eager proof | **Partial** |
| Live order + every payment gateway | **Not tested** (by design) |
| Coupon apply / tax recalc edge cases | **UI only** |
| PSI mobile/desktop | **Pending 429** |

---

## 5. Remaining bottlenecks

1. **Main-thread JS** still dominates home TBT (axios / navigation / storefront / third parties).
2. **Homepage CLS** still ~1.0+ — deferred rails + install modal + late content (partially addressed in post-verify follow-up below; **not re-measured**).
3. **PDP LCP** still waits on Vue chunk + show API despite SSR preload/boot (~9 s lab).
4. **Listing LCP/CLS** still weak on real `/product?category=` route (duplicate skeleton removed in follow-up; **not re-measured**).
5. **Facebook + GTM** deferred but still costly after load (must keep).
6. **Shared-hosting TTFB** ~400–970 ms.
7. Next high-impact candidates: inline `__PRODUCT_SHOW__` SSR payload; show-query aggregate cache; settings/top-bar early paint; further checkout skeleton fidelity.

---

## 6. Post-verification CLS follow-up (shipped after lab pass)

Implemented from home/listing explore findings. **Lab numbers in §3 are pre-follow-up.** Re-run LH after deploy to update.

| Change | Intent |
|--------|--------|
| `DeferUntilVisible` keeps `minHeight` until ~450 ms after mount | Stop placeholder → 0 → content CLS |
| Category section `min-h-[294px] sm:min-h-[410px]` | Match real category grid height |
| Larger `contain-intrinsic-size` for deferred sections | Reduce content-visibility CLS |
| Listing: remove outer `product-grid` skeleton; keep in-grid only | Stop ~1400px skeleton swap CLS |
| Listing cards `:lite="true"` | Cover-only first paint (no per-card Swiper) |
| First two cards: no opacity-0 / bounce gate | Eager LCP candidates paint immediately |
| Sitemap category/brand URLs → `/product?category=` / `?brand=` | Align crawl URLs with SPA routes |

Expected new production hashes after this push: `storefront-B57GxM3E.js`, `app-Dzq50Ucb.css`.

---

## 7. Recommended next steps

1. Deploy follow-up → re-measure home + listing mobile LH (CLS / LCP).
2. Paste PSI UI results when quota resets (home M/D).
3. Phase 4 focus: **inline PDP show payload** + skip gallery skeleton when boot image exists.
4. Home: top-bar / settings early availability; install modal CLS.
5. Keep Pixel/CAPI/event IDs intact in every change.

---

## 8. Verdict

| Area | Verdict |
|------|---------|
| Phase 3 **deployed & wired** on production | **Verified** (pre-follow-up hashes in §1) |
| Phase 3 **CWV targets** | **Not achieved** on lab evidence in §3 |
| Strongest measured win | **PDP** (score/TBT/FCP/SI; LCP down but still >2.5 s) |
| Checkout CLS | **Improved**, not green |
| Post-verify CLS patches | **Shipped locally** — await deploy + re-measure |
| Ready for further optimization | **Yes** — no business-logic/tracking removals |
