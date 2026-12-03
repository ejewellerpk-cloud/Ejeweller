# Performance Optimization Report — Phase 2 (LCP / CLS / Images)

**Date:** 3 Dec 2026  
**Site:** https://ejeweller.pk  
**Depends on:** `docs/PERFORMANCE-AUDIT-REPORT.md`, `docs/PERFORMANCE-OPTIMIZATION-REPORT.md`

---

## 1. Baseline (start of Phase 2)

Homepage **Mobile PSI** (3 Dec 2026 10:36 PM, post Phase 1 deploy):

| Metric | Value |
|--------|-------|
| Performance | **33** |
| LCP | **8.5 s** |
| FCP | **0.8 s** |
| TBT | **430 ms** |
| CLS | **1.665** |
| Speed Index | **6.4 s** |

Primary PSI insights: image delivery ~1775 KiB, render-blocking ~990 ms, unused JS ~188 KiB, unused CSS ~50 KiB, missing dimensions, large DOM/Swiper.

---

## 2. Root cause found (critical)

Production HTML after Phase 1 had **no SSR hero**:

- No `#boot-lcp-hero`
- No `window.__HOME_HERO_SLIDERS__`
- No `rel=preload` for the LCP image

**Cause:** `RootController` treated homepage as `$path === '' || $path === 'home'`, but Laravel `request()->path()` returns **`/`** for `/`. SSR hero never ran → LCP waited on JS → huge CLS when the slider finally appeared.

Live slider WebPs are modest (~20–67 KB). The ~1775 KiB “image delivery” finding was largely **PWA apple-touch-startup-image** splash PNGs (many 100–190 KB each) emitted by `@laravelPWA` meta.

---

## 3. Changes implemented

### P1 — LCP
| Change | Files |
|--------|-------|
| Fix homepage detection (`routeIs('home')` / `is('/')` / trimmed path) | `RootController.php` |
| Cache hero slider payload; absolute preload URL | `RootController.php` |
| Bust hero cache on slider CRUD | `SliderService.php` |
| Static first slide before Swiper; lazy later slides; shared WebP srcset | `SliderComponent.vue` |
| Preload + boot hero restored once detection works | `master.blade.php` |

### P2 — CLS
| Change | Files |
|--------|-------|
| Stable hero aspect-ratio shell (boot + Vue) | `master.blade.php`, `SliderComponent.vue` |
| Header `min-h-[72px]/`sm:min-h-[88px]` | `FrontendNavBarComponent.vue` |
| `hero-lcp-ready` signal after first hero paint | `SliderComponent.vue`, `createShopApp.js` |

### P3 — Render-blocking
| Change | Files |
|--------|-------|
| Production: load `app.css` via preload→stylesheet (non-blocking) | `master.blade.php` |
| Defer toast / select / sweetalert / Font Awesome CSS on storefront | `createShopApp.js` |

### P4 — DOM / Swiper
| Change | Files |
|--------|-------|
| Defer categories section until near viewport | `HomeComponent.vue` |
| Fewer eager category thumbs | `CategoryComponent.vue` |
| Swiper only after static LCP frame | `SliderComponent.vue` |

### P5 — Third-party / PWA
| Change | Files |
|--------|-------|
| Remove 10× apple splash `<link>` from critical HTML | `vendor/laravelpwa/meta.blade.php` |
| Defer SW registration to idle | same |
| Defer first-party analytics tracker scripts to idle/`app-ready` | `master.blade.php` |
| Meta Pixel remains stub+queued PageView with stable event ID; `fbevents.js` still deferred (Phase 1) | preserved |

---

## 4. After measurements

See **`docs/PERFORMANCE-PHASE-2-VERIFICATION-REPORT.md`** (3 Dec 2026) for full checklist + lab numbers.

| Page | Form | Perf | LCP | FCP | TBT | CLS | SI | Notes |
|------|------|------|-----|-----|-----|-----|----|-------|
| Home | Mobile PSI | _pending (429)_ | | | | | | Re-run PSI UI when quota resets |
| Home | Desktop PSI | _pending (429)_ | | | | | | |
| Home | Mobile LH | **16** | **5.4–7.1 s** | 1.9 s | 1.3–2.7 s | **1.17–1.63** | 8.5–9.7 s | Two runs; targets not met |
| Home | Desktop LH | **45** | **2.1 s** | 1.2 s | 530 ms | 0.251 | 3.2 s | |
| Listing | Mobile LH | **27** | 8.7 s | 4.0 s | 1970 ms | 0.143 | 7.6 s | `/category/earrings` |
| PDP | Mobile LH | **26** | 12.1 s | 7.0 s | 3350 ms | 0 | 12.2 s | |
| Cart | Mobile LH | **60** | 4.7 s | 3.2 s | 520 ms | 0.001 | 5.6 s | Seeded cart |
| Checkout | Mobile LH | **39** | 4.1 s | 3.0 s | 730 ms | 0.464 | 5.1 s | Seeded cart |

**Claim status:** SSR hero + splash removal verified live. **LCP ≤ 2.5 s / CLS ≤ 0.1 on mobile home: not achieved.**

### Verification checklist after deploy
1. View-source `/` contains `#boot-lcp-hero`, `preload as="image"`, and `__HOME_HERO_SLIDERS__`.
2. No `apple-touch-startup-image` flood in `<head>`.
3. Network: first hero is `93939-mobile.webp` (~28 KB), not splash PNGs.
4. Slider still autoplays / navigates after Swiper upgrade.

---

## 5. Remaining bottlenecks (expected)

- Third-party Pixel/GTM main-thread after deferred load  
- Homepage product rails / remaining Swipers below fold  
- Shared hosting TTFB  
- Further unused CSS/JS trim  
- Field INP (CrUX) not available in lab alone  

---

## 6. Deploy

```bash
cd public_html && git pull origin main && php artisan optimize:clear
```

Optional: `php artisan cache:clear` to drop any stale `frontend_home_hero_sliders_v1` if needed.
