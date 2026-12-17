/* Dedicated FCM worker — closed-PWA / background tray owner.
 * Must stay separate from the PWA /serviceworker.js
 * Firebase compat SDK major must match package.json `firebase` (10.x).
 *
 * Display contract (v2 — closed-app reliable):
 * - Backend sends webpush.notification + data (see FirebaseService).
 * - When payload.notification is present, the browser/OS paints the tray
 *   even if no page is open — do NOT call showNotification again.
 * - Data-only payloads still call showNotification (desktop / legacy).
 */
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');

const SW_BUILD = '2026-12-18-closed-pwa-v2';
const params = new URL(self.location.href).searchParams;
const fallback = {
    apiKey: 'AIzaSyBGzuLCCMSABotWASYTSzYK3fAiQ39w5R8',
    authDomain: 'shopperz-fe4ea.firebaseapp.com',
    projectId: 'shopperz-fe4ea',
    storageBucket: 'shopperz-fe4ea.appspot.com',
    messagingSenderId: '308737311204',
    appId: '1:308737311204:web:b7079c17fa6bf8d31bc7f1',
    measurementId: 'G-T1CSXVXREN',
};

const config = {
    apiKey: params.get('apiKey') || fallback.apiKey,
    authDomain: params.get('authDomain') || fallback.authDomain,
    projectId: params.get('projectId') || fallback.projectId,
    storageBucket: params.get('storageBucket') || fallback.storageBucket,
    messagingSenderId: params.get('messagingSenderId') || fallback.messagingSenderId,
    appId: params.get('appId') || fallback.appId,
    measurementId: params.get('measurementId') || fallback.measurementId,
};

firebase.initializeApp(config);
const messaging = firebase.messaging();

const DEFAULT_ICON = '/images/required/theme-favicon-logo.png';
const DEFAULT_BADGE = '/images/icons/icon-192x192.png';

self.addEventListener('install', (event) => {
    console.log('[FCM SW] install', SW_BUILD);
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    console.log('[FCM SW] activate', SW_BUILD);
    event.waitUntil(self.clients.claim());
});

self.addEventListener('message', (event) => {
    if (event?.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

function generateUniqueId() {
    return `shop-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Paint system tray via ServiceWorkerRegistration.showNotification.
 * Used only for data-only FCM payloads (browser will not auto-display those).
 */
async function showTray(title, body, icon, data, image) {
    const notificationId = String(data?.notificationId || generateUniqueId());
    const existing = await self.registration.getNotifications();
    const isDuplicate = existing.some((n) => {
        const existingId = String(n.data?.notificationId || n.tag || '');
        return existingId === notificationId || existingId === `shopperz-${notificationId}`;
    });
    if (isDuplicate) {
        console.log('[FCM SW] Duplicate skipped:', notificationId);
        return;
    }

    const options = {
        body: body || '',
        icon: icon || DEFAULT_ICON,
        badge: DEFAULT_BADGE,
        vibrate: [200, 100, 200],
        tag: `shopperz-${notificationId}`,
        renotify: false,
        requireInteraction: false,
        silent: false,
        timestamp: Date.now(),
        data: {
            ...(data || {}),
            notificationId,
            url: (data && data.url) || '/',
        },
    };
    if (image) {
        options.image = image;
    }

    console.log('[FCM SW] Showing tray (data-only path):', { title, notificationId, build: SW_BUILD });

    const soundUrl = (data && (data.sound || data.soundUrl)) || '/audio/notification.mp3';
    eventWaitClientsPlaySound(soundUrl);

    return self.registration.showNotification(title || 'Notification', options);
}

function eventWaitClientsPlaySound(soundUrl) {
    self.clients
        .matchAll({ type: 'window', includeUncontrolled: true })
        .then((list) => {
            list.forEach((client) => {
                try {
                    client.postMessage({ type: 'SHOPPERZ_FCM_SOUND', sound: soundUrl });
                } catch (e) {
                    // ignore
                }
            });
        })
        .catch(() => {});
}

function extractFromPayload(payload) {
    const data = payload?.data || {};
    const notif = payload?.notification || {};
    return {
        title: data.title || notif.title || 'Notification',
        body: data.body || notif.body || '',
        icon: data.icon || notif.icon || DEFAULT_ICON,
        image: data.image || notif.image || '',
        data,
        hasNotificationBlock: Boolean(
            (notif && (notif.title || notif.body)) ||
                (payload && payload.notification && (payload.notification.title || payload.notification.body))
        ),
    };
}

/**
 * Resolve absolute click URL for notificationclick / fcm_options.link.
 */
function resolveClickUrl(raw) {
    const value = String(raw || '/').trim() || '/';
    if (/^https?:\/\//i.test(value)) {
        return value;
    }
    try {
        return new URL(value.startsWith('/') ? value : `/${value}`, self.location.origin).href;
    } catch (e) {
        return self.location.origin + '/';
    }
}

messaging.onBackgroundMessage((payload) => {
    console.log('[FCM SW] Background message:', SW_BUILD, payload);

    const parsed = extractFromPayload(payload);

    // Closed/background reliability path: when FCM includes a notification
    // (webpush.notification / top-level notification), Chrome paints the tray
    // without a page. Calling showNotification again causes duplicates.
    if (parsed.hasNotificationBlock) {
        console.log('[FCM SW] Notification payload present — browser owns tray display');
        const soundUrl = parsed.data.sound || parsed.data.soundUrl || '/audio/notification.mp3';
        eventWaitClientsPlaySound(soundUrl);
        return;
    }

    // Data-only fallback (desktop / older senders).
    return showTray(parsed.title, parsed.body, parsed.icon, parsed.data, parsed.image);
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl =
        event.notification?.data?.url ||
        event.notification?.data?.click_action ||
        event.notification?.data?.link ||
        '/';
    const url = resolveClickUrl(rawUrl);

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const client of list) {
                if ('focus' in client) {
                    if (typeof client.navigate === 'function') {
                        try {
                            client.navigate(url);
                        } catch (e) {
                            // navigate can fail cross-origin; fall through to openWindow
                        }
                    }
                    return client.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(url);
            }
        })
    );
});
