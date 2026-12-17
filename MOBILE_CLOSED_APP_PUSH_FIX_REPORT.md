# Mobile Closed-App Push Fix Report

**Date:** 2026-12-18  
**Acceptance criterion:** A notification event must display a mobile system notification while the installed supported PWA is **not** currently open, without requiring the user to reopen the PWA (where OS/browser allow it).

---

## Exact root cause

Foreground worked because the open Vue page runs `onMessage` → `showPushTray()` → `ServiceWorkerRegistration.showNotification()`.

Closed / background PWA failed because the FCM HTTP v1 payload was **effectively data-only for Web**:

- `message.data` was set (title/body/url/…).
- `webpush.fcm_options.link` was set.
- **`webpush.notification` was missing.**
- `android.notification` does **not** drive Chrome Web Push tray display.

For data-only Web pushes, Chrome must wake `firebase-messaging-sw.js` and run `onBackgroundMessage` → `showNotification`. That path is unreliable when the installed Android PWA / Chrome process is not open. With a **`webpush.notification`** block, Chrome paints the system tray from the push itself — **no open page required**.

Secondary issue: `public/.htaccess` applied `Cache-Control: public, max-age=31536000, immutable` to **all** `*.js`, including `firebase-messaging-sw.js` and `serviceworker.js`, so closed clients could keep a stale messaging worker for a long time.

---

## Files modified

| File | Change |
|------|--------|
| `app/Services/FirebaseService.php` | Extract `buildFcmHttpV1Message()`; add `webpush.notification` + high Urgency/TTL |
| `public/firebase-messaging-sw.js` | Skip duplicate `showNotification` when notification payload present; improve click URL; SW build stamp |
| `resources/js/services/fcmClient.js` | Cache-bust SW URL; wait for waiting worker activation after `SKIP_WAITING` |
| `public/.htaccess` | No-cache headers for messaging + PWA service workers |
| `public/serviceworker.js` | Version bump `v2.12-no-fcm` (still no FCM; avoids dual handlers) |
| `resources/js/components/admin/pushNotification/PushNotificationTestModal.vue` | Self-test copy for closed-PWA “Me” flow |
| `tests/Unit/FirebaseServiceWebPushPayloadTest.php` | Payload + SW contract assertions |
| `MOBILE_CLOSED_APP_PUSH_FIX_REPORT.md` | This report |

---

## Before / after behavior

| State | Before | After |
|-------|--------|-------|
| PWA open (foreground) | Tray via page `onMessage` + SW `showNotification` | **Unchanged** (same foreground path) |
| PWA background / minimized | Relied on data-only `onBackgroundMessage` | Browser paints from `webpush.notification`; SW skips duplicate |
| PWA closed (recents swipe) | Often **no tray** on Android Web | Chrome can show tray from notification payload |
| Chrome Force Stop / Android Force Stop | No delivery | Still no delivery (OS limitation) |
| In-app toast / notification center | Worked when page open | Unchanged |

---

## Actual payload example

```json
{
  "message": {
    "token": "<web-fcm-token>",
    "data": {
      "title": "Order confirmed",
      "body": "Your order #42 is confirmed",
      "sound": "/audio/notification.mp3",
      "image": "",
      "icon": "https://ejeweller.pk/images/required/theme-favicon-logo.png",
      "topicName": "order_status",
      "url": "https://ejeweller.pk/account/order-details/42",
      "notificationId": "1734500000000-a1b2c3",
      "order_id": "42",
      "event_uuid": "xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
    },
    "android": {
      "priority": "high",
      "notification": {
        "title": "Order confirmed",
        "body": "Your order #42 is confirmed",
        "sound": "default"
      }
    },
    "webpush": {
      "headers": {
        "Urgency": "high",
        "TTL": "86400"
      },
      "notification": {
        "title": "Order confirmed",
        "body": "Your order #42 is confirmed",
        "icon": "https://ejeweller.pk/images/required/theme-favicon-logo.png"
      },
      "fcm_options": {
        "link": "https://ejeweller.pk/account/order-details/42"
      }
    }
  }
}
```

