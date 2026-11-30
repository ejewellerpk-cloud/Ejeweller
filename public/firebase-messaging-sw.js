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

    const title = payload?.data?.title || 'Notification';
    const options = {
        body: payload?.data?.body || '',
        icon: payload?.data?.icon || DEFAULT_ICON,
        badge: payload?.data?.icon || DEFAULT_ICON,
        data: payload?.data || {},
    };

    self.registration.showNotification(title, options);
});
