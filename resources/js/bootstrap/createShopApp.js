import { createApp } from "vue";
import axios from "axios";
import { createHead } from "@vueuse/head";

import i18n, { loadLocaleMessages } from "../i18n";
import ENV from "../config/env";
import appService, { bindAppStore } from "../services/appService";
import alertService from "../services/alertService";

import "../../../public/themes/default/fonts/urbanist/urbanist.css";
import "../../../public/themes/default/fonts/iconly/iconly.css";
import "../../../public/themes/default/fonts/public/public.css";

const toastOptions = {
    timeout: 2000,
    closeOnClick: true,
    pauseOnFocusLoss: true,
    pauseOnHover: true,
    draggable: true,
    draggablePercent: 0.6,
    showCloseButtonOnHover: false,
    hideProgressBar: false,
    closeButton: "button",
    icon: true,
    rtl: false,
};

function configureAxios(router, store) {
    const API_URL = ENV.API_URL;
    const API_KEY = ENV.API_KEY;

    axios.defaults.baseURL = API_URL + "/api";

    // Avoid JSON.parse(localStorage) on every request — admin pages fire many APIs per navigation.
    let cachedVuexRaw = null;
    let cachedVuex = null;

    axios.interceptors.request.use(
        (config) => {
            config.headers["x-api-key"] = API_KEY;
            const raw = localStorage.getItem("vuex");
            if (raw) {
                if (raw !== cachedVuexRaw) {
                    cachedVuexRaw = raw;
                    try {
                        cachedVuex = JSON.parse(raw);
                    } catch (e) {
                        cachedVuex = null;
                    }
                }
                const vuex = cachedVuex;
                if (vuex?.auth) {
                    const token = vuex.auth.authToken;
                    config.headers["Authorization"] = token ? `Bearer ${token}` : "";
                }
                if (vuex?.globalState?.lists?.language_code) {
                    config.headers["x-localization"] = vuex.globalState.lists.language_code;
                }
            } else {
                cachedVuexRaw = null;
                cachedVuex = null;
            }
            return config;
        },
        (error) => Promise.reject(error)
    );

    axios.interceptors.response.use(
        (response) => response,
        (error) => {
            if (error.response && error.response.status === 401) {
                store.dispatch("loginDataReset");
                if (router) {
                    const loginPath = "/login";
                    if (window.location.pathname.startsWith("/admin")) {
                        window.location.assign(
                            loginPath + "?redirect=" + encodeURIComponent(window.location.pathname + window.location.search)
                        );
                    } else {
                        router.push({ name: "auth.login" });
                    }
                }
            } else if (error.response && error.response.status >= 500) {
                alertService.error(appService.apiErrorMessage(error));
            }

            error.apiMessage = appService.apiErrorMessage(error);

            return Promise.reject(error);
        }
    );
}

function scheduleIdle(fn, timeout = 2000) {
    if (typeof window !== "undefined" && "requestIdleCallback" in window) {
        window.requestIdleCallback(fn, { timeout });
    } else {
        setTimeout(fn, Math.min(timeout, 50));
    }
}

/**
 * Toast / SweetAlert / vue-select are interaction-gated. Keep them off the critical
 * modulepreload graph (were ~200KB+ of storefront imports + CSS).
 */
async function registerDeferredUiPlugins(app) {
    if (typeof window !== "undefined" && window.__SHOP_UI_PLUGINS_READY__) {
        return;
    }

    const [
        { default: Toast },
        { default: VueSimpleAlert },
        { default: VueNextSelect },
    ] = await Promise.all([
        import("vue-toastification"),
        import("vue3-simple-alert"),
        import("vue-next-select"),
    ]);

    await Promise.all([
        import("vue-toastification/dist/index.css"),
        import("vue-next-select/dist/index.css"),
        import("sweetalert2/dist/sweetalert2.min.css"),
        import("../../../public/themes/default/fonts/fontawesome/fontawesome.css"),
    ]);

    app.component("vue-select", VueNextSelect);
    app.use(VueSimpleAlert);
    app.use(Toast, toastOptions);

    if (typeof window !== "undefined") {
        window.__SHOP_UI_PLUGINS_READY__ = true;
        try {
            document.dispatchEvent(new Event("shop-ui-plugins-ready"));
        } catch (e) {
            // ignore
        }
    }
}

/**
 * @param {import('vue').Component} RootComponent
 * @param {import('vue-router').Router} router
 * @param {{ store: import('vuex').Store, registerPlugins?: (app: import('vue').App) => void | Promise<void>, deferIconFonts?: boolean }} options
 */
