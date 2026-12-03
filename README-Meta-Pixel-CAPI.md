# Meta Pixel + Conversions API (CAPI) — Complete Logic

Deep documentation of how Shopperzz tracks Meta (Facebook) Pixel events on the browser and server.

---

## 1. Overview

Shopperzz uses a **redundant dual-path** setup:

| Path | What it is | Survives ad blockers? |
|------|------------|------------------------|
| **Browser Pixel** | `fbq('track', …)` via `fbevents.js` | No (often blocked) |
| **Conversions API (CAPI)** | Server → Graph API `/{pixel_id}/events` | Yes (server-to-server) |

Both paths share the same **`event_id`** so Meta can **deduplicate** and count one conversion, not two.

```
┌─────────────┐     fbq track      ┌──────────────────┐
│  Storefront │ ─────────────────► │ Meta Pixel (web) │
│  (browser)  │                    └──────────────────┘
│             │     POST /api/frontend/capi/event
│             │ ─────────────────► ┌──────────────────┐
└─────────────┘                    │ FbCapiController │
                                   └────────┬─────────┘
┌─────────────┐  afterResponse()            │
│ Order create│  sendPurchaseEvent()        ▼
│ (Laravel)   │ ─────────────────► ┌──────────────────┐
└─────────────┘                    │  FbCapiService   │
                                   └────────┬─────────┘
                                            ▼
                                   ┌──────────────────┐
                                   │ SendFbCapiEvent  │
                                   │ Graph API v19.0  │
                                   └──────────────────┘
```

---

## 2. Settings (Admin)

**UI:** Admin → Settings → Facebook Pixel & CAPI  
**Component:** `resources/js/components/admin/settings/FacebookCapi/FacebookCapiComponent.vue`  
**Storage:** Settings group `site` (DB)

| Key | Purpose |
|-----|---------|
| `site_facebook_pixel_id` | Pixel ID (e.g. `1963964228322855`) — required for browser + CAPI |
| `site_facebook_capi_token` | System user / CAPI access token |
| `site_facebook_capi_status` | `ENABLE` / `DISABLE` — **if disabled, CAPI jobs no-op** |
| `site_facebook_capi_test_code` | Optional Test Events code (Events Manager) |
| `site_default_currency` | Used for `currency` (fallback `PKR`) |

**Critical gate in job:**

```php
// app/Jobs/SendFbCapiEvent.php
if ($status != ENABLE || empty($pixelId) || empty($token)) {
    return; // silent — no CAPI sent
}
```

Browser Pixel can still fire with only Pixel ID. CAPI needs **all three**: ID + token + Enable.

---

## 3. File map

### Browser

| File | Role |
|------|------|
| `resources/views/master.blade.php` | Early `<head>` bootstrap: `fbq` init + first PageView (storefront only) |
| `resources/js/services/pixelService.js` | All browser tracks + client→CAPI POST |
| `resources/js/router/storefrontRouter.js` | SPA `afterEach` → `trackPageView()` + logged-in advanced matching |
| `resources/js/components/frontend/product/ProductDetailsComponent.vue` | `ViewContent` |
| `resources/js/store/modules/frontend/frontendCart.js` | `AddToCart` |
| `resources/js/components/frontend/checkout/checkout/CheckoutComponent.vue` | `InitiateCheckout`, COD/Swich `Purchase`, `fbp`/`fbc` on order |
| `resources/js/components/frontend/account/orderDetails/OrderDetailsComponent.vue` | `Purchase` when `?status=success` |

### Server

| File | Role |
|------|------|
| `routes/api.php` | `POST /api/frontend/capi/event` |
| `app/Http/Controllers/Frontend/FbCapiController.php` | Accepts browser CAPI mirror |
| `app/Services/FbCapiService.php` | Hash PII, build payload, `sendPurchaseEvent()` |
| `app/Jobs/SendFbCapiEvent.php` | HTTP POST to Graph API |
| `app/Services/FrontendOrderService.php` | Web order → server Purchase (`action_source=website`) |
| `app/Services/OrderService.php` | POS Purchase (`physical_store`), WhatsApp Purchase (`chat`) |

### Related (not Pixel JS)

| File | Role |
|------|------|
| `app/Services/MarketingCampaignService.php` | Ads API uses same Pixel ID for OFFSITE_CONVERSIONS |
| `app/Services/MetaCatalogSyncService.php` | Catalog product IDs align with `content_ids` (product DB id as string) |

