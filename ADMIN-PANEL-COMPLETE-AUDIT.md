# Admin Panel — Complete Audit

**Project:** Ejeweller.pk / Shopperzz  
**Date:** 2026-12-03  
**Scope:** Laravel API + Vue 3 admin SPA (not storefront redesign)

---

## 1. Architecture snapshot

| Layer | Reality |
|-------|---------|
| Admin UI | Vue 3 SPA via `resources/js/admin.js` → `createAdminRouter()` |
| Routes | `resources/js/router/adminRouter.js` + 35 `router/modules/*` |
| Sidebar | DB `menus` + `BackendMenuComponent.vue` (Media footer hardcoded) |
| Auth | Sanctum + Spatie Permission (`permission:` middleware) |
| Roles | Admin, Manager, POS Operator, Staff (+ Customer for storefront) |
| API | `routes/api.php` admin groups; Analytics also in `routes/analytics.php` |
| Settings | Dipokhalder Settings groups + dedicated CRUD tables |

---

## 2. Modules inspected (inventory)

### Fully usable today

- Dashboard (overview, sales, orders, low stock, top products/customers)
- Products + variations + SEO + videos + import/export
- Categories / brands / attributes / units / taxes / product sections
- Online orders (filters, bulk status/payment, PostEx booking, receipts)
- POS + POS orders
- WhatsApp order desk (manual + wa.me templates)
- Purchases, damages, stock list/export/reset
- Coupons, promotions (banner), reviews (+ AI generator)
- Customers / guests / employees / administrators
- Returns (inventory return-orders + customer return-and-refunds)
- Push notifications, subscribers
- Settings suite (company, site, mail, shipping, gateways, FB CAPI, AI agent, PostEx, WhatsApp, roles, …)
- Meta Campaign Hub (campaigns, planner, push ads, catalog, audiences CSV/sync, recovery, UTM funnel/performance)
- Meta Pixel + CAPI (outbox Purchase, dual tracking)
- Meta Catalog sync (observer + jobs + CSV feed)
- Admin AI chat sidebar (`ai-assistant`)
- Customer Intelligence APIs (core + enterprise) — UI is core KPIs only

### Partial

- Stock: no manual adjustment workflow
- Coupons: no product/category scope
- Payments: gateway config + ledger; no PSP refund/void UI
- Shipping: flat / product / area only
- Reports: sales/products/credit; no COGS/profitability report
- Meta ROAS: manual spend or UTM revenue (no Ads Insights pull) — **being addressed**
- Audiences: custom sync exists; lookalikes missing — **being addressed**
- Instagram: placements only; no `instagram_actor_id` linking
- Intelligence: strong APIs, weak discoverability (sidebar removed)
- AI: general ops chat; not Meta/campaign-aware
- Automation: cart recovery + analytics alert rules; no Meta Ads rules

### Missing / external-dependent

- Meta OAuth + token refresh (manual tokens today)
- Meta Ads Insights spend sync (was missing)
- Lookalike audiences (was missing)
- Meta automation rules (pause/scale)
- Unified profitability / inventory valuation reports
- WhatsApp Cloud API inbound
- Offline POS
- Consent/CMP for Pixel

---

## 3. Key file map

| Area | Paths |
|------|--------|
| Sidebar | `BackendMenuComponent.vue`, `MenuTableSeeder.php`, migrations under `database/migrations/*menu*` |
| Dashboard | `admin/dashboard/*`, `DashboardController` |
| Campaigns | `CampaignHubComponent.vue`, `MarketingCampaignService.php`, `MarketingCampaignController.php` |
| Intelligence | `admin/intelligence/*`, `app/Analytics/**` |
| Pixel/CAPI | `FbCapiService.php`, `pixelService.js`, `README-Meta-Pixel-CAPI.md` |
| Catalog | `MetaCatalogSyncService.php` |
| AI | `BackendAiSidebarComponent.vue`, `AiController`, `AiAgentComponent.vue` |

---

## 4. Permission / nav quirks

1. Customer Intelligence permission exists; **sidebar entry was deleted** (`2026_10_14_231500_…`) — separate Analytics app assumed.
2. Media route `permissionUrl: media` vs controller OR-permissions; always shown in footer.
3. Push notification child routes use singular `push-notification` vs seeded `push-notifications`.
4. Catalog items often gated as `settings`.

---

## 5. Audit conclusion

The admin panel is already a **broad ecommerce + Meta marketing ops console**, not a greenfield. Highest ROI is **extending Campaign Hub / Intelligence / reporting**, not rebuilding CRUD.

See `ADMIN-PANEL-FEATURE-GAP-ANALYSIS.md` for classification and priorities.
