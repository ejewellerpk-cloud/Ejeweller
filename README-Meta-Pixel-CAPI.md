# Meta Pixel + Conversions API (CAPI) — Production Logic

Authoritative documentation of the **implemented** Shopperzz / Ejeweller.pk Meta tracking stack (after 2026-12 audit fixes).

---

## 1. Architecture

| Layer | Responsibility |
|-------|----------------|
| **Browser Pixel** | `fbq` init in `<head>`, SPA events via `pixelService.js` |
| **CAPI (server)** | Graph API `v19.0/{pixelId}/events` via `SendFbCapiEvent` |
| **Purchase outbox** | Table `meta_capi_events` — idempotent Purchase delivery |

```
Storefront head → fbq init + ONE PageView (eventID = __FB_PIXEL_BOOT_EVENT_ID__)
SPA afterEach   → trackPageView (first: CAPI only same ID; later: fbq+CAPI new ID)
Other events    → fbq + POST /api/frontend/capi/event (except Purchase)
Purchase        → fbq browser + server outbox only (public CAPI ignores Purchase)
```

**Dedup key:** `event_name` + `event_id` (browser `eventID` === server `event_id`).

---

## 2. Admin settings

| Setting | Required for |
|---------|----------------|
| `site_facebook_pixel_id` | Browser + CAPI |
| `site_facebook_capi_token` | CAPI only |
| `site_facebook_capi_status` = Enable | CAPI only |
| `site_facebook_capi_test_code` | Optional Test Events |
| Currency from `site_default_currency` | Event `currency` — mapped to ISO-4217 (`Rs` → `PKR`) for Pixel + CAPI |

If CAPI disabled/missing token → job no-ops; Pixel can still fire.

---

## 3. Canonical event IDs

| Event | event_id rule |
|-------|----------------|
| **Purchase** | `purchase_{order_serial_no}` — browser + server identical |
| **PageView (first load)** | `pv_boot_{ts}_{rand}` from head; SPA first settle mirrors **same** ID to CAPI only |
| **PageView (SPA nav)** | `pv_{ts}_{pathname}` — browser + CAPI |
| **ViewContent** | `vc_{productId}_{ts}` — unique per page lifecycle |
| **AddToCart** | `atc_{productId}_{ts}` |
| **InitiateCheckout** | `ic_{cartFingerprint}_{ts}` — remount suppressed 60s via sessionStorage |

---

## 4. Purchase triggers (authoritative server)

| Channel | When server Purchase fires | action_source |
|---------|----------------------------|---------------|
| Web **COD** | After order create (`FrontendOrderService`) | `website` |
| Web **online / Swich** | After **first** `PaymentService::payment` → PAID | `website` |
| Admin mark paid | `OrderService::changePaymentStatus` UNPAID→PAID | `website` |
| **POS** | After POS order create (already PAID) | `physical_store` |
| **WhatsApp** | After WA order create | `chat` |

**Not fired:** unpaid online order create; failed/cancelled payments; browser refresh (sessionStorage + outbox).

Browser still fires `fbq('track','Purchase')` once per order per tab with the same `event_id`. Public `POST /capi/event` **does not** accept Purchase payloads (returns 202 `purchase_server_only`).

### Outbox (`meta_capi_events`)

- Unique `(event_name, event_id)`
- Statuses: `pending` → `processing` → `delivered` | `failed`
- Delivered only after Meta HTTP success
- Retries: job `$tries=5`, backoff 30/60/120/300s; permanent 400/401/403 → failed without endless retry
- Click ids stored on order: `meta_fbp`, `meta_fbc` at checkout for later paid Purchase

---

## 5. Standard payloads

### Purchase custom_data

- `value` = `(float) orders.total` (DB authoritative)
- `currency` = site default currency code
- `content_type` = `product`
- `content_ids` = string product IDs from `orderProducts` (matches Meta Catalog `retailer_id` = `(string) product.id`)
- `contents[]` = `{ id, quantity, item_price }`
- `num_items`, `order_id` = serial

### User data (CAPI)

Hashed (SHA-256 after normalize): `em`, `ph`, `fn`, `ln`, `ct`, `st`, `zp`, `country`, `external_id`  
Not hashed: `fbp`, `fbc`, `client_ip_address`, `client_user_agent`  
Phone: Pakistan-friendly → `92…` digits before hash.

---

## 6. fbp / fbc

- `_fbp` read from cookie (Meta JS sets it)
- `_fbc` from cookie or built from `fbclid` as `fb.1.{ts}.{fbclid}`
- Sent on CAPI mirrors + persisted on order at checkout
- Never invent fake `_fbp`

---

## 7. Queue / hosting

