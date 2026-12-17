# PUSH NOTIFICATION COMPLETE DEEP AUDIT

**Project:** Shopperzz / eJeweller (`d:\Data\Ecommerce\React Shoperz\shopperzz`)  
**Stack:** Laravel (API) + Vue 3 (admin/storefront) + Firebase Cloud Messaging HTTP v1  
**Audit date:** 2026-12-18  
**Method:** Static code analysis of the full repository. **No application code was modified.** **No live FCM test sends were performed.** Runtime claims below are inferred from code paths only.

**Important architecture correction vs. common Firebase tutorials:**  
This project does **not** store FCM tokens in Firebase Realtime Database (`users/{uid}/fcmTokens/`). Tokens live in **MySQL** table `user_fcm_tokens` (plus legacy `users.web_token` / `users.device_token`). There is **no** Firebase Admin SDK / kreait package; the server calls FCM HTTP v1 with Guzzle + Google service-account OAuth.

---

## 1. Executive summary

The push system is a **partially mature DigiMap-aligned web FCM design**: data-only web payloads, dedicated messaging service worker, structured multi-device token table, and honest server-side language that FCM “accepted” ≠ tray displayed.

Despite that, reliability is undermined by several **high-impact failure modes**:

1. **CRITICAL security:** The Firebase **service-account private key JSON** is uploaded to the **public media disk** and is likely downloadable via a guessable `/storage/.../service-account-file.json` URL.
2. **CRITICAL regeneration hazard:** Saving Notification settings via `AppLibrary::fcmDataBind()` **overwrites** the working DigiMap `firebase-messaging-sw.js` with a **legacy** template that only reads `payload.notification.*` — which the backend **no longer sends** for web. Background display can go silent after an admin settings save.
3. **HIGH storefront gap:** Customers who log in via SPA (`$router.push`, no full reload) **never start FCM** until they reload the page — no token, no permission banner.
4. **HIGH wrong-recipient risk:** `updateOrCreate` moves a token to a new user but **does not clear the previous user’s legacy** `web_token`/`device_token`, so order pushes can still target the old account’s legacy column and reach the shared device.
5. **HIGH operational risk:** FCM sends run **synchronously, one HTTP call per token, 12s timeout**, on checkout / status change / cron paths — slow requests, no queue, no retry for transient FCM errors.

**Verdict:** Token registration and background display can work when permission is granted, the DigiMap SW is intact, and the user is already logged in at page load. The system is **not** currently reliable end-to-end for SPA auth flows, shared devices, settings regeneration, credential exposure, or scale.

---

## 2. Complete notification architecture

```
┌──────────────────────────────────────────────────────────────────────────┐
│ BROWSER (Vue SPA)                                                        │
│  FrontendNavBar / BackendNavbar                                          │
│    → syncWebFcmToken (fcmClient.js)                                      │
│       → Notification.permission                                          │
│       → register /firebase-messaging-sw.js?config…                       │
│         scope: /firebase-cloud-messaging-push-scope                      │
│       → getToken(vapidKey, serviceWorkerRegistration)  [firebase ^10]    │
│       → POST /api/frontend/device-token/web  (Sanctum)                   │
│    → onMessage → showPushTray (SW showNotification) + toast              │
│  PWA: /serviceworker.js (root scope) also has onBackgroundMessage        │
└───────────────────────────────┬──────────────────────────────────────────┘
                                │ MySQL write
                                ▼
┌──────────────────────────────────────────────────────────────────────────┐
│ LARAVEL                                                                  │
│  user_fcm_tokens (+ users.web_token / device_token legacy)               │
│  Triggers: order events, PostEx tracking, admin promotion/test           │
│  FirebaseService::sendNotification → FCM HTTP v1 (per token)             │
│  OAuth from Spatie media service-account JSON (public disk)              │
└───────────────────────────────┬──────────────────────────────────────────┘
                                │ FCM accepted (≠ displayed)
                                ▼
┌──────────────────────────────────────────────────────────────────────────┐
│ DEVICE                                                                   │
│  Visible tab  → page onMessage → tray                                    │
│  Hidden/closed → messaging SW onBackgroundMessage → showNotification     │
│  Click → notificationclick → focus/open url (usually site root)          │
└──────────────────────────────────────────────────────────────────────────┘
```

**Firebase products used:** Cloud Messaging (web + Android notification block).  
**Not used for tokens:** Firebase Auth client for token ownership, Realtime Database, Firestore, Topics (topicName is only a data string).

---

## 3. All relevant file paths

