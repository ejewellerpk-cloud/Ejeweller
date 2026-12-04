import axios from "axios";
import appService from "./appService";

/**
 * Shopperzz web FCM client — DigiMap-aligned.
 *
 * Display contract:
 * - Server sends data-only for web (no web `notification` block).
 * - Background → firebase-messaging-sw.js → registration.showNotification
 * - Foreground → this file → same SW registration.showNotification (always)
 * - In-app toast via hooks.onPayload (navbar)
 */

/** Serialize getToken so one login does not mint many duplicate tokens. */
let syncInFlight = null;
/** Prevent stacking multiple onMessage handlers across remounts. */
let foregroundUnsub = null;
/** Keep the messaging SW registration used for getToken / showNotification. */
let messagingSwRegistration = null;

const DEFAULT_ICON = "/images/required/theme-favicon-logo.png";
const DEFAULT_BADGE = "/images/icons/icon-192x192.png";
const DEFAULT_SOUND = "/audio/notification.mp3";

let soundListenerBound = false;
let lastSoundAt = 0;

/**
 * Web Notification API cannot play a custom mp3.
 * DigiMap/OS tray only uses the system beep (if Windows allows it).
 * Custom sound must be played in the page via HTMLAudioElement.
 */
export function playNotificationSound(soundUrl) {
    const url = String(soundUrl || DEFAULT_SOUND).trim() || DEFAULT_SOUND;
    const now = Date.now();
    // Dedupe double-fire (foreground listener + SW postMessage).
    if (now - lastSoundAt < 800) {
        return;
    }
    lastSoundAt = now;

    try {
        const audio = new Audio(url);
        audio.volume = 1;
        const playPromise = audio.play();
        if (playPromise && typeof playPromise.catch === "function") {
            playPromise.catch((err) => {
                console.warn("[FCM] Sound play blocked/failed:", err?.message || err, url);
            });
        }
        console.info("[FCM] Notification sound playing:", url);
    } catch (e) {
        console.warn("[FCM] Sound error:", e);
    }
}

function bindServiceWorkerSoundListener() {
    if (soundListenerBound || !("serviceWorker" in navigator)) {
        return;
    }
    soundListenerBound = true;
    navigator.serviceWorker.addEventListener("message", (event) => {
        const data = event?.data || {};
        if (data.type === "SHOPPERZ_FCM_SOUND") {
            playNotificationSound(data.sound || DEFAULT_SOUND);
        }
    });
}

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

const PERMISSION_PROMPT_STORAGE = "fcm_permission_prompt_v1";

/**
 * Browser Notification.permission or "unsupported".
 * @returns {"granted"|"denied"|"default"|"unsupported"}
 */
export function getNotificationPermission() {
    if (typeof window === "undefined" || typeof Notification === "undefined") {
        return "unsupported";
    }
    return Notification.permission || "default";
}

export function isNotificationPermissionGranted() {
    return getNotificationPermission() === "granted";
}

function permissionPromptStorageKey(context = "storefront") {
    return `${PERMISSION_PROMPT_STORAGE}:${context}`;
}

export function readPermissionPromptMeta(context = "storefront") {
    try {
        const raw = localStorage.getItem(permissionPromptStorageKey(context));
        return raw ? JSON.parse(raw) : null;
    } catch (e) {
        return null;
    }
}

/**
 * Soft-prompt cooldown after "Not now" / dismissed denied help.
 */
export function markPermissionPromptDismissed(context = "storefront", days = 7) {
    const until = Date.now() + Math.max(1, days) * 86400000;
    try {
        localStorage.setItem(
            permissionPromptStorageKey(context),
            JSON.stringify({
                dismissedAt: Date.now(),
                until,
                permission: getNotificationPermission(),
            })
        );
    } catch (e) {
        // ignore quota / private mode
    }
}

export function clearPermissionPromptDismissal(context = "storefront") {
    try {
        localStorage.removeItem(permissionPromptStorageKey(context));
    } catch (e) {
        // ignore
    }
}

/**
 * Whether to show the in-app soft prompt (never auto-opens the OS dialog).
 */
export function shouldOfferNotificationPermission(context = "storefront") {
    const permission = getNotificationPermission();
    if (permission === "unsupported" || permission === "granted") {
        return false;
    }
    const meta = readPermissionPromptMeta(context);
    if (meta?.until && Date.now() < Number(meta.until)) {
        return false;
    }
    return true;
}

/**
 * Must be called from a user gesture (button click). Never on page load.
 * @returns {Promise<"granted"|"denied"|"default"|"unsupported">}
 */
export async function requestNotificationPermissionFromUser() {
    const current = getNotificationPermission();
    if (current === "unsupported" || current === "granted" || current === "denied") {
        return current;
    }
    try {
        const result = await Notification.requestPermission();
        return result || getNotificationPermission();
    } catch (e) {
        console.warn("[FCM] requestPermission failed:", e);
        return getNotificationPermission();
    }
}

/**
 * Always register the dedicated messaging SW.
 * Never reuse the PWA root `/serviceworker.js` for getToken.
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

    // Force activate latest SW so showNotification uses new handler immediately.
    if (registration.waiting) {
        registration.waiting.postMessage?.({ type: "SKIP_WAITING" });
    }
    try {
        await registration.update();
    } catch (e) {
        // ignore update race
    }

    messagingSwRegistration = registration;
    bindServiceWorkerSoundListener();
    return registration;
}

async function resolveShowRegistration() {
    if (messagingSwRegistration) {
        return messagingSwRegistration;
    }
    if (!("serviceWorker" in navigator)) {
        return null;
    }
    try {
        const regs = await navigator.serviceWorker.getRegistrations();
        const messagingReg =
            regs.find((r) => String(r.scope || "").includes("firebase-cloud-messaging-push-scope")) ||
            regs.find((r) => String(r.active?.scriptURL || "").includes("firebase-messaging-sw")) ||
            null;
        if (messagingReg) {
            messagingSwRegistration = messagingReg;
            return messagingReg;
        }
        return await navigator.serviceWorker.ready;
    } catch (e) {
        return null;
    }
}

/**
 * DigiMap-style: ALWAYS paint OS tray via ServiceWorkerRegistration.showNotification.
 * Do not rely on `new Notification()` — Windows/Chrome often suppress that while focused.
 */
