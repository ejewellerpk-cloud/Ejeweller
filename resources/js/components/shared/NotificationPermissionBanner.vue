<template>
    <transition name="notif-perm-fade">
        <aside
            v-if="visible"
            class="notif-perm-banner"
            :class="bannerToneClass"
            role="dialog"
            aria-labelledby="notif-perm-title"
            aria-describedby="notif-perm-body"
        >
            <div class="notif-perm-icon" aria-hidden="true">
                <i class="lab lab-line-notification"></i>
            </div>

            <div class="notif-perm-copy min-w-0">
                <h3 id="notif-perm-title" class="notif-perm-title">
                    {{ titleText }}
                </h3>
                <p id="notif-perm-body" class="notif-perm-body">
                    {{ bodyText }}
                </p>
                <p v-if="showDeniedHelp" class="notif-perm-help">
                    {{ deniedHelpText }}
                </p>
                <p v-if="syncFailed && !showDeniedHelp" class="notif-perm-error" role="alert">
                    {{ syncFailedText }}
                </p>
            </div>

            <div class="notif-perm-actions">
                <button
                    v-if="!showDeniedHelp"
                    type="button"
                    class="notif-perm-btn notif-perm-btn-primary"
                    :disabled="busy"
                    @click="onAllow"
                >
                    <i v-if="busy" class="fa-solid fa-spinner fa-spin"></i>
                    <span>{{ allowLabel }}</span>
                </button>
                <button
                    type="button"
                    class="notif-perm-btn notif-perm-btn-ghost"
                    :disabled="busy"
                    @click="onDismiss"
                >
                    {{ dismissLabel }}
                </button>
            </div>
        </aside>
    </transition>
</template>

<script>
import {
    getNotificationPermission,
    markPermissionPromptDismissed,
    requestNotificationPermissionFromUser,
    shouldOfferNotificationPermission,
    syncWebFcmToken,
    attachForegroundListener,
    hasFirebaseMessagingConfig,
    clearPermissionPromptDismissal,
} from "../../services/fcmClient";