### Core client
| Path | Role |
|------|------|
| `resources/js/services/fcmClient.js` | Permission, SW register, getToken, save token, foreground tray |
| `public/firebase-messaging-sw.js` | Dedicated FCM SW (DigiMap handler currently on disk) |
| `public/firebase-cdn.txt` | SW rebuild CDN importScripts (v8.10.1) |
| `public/firebase-content.txt` | SW rebuild **legacy** onBackgroundMessage body |
| `public/serviceworker.js` | PWA cache + safety-net FCM handler |
| `resources/js/components/shared/NotificationPermissionBanner.vue` | Soft permission prompt |
| `resources/js/components/layouts/frontend/FrontendNavBarComponent.vue` | Storefront FCM init |
| `resources/js/components/layouts/backend/BackendNavbarComponent.vue` | Admin FCM init |
| `resources/js/store/modules/auth.js` | Logout revoke-current |
| `resources/js/services/appService.js` | `fcmDeviceId` / `fcmDeviceName` |

### Admin UI
| Path | Role |
|------|------|
| `resources/js/components/admin/settings/Notification/NotificationComponent.vue` | Firebase config + JSON upload; unregisters all SWs on save |
| `resources/js/components/admin/settings/NotificationAlert/NotificationAlertComponent.vue` | Alert toggles/messages |
| `resources/js/components/admin/pushNotification/*` | Send / test / history |
| `resources/js/components/admin/components/UserFcmTokensComponent.vue` | Per-user devices |
| `resources/js/components/admin/components/AllUserFcmTokensComponent.vue` | Group device lists |
| `resources/js/components/admin/profile/ProfilePushDevicesComponent.vue` | Self devices |
| `resources/js/store/modules/{notification,notificationAlert,pushNotification,userFcmToken}.js` | Vuex |
| `resources/js/router/modules/pushNotificationRoutes.js` | Admin routes |

### Backend send / tokens
| Path | Role |
|------|------|
| `app/Services/FirebaseService.php` | FCM HTTP v1 sender |
| `app/Services/UserFcmTokenService.php` | Register / revoke / audience |
| `app/Services/TokenStoreService.php` | Frontend token store wrapper |
| `app/Services/PushNotificationService.php` | Admin promotion + test (+ dead legacy sender) |
| `app/Services/OrderPushNotificationBuilder.php` | Customer order status push |
| `app/Services/OrderGotPushNotificationBuilder.php` | Admin/manager new order |
| `app/Services/OrderTrackingNotificationBuilder.php` | PostEx tracking push |
| `app/Services/NotificationService.php` | Settings update + media upload |
| `app/Libraries/AppLibrary.php` (`fcmDataBind`) | Regenerates SW file |
| `app/Listeners/SendOrderPushNotification.php` | Sync listener |
| `app/Listeners/SendOrderGotPushNotification.php` | Sync listener |
| `app/Events/SendOrderPush.php`, `SendOrderGotPush.php` | Events |
| Controllers: `Admin/PushNotificationController`, `Admin/UserFcmTokenController`, `Admin/NotificationController`, `Auth/UserFcmTokenController`, `Frontend/TokenStoreController` |
| Models: `UserFcmToken`, `PushNotification`, `NotificationAlert`, `NotificationSetting` |
| Migration: `database/migrations/2026_06_07_150000_create_user_fcm_tokens_table.php` |

### Config / assets / docs
| Path | Role |
|------|------|
| `config/media-library.php` | Default disk `public` |
| `config/filesystems.php` | `public` root = `public/storage` |
| `public/audio/notification.mp3` | Custom sound URL in payload |
| `resources/views/vendor/laravelpwa/meta.blade.php` | PWA SW registration |
| `README-Firebase-Push-Notifications.md` | Existing internal doc (partially stale vs DigiMap tray) |
| `package.json` | `firebase` ^10.5.0 |

---

## 4. Token generation flow

**Entry points**

1. Storefront: `FrontendNavBarComponent.vue` `mounted` → settings load → `setTimeout(3000)` → `initFirebaseMessaging` (lines 651–654, 793–837).
2. Admin: `BackendNavbarComponent.vue` similar delayed init (~2500ms).
3. Soft banner / “Allow notifications” → `requestNotificationPermissionFromUser` then `syncWebFcmToken`.

**`syncWebFcmToken` (`fcmClient.js` 325–461)**