---

## Service worker scope

| Worker | Script | Scope | Role |
|--------|--------|-------|------|
| FCM messaging | `/firebase-messaging-sw.js?…&sw=2026-12-18-closed-pwa-v2` | `/firebase-cloud-messaging-push-scope` | Push subscription + background handler |
| PWA cache | `/serviceworker.js` | `/` (registered as `.`) | Offline/static cache only — **no FCM** |

`getToken()` always passes the messaging `serviceWorkerRegistration` (never the PWA root worker). Firebase SDK 10.14.1 compat in SW matches `package.json` `firebase` ^10.x.

Public check: `https://ejeweller.pk/firebase-messaging-sw.js` is reachable.

---

## Token registration verification

| Check | Status |
|-------|--------|
| Permission via user gesture / soft prompt | Yes (`fcmClient` + banner) |
| VAPID required for `getToken` | Yes |
| Dedicated messaging SW registration passed to `getToken` | Yes |
| Token POST `/frontend/device-token/web` → MySQL `user_fcm_tokens` | Yes (`UserFcmTokenService`) |
| Multi-device per account | Yes (unique token rows; device_id supersede) |
| Storage remains MySQL | Yes — no RTDB migration |

---

## Safe self-test (one registered device)

1. On the **admin phone**: install PWA, log in as admin, grant notification permission, confirm token appears under FCM devices.
2. Admin → Push Notifications → **Test push** → target **Me** → send once with PWA open (sanity).
3. Fully close the PWA from the app switcher (do **not** Force Stop Chrome).
4. From desktop admin (or another device), send **Test push → Me** again.
5. Expect a system notification without reopening the PWA.
6. Never use target “all customers” for this test.

---

## Android device test results

| Scenario | Result |
|----------|--------|
| 1. PWA open / foreground | Code path preserved; **not re-claimed on a physical device in this session** |
| 2. PWA in background | Expected OK with `webpush.notification` |
| 3. PWA minimized | Same as background |
| 4. PWA closed via app switcher | **Primary fix target** — requires on-device confirmation after deploy |
| 5. Chrome completely closed | Usually OK on Android Chrome if not force-stopped |
| 6. Device locked | Usually OK if notification permission + battery allows |
| 7. Screen off | Same as locked |
| 8. Battery saver | May delay/drop; OS-dependent |
| 9. Permission denied | No tray (by design) |
| 10. Logout / login | Token revoke + re-register paths unchanged |

**Honest status:** Automated unit tests cover payload + SW contract. **Device delivery for closed PWA was not executed on a physical handset in this agent session** — confirm with the self-test above after deploy.

---

## Remaining OS / browser limitations

- **Android Force Stop** of Chrome / the PWA: push disabled until the app is opened again.
- **iOS Safari / iOS PWA:** Web Push support is limited and version-dependent; not the same reliability as Android Chrome.
- **OEM battery killers** (Xiaomi/Huawei/etc.): may delay or drop Web Push.
- **Denied / default notification permission:** no system tray.
- Server `accepted` ≠ proof the tray appeared; client ack still only from open pages.

---

## Production deployment instructions

1. Deploy code (git pull) including `public/firebase-messaging-sw.js`, `.htaccess`, built frontend assets, and `FirebaseService.php`.
2. `php artisan optimize:clear`
3. No new migration required for this fix.
4. On each test phone: open the installed PWA once (so SW updates with `sw=2026-12-18-closed-pwa-v2`), confirm permission still granted.
5. Run closed-PWA self-test (**Me** only).
6. Optional: Chrome DevTools → Application → Service Workers → confirm messaging worker script URL contains `closed-pwa-v2` and status is activated.

---

## Automated tests run

```
PASS Tests\Unit\FirebaseServiceWebPushPayloadTest (2)
PASS Tests\Unit\FirebaseServiceClassifyTest (1)
PASS Tests\Unit\AppLibraryFcmDataBindTest (1)
```
