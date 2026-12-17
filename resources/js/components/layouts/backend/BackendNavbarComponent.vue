<template>
    <div class="backdrop" @click="closeSidebar"></div>
    <header class="db-header">
        <div class="flex items-center gap-3 min-w-0">
            <button
                type="button"
                @click="toggleSidebar"
                class="db-header-nav w-9 h-9 rounded-xl text-heading bg-white/70 hover:bg-white border border-orange-200/70 shadow-sm flex items-center justify-center transition-colors shrink-0"
                aria-label="Toggle sidebar"
            >
                <i class="fa-solid fa-align-left text-sm text-orange-600"></i>
            </button>
            <a class="w-28 sm:w-32 flex-shrink-0 min-w-0" href="/" title="Storefront">
                <img class="w-full max-h-9 object-contain object-left" :src="setting.theme_logo" alt="logo">
            </a>
        </div>
        <div class="flex items-center justify-end gap-1.5 sm:gap-3 shrink-0 min-w-0">
            <div v-if="setting.site_language_switch === enums.activityEnum.ENABLE"
                class="dropdown-group relative">
                <button class="dropdown-btn flex items-center gap-2 h-9 px-2 sm:px-3 rounded-xl border border-orange-200/70 bg-white/75 hover:bg-white shadow-sm transition-colors">
                    <img :src="language.image" alt="flag" class="w-4 h-4 rounded-full">
                    <span class="hidden md:block whitespace-nowrap text-xs font-semibold capitalize text-heading">
                        {{ language.name }}
                    </span>
                </button>
                <ul v-if="languages.length > 0"
                    class="p-2 min-w-[180px] rounded-xl shadow-xl absolute top-12 z-10 border border-slate-200 bg-white transition-all duration-300 dropdown-list ltr:right-0 rtl:left-0">
                    <li v-for="(language, index) in languages" :key="index"
                        @click.prevent="changeLanguage(language.id, language.code, language.display_mode)"
                        class="flex items-center gap-2 py-1.5 px-2.5 rounded-lg cursor-pointer hover:bg-slate-50">
                        <img :src="language.image" alt="flag" class="w-4 h-4 rounded-full">
                        <span class="text-heading capitalize text-sm">{{ language.name }}</span>
                    </li>
                </ul>
            </div>

            <a
                href="/"
                target="_blank"
                rel="noopener noreferrer"
                class="w-9 h-9 rounded-xl flex items-center justify-center text-sky-600 bg-white/75 hover:bg-white border border-sky-200/70 shadow-sm transition-colors shrink-0"
                :title="$t('button.view_website') || 'View Website'"
            >
                <i class="lab lab-line-global lab-font-size-16"></i>
            </a>

            <button
                type="button"
                @click="clearCache"
                :disabled="clearingCache"
                class="w-9 h-9 rounded-xl flex items-center justify-center text-teal-600 bg-white/75 hover:bg-white border border-teal-200/70 shadow-sm transition-colors shrink-0 disabled:opacity-50"
                :title="$t('button.clear_cache') || 'Clear Cache'"
            >
                <i :class="clearingCache ? 'fa-solid fa-spinner fa-spin text-sm' : 'lab lab-fill-refresh lab-font-size-16'"></i>
            </button>

            <router-link v-if="pos.permission"
                class="w-9 h-9 rounded-xl flex items-center justify-center text-orange-600 bg-orange-50/90 hover:bg-orange-100 border border-orange-200/80 shadow-sm transition-colors shrink-0"
                :to="{ path: '/admin/' + pos.url }"
                :title="$t('menu.pos') || 'POS'">
                <i class="lab lab-fill-pos lab-font-size-16 font-fill-pos"></i>
            </router-link>

            <div class="dropdown-group">
                <button class="dropdown-btn flex items-center gap-2 h-9 sm:h-10 pl-1 pr-1.5 sm:pr-2.5 rounded-xl border border-rose-200/70 bg-white/75 hover:bg-white shadow-sm transition-colors">
                    <img class="flex-shrink-0 w-7 h-7 sm:w-8 sm:h-8 object-cover rounded-lg" :src="profileImage" alt="avatar">
                    <h3 class="hidden sm:block whitespace-nowrap text-xs capitalize text-left leading-[15px] text-slate-500">
                        {{ $t('label.hello') }}
                        <b class="block font-semibold text-sm text-heading">{{ textShortener(authInfo.name, 15) }}</b>
                    </h3>
                    <i class="lab lab-arrow-down text-xs ml-0.5 lab-font-size-14 text-slate-400"></i>
                </button>
                <div class="dropdown-list fixed sm:absolute top-[60px] sm:top-12 ltr:right-0 rtl:left-0 z-[60] rounded-xl w-full h-[calc(100vh_-_60px)]
                    overflow-y-auto sm:h-auto sm:w-[360px] p-4 shadow-paper bg-white">
                    <div class="w-fit mx-auto text-center mb-5">
                        <figure
                            class="relative z-10 w-[98px] h-[98px] border-2 border-dashed rounded-full inline-flex items-center justify-center border-white bg-gradient-to-t from-[#FF7A00] to-[#FF016C] before:absolute before:top-1/2 before:left-1/2 before:-translate-x-1/2 before:-translate-y-1/2 before:w-24 before:h-24 before:rounded-full before:-z-10 before:bg-white">
                            <img class="w-[90px] h-[90px] rounded-full shadow-avatar" :src="profileImage"
                                alt="avatar">
                        </figure>

                        <label for="imageProperty"
                            class="block w-11 h-11 mx-auto -mt-7 mb-3 relative z-10 rounded-full border-2 cursor-pointer bg-heading border-white">
                            <input @change="saveImage" accept="image/png, image/jpeg, image/jpg" ref="imageProperty"
                                type="file" id="imageProperty"
                                class="w-full h-full rounded-full opacity-0 cursor-pointer">
                            <i
                                class="lab lab-fill-edit absolute top-1/2 left-1/2 -translate-y-1/2 -translate-x-1/2 -z-10 lab-font-size-24 lab-font-color-1 cursor-pointer"></i>
                        </label>

                        <h3 class="font-medium text-sm leading-6 capitalize mb-0.5">
                            {{ textShortener(authInfo.name, 20) }}
                        </h3>
                        <p class="text-xs mb-0.5">{{ authInfo.email }}</p>
                        <p v-if="authInfo.phone" class="text-xs" dir="ltr">{{ authInfo.country_code }}{{ authInfo.phone
                            }}</p>
                        <h3 class="font-medium text-sm leading-6 capitalize mb-0.5">{{ authInfo.currency_balance }}</h3>
                    </div>
                    <nav>
                        <router-link :to="{ name: 'admin.profile.editProfile' }"
                            class="paper-link transition w-full flex items-center gap-3.5 py-3 border-b last:border-none border-[#EFF0F6]">
                            <i class="lab lab-line-edit lab-font-size-17"></i>
                            <span class="text-sm leading-6 capitalize">{{ $t('button.edit_profile') }}</span>
                        </router-link>

                        <router-link :to="{ name: 'admin.profile.changePassword' }"
                            class="paper-link transition w-full flex items-center gap-3.5 py-3 border-b last:border-none border-[#EFF0F6]">
                            <i class="lab lab-line-key lab-font-size-17"></i>
                            <span class="text-sm leading-6 capitalize">{{ $t('button.change_password') }}</span>
                        </router-link>

                        <router-link :to="{ name: 'admin.profile.activeDevices' }"
                            class="paper-link transition w-full flex items-center gap-3.5 py-3 border-b last:border-none border-[#EFF0F6]">
                            <i class="lab lab-monitor-mobbile lab-font-size-17"></i>
                            <span class="text-sm leading-6 capitalize">{{ $t('button.active_devices') }}</span>
                        </router-link>

                        <router-link :to="{ name: 'admin.profile.pushDevices' }"
                            class="paper-link transition w-full flex items-center gap-3.5 py-3 border-b last:border-none border-[#EFF0F6]">
                            <i class="lab lab-line-notification lab-font-size-17"></i>
                            <span class="text-sm leading-6 capitalize">{{ $t('button.push_devices') }}</span>
                        </router-link>

                        <button @click="logout()"
                            class="paper-link transition w-full flex items-center gap-3.5 py-3 border-b last:border-none border-[#EFF0F6]">
                            <i class="lab lab-line-logout lab-font-size-17"></i>
                            <span class="text-sm leading-6 capitalize">{{ $t('button.logout') }}</span>
                        </button>
                    </nav>
                </div>
            </div>
        </div>
    </header>

    <!-- Notification Start -->
    <div id="order-modal" v-if="orderNotificationStatus" ref="orderNotificationModal" class="modal active ff-modal">
        <div class="modal-dialog max-w-[360px] p-6 text-center relative">
            <button @click.prevent="closeOrderNotificationModal('order-modal', 'modal-active')"
                class="modal-close absolute top-4 right-4">
                <i class="fa-regular fa-circle-xmark"></i>
            </button>
            <h3 class="text-[18px] font-semibold leading-8 mb-6">
                {{ orderNotificationMessage }}
                <span class="block">{{ $t('message.please_check_your_order_list') }}</span>
            </h3>
            <router-link :to="{ path: '/admin/' + orderNotification.url }"
                @click.prevent="closeOrderNotificationModal('order-modal', 'modal-active')"
                class="db-btn h-[38px] shadow-[0px_6px_10px_rgba(255,_0,_107,_0.24)] bg-primary text-white">
                {{ $t('button.let_me_check') }}
            </router-link>
        </div>
    </div>
    <!-- Notification End -->

    <NotificationPermissionBanner
        v-if="logged && fcmSettingsReady"
        ref="notificationPermissionBanner"
        context="admin"
        :settings="setting"
        :delay-ms="2200"
        :snooze-days="7"
        :on-unauthenticated="onFcmUnauthenticated"
        :on-ready="onFcmReady"
    />