1. Require complete web config + VAPID (`hasFirebaseMessagingConfig`, lines 85–94, 330–333).
2. If permission ≠ `granted` and `askPermission` false → return `{ needsPermission }` without `getToken` (339–360). **Correct:** no auto OS prompt.
3. Single-flight `syncInFlight` lock (363–365).
4. Dynamic import `firebase/app` + `firebase/messaging` v10; `isSupported()` (368–374).
5. `getApps().length ? getApp() : initializeApp` (377) — reuses first app; **does not** re-init if settings/project change mid-session.
6. `registerMessagingServiceWorker(firebaseConfig)` → `/firebase-messaging-sw.js?<params>`, scope `/firebase-cloud-messaging-push-scope` (190–227, 392–401).
7. `getToken(messaging, { vapidKey, serviceWorkerRegistration })` (403–406).
8. `localStorage.fcm_web_token = token` (413).
9. `POST /frontend/device-token/web` with `{ token, platform:'web', device_id, device_name }` (420–425).
10. On failure: log; 401 → `onUnauthenticated`; then throw → catch returns `null` (452–454).

**Device identity:** `appService.fcmDeviceId()` UUID in `localStorage.fcm_device_id` (678–690). Survives logout; cleared only if user clears site data.

### Token generation failure scenarios (code-based)

| Scenario | Outcome |
|----------|---------|
| Not logged in at navbar mount | `initFirebaseMessaging` returns early (`authStatus` check). **No retry on later login (storefront).** |
| Incomplete settings / missing VAPID | Skip; warn console |
| Permission `default` | Soft banner only; no token |
| Permission `denied` | Soft banner may show denied help; no token until browser settings changed |
| Messaging unsupported | `isSupported()` false → null |
| SW register fails | Error logged; sync returns null |
| SW stuck `installing` never activates | Promise at 204–213 never resolves → `syncInFlight` stuck forever |
| Offline during getToken / POST | Sync fails → null; **no automatic retry** |
| 401 on POST | `loginDataReset`; token may exist in FCM/browser but not saved (or partial) |
| Multiple tabs | Single-flight per tab only; both can POST same token (idempotent `updateOrCreate`) |

---

## 5. Token storage flow

**Actual structure (MySQL), not RTDB:**

```
user_fcm_tokens:
  id, user_id, token (unique 512), platform, device_name, device_id,
  user_agent, ip_address, last_used_at, is_active, timestamps

users (legacy):
  web_token, device_token
```

**Register (`UserFcmTokenService::register`, lines 28–84)**

1. If `device_id` present: deactivate other active tokens for same user+platform+device_id.
2. `UserFcmToken::updateOrCreate(['token' => $token], [... user_id, metadata, is_active true])`.
3. `syncLegacyUserToken` overwrites **current** user’s `web_token` or `device_token`.

**Gaps**

- Moving a token to a new user via `updateOrCreate` does **not** clear the **previous** user’s legacy columns (see PN-004).
- No `createdAt`/`status` beyond `is_active` + timestamps; no `lastSeen` separate from `last_used_at`.
- Writes are awaited (HTTP request); failures return 422.
- No Firebase RTDB security rules apply (N/A). Authorization is Sanctum on register endpoints + admin permission checks on admin token APIs.

**Reads for sending**

- `getSendableTokenStrings` / `ForRoles`: active rows + optional legacy merge, de-duplicated.
- Tracking builder prefers active only, legacy only if active empty (`OrderTrackingNotificationBuilder` 120–132).

---

## 6. Token refresh flow

| Event | Handled? |
|-------|----------|
| FCM token rotation | Only if client re-runs `syncWebFcmToken` (page load / Allow click). **No `onTokenRefresh` / messaging `onIdTokenChanged` style listener.** |
| Page reload + permission granted | Re-getToken + re-POST (idempotent) |
| Logout | `POST auth/fcm-tokens/revoke-current` (errors swallowed); remove `fcm_web_token`. **Does not** call `deleteToken()` or unregister SW |
| 401 / `loginDataReset` | Clears auth only — **does not revoke FCM** |
| Clear browser data | Local token + device_id gone; server row remains active until FCM returns UNREGISTERED on send |
| Admin settings save | Unregisters **all** service workers (`NotificationComponent.vue` 201–205); server tokens remain; client must remount/resync |

---

## 7. Service worker analysis

### A) Dedicated messaging SW — `public/firebase-messaging-sw.js`

| Check | Finding |
|-------|---------|
| SDK | Compat **8.10.1** via CDN (lines 4–5) while page uses **firebase ^10.5.0** |
| Init | Query-string config with hardcoded project `shopperz-fe4ea` fallback (7–29) |
| Handler | `onBackgroundMessage` → `showTray` (async duplicate check + `showNotification`) (107–111, 42–78) |
| Dedup | By `notificationId` among currently open notifications (44–49) |
| Click | Focus existing client / `openWindow(url)` (113–131) |
| SKIP_WAITING | **No** message/install/activate handlers — client postMessage at `fcmClient.js` 216–218 is a no-op |
| Scope | `/firebase-cloud-messaging-push-scope` (correct for dedicated FCM SW) |

