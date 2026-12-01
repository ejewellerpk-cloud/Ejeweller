/* Dedicated FCM worker — DigiMap-style: always paint tray via showNotification.
 * Must stay separate from the PWA /serviceworker.js
 */
importScripts('https://www.gstatic.com/firebasejs/8.10.1/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.10.1/firebase-messaging.js');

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

function generateUniqueId() {
    return `shop-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Always show a system tray notification (DigiMap pattern).
 * Backend should send data-only so this handler owns display in background.
 */
async function showTray(title, body, icon, data, image) {
    const notificationId = String(data?.notificationId || generateUniqueId());
    const existing = await self.registration.getNotifications();
    const isDuplicate = existing.some((n) => String(n.data?.notificationId || '') === notificationId);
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

    console.log('[FCM SW] Showing tray:', { title, notificationId });

    // Ask any open page to play custom mp3 (Web Notifications cannot).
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
    };
}

messaging.onBackgroundMessage((payload) => {
    console.log('[FCM SW] Background message:', payload);
    const parsed = extractFromPayload(payload);
    return showTray(parsed.title, parsed.body, parsed.icon, parsed.data, parsed.image);
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification?.data?.url || '/';
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const client of list) {
                if ('focus' in client) {
                    if (typeof client.navigate === 'function') {
                        client.navigate(url);
                    }
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(url);
            }
        })
    );
});
