# Firebase Cloud Messaging (FCM) — Push Notifications

**Source reference project:** DigiMap (`d:\Data\G GPs\MAPS\Web Maps\Digimap New`)  
**Purpose:** Replicate the same push-notification architecture in another web/PWA project.

This README is an implementation guide, not DigiMap-specific business logic. Copy the **patterns**, then plug in your own Firebase project, VAPID key, and API routes.

---

## 1. Architecture overview

DigiMap uses a **data-only FCM** design:

| Layer | Responsibility |
|--------|----------------|
| **Frontend (PWA)** | Ask permission → get FCM token → save under `users/{uid}/fcmTokens` → show system notification in foreground + background |
| **Service Worker** | Hosts Firebase Messaging; handles background messages + notification click |
| **Backend (Express + firebase-admin)** | Reads tokens from RTDB → sends push via Admin SDK → removes invalid tokens |

```
┌─────────────┐     getToken + save      ┌──────────────────────┐
│  Web / PWA  │ ───────────────────────► │ RTDB                 │
│  + SW       │                          │ users/{uid}/fcmTokens│
└──────▲──────┘                          └──────────▲───────────┘
       │ showNotification                            │ read tokens
       │ (FG + BG)                                   │
┌──────┴──────┐     admin.messaging().send   ┌───────┴───────────┐
│ Browser OS  │ ◄─────────────────────────── │ Express Backend  │
│ tray        │     data: { title, body… }   │ firebase-admin   │
└─────────────┘                              └──────────────────┘
```

### Critical design rule

**Do not send a top-level `notification` block from the backend.**

Put `title` / `body` inside `data` only. Then:

- Foreground: your `onMessage` handler shows the tray notification
- Background: SW `onBackgroundMessage` shows the tray notification
- You avoid double-notifications and keep full UI control

---

## 2. Dependencies

### Frontend (`package.json`)

```json
{
  "dependencies": {
    "firebase": "^10.7.0"
  }
}
```

### Backend (`package.json`)

```json
{
  "dependencies": {
    "firebase-admin": "^11.11.1",
    "express": "^4.x"
  }
}
```

### Service Worker CDN (compat)

Inside `public/service-worker.js`:

```js
importScripts('https://www.gstatic.com/firebasejs/10.7.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.7.0/firebase-messaging-compat.js');
```

Use the **same major Firebase version** on client, SW CDN, and (where practical) admin.

---

## 3. Firebase Console setup (once per project)

1. Create / open a Firebase project.
2. Enable **Cloud Messaging**.
3. Add a **Web app** → copy `firebaseConfig`.
4. Generate a **Web Push certificate (VAPID key)**  
   Firebase Console → Project settings → Cloud Messaging → Web Push certificates.
5. For backend: create a **service account** JSON  
   Project settings → Service accounts → Generate new private key.
6. Enable **Realtime Database** (or adapt paths if you use Firestore).

> DigiMap hardcodes config + VAPID in source. For a new project, prefer env vars (`VITE_*` / `.env`).

---

## 4. RTDB data model

```
users/{uid}/fcmTokens/{tokenStorageKey}
  token: string              # full FCM registration token
  dateTime: string           # human readable
  registeredAt: string       # ISO
  userAgent: string
  platform: string
  language: string
  source: 'web_app'
  deviceId: string           # optional; helps prune duplicates
```

### Token storage key

Deterministic key (not `push()` random IDs):

```js
function hashString(value) {
  let hash = 0;
  for (let i = 0; i < value.length; i += 1) {
    hash = ((hash << 5) - hash) + value.charCodeAt(i);
    hash |= 0;
  }
  return Math.abs(hash).toString(36);
}

function getTokenStorageKey(token) {
  const normalized = String(token || '');
  return `tok_${hashString(normalized)}_${normalized.length}`;
}
```

### Why multi-token map?

One user can have phone + desktop. Each device gets its own entry. On send, fan-out to all valid tokens.

### Optional slim index (admin UI speed)

```
usersList/{uid}
  _hasFcmTokens: boolean
  _fcmTokenCount: number
```

---

## 5. Frontend implementation checklist

### 5.1 Firebase app + messaging instance