**Risk — async handler + v8:** `showTray` is async (awaits `getNotifications`). Compat 8’s `onBackgroundMessage` historically may not `waitUntil` the returned promise the same way modular SDK does. **Not runtime-proven here**; treat as HIGH suspicion for intermittent missing background trays / generic Chrome background notification.

### B) PWA SW — `public/serviceworker.js`

- Also initializes Firebase 8.10.1 with **hardcoded** config (10–18) — not query-overridable.
- Safety-net `onBackgroundMessage` (20–48) for tokens still bound to root scope.
- Can produce **duplicate trays** if both an old root-scope token and a new messaging-scope token remain sendable for the same user (different FCM tokens → different `notificationId` → SW dedup cannot help).

### C) Regeneration path — `AppLibrary::fcmDataBind` + templates

`NotificationService::update` calls `AppLibrary::fcmDataBind($request)` (line 45) which **rewrites** `public/firebase-messaging-sw.js` from:

- `firebase-cdn.txt` (v8 imports)
- injected `let config = { ... }` (**unescaped** admin strings)
- `firebase-content.txt` which does:

```javascript
messaging.onBackgroundMessage((payload) => {
    const notificationTitle = payload.notification.title; // undefined for data-only
    ...
});
```

Backend `FirebaseService` intentionally omits `webpush.notification` / top-level notification for web (comments at 83–86, 118). After settings save, the regenerated SW **cannot** extract title/body from data-only payloads → **silent background failure**.

---

## 8. Foreground notification analysis

**Path:** FCM → page `onMessage` (`fcmClient.js` 481–519) → `showPushTray` → prefer `registration.showNotification` (DigiMap) → fallback `new Notification()` → `hooks.onPayload` toast / order modal.

| Check | Finding |
|-------|---------|
| Data-only compatible | Yes — prefers `payload.data` |
| Permission required | Yes |
| Dedup tag | `shopperz-${notificationId}` |
| Sound | HTMLAudioElement; 800ms dedupe **per tab** only |
| Multi-tab | Each tab with listener may toast; sound may multi-play |
| After SPA logout | `foregroundUnsub` **not** cleared — stale listener possible if messaging object still alive |

Foreground works **when** init completed and listener attached. Storefront SPA login without reload never attaches (PN-003).

---

## 9. Background notification analysis

| Browser state | Expected path | Code status |
|---------------|---------------|-------------|
| Tab hidden | Messaging SW `onBackgroundMessage` | Works if DigiMap SW intact + permission + valid token |
| Browser minimized | Same | Same |
| All tabs closed, browser running | SW can still show | Same |
| Browser restarted | Push subscription persists with SW | Until SW wiped / permission revoked / token invalid |
| DigiMap SW overwritten by fcmDataBind | Handler expects `payload.notification` | **Broken for current data-only sends** |
| Token still on PWA root SW | `serviceworker.js` handler | May still show; risk of duplicates |

**Browser limitations (not project bugs):** iOS Safari PWA constraints; Windows Focus Assist; Chrome may suppress if permission revoked; user must grant Notification permission; private/incognito often blocks persistence.

---

## 10. Backend sending analysis

**Single chokepoint:** `FirebaseService::sendNotification` (`app/Services/FirebaseService.php`).

| Aspect | Implementation |
|--------|----------------|
| Auth | Service account JSON → `ServiceAccountCredentials` → Bearer token (256–297) |
| API | `POST https://fcm.googleapis.com/v1/projects/{projectId}/messages:send` |
| Batching | **None** — sequential per-token loop (82–162) |
| Timeout | 12 seconds per token |
| Web payload | Data-only + `webpush.headers.Urgency=high` + `fcm_options.link` |
| Android | `priority=high` + `notification` block |
| Dedup tokens | `array_unique` before send (57–61) |
| Success metric | HTTP 200 without error body → `accepted++` — **explicitly not display proof** (line 38) |
| Invalid tokens | Soft-deactivate on NOT_FOUND / UNREGISTERED / SENDER_ID_MISMATCH (179–186) |
| Retry | **None** for UNAVAILABLE / INTERNAL / QUOTA |
| OAuth cache | **None** — new access token every `sendNotification` call |
| Queue | Listeners are **not** `ShouldQueue`; checkout dispatches push **inline** (`FrontendOrderService` 516–525) |

**Dead code:** `PushNotificationService::sendPushNotification` (232–274) uses legacy `https://fcm.googleapis.com/fcm/send` + `env('FCM_SECRET_KEY')` — unused by live paths.

---

## 11. Firebase configuration analysis

