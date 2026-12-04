# Clicking, Navigation & Routing Functional Audit — Ejeweller.pk

**Date:** 2026-04-24  
**Scope:** Storefront (Vue 3 + Vue Router + Laravel) and Admin SPA routing/click reliability  
**Out of scope:** Lighthouse / performance work  

---

## 1. Executive summary

A full static audit of Vue Router definitions, named navigations, form button types, and overlay hit-testing was completed, plus live storefront smoke tests on https://ejeweller.pk/.

**Verdict: PARTIAL**

Critical navigation and product-card flows work on production. Several confirmed routing/click bugs were fixed in code (see §6). Full ecommerce checkout/payment and admin UI journeys were **not** end-to-end executed against a safe payment sandbox in this run, so the verdict cannot be PASS.

---

## 2. Inspection coverage

| Area | Count / notes |
|------|----------------|
| Pages / route modules inspected | Storefront + Admin Vue routers; 41 router module files |
| Vue named routes | **203** named routes |
| Laravel `routes/api.php` route registrations | **682** |
| Laravel `routes/web.php` route registrations | **29** |
| Named navigations vs route table | **0** missing `name:` targets in components (static scan) |
| Self-redirect parent admin routes remaining | **0** after fix |
| Live storefront smoke | Homepage, listing, PDP, category query, FAQ, wishlist→login |

---

## 3. Confirmed bugs found

| ID | Severity | Feature | Root cause |
|----|----------|---------|------------|
| C1 | P0 | Reset password redirect | Success handler pushed checkout/home then **always** pushed home again |
| C2 | P0 | Admin Damages / Return Orders / Reviews | Parent `redirect` pointed at **self** instead of `.list` |
| C3 | P1 | Damages create route name | Named `admin.return.create` (copy-paste) |
| C4 | P1 | POS Reset | `<button>` inside form without `type="button"` → submit+reset |
| C5 | P1 | Datepicker AM/PM | Same missing `type="button"` in coupon/purchase/damage/return forms |
| C6 | P2 | Auth-required storefront routes | Guard sent to login **without** `redirect` query |
| C7 | P0* | Product tap/swipe races | Prior session — swipe opened PDP / dead taps (*fixed earlier `e6cfddad`) |
| C8 | P0* | Closed mobile search overlay | `fixed inset-0` + `scale-y-0` stole taps (*fixed earlier `04122936`) |

\*Already fixed in earlier commits this session; verified search now has `pointer-events-none` on live HTML.

---

## 4. Bugs fixed (this commit set)

| ID | Fix |
|----|-----|
| C1 | Removed unconditional home push; use `this.$router` only |
| C2 | Redirects → `admin.damage.list`, `admin.return-order.list`, `admin.review.list` |
| C3 | Rename → `admin.damage.create` |
| C4 | POS Reset `type="button"` |
| C5 | AM/PM toggles `type="button"` |
| C6 | Login guard passes `query.redirect`; Login SPA-pushes storefront destinations |

---

## 5. Bugs still unresolved / not verified

| Item | Status |
|------|--------|
| Place Order single-submit under real payment gateway | NOT VERIFIED (no safe live order) |
| Full admin sidebar click matrix (every CRUD) | NOT VERIFIED (auth-gated; code/route scan only) |
| Coupon apply/remove on live cart | NOT VERIFIED |
| Guest vs logged-in checkout address CRUD | NOT VERIFIED |
| Return/refund customer flows | NOT VERIFIED |
| Playwright/Cypress suite | **Not present** in project — no automated E2E runner installed |

---

## 6. Frontend navigation results

| Feature | Test | Result | Evidence |
|---------|------|--------|----------|
| Homepage navigation | Logo click → `/` | PASS | Live CDP: pathname `/` |
| Product listing | Direct `/product` loads | PASS | Live URL + 5 `.product-card` |
| Product listing | Product card click → PDP | PASS | Live navigated to `/product/6pcs-trendy-drip-oil-…` |
| Category navigation | Category → listing query | PASS | Live `/product?category=women-rings` |
| Footer | FAQ link | PASS | Live `/page/faq` |
| Wishlist (guest) | Opens login | PASS | Live `/login` (redirect query needs deploy of C6) |
| Mobile search overlay | Closed does not steal taps | PASS | Live computed `pointer-events: none` on `#search` |
| Boot chrome | Hidden after ready | PASS | Live `#boot-chrome` display `none` |
| Reset password post-success | Cart → checkout | FIXED | Code: removed double `push` home |
| Auth return URL | Wishlist → login → back | FIXED | Code: `redirect` query + SPA push |