</template>

<script>

import activityEnum from "../../../enums/modules/activityEnum";
import alertService from "../../../services/alertService";
import targetService from "../../../services/targetService";
import appService from "../../../services/appService";
import env from "../../../config/env";
import axios from 'axios';
import statusEnum from "../../../enums/modules/statusEnum";
import NotificationPermissionBanner from "../../shared/NotificationPermissionBanner.vue";

export default {
    name: "BackendNavbarComponent",
    components: {
        NotificationPermissionBanner,
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
            enums: {
                activityEnum: activityEnum
            },
            fcmSettingsReady: false,
            fcmInitInFlight: false,
            fcmInitPending: false,
            fcmInitializedForUserId: null,
            pos: {
                permission: false,
                url: '',
            },
            orderNotificationStatus: false,
            orderNotificationMessage: "",
            orderNotification: {
                permission: false,
                url: ""
            },
            languageProps: {
                paginate: 0,
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE
            },
            clearingCache: false,
        }
    },
    computed: {
        logged: function () {
            return this.$store.getters.authStatus;
        },
        setting: function () {
            return this.$store.getters['frontendSetting/lists'];
        },
        authInfo: function () {
            return this.$store.getters.authInfo;
        },
        profileImage: function () {
            return appService.resolveMediaUrl(this.authInfo?.image) || '/images/required/profile.png';
        },
        languages: function () {
            return this.$store.getters['frontendLanguage/lists'];
        },
        language: function () {
            return this.$store.getters['frontendLanguage/show'];
        },
        permissions: function () {
            return this.$store.getters.authPermission;
        }
    },
    beforeMount() {

        if ((env.DEMO === "true" || env.DEMO === true || env.DEMO === "1" || env.DEMO === 1) && (this.$router.currentRoute.name !== "frontend.socialLogin")) {
            this.$store.dispatch("authcheck").then(res => {
                if (res.data.status === false) {
                    alertService.error(this.$t('message.demo_login_expired'));
                    window.location.assign("/");
                };
            }).catch();
        }
    },
    mounted() {
        appService.responsiveLoad();
        this.posPermissionCheck();
        this.orderPermissionCheck();

        this.$store.dispatch('frontendSetting/lists').then(res => {
            let defaultLanguage = res.data.data.site_default_language;
            const globalState = this.$store.getters['globalState/lists'];
            if (globalState.language_id > 0) {
                defaultLanguage = globalState.language_id;
            }

            this.loading.isActive = false;
            this.$store.dispatch('frontendLanguage/lists', this.languageProps).then().catch();
            this.$store.dispatch('frontendLanguage/show', defaultLanguage).then(res => {
                this.$i18n.locale = res.data.data.code;
                this.$store.dispatch("globalState/init", {
                    language_code: res.data.data.code,
                    display_mode: res.data.data.display_mode
                });
            }).catch();

            // FCM only after settings are loaded (needs VAPID + Firebase web config).
            // Short defer keeps Firebase off the critical admin shell path.
            const settingsPayload = res.data.data || this.setting;
            window.setTimeout(() => {
                this.initFirebaseMessaging(settingsPayload);
            }, 2500);
        }).catch(() => {
            // Retry once later if settings request failed on first paint.
            window.setTimeout(() => {
                this.initFirebaseMessaging(this.setting);
            }, 8000);
        });
    },
    methods: {
        onFcmUnauthenticated() {
            this.$store.dispatch("loginDataReset");
        },
        onFcmReady(result) {
            if (!this.$store.getters.authStatus) {
                return;
            }
            this.fcmInitializedForUserId = this.currentFcmUserId();
            this.attachAdminFcmListener(result?.messaging, this.setting);
        },
        attachAdminFcmListener(messaging, settings) {
            if (!messaging) {
                return;
            }
            import("../../../services/fcmClient").then(({ attachForegroundListener }) => {
                attachForegroundListener(messaging, settings, {
                    onPayload: (payload, { title, body }) => {
                        const topic = payload?.data?.topicName;
                        if (title) {
                            alertService.info([title, body].filter(Boolean).join(" — "));
                        }
                        if (topic === "new-order-found" && this.orderNotification.permission) {
                            this.orderNotificationStatus = true;
                            this.orderNotificationMessage = body || "";
                            this.$store.dispatch("onlineOrder/pendingSummary").catch(() => {});
                        }
                    },
                });
            }).catch(() => {});
        },
        currentFcmUserId() {
            return this.$store.getters.authInfo?.id ?? null;
        },
        isFcmSessionActive(userId) {
            return Boolean(this.$store.getters.authStatus) && this.currentFcmUserId() === userId;
        },
        async onFcmLoggedIn() {
            let settings = this.setting;
            if (!settings || !Object.keys(settings).length) {
                try {
                    const res = await this.$store.dispatch('frontendSetting/lists');
                    settings = res?.data?.data || this.setting;
                } catch (e) {
                    return;
                }
            }
            this.initFirebaseMessaging(settings);
        },
        onFcmLoggedOut() {
            this.fcmInitializedForUserId = null;
            this.fcmInitPending = false;
            this.fcmSettingsReady = false;
            import("../../../services/fcmClient")
                .then(({ detachForegroundListener }) => detachForegroundListener())
                .catch(() => {});
        },
        async initFirebaseMessaging(settings) {
            if (!this.$store.getters.authStatus) {
                return;
            }

            const userId = this.currentFcmUserId();
            if (this.fcmInitializedForUserId !== null && this.fcmInitializedForUserId === userId) {
                return;
            }
            if (this.fcmInitInFlight) {
                this.fcmInitPending = true;
                return;
            }
            this.fcmInitInFlight = true;

            const fcmSettings = settings && Object.keys(settings).length ? settings : this.setting;

            try {
                const {
                    syncWebFcmToken,
                    hasFirebaseMessagingConfig,
                    getNotificationPermission,
                    shouldOfferNotificationPermission,
                } = await import("../../../services/fcmClient");
                if (!hasFirebaseMessagingConfig(fcmSettings)) {
                    console.warn("[FCM] Admin skip — Firebase settings not ready.");
                    return;
                }

                this.fcmSettingsReady = true;

                // Never auto-open the browser permission dialog — soft prompt handles that.
                const result = await syncWebFcmToken({
                    settings: fcmSettings,
                    askPermission: false,
                    onUnauthenticated: this.onFcmUnauthenticated,
                    isActive: () => this.isFcmSessionActive(userId),
                });

                if (!this.isFcmSessionActive(userId)) {
                    return;
                }
                if (result) {
                    this.fcmInitializedForUserId = userId;
                }

                if (result?.messaging) {
                    this.attachAdminFcmListener(result.messaging, fcmSettings);
                    return;
                }

                const permission = result?.permission || getNotificationPermission();
                if (
                    (result?.needsPermission || permission === "denied") &&
                    shouldOfferNotificationPermission("admin")
                ) {
                    this.$nextTick(() => {
                        this.$refs.notificationPermissionBanner?.offerNow?.({
                            denied: permission === "denied",
                        });
                    });
                }
            } catch (e) {
                // Firebase optional — never block admin nav.
            } finally {
                this.fcmInitInFlight = false;
                if (this.fcmInitPending) {
                    this.fcmInitPending = false;
                    if (this.$store.getters.authStatus) {
                        this.initFirebaseMessaging(this.setting);
                    }
                }
            }
        },
        textShortener: function (text, number = 30) {
            return appService.textShortener(text, number);
        },
        logout: function () {
            this.$store.dispatch("logout").then(res => {
                window.location.assign("/");
            }).catch();
        },
        changeLanguage: function (id, code, mode) {
            this.defaultLanguage = id;
            this.$store.dispatch("globalState/set", {
                language_id: id,
                language_code: code,
                display_mode: mode
            }).then(res => {
                this.$store.dispatch('frontendLanguage/show', id).then(res => {
                    this.$i18n.locale = res.data.data.code;
                }).catch();
            }).catch();
        },
        posPermissionCheck: function () {
            const permissions = this.$store.getters.authPermission || [];
            for (const permission of permissions) {
                if (permission.name === "pos" && permission.access === true) {
                    this.pos.permission = true;
                    this.pos.url = permission.url;
                    break;
                }
            }
        },
        orderPermissionCheck: function () {
            const permissions = this.$store.getters.authPermission || [];
            for (const permission of permissions) {
                if (permission.name === "online-orders" && permission.access === true) {
                    this.orderNotification.permission = true;
                    this.orderNotification.url = permission.url;
                    break;
                }
            }
        },
        closeOrderNotificationModal: function (id, cClass) {
            targetService.hideTarget(id, cClass);
            this.orderNotificationStatus = false;
        },
        saveImage: function () {
            if (this.$refs.imageProperty.files[0]) {
                try {
                    this.loading.isActive = true;
                    const formData = new FormData();
                    formData.append("image", this.$refs.imageProperty.files[0]);
                    this.$store.dispatch("frontendEditProfile/changeImage", { form: formData }).then((res) => {
                        this.$store.dispatch('updateAuthInfo', res.data.data).then(res => {
                            this.loading.isActive = false;
                            alertService.success(this.$t("message.photo_update"));
                            this.$refs.imageProperty.value = null;
                        }).catch((err) => {
                            this.loading.isActive = false;
                            alertService.error(err);
                        });
                    }).catch((err) => {
                        this.loading.isActive = false;
                        this.imageErrors = err.response.data.errors;
                        if(this.imageErrors?.image && this.imageErrors?.image[0]){
                            alertService.error(this.imageErrors.image[0]);
                        }
                    });
                } catch (err) {
                    this.loading.isActive = false;
                    alertService.error(err.response.data.message);
                }
            }
        },
        toggleSidebar : function(){
            return appService.toggleSidebar()
        },
        closeSidebar : function(){
            return appService.closeSidebar()
        },
        clearCache: function () {
            if (this.clearingCache) {
                return;
            }
            this.clearingCache = true;
            axios.post('/admin/cache/clear').then((res) => {
                this.$store.dispatch('frontendSetting/lists').catch(() => {});
                alertService.success(res.data?.message || this.$t('message.cache_cleared') || 'Cache cleared successfully.');
            }).catch((err) => {
                alertService.error(err.response?.data?.message || this.$t('message.something_wrong') || 'Failed to clear cache.');
            }).finally(() => {
                this.clearingCache = false;
            });
        },
    },
    watch: {
        logged(isLogged) {
            if (isLogged) {
                this.onFcmLoggedIn();
            } else {
                this.onFcmLoggedOut();
            }
        },
    }
}
</script>