| Item | Source | Notes |
|------|--------|-------|
| Web config | Settings DB → `SettingResource` 66–73 → frontend | Public to storefront API (expected for web SDK) |
| VAPID | `notification_fcm_public_vapid_key` | Required for getToken |
| Project ID | Settings | Must match service account project |
| Service account | Spatie media on **public** disk | **CRITICAL exposure** |
| SW hardcoded fallback | `firebase-messaging-sw.js` / `serviceworker.js` | Project `shopperz-fe4ea` |
| Env | `.env.example` has `FCM_SECRET_KEY`, `FCM_TOPIC` for dead legacy only | No `FIREBASE_*` |

**Credential security status (locations only — keys not reproduced):**

- Upload: `NotificationService.php` 49–53 → filename `service-account-file.json`
- Public URL accessor: `NotificationSetting::getFileAttribute` 15–21
- Admin API returns URL: `NotificationResource.php` 36
- Disk: `MEDIA_DISK=public` → files under `public/storage/...`
- `.htaccess` denies PHP scripts but **allows `.json`** (`Require all granted`)

---

## 12. Database security analysis

- Token register endpoints require `auth:sanctum` (plus apiKey/localization middleware stack).
- Admin token list/revoke gated by session authorization helpers.
- **No RTDB rules** (RTDB unused).
- Unique token constraint prevents two active DB rows for same token string; ownership **moves** on re-register.
- Legacy columns are a parallel, weaker ownership model.
- `push_notifications` table stores admin campaign content only — **no per-device delivery audit trail**.

---

## 13–16. All discovered bugs (with severity, lines, root cause, fix, verify)

### PN-001 — CRITICAL — Service account private key publicly served

- **File:** `app/Services/NotificationService.php` 49–53; `app/Models/NotificationSetting.php` 15–21; `config/media-library.php` 9; `public/storage/.htaccess`
- **Current:** JSON uploaded to public media disk; URL exposed to admins; `.json` not blocked.
- **Why it fails security:** Anyone who discovers/guesses media path can download the private key and send FCM as the project (and use other GCP scopes on that SA).
- **Impact:** Full push takeover; possible broader GCP abuse; silent mass notifications.
- **Fix:** Store on private `local` disk outside web root; load via filesystem path only; never `asset()` the file; rotate/recreate service account in Google Cloud; purge old public copies.
- **Verify:** HTTP GET to old public URL returns 404; send still works using private path; Cloud audit shows old key disabled.

### PN-002 — CRITICAL — Settings save regenerates SW incompatible with data-only payloads

- **File:** `app/Libraries/AppLibrary.php` 336–350; `public/firebase-content.txt` 1–10; `app/Services/NotificationService.php` 45; contrast `FirebaseService.php` 83–118
- **Current:** `fcmDataBind` overwrites DigiMap SW with template that reads `payload.notification.title`.
- **Why:** Backend stopped sending web notification blocks; template never updated.
- **Impact:** After any Notification settings save, background trays can stop entirely while FCM still returns accepted.
- **Fix:** Stop regenerating SW from obsolete templates; ship static DigiMap SW (or generate data-aware handler); remove XSS-prone string concat; keep config via query params only (already used by fcmClient).
- **Verify:** Save settings → open SW source → confirm data-title extraction; send background test with tab hidden → tray shows.

### PN-003 — HIGH — Storefront SPA login never initializes FCM

- **File:** `FrontendNavBarComponent.vue` 651–654, 793–796, watch 885–889 only `$route`
- **Current:** `initFirebaseMessaging` runs once after mount; returns if `!authStatus`. Login uses SPA navigation without remount.
- **Impact:** New logins get **no token / no soft prompt** until full reload → “notifications don’t work” for most customers.
- **Fix:** `watch` `authStatus` / `logged` → call `initFirebaseMessaging(this.setting)` on true; clear listener on false.
- **Verify:** Log in without reload → Network shows `device-token/web` or banner appears; receive test push.

### PN-004 — HIGH — Legacy token ownership leak / wrong recipient

- **File:** `UserFcmTokenService.php` 52–66, 338–347, 269–302; send paths using `getSendableTokenStrings`
- **Current:** Token row moves to new user; previous user’s `web_token` may still hold same string; legacy merge re-includes it for old user_id.
- **Impact:** User A’s order notification delivered to shared browser now logged in as User B (and/or counted for A).
- **Fix:** On `updateOrCreate` ownership change, clear legacy columns for **all** users that had that token; prefer dropping legacy entirely after migration confidence; never merge legacy when structured tokens exist for that user.
- **Verify:** Register as B on A’s browser; send to A → must not accept on that device; A’s legacy column null.

### PN-005 — HIGH — Dual service workers + SDK major mismatch