export async function showPushTray({ title, body, icon, image, data = {} } = {}) {
    if (!title) {
        return { ok: false, reason: "empty-title" };
    }
    if (typeof Notification === "undefined" || Notification.permission !== "granted") {
        return { ok: false, reason: "permission" };
    }

    const notificationId = String(
        data.notificationId || `fg-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    );
    const options = {
        body: body || "",
        icon: icon || DEFAULT_ICON,
        badge: DEFAULT_BADGE,
        vibrate: [200, 100, 200],
        tag: `shopperz-${notificationId}`,
        renotify: false,
        requireInteraction: false,
        silent: false,
        timestamp: Date.now(),
        data: {
            ...data,
            notificationId,
            url: data.url || "/",
        },
    };
    if (image) {
        options.image = image;
    }

    try {
        const registration = await resolveShowRegistration();
        if (!registration || typeof registration.showNotification !== "function") {
            throw new Error("No service worker registration for showNotification");
        }
        await registration.showNotification(title, options);
        console.info("[FCM] Tray shown via SW showNotification", {
            notificationId,
            documentHidden: document.hidden,
        });
        // Custom sound (OS tray cannot play /audio/notification.mp3 by itself).
        playNotificationSound(options.data?.sound || DEFAULT_SOUND);
        return { ok: true, via: "serviceWorker", notificationId };
    } catch (e) {
        console.warn("[FCM] SW showNotification failed, trying Notification():", e);
    }

    try {
        // Last resort — may be silent on focused Windows Chrome tabs.
        // eslint-disable-next-line no-new
        new Notification(title, options);
        console.info("[FCM] Tray shown via Notification()");
        playNotificationSound(options.data?.sound || DEFAULT_SOUND);
        return { ok: true, via: "Notification", notificationId };
    } catch (e) {
        console.error("[FCM] All tray show paths failed:", e);
        return { ok: false, reason: "show-failed" };
    }
}

/**
 * Sync FCM web token when permission is already granted.
 * By default does NOT call Notification.requestPermission() (browsers block /
 * punish auto prompts). Pass askPermission:true only from a user gesture.
 *
 * @returns {Promise<null|{messaging, token, app, swRegistration, permission, needsPermission?: boolean}>}
 */
export async function syncWebFcmToken({ settings, onUnauthenticated, askPermission = false } = {}) {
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

    const permissionNow = getNotificationPermission();
    if (permissionNow !== "granted") {
        if (askPermission === true && permissionNow === "default") {
            const asked = await requestNotificationPermissionFromUser();
            if (asked !== "granted") {
                console.warn("[FCM] Notification permission not granted:", asked);
                return {
                    messaging: null,
                    token: null,
                    permission: asked,
                    needsPermission: asked === "default",
                };
            }
        } else {
            console.info("[FCM] Skipping getToken — permission is", permissionNow);
            return {
                messaging: null,
                token: null,
                permission: permissionNow,
                needsPermission: permissionNow === "default",
            };
        }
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

        if (getNotificationPermission() !== "granted") {
            console.warn("[FCM] Notification permission not granted after check.");
            return {
                messaging: null,
                token: null,
                permission: getNotificationPermission(),
                needsPermission: getNotificationPermission() === "default",
            };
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

        bindServiceWorkerSoundListener();

        return {
            messaging,
            token: currentToken,
            app,
            swRegistration,
            permission: "granted",
            needsPermission: false,
        };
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

/**
 * Foreground listener — DigiMap pattern: always show tray via SW.
 */
export function attachForegroundListener(messaging, settings = {}, hooks = {}) {
    if (!messaging) {
        return;
    }

    import("firebase/messaging").then(({ onMessage }) => {
        if (typeof foregroundUnsub === "function") {
            try {
                foregroundUnsub();
            } catch (e) {
                // ignore
            }
            foregroundUnsub = null;
        }

        foregroundUnsub = onMessage(messaging, (payload) => {
            // Prefer data (data-only payload). Fall back to notification block if present.
            const data = payload?.data || {};
            const title = data.title || payload?.notification?.title || "";
            const body = data.body || payload?.notification?.body || "";
            const icon =
                data.icon ||
                settings?.theme_favicon_logo ||
                settings?.theme_logo ||
                DEFAULT_ICON;
            const image = data.image || payload?.notification?.image || "";

            console.info("[FCM] Foreground message — forcing tray show", {
                topic: data.topicName,
                title,
                documentHidden: document.hidden,
            });

            if (title) {
                showPushTray({
                    title,
                    body,
                    icon,
                    image,
                    data: {
                        ...data,
                        url: data.url || "/",
                        sound: data.sound || settings?.notification_audio || DEFAULT_SOUND,
                    },
                });
            } else {
                // Even without title, still attempt configured sound if payload arrived.
                playNotificationSound(data.sound || settings?.notification_audio || DEFAULT_SOUND);
            }

            if (typeof hooks.onPayload === "function") {
                hooks.onPayload(payload, { title, body });
            }
        });
    });
}