**File idea:** `src/services/firebase.js`

```js
import { initializeApp } from 'firebase/app';
import { getDatabase } from 'firebase/database';
import { getAuth } from 'firebase/auth';
import { getMessaging, isSupported } from 'firebase/messaging';

export const firebaseConfig = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY,
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN,
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID,
  databaseURL: import.meta.env.VITE_FIREBASE_DATABASE_URL,
  storageBucket: import.meta.env.VITE_FIREBASE_STORAGE_BUCKET,
  messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID,
  appId: import.meta.env.VITE_FIREBASE_APP_ID,
};

const app = initializeApp(firebaseConfig);
export const db = getDatabase(app);
export const auth = getAuth(app);

let messagingInstance = null;
export const getMessagingInstance = async () => {
  if (!messagingInstance) {
    const supported = await isSupported();
    if (supported) messagingInstance = getMessaging(app);
  }
  return messagingInstance;
};
```

### 5.2 FCM client module

**File idea:** `src/utils/fcmClient.js`  
**DigiMap source:** `Frontend/src/utils/fcmClient.js`

Required behaviors:

1. **Single-flight `getToken`** — never call `getToken` in parallel (creates 3–7 tokens per login).
2. Request `Notification.permission` if not granted; abort if denied.
3. Pass your **existing PWA service worker registration** into `getToken`:

```js
await getToken(messaging, {
  vapidKey: import.meta.env.VITE_FIREBASE_VAPID_KEY,
  serviceWorkerRegistration: await navigator.serviceWorker.getRegistration('/service-worker.js')
    || await navigator.serviceWorker.ready,
});
```

4. Save under `users/{uid}/fcmTokens/{tok_*}`.
5. **Prune duplicates** for same token / same `deviceId` / same `userAgent` without deviceId.
6. **Foreground listener:**

```js
onMessage(messaging, async (payload) => {
  const data = payload?.data || {};
  const title = data.title || 'Notification';
  const body = data.body || '';
  const tag = `app-${data.notificationId || Date.now()}`;
  const reg = await navigator.serviceWorker.ready;
  await reg.showNotification(title, {
    body,
    icon: '/icon-192x192.png',
    tag,
    data: { url: data.url || '/', ...data },
  });
});
```

### 5.3 When to register the token

DigiMap pattern (recommended):

- After successful Firebase Auth (login **or** session restore)
- Call once: `setupForegroundFcmListener()`
- Call: `syncUserFcmToken(uid)`

Do **not** require push permission before the user can use the app. Keep UX non-blocking.

### 5.4 Service worker

**File:** `public/service-worker.js`  
**DigiMap source:** `Frontend/public/service-worker.js`

DigiMap does **not** use a separate `firebase-messaging-sw.js`. FCM lives in the main SW.

Minimal FCM pieces to add to your SW:

```js
importScripts('https://www.gstatic.com/firebasejs/10.7.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.7.0/firebase-messaging-compat.js');

firebase.initializeApp({
  apiKey: '...',
  authDomain: '...',
  projectId: '...',
  messagingSenderId: '...',
  appId: '...',
  // storageBucket optional in SW
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage((payload) => {
  const data = payload?.data || {};
  const title = data.title || 'Notification';
  const body = data.body || '';
  const notificationId = data.notificationId || String(Date.now());
  return self.registration.showNotification(title, {
    body,
    icon: '/icon-192x192.png',
    tag: `app-${notificationId}`,
    data: {
      url: data.url || '/',
      notificationId,
      ...data,
    },
  });
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = event.notification?.data?.url || '/';
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const client of list) {
        if ('focus' in client) {
          client.navigate?.(url);
          return client.focus();
        }
      }
      if (clients.openWindow) return clients.openWindow(url);
    })
  );
});
```

Register SW from app entry (e.g. `index.jsx`):

```js
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/service-worker.js');
}
```

### 5.5 PWA icons

Put at least:

- `/icon-192x192.png`
- `/icon-512x512.png`

Reference them from `manifest.json` and notification `icon`.

---

## 6. Backend implementation checklist

### 6.1 Admin SDK init

