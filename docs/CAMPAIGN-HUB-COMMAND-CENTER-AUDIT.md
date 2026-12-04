# Campaign Hub → Marketing Command Center — Phase 1 Audit

**Date:** 2026-05-04  
**Store:** https://ejeweller.pk  
**Sources of truth:** code (not docs alone)  
**Primary files:** `CampaignHubComponent.vue` (~8.3k lines), `MarketingCampaignService.php` (~5k lines)

---

## 1. Original architecture findings

### What exists and works

| Area | Reality |
|------|---------|
| Hierarchy | Campaign → Ad sets → Ads browse (Ads Manager style) |
| Scoped editors | Ad-set / ad focus hides siblings |
| Publish | Shell push → plan drafts → Push Ads as **PAUSED** (ABO) |
| Status | Enable/Pause campaign / ad set / ad on Meta |
| Copy/Move | Campaign → destination picker; merge into draft or on-Meta (append PAUSED, preserve existing) |
| Live sync | Poll ~20s on Campaigns tab |
| Performance | Spend (local/Meta sync) + UTM store revenue → hybrid ROAS |
| Funnel | First-party Hub-UTM journey (not Meta Insights) |
| Recovery / Audiences / Catalog | Real APIs (CSV, custom audience, lookalike, catalog sync) |
| Design | Local `ch-*` system on `.ch-hub` |

### What does **not** exist

- CBO / campaign-level Meta budget  
- Lifetime budget / schedule pushed to Meta  
- Publish state machine (Validating / Publishing / Partially Published)  
- Queue jobs for publish/sync/insights  
- Search / filter / sort / pagination / bulk / column picker on campaign lists  
- Meta delivery metrics in list UI (imps, CTR, CPM, CPC, reach)  
- Meta-reported purchases/ROAS in Hub  
- Full campaign duplicate  
- Creative library module  
- Experiments module  
- Multi ad-account / Business Manager  
- True attribution model switching (`analytics_attribution_touches` reader without writer)

### Nav vs modules (Phase 2 constraint)

| Proposed nav | Can support now? |
|--------------|------------------|
| Overview | Partial — build from Performance + spend fields |
| Campaigns | Yes — central workspace |
| Ad Sets | Yes — level-2 browse (not global all-account yet) |
| Ads & Creatives | Partial — level-3 + planner creatives |
| Products | Partial — via campaign/ad-set product pickers + catalog |
| Audiences | Yes — existing tab |
| Analytics | Yes — Performance + Funnel |
| Experiments | **No** — do not add empty nav |
| Settings | Partial — Meta status in Hub; tokens live in Site settings |

---

## 2. Confirmed bugs / risks

1. **Order double-count (HIGH)** — `order_placed` + `order_confirmed` both summed → inflated orders/revenue/ROAS.  
2. **Manual + Meta spend stacking** — sync upserts tagged rows; manual same-day rows still add.  
3. **Attribution Spend/ROAS columns** — spend hardcoded `0`, ROAS null (misleading UI).  
4. **Orphan Meta shells** — objective force to OUTCOME_SALES can leave old campaign shell on Meta.  
5. **Graph v19 vs v21** mix (audiences/CAPI vs Ads).  
6. **Admin SiteResource exposes Marketing/CAPI tokens** in plaintext JSON.  
7. **Dead spend modal** — `openSpend` never called from template.  
8. **Catalog “Sync selected”** depends on editor `selectedProducts` (awkward).  
9. **20s sync + full reload** remounts cards (`liveSyncTick` in keys).  
10. **No pagination** — `paginate: 0` loads full tree.  
11. **PKR-oriented min budget 300** not account-currency aware.  
12. **Sibling pause** keyed by legacy `product_id` (multi-product sets weak).

---

## 3. Incomplete / conflicting logic

- Local status `draft|paused|active` vs Meta `PAUSED|ACTIVE` vs free-form request validation.  
- Dual product models: campaign pivot + adset pivot + `product_id`.  
- Campaign `daily_budget` = planner cap only; Meta budget on ad sets (ABO).  
- `shell_only` accepted by controller, ignored by service.  
- Docs describe structure well; Ads Manager parity docs overstate delivery metrics.

---

## 4. Security

| Item | Status |
|------|--------|
| Route permission `campaigns` | Present |
| Token on public storefront settings | Not exposed |
| Token in admin Site settings API | **Fixed** — redacted; `*_token_set` flags + blank-keep on save |
| Coarse permission for Meta delete | Risk |
| Ownership checks on adset mutations | Mostly present |

---

## 5. Performance

- Monolith Vue SFC (~8.3k) + monolith service (~5k).  
- Live sync every 20s + full campaign reload.  
- No virtualization / pagination.  
- Sync Meta work is request-blocking (no jobs).

---

## 6. Implementation waves (prioritized)

### Wave A — Correctness (do first)
1. ~~Deduplicate order events in `campaignAttribution` / funnel revenue.~~  
2. ~~Prevent manual+Meta spend double-count (prefer Meta-tagged row per day).~~  
3. ~~Mask Marketing/CAPI tokens in `SiteResource` (write-only / redacted read).~~  
4. ~~Surface impressions/clicks → CPC/CPM/CTR from existing spend rows (no fake Meta).~~  
5. Attribution channel spend/ROAS still limited — Performance tab is the honest source.

### Wave B — Professional Campaigns workspace UI
1. ~~Compact data table for campaigns (keep drill-down).~~  
2. ~~Search, status filter, sort, pagination.~~  
3. ~~Bulk select + bulk pause/enable.~~  
4. ~~Row action menus + Overview tab with real KPIs/labels.~~  
5. Date compare previous period — still pending.  
6. Wire or remove spend entry UI; hide Dummy buttons behind env/flag — still pending.

### Wave C — Structure / maintainability
1. Split `CampaignHubComponent` into tabs + browse + planner + dialogs.  
2. Align Graph HTTP client/timeouts; prefer v21 for Ads paths.  
3. Publish progress durability (optional job later).  
4. Soften live sync (patch-only, longer interval, no remount keys).

### Wave D — Deeper Meta (only if needed)
1. CBO optional support.  
2. Lifetime schedule → Meta.  
3. Import Meta campaigns.  
4. Creative library.  
5. Queue-based publish + retry.

**Out of scope unless requested:** Experiments nav, payment/checkout changes, fake metrics, new design system.

---

## 7. Success criteria (Command Center MVP)

- Admin can manage multi-campaign / multi-ad-set / multi-product flow without unrelated rows.  
- Metrics labeled correctly (store UTM vs Meta spend).  
- No double-counted ROAS.  
- Campaigns list usable at scale (search/filter/paginate).  
- Existing Pixel/CAPI and payments untouched.  
- Deploy remains: `git pull` + `optimize:clear` with `public/build` in repo.
