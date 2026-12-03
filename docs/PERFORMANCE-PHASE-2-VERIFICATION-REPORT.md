# Performance Phase 2 — Production Verification Report

**Site:** https://ejeweller.pk  
**Date:** 3 Dec 2026  
**Scope:** Verify Phase 2 LCP / CLS / image / render / Swiper / Pixel changes on production. **No new optimizations.**  
**Depends on:** `PERFORMANCE-AUDIT-REPORT.md`, `PERFORMANCE-OPTIMIZATION-REPORT.md`, `PERFORMANCE-OPTIMIZATION-REPORT-PHASE-2.md`

---

## Measurement method (important)

| Source | Status |
|--------|--------|
| Google PageSpeed Insights API (home mobile + desktop) | **Pending** — HTTP **429** quota exceeded for `pagespeedonline.googleapis.com` |
| Lighthouse 12.2.1 CLI (headless Chrome) against production | **Recorded** below |
| Live HTML / browser functional checks | **Recorded** |

**Do not treat LH CLI scores as interchangeable with the Phase 1 PSI UI score (33).** Same lab family, different runner/network/timing. Comparisons use the closest available baseline and call out tool mismatch.

Live build observed: `storefront-CvQhOiWk.js`, `app-D1U-8oq3.css`.

---

## 1. Verified changes

### 1.1 Codebase — Phase 2 items present

| Change | Location | Status |
|--------|----------|--------|
| Homepage detection (`routeIs('home')` / `is('/')` / trimmed path) | `RootController.php` | Present |
| Hero slider cache + absolute preload URL | `RootController.php` | Present |
| SSR `#boot-lcp-hero` + `__HOME_HERO_SLIDERS__` | `master.blade.php` | Present |
| Static first slide before Swiper; lazy later slides | `SliderComponent.vue` | Present |
| `hero-lcp-ready` handoff overlay | `master.blade.php`, `createShopApp.js`, `SliderComponent.vue` | Present |
| Header min-height CLS guard | `FrontendNavBarComponent.vue` | Present (prior Phase 2) |
| PWA apple splash links removed from head | `vendor/laravelpwa/meta.blade.php` | Present |
| Deferred SW registration | same | Present |
| Deferred Pixel `fbevents.js` + queued PageView + event ID | `master.blade.php` | Present |
| CAPI mirror with shared boot `event_id` | `pixelService.js` + `/api/frontend/capi/event` | Present |
| Deferred analytics head chunks | `master.blade.php` | Present |
| Eager categories (post-Phase-2 UX fix, not original defer) | `HomeComponent.vue` | Present |
| `app.css` **render-blocking** (UX fix; Phase 2 had tried non-blocking) | `master.blade.php` | Present |

### 1.2 Production checklist

| # | Check | Result | Evidence |
|---|--------|--------|----------|
| 1 | Homepage detection for `/` | **PASS** | Only `/` emits `#boot-lcp-hero`, preload, `__HOME_HERO_SLIDERS__`. `/category/*`, `/product/*`, `/checkout/*` do **not**. |
| 2 | SSR hero HTML in initial response | **PASS** | Live HTML includes `#boot-lcp-hero` with absolute WebP `src`, `width="900"` `height="320"`, `fetchpriority="high"`. |
| 3 | First hero preload absolute URL | **PASS** | `<link rel="preload" as="image" href="https://ejeweller.pk/storage/395/conversions/93939-mobile.webp" fetchpriority="high">` |
| 4 | First hero not lazy-loaded | **PASS** | Boot `<img>` has no `loading="lazy"`. Vue first slide uses `loading="eager"` + `fetchpriority="high"`. |
| 5 | Later slider images lazy | **PASS** | Second slide `loading="lazy"` + `fetchpriority="low"`. |
| 6 | Hero bytes (not splash megabytes) | **PASS** | Hero WebP **~28.7 KB** (`Content-Length: 28660`). LH network: **0** apple-splash requests. |
| 7 | No PWA `apple-touch-startup-image` flood | **PASS** | Live HTML: **0** matches; browser DOM: **0** links. |
| 8 | CSS / FOUC | **PASS (intentional tradeoff)** | `app.css` is a normal blocking stylesheet (comment: avoid unstyled Vue pop-in). `app-D1U-8oq3.css` present in `document.styleSheets`. No missing critical app CSS observed. Vendor toast/alert/select CSS still deferred via JS path. |
| 9 | Swiper autoplay / arrows / touch | **PASS** | Live: `autoplay.running === true` (delay 4000), `allowTouchMove === true`, next/prev els present, `slideNext()` advances `realIndex`. |
| 10 | Meta Pixel PageView + event ID + CAPI | **PASS** | `FACEBOOK_PIXEL_ID` set; `__FB_PIXEL_BOOT_EVENT_ID__` present; `fbq.loaded`; `facebook.com/tr?...ev=PageView`; `POST /api/frontend/capi/event` → **200**. Dedup path still mirrors boot `event_id` in `pixelService.trackPageView`. Analytics deferred flag set; GTM/gtag present after idle. |
| 11 | Console / Network errors | **PASS (lab session)** | No page `error` / `unhandledrejection` captured; no ≥400 resource statuses in sampled Performance entries. |