- Job: `App\Jobs\SendFbCapiEvent` (`ShouldQueue`)
- Typical cPanel: `QUEUE_CONNECTION=sync` → **inline** via `dispatchCapiJob` / `runPurchaseReliably`
- **Do not** use `dispatch()->afterResponse()` for CAPI — FastCGI often never runs terminating callbacks, which causes Pixel Purchase with no CAPI mirror (Meta “event coverage” diagnostic)
- If Redis/database queue: workers must run or events stall as `pending`
- Check failed: `meta_capi_events.status=failed`, `last_error` (no tokens/PII in logs)
- HTTP timeout 12s / connect 5s

---

## 8. Dual Pixel warning

Storefront Pixel is bootstrapped only from settings in `master.blade.php`.  
Admin **Analytics** HEAD/BODY/FOOTER HTML can inject a **second** Pixel. That causes Helper confusion / double counting. Prefer a single Pixel via Facebook CAPI settings; treat custom HTML as a diagnostic risk.

Admin routes never load storefront Pixel bootstrap.

---

## 9. Consent

No CMP/consent gate is wired. Limitation: Pixel + CAPI fire without a consent banner integration. Do not invent consent; add CMP later if legally required.

---

## 10. Public CAPI endpoint

`POST /api/frontend/capi/event` — throttle `60/min`  
Allowlist: PageView, ViewContent, AddToCart, InitiateCheckout, Search, AddToWishlist, Lead, CompleteRegistration, Contact  
Purchase → ignored (server outbox only)

---

## 11. Deploy (cPanel)

Locally (dev machine with Node):

```bash
npm run build
git add -A && git commit && git push origin main
```

Server:

```bash
cd public_html
git pull origin main
php artisan migrate --force
php artisan optimize:clear
# If QUEUE_CONNECTION is not sync:
# php artisan queue:restart
```

---

## 12. Manual Meta verification checklist

1. CAPI Status = Enable + token set  
2. Hard refresh storefront  
3. Helper / Ads Data Advisor: PageView on home; ViewContent on product; AddToCart; InitiateCheckout  
4. Events Manager → Test Events: Browser + Server for non-Purchase; Purchase Server after COD or paid online  
5. Confirm Purchase `event_id` = `purchase_{serial}` and value/currency/content_ids  
6. Refresh success page → no new Purchase id  
7. Unpaid Swich abandon → no Purchase until paid  

---

## 13. File map (current)

| File | Role |
|------|------|
| `resources/views/master.blade.php` | Head Pixel init + single boot PageView |
| `resources/js/services/pixelService.js` | Browser tracks + CAPI mirror |
| `resources/js/router/storefrontRouter.js` | SPA PageView |
| `app/Services/FbCapiService.php` | Hashing, Purchase outbox, dispatch |
| `app/Jobs/SendFbCapiEvent.php` | Graph POST + retries |
| `app/Models/MetaCapiEvent.php` | Outbox model |
| `app/Http/Controllers/Frontend/FbCapiController.php` | Public mirror (no Purchase) |
| `app/Services/FrontendOrderService.php` | COD Purchase + store fbp/fbc |
| `app/Services/PaymentService.php` | Paid online Purchase |
| `app/Services/OrderService.php` | POS / WhatsApp / admin paid |

---

## 14. Ads clicks vs Pixel/CAPI PageView (expected gap)

**Ads Manager “Clicks / Link clicks” ≠ Events Manager PageView.**

| Metric | Who counts it | When |
|--------|----------------|------|
| Link clicks | Meta (on the ad) | User taps the ad |
| Landing page views / Pixel PageView | Pixel + CAPI on your site | Page actually loads **and** tracking fires |

Common reasons clicks > site events (often 40–70% match is normal):

1. Bounce before page/JS finishes (especially mobile in-app browser)
2. Ad blockers / iOS privacy blocking `fbevents.js` (first-party CAPI still helps)
3. Accidental taps / multiple destinations on one ad
4. Instant Experience / on-Meta destinations that never hit your URL

**Shopperzz mitigation (2026-12):** paid landings with `fbclid` load `fbevents.js` immediately; head also fires first-party CAPI `PageView` with the same boot `event_id` so short sessions are not lost waiting for Vue/LCP defer.

Compare in Ads Manager: **Link clicks** vs **Landing page views** (and LPV rate), not clicks vs raw Events Manager totals alone.

## 15. Known limitations

- Ads Manager Purchases ≠ all store orders (attribution windows / organic / POS / chat)
- No CMP
- Custom Analytics HTML may inject a second Pixel
- Automated PHPUnit not run in environments without `php` CLI — run on server/CI
- Graph API version pinned to **v19.0** (compatible; do not bump blindly)

*This README describes implemented code, not aspirational behavior.*