export default {
    name: "NotificationPermissionBanner",
    props: {
        /** "admin" | "storefront" — storage + copy context */
        context: {
            type: String,
            default: "storefront",
        },
        settings: {
            type: Object,
            default: () => ({}),
        },
        /** Delay before first soft prompt (ms). */
        delayMs: {
            type: Number,
            default: 1800,
        },
        /** Days to wait after "Not now". */
        snoozeDays: {
            type: Number,
            default: 7,
        },
        onUnauthenticated: {
            type: Function,
            default: null,
        },
        onReady: {
            type: Function,
            default: null,
        },
    },
    data() {
        return {
            visible: false,
            busy: false,
            showDeniedHelp: false,
            syncFailed: false,
            timer: null,
        };
    },
    computed: {
        isAdmin() {
            return this.context === "admin";
        },
        bannerToneClass() {
            return this.isAdmin ? "notif-perm-banner--admin" : "notif-perm-banner--store";
        },
        titleText() {
            if (this.showDeniedHelp) {
                return this.$t("label.notifications_blocked_title") || "Notifications are blocked";
            }
            return this.isAdmin
                ? (this.$t("label.enable_order_notifications_title") || "Enable order alerts")
                : (this.$t("label.enable_notifications_title") || "Stay updated");
        },
        bodyText() {
            if (this.showDeniedHelp) {
                return (
                    this.$t("message.notifications_blocked_body") ||
                    "Your browser is blocking notifications for this site. Open site settings and allow notifications, then try again."
                );
            }
            return this.isAdmin
                ? (this.$t("message.enable_order_notifications_body") ||
                    "Allow notifications to get instant alerts for new orders — even when this tab is in the background.")
                : (this.$t("message.enable_notifications_body") ||
                    "Allow notifications for order updates and important offers. You can change this anytime in your browser.");
        },
        deniedHelpText() {
            return (
                this.$t("message.notifications_blocked_hint") ||
                "Chrome/Edge: lock icon in the address bar → Site settings → Notifications → Allow."
            );
        },
        syncFailedText() {
            return (
                this.$t("message.notifications_enable_failed") ||
                "Couldn't finish enabling notifications. Please check your connection and try again."
            );
        },
        allowLabel() {
            if (this.syncFailed) {
                return this.$t("button.try_again") || "Try again";
            }
            return this.$t("button.allow_notifications") || "Allow notifications";
        },
        dismissLabel() {
            if (this.showDeniedHelp) {
                return this.$t("button.got_it") || "Got it";
            }
            return this.$t("button.not_now") || "Not now";
        },
    },
    mounted() {
        this.scheduleOffer();
    },
    beforeUnmount() {
        this.clearTimer();
    },
    methods: {
        clearTimer() {
            if (this.timer) {
                clearTimeout(this.timer);
                this.timer = null;
            }
        },
        scheduleOffer() {
            this.clearTimer();
            if (!hasFirebaseMessagingConfig(this.settings)) {
                return;
            }
            const permission = getNotificationPermission();
            if (permission === "granted" || permission === "unsupported") {
                return;
            }
            if (!shouldOfferNotificationPermission(this.context)) {
                return;
            }
            this.timer = setTimeout(() => {
                if (!shouldOfferNotificationPermission(this.context)) {
                    return;
                }
                this.showDeniedHelp = getNotificationPermission() === "denied";
                this.visible = true;
            }, Math.max(0, this.delayMs));
        },
        /** Called by parent after silent token sync decides a prompt is needed. */
        offerNow({ denied = false } = {}) {
            if (!shouldOfferNotificationPermission(this.context) && !denied) {
                return;
            }
            this.showDeniedHelp = denied || getNotificationPermission() === "denied";
            this.visible = true;
        },
        hide() {
            this.visible = false;
        },
        onDismiss() {
            markPermissionPromptDismissed(this.context, this.snoozeDays);
            this.visible = false;
            this.syncFailed = false;
            this.$emit("dismissed");
        },
        async onAllow() {
            if (this.busy) {
                return;
            }
            this.busy = true;
            this.syncFailed = false;
            try {
                const permission = await requestNotificationPermissionFromUser();
                if (permission === "granted") {
                    clearPermissionPromptDismissal(this.context);
                    const result = await syncWebFcmToken({
                        settings: this.settings,
                        askPermission: false,
                        onUnauthenticated: this.onUnauthenticated,
                    });
                    if (!result?.token) {
                        console.warn("[FCM] Permission granted but token sync failed — keeping banner.", result);
                        this.syncFailed = true;
                        this.$emit("failed", result);
                        return;
                    }
                    if (result.messaging && typeof this.onReady === "function") {
                        this.onReady(result);
                    } else if (result.messaging) {
                        attachForegroundListener(result.messaging, this.settings, {});
                    }
                    this.visible = false;
                    this.$emit("granted", result);
                    return;
                }
                if (permission === "denied") {
                    this.showDeniedHelp = true;
                    this.$emit("denied");
                    return;
                }
                // default / dismissed OS dialog — keep soft prompt, light snooze
                markPermissionPromptDismissed(this.context, 1);
                this.visible = false;
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style scoped>
.notif-perm-banner {
    position: fixed;
    z-index: 80;
    bottom: 1rem;
    right: 1rem;
    left: 1rem;
    max-width: 26rem;
    margin-inline-start: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem 1rem;
    align-items: flex-start;
    padding: 1rem 1.1rem;
    border-radius: 1rem;
    border: 1px solid rgba(15, 23, 42, 0.08);
    background: #fff;
    box-shadow:
        0 18px 40px rgba(15, 23, 42, 0.14),
        0 2px 8px rgba(15, 23, 42, 0.06);
}

@media (min-width: 640px) {
    .notif-perm-banner {
        left: auto;
        bottom: 1.25rem;
        right: 1.25rem;
    }
}

.notif-perm-banner--admin {
    bottom: 1.25rem;
}

.notif-perm-banner--store {
    /* Keep clear of mobile bottom nav */
    bottom: calc(4.5rem + env(safe-area-inset-bottom, 0px));
}

@media (min-width: 768px) {
    .notif-perm-banner--store {
        bottom: 1.25rem;
    }
}

.notif-perm-icon {
    flex-shrink: 0;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 0.75rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--color-primary, #ff016c) 12%, white);
    color: var(--color-primary, #ff016c);
    font-size: 1.15rem;
}

.notif-perm-copy {
    flex: 1 1 12rem;
}

.notif-perm-title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 700;
    line-height: 1.35;
    color: #0f172a;
}

.notif-perm-body {
    margin: 0.35rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.45;
    color: #64748b;
}

.notif-perm-help {
    margin: 0.45rem 0 0;
    font-size: 0.75rem;
    line-height: 1.4;
    color: #475569;
    background: #f8fafc;
    border-radius: 0.5rem;
    padding: 0.45rem 0.55rem;
}

.notif-perm-error {
    margin: 0.45rem 0 0;
    font-size: 0.75rem;
    line-height: 1.4;
    color: #b91c1c;
    background: #fef2f2;
    border-radius: 0.5rem;
    padding: 0.45rem 0.55rem;
}

.notif-perm-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    width: 100%;
    justify-content: flex-end;
}

.notif-perm-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-height: 2.15rem;
    padding: 0.4rem 0.9rem;
    border-radius: 0.65rem;
    font-size: 0.8125rem;
    font-weight: 600;
    line-height: 1.2;
    transition: background-color 0.15s ease, color 0.15s ease, opacity 0.15s ease;
}

.notif-perm-btn:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.notif-perm-btn-primary {
    background: var(--color-primary, #ff016c);
    color: #fff;
    border: 1px solid transparent;
}

.notif-perm-btn-primary:hover:not(:disabled) {
    filter: brightness(0.96);
}

.notif-perm-btn-ghost {
    background: transparent;
    color: #64748b;
    border: 1px solid #e2e8f0;
}

.notif-perm-btn-ghost:hover:not(:disabled) {
    background: #f8fafc;
    color: #0f172a;
}

.notif-perm-fade-enter-active,
.notif-perm-fade-leave-active {
    transition: opacity 0.22s ease, transform 0.22s ease;
}

.notif-perm-fade-enter-from,
.notif-perm-fade-leave-to {
    opacity: 0;
    transform: translateY(0.6rem);
}
</style>