- **File:** `public/serviceworker.js` 7–48; `public/firebase-messaging-sw.js` 4–5; `package.json` firebase ^10.5.0
- **Impact:** Duplicate notifications for dual-bound tokens; possible background `waitUntil` races on v8 async handlers.
- **Fix:** Upgrade messaging SW to firebase JS **10.x** compat/modular SW pattern; remove FCM from PWA SW after migrating/expiring old tokens; force re-getToken.
- **Verify:** `chrome://serviceworker-internals` shows one FCM-capable registration; single tray per send.

### PN-006 — HIGH — Synchronous per-token FCM on request thread

- **File:** `FirebaseService.php` 82–135; `FrontendOrderService.php` 513–525; listeners without `ShouldQueue`
- **Impact:** Checkout/status/cron latency spikes; timeouts; partial sends; poor UX under many admin/manager tokens.
- **Fix:** Queue job per event; batch with limited concurrency; cache OAuth token; optional `sendEach` style fan-out.
- **Verify:** Checkout TTFB unaffected by FCM; jobs visible in queue; failures retried.

### PN-007 — HIGH — Mass token deactivation on project/sender misconfig

- **File:** `FirebaseService.php` 150–155, 179–186 (`SENDER_ID_MISMATCH`, `NOT_FOUND`)
- **Impact:** One wrong project ID / wrong SA can soft-disable every token during a broadcast.
- **Fix:** Require N consecutive distinct failures or admin confirmation before bulk deactivate; never auto-deactivate on SENDER_ID_MISMATCH without circuit breaker; alert ops.
- **Verify:** Intentional wrong project in staging deactivates 0 tokens; logs alert instead.

### PN-008 — MEDIUM — Session expiry does not revoke FCM

- **File:** `auth.js` `loginDataReset` 257–261; `createShopApp.js` 401 handling (per explore)
- **Impact:** Shared PC keeps receiving pushes for previous user after token expiry logout.
- **Fix:** Best-effort revoke + `deleteToken` + clear local token on any auth clear.
- **Verify:** Force 401 → revoke API called; subsequent push not accepted for that token/user.

### PN-009 — MEDIUM — Notification click always opens site root; `order_id` dropped

- **File:** `FirebaseService.php` 52, 72–73 builders set `order_id` on object but payload data only has `url` = `config('app.url')/` (95–104)
- **Impact:** User cannot deep-link to order; poor UX.
- **Fix:** Put `order_id`, `url` path `/account/orders/{id}` (or admin order URL by audience) into data.
- **Verify:** Click opens correct page.

### PN-010 — MEDIUM — No retry / no delivery ledger / weak observability

- **File:** `FirebaseService.php` (logs only); `PushNotification` model (no delivery columns persisted)
- **Impact:** Cannot diagnose silent failures; cannot replay; admin UI may show accepted while users saw nothing.
- **Fix:** See §20 logging design.
- **Verify:** Admin dashboard shows attempt → FCM response → optional client ack.

### PN-011 — MEDIUM — Order status push may fire without status-change guard

- **File:** `OrderService::changeStatus` 714–782 — dispatches push before save; no early return if `$currentStatus === $nextStatus` for non-terminal repeats
- **Impact:** Duplicate customer notifications if status re-posted.
- **Fix:** Skip notify when status unchanged; idempotency key per order+status.
- **Verify:** Re-POST same status → zero FCM calls.

### PN-012 — MEDIUM — XSS / SW injection via fcmDataBind string concat

- **File:** `AppLibrary.php` 341–349
- **Impact:** Admin with settings permission can break out of JS string in SW served to all visitors.
- **Fix:** Eliminate file rewrite; or JSON.stringify values.
- **Verify:** Attempt quoted payload in staging → no script breakout.

### PN-013 — MEDIUM — Saving settings unregisters all SWs including PWA

- **File:** `NotificationComponent.vue` 201–205
- **Impact:** Push + offline PWA broken until revisit; tokens stale server-side.
- **Fix:** Unregister only messaging scope; trigger client re-sync; don’t wipe PWA SW.
- **Verify:** Save settings → PWA SW remains; messaging SW re-registers on next load.

### PN-014 — MEDIUM — Checkout waits on FCM while comment claims “fast”

- **File:** `FrontendOrderService.php` 513–525 vs comment “Push fires immediately; mail/SMS stay after…”
- **Impact:** User-facing delay / failures during place-order.
- **Fix:** Same as PN-006 — afterResponse or queue for push too (with durable job).
- **Verify:** Place order with FCM down → order still succeeds quickly; job retries.

### PN-015 — LOW — Banner emits `granted` even if sync returned null

- **File:** `NotificationPermissionBanner.vue` 202–216
- **Impact:** User believes success; no token saved.
- **Fix:** Only emit granted when `result?.token`; else show error.
- **Verify:** Simulate POST fail → error UI.

### PN-016 — LOW — SKIP_WAITING postMessage no-op on messaging SW