```js
const admin = require('firebase-admin');
const serviceAccount = require('./serviceAccountKey.json');

admin.initializeApp({
  credential: admin.credential.cert(serviceAccount),
  databaseURL: process.env.FIREBASE_DATABASE_URL,
});
```

### 6.2 Extract tokens helper

**DigiMap source:** `Backend/utils/fcmTokenManager.js`

```js
function extractValidTokens(fcmTokens) {
  if (!fcmTokens) return [];
  const values = Array.isArray(fcmTokens) ? fcmTokens : Object.values(fcmTokens);
  return values
    .map((v) => {
      if (v && typeof v === 'object' && v.token) return String(v.token);
      if (typeof v === 'string' && v.trim()) return v.trim();
      return null;
    })
    .filter(Boolean);
}
```

### 6.3 Send one push (canonical)

**DigiMap source:** `Backend/utils/notifications.js` → `sendPushNotification`

```js
async function sendPushNotification(token, title, body, data = {}) {
  const notificationId = String(Date.now());
  const message = {
    token,
    data: {
      title: String(title),
      body: String(body),
      notificationId,
      ...Object.fromEntries(
        Object.entries(data).map(([k, v]) => [k, String(v)])
      ),
    },
  };

  try {
    await admin.messaging().send(message);
    return { success: true, notificationId };
  } catch (error) {
    if (
      error.code === 'messaging/invalid-argument' ||
      error.code === 'messaging/registration-token-not-registered'
    ) {
      return { success: false, invalidToken: true, error: error.message };
    }
    return { success: false, error: error.message };
  }
}
```

### 6.4 Send to a user (all devices)

```js
async function sendPushToUser(db, userId, title, body, data = {}) {
  const snap = await db.ref(`users/${userId}/fcmTokens`).once('value');
  if (!snap.exists()) return { sent: 0, failed: 0 };

  const tokens = extractValidTokens(snap.val());
  let sent = 0;
  let failed = 0;

  for (const token of tokens) {
    const result = await sendPushNotification(token, title, body, data);
    if (result.success) {
      sent += 1;
    } else {
      failed += 1;
      if (result.invalidToken) {
        await removeInvalidToken(db, userId, token);
      }
    }
  }
  return { sent, failed };
}
```

### 6.5 Remove invalid token

Match either object `{ token }` or legacy string value; delete that map key under `users/{uid}/fcmTokens`.

### 6.6 Optional: push to all admins

DigiMap reads slim `usersList`, filters `role === 'admin'`, then fans out each admin’s `fcmTokens`.

---

## 7. Suggested API routes for a new project

You can mirror DigiMap’s style:

| Method | Route | Purpose |
|--------|--------|---------|
| `POST` | `/send-push` | Send to one `userId` (title, body, data) |
| `POST` | `/send-bulk-push` | Send to many `userIds` |
| `POST` | `/delete-fcm-token` | Logout cleanup (optional) |

Example body:

```json
{
  "userId": "abc123",
  "title": "Payment received",
  "body": "Rs. 3,000 confirmed",
  "data": {
    "type": "payment",
    "url": "/dashboard"
  }
}
```

Always stringify every `data` value before Admin SDK send.

---

## 8. DigiMap trigger map (what they push for)

Use this as a product checklist when wiring your own events:

| Event | Audience | Notes |
|-------|----------|--------|
| Assignment add/remove | Target user | From Manage Halqas UI → API |
| Halqa/mouza request | Admins | User request modal |
| Request approve/reject | Target user | Admin action |
| Payment received/updated | Target user | Admin / online payment |
| Online payment success | Admins + payer | Subscription activation |
| Account status Active/Disabled | Target user | Inside update-user |
| Expiry reminders (7d/2d/1d/today/after) | Users | HTTP cron endpoint |
| Daily/weekly/monthly revenue summary | Admins | HTTP cron endpoints |
| Bulk admin notification | Selected users | Admin UI |
| Welcome push | User | Optional (DigiMap often emails first) |
| Force logout | — | **Not push** — RTDB realtime flag |

**Separate concept:** DigiMap also has in-app `adminNotifications/{adminId}` (RTDB inbox). That is **not** FCM. Keep inbox and push as two channels.

---

## 9. Foreground vs background (must get right)