---

## 4. Browser bootstrap (page load)

### 4.1 Where Pixel ID is injected

In `master.blade.php`:

1. **`<head>` (storefront only)** — if Pixel ID set and path is not `/admin/*`:
   - Sets `window.FACEBOOK_PIXEL_ID` / `FACEBOOK_PIXEL_CURRENCY`
   - Loads `https://connect.facebook.net/en_US/fbevents.js`
   - `fbq('init', pixelId)`
   - Queues first `PageView` with `eventID = pv_boot_{timestamp}`
   - Sets `__FB_PIXEL_BOOTED__`, `__FB_PIXEL_BOOT_EVENT_ID__`, `__FB_PIXEL_PV_SENT__`
   - `noscript` image fallback
   - 2s fallback PageView if SPA never marks `__FB_PIXEL_SPA_READY__`

2. **Near `</body>`** — re-asserts ID/currency if head skipped (safe `||=`).

Admin / exception pages **do not** load the storefront Pixel bootstrap.

### 4.2 SPA PageView

`storefrontRouter.js` → `router.afterEach`:

1. If logged in → `pixelService.setUserData({ email, phone, first_name, last_name, user_id })`
2. `pixelService.trackPageView()`

`trackPageView()`:

- Always fires **browser** `fbq('track', 'PageView')` on every route (needed for Meta Ads Data Advisor on SPA pages).
- First settle: browser uses `{bootId}_spa`; CAPI uses boot `event_id` for dedupe with head.
- Later navigations: unique `pv_{time}_{pathname}` for both browser + CAPI.

---

## 5. `pixelService` API

**File:** `resources/js/services/pixelService.js`

### Helpers

| Helper | Purpose |
|--------|---------|
| `makeEventId(name, seed)` | Stable-ish event id (max 100 chars) |
| `getCookie` / `setCookie` | Read/write `_fbp` / `_fbc` |
| `ensureFbcFromUrl()` | If URL has `fbclid`, write `_fbc = fb.1.{ts}.{fbclid}` |
| `readClickIds()` | `{ fbp, fbc }` for CAPI |
| `readAdvancedMatching()` | From `window.__PIXEL_USER__` → `em/ph/fn/ln/external_id` |
| `toContentIds(items)` | Product ids as **strings** |
| `parseMoney(value)` | Strip currency symbols / commas |

### Methods

| Method | Meta event | When |
|--------|------------|------|
| `init()` | — | Loads `fbq` if head didn’t; no PageView here |
| `setUserData(obj)` | — | Merges into `__PIXEL_USER__` |
| `track(name, props, {eventID})` | Any | `fbq` + `sendCapiEvent` with same id |
| `sendCapiEvent(...)` | — | `POST frontend/capi/event` with user_data + fbp/fbc |
| `trackPageView()` | PageView | Every SPA route |
| `trackViewContent(product)` | ViewContent | Product detail (immediate) |
| `trackAddToCart(product, qty)` | AddToCart | Cart add |
| `trackInitiateCheckout(items, total)` | InitiateCheckout | Checkout mount |
| `trackPurchase(order)` | Purchase | COD / Swich paid / success page |

### Purchase payload (browser)

Reads line items from (in order):

1. `order.order_products`
2. `order.products`
3. `order.order_items` (legacy / wrong shape — only if array)

Value from: `order.total` → `total_amount_price` → `total_currency_price` (parsed).

```text
eventID = purchase_{order_serial_no}
custom_data:
  content_ids[], content_type=product, value, currency,
  transaction_id, order_id, num_items, contents[]
```

---

## 6. Standard event funnel

```
PageView
   └─ every storefront URL (head + SPA)

ViewContent
   └─ product detail page (ProductDetailsComponent)

AddToCart
   └─ frontendCart add action

InitiateCheckout
   └─ CheckoutComponent mounted

Purchase
   ├─ Browser: COD confirm / Swich paid / order details ?status=success
   └─ Server: order create (web / POS / WhatsApp)
```

### Call sites (detail)

