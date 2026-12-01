# Shopperzz / eJeweller — Push Notifications (Complete Logic)

**Stack:** Laravel (API) + Vue 3 (admin/storefront) + Firebase Cloud Messaging HTTP v1  
**Purpose of this doc:** Full current-system explanation for ChatGPT / developers. This describes **this project’s real code**, not DigiMap.

---

## 1. Big picture

```
Logged-in browser
  → Notification.permission
  → register /firebase-messaging-sw.js (dedicated FCM SW)
  → getToken(vapidKey + that SW registration)
  → POST /api/frontend/device-token/web  (Sanctum auth)
  → save row in user_fcm_tokens (+ legacy users.web_token)

Admin / Order events
  → collect active tokens (by everyone / role / user)
  → FirebaseService::sendNotification()  (FCM HTTP v1)
  → each token gets notification + data payload
  → invalid tokens deactivated
```

**Two service workers exist:**

| File | Role |
|------|------|
| `/serviceworker.js` | PWA cache (offline). Has a **safety-net** FCM handler for old tokens wrongly bound to it. |
| `/firebase-messaging-sw.js` | **Correct** FCM messaging worker. Tokens must be registered against this SW. |

**Critical bug that was fixed:** binding `getToken` to the PWA root SW caused silent drops (no tray). Always register and pass `/firebase-messaging-sw.js` with scope `/firebase-cloud-messaging-push-scope`.

---

## 2. Configuration (Admin → Settings → Notification)

Stored in settings / `notification_settings`. Exposed to frontend via settings API (`SettingResource`).

| Key | Use |
|-----|-----|
| `notification_fcm_api_key` | Firebase web config |
| `notification_fcm_auth_domain` | Firebase web config |
| `notification_fcm_project_id` | Web config + FCM v1 URL |
| `notification_fcm_storage_bucket` | Firebase web config |
| `notification_fcm_messaging_sender_id` | Firebase web config |
| `notification_fcm_app_id` | Firebase web config |
| `notification_fcm_measurement_id` | Optional Analytics id |
| `notification_fcm_public_vapid_key` | Required for `getToken` |
| `notification_fcm_json_file` | Service account JSON (server → OAuth access token) |

Server OAuth scope: `https://www.googleapis.com/auth/firebase.messaging`  
Send URL: `https://fcm.googleapis.com/v1/projects/{project_id}/messages:send`

---

## 3. Token storage

### Table: `user_fcm_tokens`

| Column | Notes |
|--------|--------|
| `user_id` | FK users |
| `token` | FCM registration token (unique, max 512) |
| `platform` | `web` \| `android` \| `ios` (`App\Enums\FcmPlatform`) |
| `device_id` | Browser/device fingerprint (`appService.fcmDeviceId()`) |
| `device_name` | Friendly name |
| `user_agent`, `ip_address` | Metadata |
| `last_used_at` | Updated on register |
| `is_active` | Soft revoke; send only `is_active = true` |

### Legacy columns on `users`

- `web_token` — mirrored for web
- `device_token` — mirrored for mobile

Still used as **fallback** when structured tokens are empty (everyone / single-user paths only).

### Register flow (client)

**File:** `resources/js/services/fcmClient.js`

1. Check config + VAPID present  
2. Single-flight lock (avoid parallel `getToken` → duplicate tokens)  
3. `getApps()` / `initializeApp`  
4. Ask `Notification.requestPermission()`  
5. `registerMessagingServiceWorker(firebaseConfig)` → `/firebase-messaging-sw.js?...`  
6. `getToken(messaging, { vapidKey, serviceWorkerRegistration })`  
7. `POST /frontend/device-token/web` with `{ token, platform: "web", device_id, device_name }`  
8. `attachForegroundListener` → `onMessage` → `new Notification(...)`

Called from:

- `BackendNavbarComponent.vue` (admin, delayed ~5s after load)
- `FrontendNavBarComponent.vue` (storefront after settings load)

### Register API

```
POST /api/frontend/device-token/web     (auth:sanctum)
POST /api/frontend/device-token/mobile  (auth:sanctum)
```

**Controller:** `TokenStoreController` → `TokenStoreService` → `UserFcmTokenService::register`