---

## 7. Backend route verification

| Check | Result | Notes |
|-------|--------|-------|
| SPA catch-all vs API prefix | PASS (static) | Storefront/admin Vue history; APIs under `/api` |
| Frontend/backend named Vue routes consistency | PASS | 0 missing named navigations |
| Admin parent self-redirects | FIXED | Damage / return-order / review |
| Destructive admin actions CSRF | NOT RE-AUDITED | Laravel defaults assumed intact; not bypassed |

---

## 8. Ecommerce journey test results

| Journey | Result | Evidence |
|---------|--------|----------|
| Home → listing → PDP | PASS | Live browser |
| PDP Add to Cart / Buy Now buttons present | PASS (presence) | Buttons visible; cart mutation not asserted |
| Cart quantity / remove | NOT VERIFIED | — |
| Checkout place order | NOT VERIFIED | No real/mock payment run |
| Search submit | PARTIAL | Search UI present; full results journey not asserted |

---

## 9. Admin navigation test results

| Feature | Test | Result | Evidence |
|---------|------|--------|----------|
| Admin route modules load | PASS (static) | Router modules registered |
| Damages parent redirect | FIXED | Was self-redirect |
| Return Orders parent redirect | FIXED | Was self-redirect |
| Reviews parent redirect | FIXED | Was self-redirect |
| Damages create named route | FIXED | Was `admin.return.create` |
| POS filter Reset | FIXED | Accidental form submit |
| Sidebar every item live click | NOT VERIFIED | Requires admin session |

---

## 10. Mobile interaction test results

| Feature | Result | Evidence |
|---------|--------|----------|
| Bottom nav Shop / Home / Categories / Login | PASS (smoke) | Live refs + navigation |
| Product card tap → PDP | PASS | Live click product id 40 |
| Closed search / cart canvases | PASS / FIXED | pointer-events gating |
| Touch swipe vs tap classifier | FIXED earlier | Unit checks 12/12 on `productCardTouch.js` |

---

## 11. Automated test results

| Suite | Result |
|-------|--------|
| Playwright / Cypress | **Not in repo** — not run |
| PHPUnit ecommerce click suite | **Not found** for this scope |
| Custom `scripts/audit-route-names.mjs` | PASS — 203 routes, 0 missing names, 0 self-redirects |
| `productCardTouch` intent unit checks | PASS — 12/12 |

---

## 12. Files changed (this audit fix set)

- `resources/js/components/frontend/auth/ResetPasswordComponent.vue`
- `resources/js/components/frontend/auth/LoginComponent.vue`
- `resources/js/router/storefrontRouter.js`
- `resources/js/router/modules/damageRoutes.js`
- `resources/js/router/modules/returnOrderRoutes.js`
- `resources/js/router/modules/reviewRoutes.js`
- `resources/js/components/admin/pos/PosComponent.vue`
- `resources/js/components/admin/coupons/CouponCreateComponent.vue`
- `resources/js/components/admin/purchase/PurchasePaymentCreateComponent.vue`
- `resources/js/components/admin/damages/DamageCreateAndEditComponent.vue`
- `resources/js/components/admin/returnOrders/ReturnOrderCreateAndEditComponent.vue`
- `scripts/audit-route-names.mjs` (static verifier)
- `docs/CLICKING-ROUTING-FUNCTIONAL-AUDIT.md` (this file)
- `public/build/*` (Vite production build)

Related earlier fixes in the same workstream: `e6cfddad` (product tap/swipe), `04122936` (overlay pointer-events).

---

## 13. Remaining manual tests

1. Admin login → every sidebar item opens list without blank/loop.  
2. Damages → Create via named route / UI button.  
3. Guest add-to-cart → checkout → address → shipping (no Place Order).  
4. Logged-in wishlist deep-link: `/wishlist` → login → return to wishlist after deploy.  
5. Coupon apply/remove and cart line qty ± / remove.  
6. PDP variation required validation + Buy Now.  
7. Reset password with items in cart → lands on checkout, not home.

---

## 14. Final functional assessment

**PARTIAL**

- Storefront core click paths (home, categories, listing, PDP, footer, guest wishlist→login) verified live.  
- Confirmed routing/form-click bugs fixed in source.  
- Checkout payment completion, full admin CRUD matrix, and automated E2E suite remain outstanding → cannot claim PASS / 100% functionality.
