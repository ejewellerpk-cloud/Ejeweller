import axios from "axios";
import appService from "./appService";

/** Serialize getToken so one login does not mint many duplicate tokens. */
let syncInFlight = null;
/** Prevent stacking multiple onMessage handlers across remounts. */
let foregroundUnsub = null;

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
 * Never reuse the PWA root `/serviceworker.js` — tokens bound there historically
 * dropped data-only pushes; we still refuse to call getToken without this SW.
 */
export async function registerMessagingServiceWorker(firebaseConfig = {}) {
    if (!("serviceWorker" in navigator)) {
        return null;
    }

    const params = new URLSearchParams(
        Object.entries(firebaseConfig).filter(([, value]) => Boolean(value))
    );
    const scriptUrl = `/firebase-messaging-sw.js?${params.toString()}`;

    const registration = await navigator.serviceWorker.register(scriptUrl, {
        scope: "/firebase-cloud-messaging-push-scope",
    });

    // Wait until the messaging worker is active enough for push subscription.
    if (registration.installing) {
        await new Promise((resolve) => {
            const worker = registration.installing;
            worker.addEventListener("statechange", () => {
                if (worker.state === "activated" || worker.state === "redundant") {
                    resolve();
                }
            });
        });
    }

    return registration;
}

export async function syncWebFcmToken({ settings, onUnauthenticated } = {}) {
    if (!hasFirebaseMessagingConfig(settings)) {
        console.warn("[FCM] Incomplete Firebase web config — skip token sync.");
        return null;
    }
    if (!settings?.notification_fcm_public_vapid_key) {
        console.warn("[FCM] Missing public VAPID key — cannot getToken.");
        return null;
    }
    if (!("Notification" in window) || !("serviceWorker" in navigator)) {
        console.warn("[FCM] Notification or ServiceWorker API unavailable.");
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

        let swRegistration;
        try {
            swRegistration = await registerMessagingServiceWorker(firebaseConfig);
        } catch (swError) {
            console.error("[FCM] Dedicated messaging SW registration failed:", swError);
            throw swError;
        }

        if (!swRegistration) {
            console.error("[FCM] Aborting getToken — messaging SW registration missing.");
            return null;
        }

        // CRITICAL: always pass the dedicated SW. Never let Firebase default to PWA /serviceworker.js.
        const currentToken = await getToken(messaging, {
            vapidKey: settings.notification_fcm_public_vapid_key,
            serviceWorkerRegistration: swRegistration,
        });

        if (!currentToken) {
            console.warn("[FCM] getToken returned empty.");
            return null;
        }

        localStorage.setItem("fcm_web_token", currentToken);
        console.info("[FCM] Token minted; saving to server…", {
            device_id: appService.fcmDeviceId(),
            token_tail: currentToken.slice(-8),
        });

        try {
            await axios.post("/frontend/device-token/web", {
                token: currentToken,
                platform: "web",
                device_id: appService.fcmDeviceId(),
                device_name: appService.fcmDeviceName(),
            });
            console.info("[FCM] Token registered on server.");
        } catch (error) {
            const status = error?.response?.status;
            const message = error?.response?.data?.message;
            if (status === 401 || message === "Unauthenticated.") {
                console.warn("[FCM] Token save unauthenticated.");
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
            // Always clear so a failed attempt can retry later.
            syncInFlight = null;
        });

    return syncInFlight;
}

/**
 * Show an OS tray notification while the page is focused.
 * Prefer SW registration.showNotification — `new Notification()` often creates
 * an object (and logs success) but Windows/Chrome suppress the toast when the
 * originating tab has focus.
 */
async function showForegroundTrayNotification(title, options = {}) {
    if (!title || typeof Notification === "undefined" || Notification.permission !== "granted") {
        return { ok: false, via: null };
    }

    const opts = {
        body: options.body || "",
        icon: options.icon,
        badge: options.badge || options.icon,
        tag: options.tag || `app-${Date.now()}`,
        data: options.data || {},
        requireInteraction: true,
        silent: false,
    };

    try {
        if ("serviceWorker" in navigator) {
            const regs = await navigator.serviceWorker.getRegistrations();
            const messagingReg =
                regs.find((r) => String(r.scope || "").includes("firebase-cloud-messaging-push-scope")) ||
                regs.find((r) => String(r.active?.scriptURL || "").includes("firebase-messaging-sw")) ||
                null;
            if (messagingReg) {
                await messagingReg.showNotification(title, opts);
                console.info("[FCM] Foreground tray via SW showNotification.");
                return { ok: true, via: "serviceWorker" };
            }
        }
    } catch (e) {
        console.warn("[FCM] SW showNotification failed:", e);
    }

    try {
        const n = new Notification(title, opts);
        console.info("[FCM] Foreground tray Notification created.", {
            // Chrome may still hide toast while document has focus.
            documentHidden: document.hidden,
            visibilityState: document.visibilityState,
        });
        return { ok: true, via: "Notification", notification: n };
    } catch (e) {
        console.warn("[FCM] Foreground Notification constructor failed:", e);
        return { ok: false, via: null };
    }
}

export function attachForegroundListener(messaging, settings = {}, hooks = {}) {
    if (!messaging) {
        return;
    }

    import("firebase/messaging").then(({ onMessage }) => {
        if (typeof foregroundUnsub === "function") {
            try {
                foregroundUnsub();
            } catch (e) {
                // ignore unsubscribe failures
            }
            foregroundUnsub = null;
        }

        foregroundUnsub = onMessage(messaging, (payload) => {
            const title = payload?.notification?.title || payload?.data?.title;
            const body = payload?.notification?.body || payload?.data?.body;
            const icon =
                payload?.data?.icon ||
                settings?.theme_favicon_logo ||
                settings?.theme_logo ||
                "/images/required/theme-favicon-logo.png";

            console.info("[FCM] Foreground message", {
                topic: payload?.data?.topicName,
                title,
                hasNotificationBlock: Boolean(payload?.notification),
                documentHidden: document.hidden,
                visibilityState: document.visibilityState,
            });

            if (title && Notification.permission === "granted") {
                showForegroundTrayNotification(title, {
                    body: body || "",
                    icon,
                    badge: icon,
                    tag: `app-${payload?.data?.notificationId || payload?.data?.topicName || Date.now()}`,
                    data: { url: payload?.data?.url || "/", ...(payload?.data || {}) },
                }).then((result) => {
                    if (!result.ok) {
                        console.warn("[FCM] Could not show foreground tray notification.");
                    } else if (!document.hidden) {
                        console.info(
                            "[FCM] Tab is focused — Windows/Chrome may hide the OS toast. Check Action Center, or switch tab and retest. In-app toast should still appear."
                        );
                    }
                });
            } else if (title) {
                console.warn("[FCM] Skipped tray Notification — permission:", Notification.permission);
            }

            if (typeof hooks.onPayload === "function") {
                hooks.onPayload(payload, { title, body });
            }
        });
    });
}