- **File:** `fcmClient.js` 215–218; messaging SW lacks handler
- **Impact:** Misleading; minor update lag for SW script.
- **Fix:** Add install/activate handlers or remove postMessage.
- **Verify:** SW updates activate promptly.

### PN-017 — LOW — Dead legacy FCM HTTP API method

- **File:** `PushNotificationService.php` 232–274
- **Impact:** Confusion; `env()` broken under config cache if ever called.
- **Fix:** Delete method.
- **Verify:** No references remain.

### PN-018 — LOW — Order message placeholders not interpolated

- **File:** `OrderPushNotificationBuilder` uses raw `push_notification_message`; tracking builder does interpolate
- **Impact:** Customers may see `{ORDER_ID}` literally if configured that way.
- **Fix:** Shared placeholder renderer.
- **Verify:** Seeder/templates with placeholders render correctly.

### PN-019 — LOW — Sound URL tied to `config('app.url')`

- **File:** `FirebaseService.php` 90
- **Impact:** Mixed content / wrong host → silent custom sound (tray still may show).
- **Fix:** Relative `/audio/notification.mp3` in data; page resolves origin.
- **Verify:** Sound plays on production host.

### PN-020 — INFO/LOW — Firebase web API key hardcoded in public SW

- Expected for Firebase web apps; restrict by HTTP referrer in Google Cloud Console.

---

## 17. Real-world failure scenarios

*(Static analysis only — not runtime-tested unless noted.)*

| # | Scenario | Expected | Actual (from code) |
|---|----------|----------|-------------------|
| 1 | New signup then browse | Prompt + token after login | If no full reload after SPA login → **no init** (PN-003) |
| 2 | Existing user full page load logged-in | Delayed sync if permission granted | Works if config/VAPID/permission OK |
| 3 | Logout then login again (SPA) | Revoke old; register new | Revoke attempted; re-login **without reload skips init** |
| 4 | Two devices | Independent tokens | Supported via unique tokens + device_id supersede per device |
| 5 | Clear browser data | New token; old server token until FCM invalid | Old row stays active; may fail later with UNREGISTERED cleanup |
| 6 | Deny permission | No token; soft help | Correct |
| 7 | Grant later via banner | getToken + POST | Works if logged in + config |
| 8 | Offline during register | Retry later | **No retry** — returns null |
| 9 | DB down on POST | Client error | Token local only; sends miss device |
| 10 | Invalid token | Soft deactivate on send | Works for UNREGISTERED family |
| 11 | Backend restart | OK | Stateless; OAuth re-fetched |
| 12 | SW update / settings save | Seamless | Settings save may **destroy DigiMap SW** (PN-002) + unregister all (PN-013) |
| 13 | New browser | New token | OK after login+permission |
| 14 | Switch accounts same browser | Token moves to new UID | Legacy leak → **wrong recipient** (PN-004) |
| 15 | Multiple tabs | One tray | Foreground: multiple toasts/sounds possible; background: one SW |
| 16 | Hundreds of users | Fast fan-out | **Sequential 12s×N** — severe (PN-006) |
| 17 | Mixed token success/fail | Partial OK | Counted; sample errors; continues loop |
| 18 | Duplicates | One tray | Dual SW tokens / status re-send can duplicate (PN-005, PN-011) |

---

## 18. Missing functionality

- Client display/click acknowledgment API
- Central `notification_deliveries` ledger
- Queued send + exponential backoff
- `onTokenRefresh`-style re-registration
- Admin dashboard metrics (see §20)
- Deep links for order/admin notification types
- Automated stale-token prune job
- End-to-end synthetic probe (canary device)
- Removal of legacy dual-token model
- iOS/Android native app token path beyond generic `device-token/mobile` (not deeply audited as separate apps)

---

## 19. Security vulnerabilities

| ID | Severity | Summary |
|----|----------|---------|
| PN-001 | CRITICAL | Service account JSON on public disk |
| PN-012 | MEDIUM | SW file injection via unescaped settings |
| PN-004 | HIGH | Cross-user notification via legacy tokens |
| PN-007 | HIGH | Misconfig can mass-disable tokens (availability) |
| — | LOW | Admin test can target raw token string (intentional power; audit use) |
| — | LOW | Web API keys in client (normal; restrict referrers) |

**Do not** commit or paste private keys. Rotate if public exposure is confirmed in production.

---

## 20. Recommended architecture