---

## 2. Failed checks and root causes

| Check | Outcome | Root cause |
|-------|---------|------------|
| **LCP ≤ 2.5 s (mobile home)** | **Not met** | LH mobile LCP **5.4–7.1 s**. SSR/preload works, but main-thread work, TBT, and late paint still dominate (JS boot + third parties + below-fold rails). |
| **CLS ≤ 0.1 (mobile home)** | **Not met** | LH mobile CLS **1.171–1.632**. Overlay handoff + aspect shell reduced some risk vs Phase 1 PSI **1.665**, but lab CLS remains critical (Vue mount, categories, product rails, third-party). |
| **Home mobile Performance score vs Phase 1 PSI 33** | **Not comparable as a win** | PSI API **pending (429)**. LH CLI home mobile **16** (two runs). Cannot claim a PSI score improvement without a fresh PSI UI/API run. |
| **Empty-cart LH on `/checkout/*`** | **Invalid if unseeded** | Headless with empty Vuex cart client-navigates toward home → bogus scores. **Mitigated** by seeding `localStorage.vuex` then re-measuring (see §3). |
| **Phase 2 non-blocking `app.css` still live** | **Intentionally reversed** | UX fix (`80cb2b81`) restored blocking `app.css` to prevent hero-only / unstyled flash. Expected: slightly more render-blocking than pure Phase 2 CSS plan. |

**Not claimed:** Phase 2 LCP/CLS targets achieved. Evidence shows structural fixes are live; CWV lab targets are **not** yet green on mobile home.

---

## 3. Before / after measurements

### 3.1 Baselines (pre–Phase 2)

**Phase 1 end — Home Mobile PSI** (3 Dec 2026, from Phase 2 report):

| Metric | Value |
|--------|-------|
| Performance | **33** |
| LCP | **8.5 s** |
| FCP | **0.8 s** |
| TBT | **430 ms** |
| CLS | **1.665** |
| Speed Index | **6.4 s** |

**Original audit — Lighthouse 12 CLI** (for tool-apples comparison):

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | TTFB |
|------|------|------|-----|-----|-----|-----|----|------|
| Home | Mobile LH | 1 | 11.0 s | 5.5 s | 8190 ms | 2.048 | 15.8 s | 646 ms |
| Home | Desktop LH | 34 | 4.5 s | 1.5 s | 270 ms | 0.44 | 3.9 s | 618 ms |
| Listing `/product` | Mobile LH | 18 | 19.7 s | 4.0 s | 640 ms | 0.893 | 8.9 s | 639 ms |
| PDP | Mobile LH | 41 | 10.9 s | 6.2 s | 610 ms | 0 | 9.9 s | 698 ms |
| Cart | Mobile LH | 7 | 10.5 s | 3.3 s | 2020 ms | 1.179 | 10.5 s | 651 ms |
| Checkout | Mobile LH | 8 | 20.7 s | 3.5 s | 1620 ms | 1.25 | 10.2 s | 756 ms |

### 3.2 Phase 2 verification — Lighthouse 12.2.1 CLI (3 Dec 2026)

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | TTFB | Notes |
|------|------|------|-----|-----|-----|-----|----|------|-------|
| Home | Mobile LH (run 1) | **16** | **7.1 s** | 1.9 s | 1360 ms | **1.171** | 9.7 s | 443 ms | |
| Home | Mobile LH (run 2) | **16** | **5.4 s** | 1.9 s | 2733 ms | **1.632** | 8.5 s | 623 ms | High variance on TBT/CLS |
| Home | Desktop LH | **45** | **2.1 s** | 1.2 s | 527 ms | 0.251 | 3.2 s | 430 ms | |
| Listing `/category/earrings` | Mobile LH | **27** | 8.7 s | 4.0 s | 1965 ms | 0.143 | 7.6 s | 563 ms | Category listing (not `/product`) |
| PDP (sample slug) | Mobile LH | **26** | 12.1 s | 7.0 s | 3351 ms | **0** | 12.2 s | 973 ms | |
| Cart `/checkout/cart-list` | Mobile LH | **60** | 4.7 s | 3.2 s | 521 ms | 0.001 | 5.6 s | 653 ms | **Seeded cart** via localStorage |
| Checkout `/checkout/checkout` | Mobile LH | **39** | 4.1 s | 3.0 s | 731 ms | 0.464 | 5.1 s | 618 ms | **Seeded cart** |

