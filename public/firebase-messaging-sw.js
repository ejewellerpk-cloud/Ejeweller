importScripts('https://www.gstatic.com/firebasejs/8.10.1/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.10.1/firebase-messaging.js');

const config = {
    apiKey: "AIzaSyBGzuLCCMSABotWASYTSzYK3fAiQ39w5R8",
    authDomain: "shopperz-fe4ea.firebaseapp.com",
    projectId: "shopperz-fe4ea",
    storageBucket: "shopperz-fe4ea.appspot.com",
    messagingSenderId: "308737311204",
    appId: "1:308737311204:web:b7079c17fa6bf8d31bc7f1",
    measurementId: "G-T1CSXVXREN",
};

firebase.initializeApp(config);
const messaging = firebase.messaging();

const DEFAULT_ICON = '/images/required/theme-favicon-logo.png';

messaging.onBackgroundMessage((payload) => {
    // Messages that already include a `notification` block are shown by the browser.
    // Calling showNotification again causes duplicate system notifications.
    if (payload && payload.notification) {
        return;
    }

    const data = payload?.data || {};
    const title = data.title || 'Notification';
    const options = {
        body: data.body || '',
        icon: data.icon || DEFAULT_ICON,
        badge: data.icon || DEFAULT_ICON,
        tag: `app-${data.notificationId || Date.now()}`,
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
