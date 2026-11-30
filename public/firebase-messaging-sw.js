/* Dedicated FCM worker — must stay separate from the PWA /serviceworker.js */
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

messaging.onBackgroundMessage((payload) => {
    // Browser already paints system tray for notification payloads.
    if (payload && payload.notification) {
        return;
    }

    const data = payload?.data || {};
    const title = data.title || 'Notification';
    const options = {
        body: data.body || '',
        icon: data.icon || DEFAULT_ICON,
        badge: data.icon || DEFAULT_ICON,
        tag: `app-${data.notificationId || data.topicName || Date.now()}`,
        data: {
            url: data.url || '/',
            ...data,
        },
    };

    return self.registration.showNotification(title, options);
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