### 3.3 PSI (requested)

| Page | Form | Result |
|------|------|--------|
| Homepage | Mobile PSI | **Pending** (API 429) |
| Homepage | Desktop PSI | **Pending** (API 429) |

Re-run in [PageSpeed Insights](https://pagespeed.web.dev/analysis?url=https%3A%2F%2Fejeweller.pk%2F) when quota resets and paste into this doc.

### 3.4 Directional comparison (honest)

Vs **Phase 1 PSI home mobile (33 / 8.5 s / 1.665)** — PSI after Phase 2: **pending**.

Vs **audit LH home mobile (1 / 11.0 s / 2.048)**:

- Perf **1 → 16**, LCP **11.0 → ~5.4–7.1 s**, CLS **2.05 → ~1.17–1.63**, FCP **5.5 → 1.9 s**, TBT still high (**1.3–2.7 s** vs prior 8.2 s).
- Desktop home LH Perf **34 → 45**, LCP **4.5 → 2.1 s**.
- Listing LCP improved vs audit `/product` **19.7 s** (this run used `/category/earrings` → **8.7 s**).
- Seeded cart/checkout look much healthier than audit empty-cart anomalies (no false home-hero LCP).

**Targets LCP ≤ 2.5 s / CLS ≤ 0.1 on mobile home: not achieved on evidence above.**

---

## 4. Remaining bottlenecks

Observed on home mobile LH (run 2) and live probes:

1. **Main-thread / TBT** — Bootup ~3.5 s; main-thread work ~12 s. Top scripts: `vendor-axios`, `navigation` chunk, `storefront`, Facebook config, GTM.
2. **Third parties** — Facebook ~265 ms blocking / ~264 KB; GTM ~102 ms / ~179 KB (deferred but still costly after load).
3. **DOM size** — ~10,972 elements (still huge).
4. **Unused JS** — ~156–180 KiB opportunity remains.
5. **Home CLS** — Still critical in lab despite aspect-ratio shell + overlay handoff; later content (categories / rails / chrome) still shifts.
6. **PDP mobile** — LCP ~12 s, TBT ~3.3 s (gallery + chunk + APIs); CLS 0 is good.
7. **TTFB** — Document ~430–970 ms on shared hosting (not the only issue, but consistent).
8. **Eager categories** — UX fix keeps categories above the fold; costs more early work than Phase 2’s deferred categories plan.
9. **Blocking `app.css`** — Correct for FOUC; reintroduces some render-blocking vs the short-lived non-blocking experiment.

---

## 5. Recommended next optimization phase (Phase 3 — not started)

Do **not** start implementation until product owner accepts this verification. Suggested Phase 3 themes (evidence-based):

1. **Reduce storefront JS parse/exec** — Further split navigation/chrome; trim axios surface on first paint; keep admin store out of storefront (already split; verify no regressions).
2. **Home CLS finish** — Reserve space for category row + first product rail; avoid late font/icon swaps; measure after each change.
3. **PDP LCP** — Ensure first gallery image is preloaded when SSR SEO image exists; cut duplicate variation fetches; defer related/recently-viewed.
4. **Third-party budget** — Keep Pixel/CAPI; consider longer idle delay or interaction-gated GTM where policy allows; never remove Meta tracking.
5. **Listing API** — Confirm Phase 1 `categoryWiseProducts` / category list fixes stay hot in production caches; reduce FCP wait on listing.
6. **Re-measure with PSI UI** — Fill pending PSI cells under comparable conditions before claiming score wins.

---

## 6. Verdict

| Area | Verdict |
|------|---------|
| Phase 2 **code + production wiring** (SSR hero, preload, lazy later slides, no apple splash, Swiper, Pixel/CAPI) | **Verified working** |
| Phase 2 **CWV targets** (mobile LCP ≤ 2.5 s, CLS ≤ 0.1) | **Not achieved** (measured) |
| Home **PSI** after Phase 2 | **Pending** (429) |
| Ready for Phase 3 implementation | **Yes, after PSI paste optional; blockers are residual JS/TBT/CLS/PDP — not missing Phase 2 shipping** |

---

## Appendix — Reproduce LH CLI

```bash
npx lighthouse@12.2.1 "https://ejeweller.pk/" --only-categories=performance --form-factor=mobile --chrome-flags="--headless=new --no-sandbox"
```

Cart/checkout require a non-empty Vuex cart in the browser profile (`disableStorageReset` + seeded `localStorage.vuex`), otherwise the SPA leaves checkout routes and scores are invalid.