| App state | Handler | Action |
|-----------|---------|--------|
| Open / focused | `onMessage` in page JS | Call `registration.showNotification(...)` |
| Background / killed | `messaging.onBackgroundMessage` in SW | `showNotification(...)` |
| User clicks tray | `notificationclick` in SW | Focus existing tab or `openWindow(data.url)` |

Use a unique `tag` / `notificationId` to reduce duplicate banners.

---

## 10. Common pitfalls (learned from DigiMap)

1. **Parallel `getToken()`** → many duplicate tokens per login. Serialize with a promise lock.
2. **Sending `notification` + `data`** → browser auto-shows + your SW shows = doubles.
3. **Separate `firebase-messaging-sw.js` while using a custom SW** → token attached to wrong SW. Prefer one SW and pass its registration into `getToken`.
4. **Non-string `data` values** → Admin SDK rejects / fails. Always `String(value)`.
5. **Never prune invalid tokens** → silent failures grow over time.
6. **HTTPS required** for Web Push (localhost OK for dev).
7. **Permission denied** → don’t spam re-prompts; teach user to enable in browser settings.
8. **iOS Safari** needs Add to Home Screen / supported PWA conditions for reliable web push.

---

## 11. DigiMap source file map

Copy/adapt from these paths in DigiMap:

| Area | Path |
|------|------|
| Client FCM | `Frontend/src/utils/fcmClient.js` |
| Firebase init | `Frontend/src/services/firebase.js` |
| Auth bootstrap (when token sync runs) | `Frontend/src/context/AuthContext.jsx` |
| Permission UX helper | `Frontend/src/components/Common/NotificationGate.jsx` |
| Service worker + background FCM | `Frontend/public/service-worker.js` |
| Send + admin fan-out | `Backend/utils/notifications.js` |
| Token extract / cleanup helpers | `Backend/utils/fcmTokenManager.js` |
| HTTP notify routes | `Backend/routes/notifications.js` |
| Admin SDK boot | `Backend/index.js` + `Backend/serviceAccountKey.json` |
| Frontend API wrappers | `Frontend/src/services/api.js` |

**Legacy / avoid copying:**

- `Frontend/src/utils/fcmTokenUtils.js` (singular `fcmToken`, unused)
- Unused login-notification client helpers that are not imported

---

## 12. Minimal build order (new project)

1. Firebase project + VAPID + service account  
2. Frontend Firebase init + SW register  
3. Embed FCM in SW (`onBackgroundMessage` + click)  
4. `fcmClient`: permission → getToken → save → prune  
5. Call sync after login  
6. Backend Admin SDK + `sendPushNotification`  
7. One test route: send to current user’s tokens  
8. Wire real product events  
9. Add invalid-token cleanup  
10. Optional: bulk send + admin fan-out + cron reminders  

---

## 13. Quick test plan

1. Login on Chrome (HTTPS or localhost).  
2. Allow notifications.  
3. Confirm RTDB path `users/{uid}/fcmTokens` has one entry.  
4. From backend, send data-only message to that token.  
5. App **open** → tray notification appears (foreground path).  
6. App **background** → tray notification appears (SW path).  
7. Click notification → opens/focuses correct URL.  
8. Delete token in Firebase Console / invalidate → next send removes bad token from RTDB.

---

## 14. Env template (recommended for new project)

```env
# Frontend (.env)
VITE_FIREBASE_API_KEY=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_DATABASE_URL=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_MESSAGING_SENDER_ID=
VITE_FIREBASE_APP_ID=
VITE_FIREBASE_VAPID_KEY=

# Backend
FIREBASE_DATABASE_URL=
# serviceAccountKey.json kept outside git
```

---

## 15. Summary

To reimplement DigiMap-style push in another project:

1. **Data-only FCM** (`title`/`body` in `data`)  
2. **One service worker** hosts messaging  
3. **Multi-device tokens** under `users/{uid}/fcmTokens`  
4. **Serialized getToken + prune**  
5. **Backend fan-out + invalid token cleanup**  
6. **Show notifications yourself** in both FG and BG  

That is the complete reusable core. Business events (payments, assignments, expiry) are just callers of `sendPushToUser` / `sendPushToAdmins`.