| Event | Call site | Notes |
|-------|-----------|-------|
| PageView | `master.blade.php` + `storefrontRouter.afterEach` | Head + SPA |
| ViewContent | `ProductDetailsComponent.scheduleDeferredDetailWork` | Fired **immediately** (not idle-delayed) |
| AddToCart | `frontendCart.js` | On add |
| InitiateCheckout | `CheckoutComponent.scheduleCheckoutAnalytics` | Immediate on mount |
| Purchase (browser) | COD path + Swich `onSwichPaid` + `OrderDetailsComponent` if `?status=success` | Same `purchase_{serial}` |
| Purchase (server web) | `FrontendOrderService::myOrderStore` afterResponse | Passes `fbp`/`fbc` from cookie/body |
| Purchase (server POS) | `OrderService::posOrderStore` | `action_source=physical_store` |
| Purchase (server WA) | `OrderService::whatsappOrderStore` | `action_source=chat` |

---

## 7. Conversions API (server) deep dive

### 7.1 Browser → CAPI mirror

Every `pixelService.track()` also POSTs:

```http
POST /api/frontend/capi/event
{
  "event_name": "ViewContent",
  "custom_data": { ... },
  "event_id": "vc_123",
  "user_data": { email, phone, ..., fbp, fbc },
  "event_source_url": "https://...",
  "fbp": "...",
  "fbc": "..."
}
```

`FbCapiController`:

- Merges Sanctum user PII if logged in
- Merges `user_data` from body
- Resolves `fbp`/`fbc` from body → user_data → cookies
- Calls `FbCapiService::dispatchEvent(...)` with `action_source=website` (default)

### 7.2 PII hashing

`FbCapiService::hashData()` → SHA-256 of trimmed lowercase string.

| Field sent hashed | Meta key |
|-------------------|----------|
| email | `em` |
| phone (digits only) | `ph` |
| first_name | `fn` |
| last_name | `ln` |
| city / state / country | `ct` / `st` / `country` |
| user_id | `external_id` |

**Not hashed:** `fbp`, `fbc`, `client_ip_address`, `client_user_agent`.

### 7.3 Graph payload (`SendFbCapiEvent`)

```json
{
  "data": [{
    "event_name": "Purchase",
    "event_time": 1710000000,
    "action_source": "website",
    "event_id": "purchase_030326123",
    "event_source_url": "https://yoursite.com/",
    "user_data": { "em": "...", "ph": "...", "fbp": "...", "client_ip_address": "...", "client_user_agent": "..." },
    "custom_data": { "value": 4999, "currency": "PKR", "content_ids": ["12"], "content_type": "product", ... }
  }],
  "test_event_code": "TEST12345"   // only if setting set
}
```

Endpoint:

```text
POST https://graph.facebook.com/v19.0/{pixelId}/events?access_token={token}
```

Failures → `Log::error('FB CAPI Error', …)`.

### 7.4 Server Purchase (`sendPurchaseEvent`)

Loads: `user`, `orderProducts`, `shippingAddress`.

Builds:

- User / shipping PII
- `content_ids` from **`$order->orderProducts`** (product_id as string)
- `contents[]` with qty + item_price
- `value` = `(float) $order->total`
- `event_id` = `purchase_{order_serial_no}`
- `action_source` = `website` | `physical_store` | `chat`

Web path also forwards click ids captured at checkout:

```php
$clickIds = [
  'fbp' => $request->cookie('_fbp') ?: $request->input('fbp'),
  'fbc' => $request->cookie('_fbc') ?: $request->input('fbc'),
];
```

Checkout form includes `fbp` / `fbc` from `pixelService.getClickIds()`.

---

## 8. Deduplication rules

Meta dedupes when **same `event_name` + same `event_id`** arrive from Pixel and CAPI (within ~48h).

| Event | Browser event_id | CAPI event_id |
|-------|------------------|---------------|
| PageView (first load) | `pv_boot_*_spa` (browser) / head `pv_boot_*` | `pv_boot_*` |
| PageView (SPA nav) | `pv_{ts}_{path}` | same |
| ViewContent | `vc_{productId}` | same |
| AddToCart | `atc_{id}_{ts}` | same |
| InitiateCheckout | `ic_{ts}` | same |
| Purchase | `purchase_{serial}` | `purchase_{serial}` |

Purchase may be sent **multiple times** (COD confirm + success page + server). Same `event_id` → Meta keeps one.

---

## 9. Click IDs & attribution (`_fbp` / `_fbc`)

| Cookie | Source | Use |
|--------|--------|-----|
| `_fbp` | Set by Meta Pixel JS | Browser fingerprint for matching |
| `_fbc` | From `fbclid` query or Meta | Paid-click attribution |

`ensureFbcFromUrl()` runs on every `track` / PageView so ad landing URLs keep click id for CAPI even if Pixel is partially blocked later.