```
Client
  Auth watcher → permission UX → getToken(SW v10) → register API
  onMessage → tray + optional ack POST /api/frontend/push-ack
  logout/401 → deleteToken + revoke

API
  user_fcm_tokens only (drop legacy after backfill confidence)
  register: atomic ownership transfer + clear all legacy refs

Worker/Queue
  NotificationDispatchJob(notification_id)
    → resolve audience
    → send with concurrency limit
    → persist per-token result codes
    → retry transient errors
    → deactivate only on definitive UNREGISTERED (circuit-broken)

SW
  Single messaging SW (firebase 10), data-first extractFromPayload
  PWA SW: caching only — no FCM

Secrets
  Service account on private disk / env secret manager
  Never in /storage public URL

Observability
  notification_events + notification_delivery_attempts tables
  Admin dashboard widgets
```

### Logging fields (recommended)

notification_id, type, trigger_source, target_uid(s), token_id (not raw token), masked token, attempted_at, fcm_message_name, http_status, error_code, retry_count, final_status (`accepted`|`failed`|`deactivated`), client_displayed_at (optional), client_clicked_at (optional).

**Never treat FCM accepted as confirmed device display.**

### Admin dashboard widgets

- Attempts / accepted / failed / deactivated (24h, 7d)
- Registration failures (401, validation, getToken client errors if reported)
- Stale tokens (no last_used_at > N days)
- Top error codes
- Devices by platform/browser
- Optional ack rate (displayed/clicked)

---

## 21. Prioritized remediation roadmap

### P0 — Immediate (security + silent break)
1. **PN-001** Move SA JSON private + rotate key + purge public copies  
2. **PN-002** Stop/fix SW regeneration so data-only background works after settings save  
3. Confirm production `/storage/**/service-account-file.json` is not fetchable

### P1 — Reliability for real users
4. **PN-003** Auth watcher for storefront FCM init  
5. **PN-004** Fix legacy ownership on token transfer; plan legacy removal  
6. **PN-005** Align SW SDK; remove PWA FCM once migrated  
7. **PN-006/PN-014** Queue FCM sends off the request

### P2 — Correctness & ops
8. **PN-007** Circuit breaker on mass deactivate  
9. **PN-008/PN-009/PN-011** Auth revoke, deep links, idempotent status  
10. **PN-010** Delivery ledger + admin metrics  
11. **PN-012/PN-013** Harden settings save side effects

### P3 — Polish
12. PN-015–PN-019 cleanup, canary device, docs update (`README-Firebase-Push-Notifications.md` still mentions `new Notification` in places)

---

## Appendix A — Notification types inventory

| Type | Trigger | Source | Audience | TopicName (data) | Toggle |
|------|---------|--------|----------|------------------|--------|
| Order pending/confirmed/on_the_way/delivered/canceled/rejected | Order create/cancel/pay/status/external | `OrderPushNotificationBuilder` | Order customer | `Order Notification` | `notification_alerts` per language key |
| New order (admin/manager) | New order paths | `OrderGotPushNotificationBuilder` | ADMIN+MANAGER roles | `new-order-found` | `admin_and_manager_new_order_message` |
| Shipment tracking | PostEx book | `OrderTrackingNotificationBuilder` | Customer | `Order Notification` | `order_tracking_message` (defaults ON if missing) |
| Promotion | Admin create | `PushNotificationService::store` | everyone / role / user | `promotion` | N/A (admin action) |
| Test | Admin test | `PushNotificationService::sendTest` | me / user / raw token | `test` | N/A |

All live sends go through `FirebaseService::sendNotification` except the **unused** legacy `sendPushNotification`.

---

## Appendix B — End-to-end lifecycle with failure points

1. User login → **FAIL:** SPA no remount (PN-003)  
2. Auth init → OK if page load logged-in  
3. Permission → soft banner; deny → stop  
4. getToken → needs SW + VAPID; stuck install → hang  
5. DB register → Sanctum; ownership bugs (PN-004)  
6. Refresh → only on revisit  
7. Backend load tokens → active + legacy merge  
8. Build payload → data-only; order_id omitted (PN-009)  
9. Send FCM → sequential; accepted ≠ displayed  
10. FCM response → logged; deactivate risks (PN-007)  
11. Device receive → needs correct SW (PN-002/005)  
12. FG/BG handler → DigiMap vs legacy template  
13. Display → OS permission / Focus Assist limitations  
14. Click → homepage only today  
15. Deep page → missing  

---

## Appendix C — Evidence notes

- Explored with full-repo search for FCM/messaging/token keywords plus line-level reads of core files listed above.  
- ~85 notification-related source files identified; broader source tree (~1700 PHP/JS/Vue files under app/resources/public/database/routes/config) scanned via search.  
- Existing doc `README-Firebase-Push-Notifications.md` is useful but partially stale (e.g. foreground still described as `new Notification` in places; DigiMap tray is current).  
- **No** production credential contents are included in this report.

---

*End of audit. No application code was modified during this investigation.*