export async function createShopApp(RootComponent, router, options = {}) {
    const store = options.store;
    if (!store) {
        throw new Error("createShopApp requires options.store");
    }

    bindAppStore(store);
    configureAxios(router, store);

    if (Array.isArray(window.__HOME_HERO_SLIDERS__) && window.__HOME_HERO_SLIDERS__.length > 0) {
        store.commit("frontendSlider/lists", window.__HOME_HERO_SLIDERS__);
    }

    // Minimal PDP boot payload — paint name/price/cover before show API returns.
    if (window.__PRODUCT_BOOT__ && typeof window.__PRODUCT_BOOT__ === "object") {
        const boot = window.__PRODUCT_BOOT__;
        if (boot.slug) {
            store.commit("frontendProduct/show", boot);
            const images = Array.isArray(boot.images) && boot.images.length
                ? boot.images
                : (boot.image ? [boot.image] : []);
            store.commit("frontendProduct/showImages", images);
        }
    }

    // Partial top-bar / theme boot — must not block the full /frontend/setting XHR.
    if (window.__SETTING_BOOT__ && typeof window.__SETTING_BOOT__ === "object") {
        const current = store.getters["frontendSetting/lists"] || {};
        store.commit("frontendSetting/lists", {
            ...(typeof current === "object" && !Array.isArray(current) ? current : {}),
            ...window.__SETTING_BOOT__,
            _bootPartial: true,
        });
    }

    // Header language flags — hydrate before navbar mounts so icons are not XHR-gated.
    if (window.__LANGUAGE_BOOT__ && typeof window.__LANGUAGE_BOOT__ === "object") {
        const boot = window.__LANGUAGE_BOOT__;
        const lists = Array.isArray(boot.lists) ? boot.lists : [];
        if (lists.length) {
            store.commit("frontendLanguage/lists", lists);
            const persistedId = Number(store.getters["globalState/lists"]?.language_id || 0);
            const preferredId = persistedId > 0 ? persistedId : Number(boot.default_id || 0);
            const current =
                lists.find((lang) => Number(lang.id) === preferredId) || lists[0];
            if (current) {
                store.commit("frontendLanguage/show", current);
            }
        }
    }

    const app = createApp(RootComponent);
    const head = createHead();

    app.use(router);
    app.use(store);
    app.use(i18n);
    app.use(head);

    if (typeof options.registerPlugins === "function") {
        await options.registerPlugins(app);
    }

    await router.isReady();

    const persistedLocale = store.getters["globalState/lists"]?.language_code;
    if (persistedLocale && persistedLocale !== "en") {
        try {
            await loadLocaleMessages(persistedLocale);
            i18n.global.locale.value = persistedLocale;
        } catch (e) {
            // Fall back to English already loaded
        }
    }

    // Mount while #app is still display:none (PDP boot LCP image stays visible when present).
    app.mount("#app");
    document.documentElement.classList.add("app-ready");

    const isHomeBoot = document.documentElement.classList.contains("boot-home");
    const hasBootLcp =
        !isHomeBoot &&
        (!!document.getElementById("boot-lcp-hero") ||
            !!document.getElementById("boot-lcp-product"));
    if (!hasBootLcp) {
        // Homepage (and pages without SSR LCP shell): reveal immediately — no splash hold.
        document.documentElement.classList.add("hero-lcp-ready");
    } else {
        setTimeout(() => {
            document.documentElement.classList.add("hero-lcp-ready");
        }, 2200);
    }
    try {
        document.dispatchEvent(new Event("app-ready"));
    } catch (e) {
        // Older browsers: pixel/GTM still load via idle/timeout fallbacks.
    }

    // Interaction UI plugins after LCP handoff — not on the critical parse path.
    const loadUiPlugins = () => {
        registerDeferredUiPlugins(app).catch(() => {});
    };
    const afterLcp = () => {
        scheduleIdle(loadUiPlugins, options.deferIconFonts ? 2500 : 500);
    };
    if (document.documentElement.classList.contains("hero-lcp-ready")) {
        afterLcp();
    } else {
        const mo = new MutationObserver(() => {
            if (document.documentElement.classList.contains("hero-lcp-ready")) {
                mo.disconnect();
                afterLcp();
            }
        });
        mo.observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });
        setTimeout(() => {
            mo.disconnect();
            loadUiPlugins();
        }, 3500);
    }

    if (store.getters.authStatus && store.getters.authToken) {
        store.dispatch("profile").catch(() => {
            // Keep persisted session; broken profile fetch should not block boot.
        });
    }

    return app;
}
