import axios from "axios";
import appService from "./appService";

/** Serialize getToken so one login does not mint many duplicate tokens. */
let syncInFlight = null;

export function buildFirebaseConfig(settings = {}) {
    const config = {
        apiKey: settings.notification_fcm_api_key,
        authDomain: settings.notification_fcm_auth_domain,
        projectId: settings.notification_fcm_project_id,
        storageBucket: settings.notification_fcm_storage_bucket,
        messagingSenderId: settings.notification_fcm_messaging_sender_id,
        appId: settings.notification_fcm_app_id,
    };
    if (settings.notification_fcm_measurement_id) {
        config.measurementId = settings.notification_fcm_measurement_id;
    }
    return config;
}

export function hasFirebaseMessagingConfig(settings = {}) {
    return Boolean(
        settings?.notification_fcm_api_key &&
            settings?.notification_fcm_auth_domain &&
            settings?.notification_fcm_project_id &&
            settings?.notification_fcm_storage_bucket &&
            settings?.notification_fcm_messaging_sender_id &&
            settings?.notification_fcm_app_id
    );
}

/**
 * Always register the dedicated messaging SW.
 * Never reuse the PWA root `/serviceworker.js` — it has no FCM handlers, so
 * data-only pushes bound to it are silently dropped.
 */
export async function registerMessagingServiceWorker(firebaseConfig = {}) {
    if (!("serviceWorker" in navigator)) {
        return null;
    }

    const params = new URLSearchParams(
        Object.entries(firebaseConfig).filter(([, value]) => Boolean(value))
    );
    const scriptUrl = `/firebase-messaging-sw.js?${params.toString()}`;

    return navigator.serviceWorker.register(scriptUrl, {
        scope: "/firebase-cloud-messaging-push-scope",
    });
}

export async function syncWebFcmToken({ settings, onUnauthenticated } = {}) {
    if (!hasFirebaseMessagingConfig(settings)) {
        return null;
    }
    if (!settings?.notification_fcm_public_vapid_key) {
        console.warn("[FCM] Missing public VAPID key — cannot getToken.");
        return null;
    }
    if (!("Notification" in window) || !("serviceWorker" in navigator)) {
        return null;
    }

    if (syncInFlight) {
        return syncInFlight;
    }

    syncInFlight = (async () => {
        const [{ initializeApp, getApps, getApp }, { getMessaging, getToken, isSupported }] =
            await Promise.all([import("firebase/app"), import("firebase/messaging")]);

        if (typeof isSupported === "function" && !(await isSupported())) {
            console.warn("[FCM] Messaging not supported in this browser.");
            return null;
        }

        const firebaseConfig = buildFirebaseConfig(settings);
        const app = getApps().length ? getApp() : initializeApp(firebaseConfig);
        const messaging = getMessaging(app);

        const permission =
            Notification.permission === "granted"
                ? "granted"
                : await Notification.requestPermission();
        if (permission !== "granted") {
            console.warn("[FCM] Notification permission not granted:", permission);
            return null;
        }

        const swRegistration = await registerMessagingServiceWorker(firebaseConfig);
        const currentToken = await getToken(messaging, {
            vapidKey: settings.notification_fcm_public_vapid_key,
            ...(swRegistration ? { serviceWorkerRegistration: swRegistration } : {}),
        });

        if (!currentToken) {
            console.warn("[FCM] getToken returned empty.");
            return null;
        }

        localStorage.setItem("fcm_web_token", currentToken);

        try {
            await axios.post("/frontend/device-token/web", {
                token: currentToken,
                platform: "web",
                device_id: appService.fcmDeviceId(),
                device_name: appService.fcmDeviceName(),
            });
        } catch (error) {
            const status = error?.response?.status;
            const message = error?.response?.data?.message;
            if (status === 401 || message === "Unauthenticated.") {
                if (typeof onUnauthenticated === "function") {
                    onUnauthenticated(error);
                }
            } else {
                console.warn("[FCM] Failed to save token on server:", message || error);
            }
            throw error;
        }

        return { messaging, token: currentToken, app };
    })()
        .catch((error) => {
            console.error("[FCM] Token sync failed:", error);
            return null;
        })
        .finally(() => {
            syncInFlight = null;
        });

    return syncInFlight;
}

export function attachForegroundListener(messaging, settings = {}, hooks = {}) {
    if (!messaging) {
        return;
    }

    import("firebase/messaging").then(({ onMessage }) => {
        onMessage(messaging, (payload) => {
            const title = payload?.notification?.title || payload?.data?.title;
            const body = payload?.notification?.body || payload?.data?.body;
            const icon =
                payload?.data?.icon ||
                settings?.theme_favicon_logo ||
                settings?.theme_logo ||
                "/images/required/theme-favicon-logo.png";

            if (title) {
                try {
                    new Notification(title, {
                        body: body || "",
                        icon,
                        badge: icon,
                        tag: `app-${payload?.data?.notificationId || Date.now()}`,
                        data: { url: payload?.data?.url || "/", ...(payload?.data || {}) },
                    });
                } catch (e) {
                    // Ignore Notification constructor failures (e.g. insecure context).
                }
            }

            if (typeof hooks.onPayload === "function") {
                hooks.onPayload(payload, { title, body });
            }
        });
    });
}