On same `device_id` + platform, older different tokens are deactivated.  
`updateOrCreate` by `token`. Syncs legacy `users.web_token` / `device_token`.

---

## 4. Admin push (promotions)

### Routes (`/api/admin/push-notification`)

| Method | Path | Action |
|--------|------|--------|
| GET | `/` | List history |
| POST | `/` | Create + send |
| POST | `/test` | Test without saving history |
| GET | `/user-devices/{user}` | Device/token count for modal |
| GET | `/show/{id}` | Show one |
| DELETE | `/{id}` | Delete history row |
| GET | `/export` | Excel |

Permissions: `push-notifications`, `_create`, `_show`, `_delete`.

### Audience targeting (`PushNotificationService::store`)

| `role_id` | `user_id` | Behavior |
|-----------|-----------|----------|
| 0 | 0 | Everyone — all active tokens; if empty, legacy `web_token`/`device_token` |
| 0 | >0 | That user only — active tokens; else that user’s legacy tokens |
| >0 | 0 | Role only — **never** falls back to everyone |

If no tokens → **422** `"No active FCM devices found..."`.  
If all FCM sends fail → **422** with error detail.  
Success returns delivery counts: `{ tokens, sent, failed }`.

### Admin UI

- `PushNotificationSendModal.vue` — audience cards (Everyone / Role / One user), image, device count when user selected  
- `PushNotificationTestModal.vue` — Me / User / Raw token  
- Device count API: `GET admin/push-notification/user-devices/{user}`  
- User dropdown uses `active_fcm_tokens_count` from `SimpleUserResource` / `SimpleUserService`

### Topic name on send

Promotion sends use topicName string `'promotion'` inside FCM **data** (not an FCM topic subscription).

---

## 5. Server send payload (`FirebaseService`)

For each token, FCM v1 message includes:

- Top-level `notification` `{ title, body, image? }` — OS tray reliability  
- `data` — all string fields: `title`, `body`, `sound`, `image`, `icon`, `topicName`, `url`  
- `android.notification` — Android  
- `webpush.notification` + `webpush.fcm_options.link` — Web  

Empty `image` keys are stripped (FCM rejects null images).

On failure:

- Log warning  
- Parse FCM error status/message  
- If `NOT_FOUND` / `UNREGISTERED` / `INVALID_ARGUMENT` → `UserFcmTokenService::deactivateByToken`

Returns:

```php
[ 'tokens' => int, 'sent' => int, 'failed' => int, 'errors' => string[] ]
```

or a string error if aborted (missing project, missing JSON key file, etc.).

---

## 6. Automatic order pushes

Events:

- `SendOrderPush` → `SendOrderPushNotification` listener → `OrderPushNotificationBuilder`  
- Also `SendOrderGotPushNotification` / `OrderGotPushNotificationBuilder` for “new order” admin alerts  

Triggered from order create/status change / payment flows (`FrontendOrderService`, `OrderService`, `PaymentService`).

Typical `data.topicName` values include things like `new-order-found` (admin navbar plays sound / shows order modal when that topic arrives in foreground).

Tokens for order status usually come from the order’s customer (structured + legacy fallbacks), similar to push service patterns.

---

## 7. Service workers

### `public/firebase-messaging-sw.js`

- Compat Firebase 8.10.1 CDN  
- Config from query string (page passes current settings) with hardcoded fallback for shopperz project  
- `onBackgroundMessage`: if payload already has `notification`, do nothing (browser shows it); else `showNotification` from `data`  
- `notificationclick` → focus/open URL from `data.url`

### `public/serviceworker.js` (PWA)

- Versioned cache (`VERSION`)  
- Also imports Firebase messaging as **safety net** for tokens accidentally bound to root scope  
- Same background + click pattern  

Saving Notification settings in admin unregisters all SWs (forces re-register on next visit).

---

## 8. Foreground receive

`fcmClient.attachForegroundListener`:

- Reads `payload.notification` or `payload.data` title/body  
- Shows `new Notification(...)`  
- Optional hook for `topicName === "new-order-found"` (admin order alert + audio)

---

## 9. Token management APIs (extra)

Auth user:

```
GET    /api/auth/fcm-tokens
POST   /api/auth/fcm-tokens/revoke-current
DELETE /api/auth/fcm-tokens/others
DELETE /api/auth/fcm-tokens/all
DELETE /api/auth/fcm-tokens/{id}
```

Admin per role group (customers / guests / employees / administrators):

```
GET    .../fcm-tokens
GET    .../fcm-tokens/{user}
DELETE .../fcm-tokens/{user}/{token}
DELETE .../fcm-tokens/{user}
```

UI: `UserFcmTokensComponent.vue`, `AllUserFcmTokensComponent.vue`.

---

## 10. Key source files

| Area | Path |
|------|------|
| Client FCM helper | `resources/js/services/fcmClient.js` |
| Admin navbar init | `resources/js/components/layouts/backend/BackendNavbarComponent.vue` |
| Storefront navbar init | `resources/js/components/layouts/frontend/FrontendNavBarComponent.vue` |
| Messaging SW | `public/firebase-messaging-sw.js` |
| PWA SW + FCM safety | `public/serviceworker.js` |
| Token register API | `app/Http/Controllers/Frontend/TokenStoreController.php` |
| Token service | `app/Services/UserFcmTokenService.php` |
| FCM send | `app/Services/FirebaseService.php` |
| Admin push + test | `app/Services/PushNotificationService.php` |
| Admin controller | `app/Http/Controllers/Admin/PushNotificationController.php` |
| Model | `app/Models/UserFcmToken.php`, `app/Models/PushNotification.php` |
| Migration | `database/migrations/2026_06_07_150000_create_user_fcm_tokens_table.php` |
| Send/Test modals | `resources/js/components/admin/pushNotification/*` |

---

## 11. How to test (admin)

1. Deploy latest assets; hard refresh (`Ctrl+Shift+R`).  
2. Allow notifications when prompted (wait ~5s for token sync).  
3. Confirm device appears (customer/admin FCM devices UI or Send modal device count).  
4. Push Notifications → **Test** → **Me** (or selected user with ≥1 device).  
5. Expect toast with `sent/failed` counts; tray notification on device.  
6. If fail: read red API message (VAPID / service account JSON / UNREGISTERED token).  
7. Browser console: look for `[FCM]` warnings.

**Already booked PostEx / unrelated:** push does not depend on courier.  
**HTTPS required** for service workers / push (except localhost).

---

## 12. Design rules / gotchas (for ChatGPT)

1. **Never** pass the PWA `/serviceworker.js` registration into `getToken`. Use dedicated messaging SW; abort if that SW is missing.  
2. **Serialize** `getToken` (one in-flight promise); always clear the lock in `finally` so retries work.  
3. Audience targeting must **not** fall back from role → everyone. Role sends may still merge **that role’s** legacy tokens.  
4. Empty audience or 0 FCM-accepted sends must return **422**, not fake success.  
5. Prefer `user_fcm_tokens`; merge legacy columns (deduped) via `getSendableTokenStrings*`.  
6. Deactivate dead tokens only on FCM `UNREGISTERED` / `NOT_FOUND` / `SENDER_ID_MISMATCH` — **never** on `INVALID_ARGUMENT` (payload bugs).  
7. `measurement_id` is optional; VAPID + core Firebase web config are required. Admin FCM init must wait for settings load.  
8. Page + messaging SW Firebase **project** must match.  
9. Payload uses **both** `notification` and `data` for reliable web display + app hooks.  
10. Admin “device count” = active structured tokens + non-duplicate legacy tokens.  
11. Server “sent/accepted” means **FCM accepted the HTTP message**, not that the OS tray displayed it.

---

## 13. Minimal sequence diagram

```
User login (HTTPS)
    → fcmClient.syncWebFcmToken
        → SW register firebase-messaging-sw.js
        → getToken
        → POST device-token/web
            → user_fcm_tokens.is_active=true

Admin Send / Order event
    → resolve tokens
    → FirebaseService loop tokens
        → FCM v1 messages:send
        → success++ or deactivate bad token

Browser
    → foreground: onMessage → Notification API
    → background: SW onBackgroundMessage / OS notification block
    → click: open data.url
```

---

*End of Shopperzz push-notification logic doc. Safe to paste into ChatGPT as system/context.*