Without `_fbp`/`_fbc` + weak PII → **low Event Match Quality** → Events Manager may show events but **Ads Manager under-attributes** conversions.

---

## 10. Why Ads Manager count ≠ store orders

This is expected and compounded by tech gaps:

1. **Ads Manager = ad-attributed only**  
   Organic, direct, WhatsApp-only, walk-in (unless linked) usually **do not** appear as campaign Purchases.

2. **Attribution window**  
   Default often 7-day click / 1-day view. Outside window → not counted for that campaign.

3. **Browser miss**  
   Ad blockers, iOS ITP, user leaves before success page → Pixel Purchase lost. CAPI recovers **only if enabled**.

4. **Channel coverage**  
   - Web: browser + server Purchase  
   - POS / WhatsApp: server CAPI only (`physical_store` / `chat`) — helps Events Manager / business; **website ad campaigns** may still not attribute them the same way  

5. **Historical bugs (fixed in recent commits)**  
   - Purchase used wrong fields → `value: 0`, empty `content_ids`  
   - Server used non-existent `orderItems` relation  
   - No `_fbp`/`_fbc`  
   - Late / skipped PageView on SPA  

**Correct comparison:**

| Place | What it means |
|-------|----------------|
| Admin order list | All orders (all channels) |
| Events Manager → Purchase | Events Meta **received** (Browser and/or Server) |
| Ads Manager → Purchases | Subset **attributed to ads** |

---

## 11. Testing checklist

1. Admin → Facebook CAPI: Pixel ID + Token + **Status = Enable**.
2. Deploy + `php artisan optimize:clear`.
3. Hard refresh storefront (`Ctrl+Shift+R`); clear PWA cache if needed.
4. **Meta Ads Data Advisor / Pixel Helper**
   - Homepage → PageView  
   - Product → ViewContent  
   - Add to cart → AddToCart  
   - Checkout → InitiateCheckout  
5. **Events Manager → Test Events**
   - Each event should show **Browser** and **Server** when CAPI is on.  
   - Purchase after test order: same `event_id` `purchase_…`.
6. Optional: set `site_facebook_capi_test_code` to your Test Events code.
7. Check `storage/logs/laravel.log` for `FB CAPI Error` / `FB CAPI Exception`.

---

## 12. Known limitations / ops notes

- **No consent / CMP gate** — Pixel + CAPI fire without cookie banner integration.
- **Advanced matching on `init`** only uses `__PIXEL_USER__` at first `init`; later `setUserData` is used for CAPI body, not a second `fbq('init')`.
- **Queue:** `SendFbCapiEvent` implements `ShouldQueue`. With `QUEUE_CONNECTION=sync` it runs inline; with Redis/database queue, workers must be running or CAPI delays/fails.
- **Analytics HTML snippets** (HEAD/BODY/FOOTER) can inject a **second** Pixel → double counting / Helper confusion. Prefer one Pixel via settings + `pixelService`.
- **Catalog alignment:** `content_ids` = product primary key as string — must match Meta Catalog retailer id (see `MetaCatalogSyncService`).
- **Payment redirect** (`/payment/{slug}/pay/{id}`): full browser leave; rely on **server Purchase** at order create + success return with `?status=success` when available.

---

## 13. Quick mental model

```text
Pixel ID empty?          → nothing fires
CAPI Status off/token?   → browser only (fragile)
Same event_id both ways? → Meta dedupes (good)
fbp/fbc + email/phone?   → better EMQ + Ads attribution
Store orders vs Ads Mgr? → Ads Mgr is attributed subset, not full store count
```

---

## 14. Changelog context (logic evolution)

| Area | Before | After (current) |
|------|--------|-----------------|
| Pixel load | Late Vue-only | Early `<head>` + SPA |
| PageView SPA | Often skipped / Helper miss | Every route + head + fallback |
| Purchase fields | `order_items` / `total` mismatch | `order_products` + `total_amount_price` |
| Server Purchase | Wrong `orderItems` relation | `orderProducts` |
| Click IDs | None | `_fbp` / `_fbc` / `fbclid` |
| POS / WhatsApp | No CAPI | CAPI with `physical_store` / `chat` |
| Swich paid | Wait for success page | Purchase fired on paid |

---

*Generated from the Shopperzz codebase. Primary sources: `pixelService.js`, `master.blade.php`, `FbCapiService.php`, `SendFbCapiEvent.php`, `FrontendOrderService.php`, `OrderService.php`, checkout/product components.*
