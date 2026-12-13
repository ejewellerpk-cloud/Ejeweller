import askEnum from "../enums/modules/askEnum";
import currencyPositionEnum from "../enums/modules/currencyPositionEnum";
import orderStatusEnum from "../enums/modules/orderStatusEnum";
import purchasePaymentStatusEnum from "../enums/modules/purchasePaymentStatusEnum";
import purchaseStatusEnum from "../enums/modules/purchaseStatusEnum";
import returnStatusEnum from "../enums/modules/returnStatusEnum";
import statusEnum from "../enums/modules/statusEnum";
import taxTypeEnum from "../enums/modules/taxTypeEnum";
import { normalizeCallingCode, sanitizePhoneDigits } from "../utils/phoneNationalLength";

/**
 * Bound at boot by createShopApp so storefront never static-imports the full admin Vuex store.
 * @type {import('vuex').Store|null}
 */
let boundStore = null;

export function bindAppStore(store) {
    boundStore = store || null;
}

function resolveStore() {
    return boundStore;
}

export default {
    phoneNumber: function (e) {
        // National phone fields: digits only (no +, spaces, or symbols).
        const key = e.key || String.fromCharCode(e.keyCode || e.which);
        if (e.ctrlKey || e.metaKey || e.altKey) {
            return true;
        }
        if (['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(key)) {
            return true;
        }
        if (/^[0-9]$/.test(key)) {
            return true;
        }
        e.preventDefault();
        return false;
    },

    onlyNumber: function (e) {
        let res =
            (e.charCode !== 8 && e.charCode === 0) ||
            (e.charCode >= 48 && e.charCode <= 57);
        if (res) return true;
        else e.preventDefault();
    },

    floatNumber: function (e) {
        let char = String.fromCharCode(e.keyCode);
        if (/^[.]?[0-9]*$/.test(char)) return true;
        else e.preventDefault();
    },

    currencyFormat(amount, decimal, currency, position) {
        let dec = (decimal === null || decimal === undefined || decimal === '') ? 2 : parseInt(decimal);
        if (isNaN(dec)) dec = 2;
        if (parseInt(position) === currencyPositionEnum.LEFT) {
            return (currency || '') + parseFloat(amount || 0).toFixed(dec);
        } else {
            return parseFloat(amount || 0).toFixed(dec) + (currency || '');
        }
    },

    floatFormat(amount, decimal = 2) {
        let dec = (decimal === null || decimal === undefined || decimal === '') ? 2 : parseInt(decimal);
        if (isNaN(dec)) dec = 2;
        return parseFloat(amount || 0).toFixed(dec);
    },

    sideDrawerShow: function (id = "#sideDrawer") {
        const targetElm = document?.querySelector(id);
        if (targetElm) {
            targetElm.classList.add("active");
            document.body.style.overflowY = "hidden";
            document?.querySelector(".backdrop")?.classList?.add("active");
        }
    },
    sideDrawerHide: function (id = "#sideDrawer") {
        const drawerDivs = document?.querySelectorAll(id);
        drawerDivs?.forEach((drawerDiv) => drawerDiv?.classList?.remove("active"));
        document.body.style.overflowY = "auto";
        document?.querySelector(".backdrop")?.classList?.remove("active");
    },

    modalShow: function (id = "#modal") {
        const modalDivs = document?.querySelectorAll(id);
        if (modalDivs && modalDivs.length > 0) {
            modalDivs.forEach((modalDiv) => modalDiv?.classList?.add("active"));
            document.body.style.overflowY = "hidden";
        }
    },

    modalHide: function (id) {
        // Without an id, close every open modal (fixes #customerModal cancel when callers omit the selector).
        const selectors = id ? [id] : [".modal.active", "#modal"];
        selectors.forEach((selector) => {
            document?.querySelectorAll(selector)?.forEach((modalDiv) => {
                modalDiv?.classList?.remove("active");
            });
        });
        document.body.style.overflowY = "auto";
    },

    recursiveRouter: function (routes, permission) {
        if (!routes || !Array.isArray(routes) || routes.length === 0) {
            return;
        }

        if (
            !permission ||
            !Array.isArray(permission) ||
            permission.length === 0
        ) {
            return;
        }

        try {
            const routesToUpdate = [];

            const collectRoutes = (routeArray) => {
                if (!Array.isArray(routeArray)) return;

                routeArray.forEach((route) => {
                    if (route && typeof route === "object") {
                        if (
                            route.meta?.permissionUrl &&
                            typeof route.meta.permissionUrl === "string"
                        ) {
                            routesToUpdate.push(route);
                        }

                        if (
                            route.children &&
                            Array.isArray(route.children) &&
                            route.children.length > 0
                        ) {
                            collectRoutes(route.children);
                        }
                    }
                });
            };

            collectRoutes(routes);

            if (routesToUpdate.length === 0) {
                return;
            }

            const permissionMap = new Map();
            permission.forEach((perm) => {
                if (
                    perm &&
                    typeof perm === "object" &&
                    perm.url &&
                    typeof perm.url === "string"
                ) {
                    permissionMap.set(perm.url, perm);
                }
            });

            if (permissionMap.size === 0) {
                return;
            }

            routesToUpdate.forEach((route) => {
                try {
                    const perm = permissionMap.get(route.meta.permissionUrl);
                    if (perm) {
                        if (typeof perm.access !== "undefined") {
                            route.meta.access = perm.access;
                        }
                        if (typeof perm.title !== "undefined") {
                            route.meta.title = perm.title;
                        }
                    }
                } catch (routeError) {}
            });
        } catch (error) {}
    },

    /**
     * National phone input sanitize (PK: strip leading 0 → 3XXXXXXXXX beside +92).
     */
    sanitizeNationalPhone: function (value, callingCode = '+92') {
        return sanitizePhoneDigits(value, {
            callingCode: normalizeCallingCode(callingCode) || '+92',
        });
    },

    /**
     * Safe phone display — never print JS "null"/"undefined" when country_code is missing.
     * PK: +92 + 3XXXXXXXXX (no trunk 0).
     * @param {string|null|undefined} countryCode
     * @param {string|null|undefined} phone
     */
    formatPhone: function (countryCode, phone) {
        const clean = (value) => {
            if (value === null || value === undefined) return '';
            const text = String(value).trim();
            if (!text || text.toLowerCase() === 'null' || text.toLowerCase() === 'undefined') {
                return '';
            }
            return text;
        };
        let code = clean(countryCode);
        let number = clean(phone);
        if (!number) return '';

        const dial = normalizeCallingCode(code);
        const ccDigits = dial.replace(/\D/g, '');
        // If phone already includes country digits, keep as-is.
        if (ccDigits && (number.startsWith(dial) || number.startsWith(ccDigits) || number.startsWith('+' + ccDigits))) {
            return number.startsWith('+') ? number : (number.startsWith(ccDigits) ? `+${number}` : number);
        }

        if (ccDigits === '92') {
            number = sanitizePhoneDigits(number, { callingCode: '+92' });
            code = dial || '+92';
        } else if (code && number.startsWith('0')) {
            number = number.replace(/^0+/, '');
        }

        if (!number) return '';
        if (!code) return number;
        return `${code}${number}`;
    },

    whatsappUrl: function (countryCode, phone) {
        const formatted = this.formatPhone(countryCode, phone);
        const digits = String(formatted || '').replace(/\D/g, '');
        if (!digits) {
            return '';
        }
        return `https://wa.me/${digits}`;
    },

    textShortener: function (text, number = 30) {
        if (text) {
            if (!(text.length < number)) {
                return text.substring(0, number) + "..";
            }
        }
        return text;
    },
    /**
     * Rewrite absolute media URLs from another host/APP_URL to the current origin path.
     * Keeps same-origin and relative URLs unchanged.
     */
    resolveMediaUrl: function (url) {
        if (!url || typeof url !== 'string') {
            return url;
        }
        if (url.startsWith('/') || url.startsWith('data:') || url.startsWith('blob:')) {
            return url;
        }
        try {
            const parsed = new URL(url, window.location.origin);
            if (parsed.origin !== window.location.origin) {
                return parsed.pathname + parsed.search;
            }
            return url;
        } catch (e) {
            return url;
        }
    },
    htmlTagRemover: function (text) {
        if (text != null && text !== "" && isNaN(text)) {
            return text.replace(/(<([^>]+)>)/gi, "");
        }
        return text;
    },
    statusClass: function (status) {
        if (status === statusEnum.ACTIVE) {
            return "db-table-badge text-green-600 bg-green-100";
        } else {
            return "db-table-badge text-red-600 bg-red-100";
        }
    },

    askClass: function (ask) {
        if (ask === askEnum.YES) {
            return "db-table-badge text-green-600 bg-green-100";
        } else {
            return "db-table-badge text-red-600 bg-red-100";
        }
    },

    requestHandler: function (requests) {
        let i = 1;
        let what = "?";
        let response = "";

        for (let request in requests) {
            if (requests[request] !== "" && requests[request] !== null) {
                if (i !== 1) {
                    response += "&";
                }
                response += request + "=" + requests[request];
            }
            i++;
        }

        if (response) {
            response = what + response;
        }

        return response;
    },

    responsiveLoad: function () {
        let mainHeader = document?.querySelector(".db-header");
        let subHeader = document?.querySelector(".sub-header");
        let mainHeight = mainHeader?.scrollHeight;

        if (subHeader) {
            subHeader.style.top = `${mainHeight}px`;
        }
    },

    permissionChecker: function (permissionName) {
        const store = resolveStore();
        const permissions = store?.getters?.authPermission;
        if (!permissions || !permissions.length) {
            return;
        }
        // Cache name→access map; rebuild only when the permission array identity changes.
        if (this._permissionMapSource !== permissions) {
            const map = new Map();
            for (let i = 0; i < permissions.length; i++) {
                const perm = permissions[i];
                if (perm && typeof perm.name === "string" && perm.name) {
                    map.set(perm.name, perm.access);
                }
            }
            this._permissionMapSource = permissions;
            this._permissionMap = map;
        }
        return this._permissionMap.get(permissionName);
    },

    formDataShow: function (formData) {
        for (let pair of formData.entries()) {
            console.log(pair[0] + " : " + pair[1]);
        }
    },
    destroyConfirmation: function () {
        return import("vue3-simple-alert").then(({ default: VueSimpleAlert }) =>
            new VueSimpleAlert.confirm(
                "You will not be able to recover the deleted record!",
                "Are you sure?",
                "warning",
                {
                    confirmButtonText: "Yes, Delete it!",
                    cancelButtonText: "No, Cancel!",
                    confirmButtonColor: "#696cff",
                    cancelButtonColor: "#8592a3",
                }
            )
        );
    },
    submitConfirmation: function () {
        return import("vue3-simple-alert").then(({ default: VueSimpleAlert }) =>
            new VueSimpleAlert.confirm(
                "The action cannot be reversed!",
                "Are you sure?",
                "warning",
                {
                    confirmButtonText: "Yes, Confirm!",
                    cancelButtonText: "No, Cancel!",
                    confirmButtonColor: "#696cff",
                    cancelButtonColor: "#8592a3",
                }
            )
        );
    },
    taxTypeClass: function (type) {
        if (type === taxTypeEnum.FIXED) {
            return "db-table-badge text-blue-500 bg-blue-100";
        } else {
            return "db-table-badge text-orange-500 bg-orange-100";
        }
    },
    underscoreToSpace: function (str) {
        return str.replace(/_/g, " ");
    },
    decimalPoint: function (num, length = 2) {
        let dec = (length === null || length === undefined || length === '') ? 2 : parseInt(length);
        if (isNaN(dec)) dec = 2;
        return Number.parseFloat(num || 0).toFixed(dec);
    },
    orderStatusClass: function (status) {
        if (status === orderStatusEnum.PENDING) {
            return "bg-amber-100 text-amber-500";
        } else if (status === orderStatusEnum.CONFIRMED) {
            return "bg-indigo-100 text-indigo-500";
        } else if (status === orderStatusEnum.ON_THE_WAY) {
            return "bg-cyan-100 text-cyan-500";
        } else if (status === orderStatusEnum.DELIVERED) {
            return "bg-green-100 text-green-500";
        } else if (status === orderStatusEnum.CANCELED) {
            return "bg-red-100 text-red-500";
        } else {
            return "bg-red-100 text-red-500";
        }
    },

    purchasePaymentStatusClass: function (status) {
        if (status === purchasePaymentStatusEnum.PENDING) {
            return "bg-amber-100 text-amber-500";
        } else if (status === purchasePaymentStatusEnum.PARTIAL_PAID) {
            return "bg-indigo-100 text-indigo-500";
        } else if (status === purchasePaymentStatusEnum.FULLY_PAID) {
            return "bg-green-100 text-green-500";
        }
    },
    purchaseStatusClass: function (status) {
        if (status === purchaseStatusEnum.PENDING) {
            return "bg-amber-100 text-amber-500";
        } else if (status === purchaseStatusEnum.ORDERED) {
            return "bg-indigo-100 text-indigo-500";
        } else if (status === purchaseStatusEnum.RECEIVED) {
            return "bg-green-100 text-green-500";
        }
    },

    returnStatusClass: function (status) {
        if (status == returnStatusEnum.PENDING) {
            return "text-[#F6A609]";
        } else if (status == returnStatusEnum.ACCEPT) {
            return "text-[#2AC769]";
        } else {
            return "text-[#FB4E4E]";
        }
    },

    cancelOrder: function () {
        return import("vue3-simple-alert").then(({ default: VueSimpleAlert }) =>
            new VueSimpleAlert.confirm(
                "You want to cancel your order?",
                "Are you sure?",
                "warning",
                {
                    confirmButtonText: "Yes, Cancel it!",
                    cancelButtonText: "No, Cancel",
                    confirmButtonColor: "#696cff",
                    cancelButtonColor: "#8592a3",
                }
            )
        );
    },

    acceptOrder: function () {
        return import("vue3-simple-alert").then(({ default: VueSimpleAlert }) =>
            new VueSimpleAlert.confirm(
                "You will not be able to cancel the order!",
                "Are you sure?",
                "warning",
                {
                    confirmButtonText: "Yes, Accept it!",
                    cancelButtonText: "No, Cancel!",
                    confirmButtonColor: "#696cff",
                    cancelButtonColor: "#8592a3",
                }
            )
        );
    },
    handleSlide: function (id) {
        const targetElement = document.querySelector(`#${id}`);

        if (!targetElement) {
            return;
        }

        targetElement.classList.add(
            "transition-all",
            "duration-300",
            "ease-in-out"
        );

        if (targetElement.style.visibility === "visible") {
            targetElement.style.height = "0px";
            targetElement.style.overflow = "hidden";
            targetElement.style.opacity = "0";
            targetElement.style.visibility = "hidden";
            return;
        }

        targetElement.style.display = "block";
        targetElement.style.visibility = "hidden";
        targetElement.style.height = "auto";
        targetElement.style.overflow = "hidden";
        const fullHeight = targetElement.scrollHeight;
        targetElement.style.height = "0px";

        void targetElement.offsetHeight;

        targetElement.style.height = fullHeight + "px";
        targetElement.style.opacity = "1";
        targetElement.style.visibility = "visible";

        setTimeout(() => {
            targetElement.style.overflow = "visible";
            targetElement.style.height = "auto";
        }, 300);
    },
    handleTab: function (event, targetID, targetButton, targetDiv, active) {
        const targetBtns = document.querySelectorAll(targetButton);
        const targetDivs = document.querySelectorAll(targetDiv);
        const currentBtn = event.currentTarget;
        const currentDiv = document.querySelector(targetID);
        targetBtns.forEach((item) => item.classList.remove(active));
        targetDivs.forEach((item) => item.classList.remove(active));
        currentBtn.classList.add(active);
        currentDiv.classList.add(active);
    },
    openSettingMenu: function (event) {
        const btn = event.currentTarget;
        const options = btn.nextElementSibling;
        const isExpanded = btn.getAttribute("aria-expanded") === "true";
        document.querySelectorAll(".settings-btn").forEach((otherBtn) => {
            if (
                otherBtn !== btn &&
                otherBtn.getAttribute("aria-expanded") === "true"
            ) {
                const otherOptions = otherBtn.nextElementSibling;
                otherOptions.style.height = "0px";
                otherOptions.style.margin = "0px";
                otherBtn
                    .querySelector(".icon")
                    .classList.remove("fa-chevron-up");
                otherBtn
                    .querySelector(".icon")
                    .classList.add("fa-chevron-down");
                otherBtn.setAttribute("aria-expanded", "false");
            }
        });

        if (isExpanded) {
            options.style.height = "0px";
            options.style.margin = "0px";
            btn.querySelector(".icon").classList.remove("fa-chevron-up");
            btn.querySelector(".icon").classList.add("fa-chevron-down");
        } else {
            options.style.height = "auto";
            const pixel = options.scrollHeight;
            options.style.height = "0px";
            requestAnimationFrame(() => {
                options.style.height = `${pixel}px`;
                options.style.margin = "8px 0px 0px 0px";
            });

            btn.querySelector(".icon").classList.remove("fa-chevron-down");
            btn.querySelector(".icon").classList.add("fa-chevron-up");
        }

        btn.setAttribute("aria-expanded", !isExpanded);
    },

    closeSettingMenu: function (event) {
        if (!event.target.closest(".settings-btn")) {
            document.querySelectorAll(".settings-btn").forEach((btn) => {
                if (btn.getAttribute("aria-expanded") === "true") {
                    const options = btn.nextElementSibling;
                    options.style.height = "0px";
                    options.style.margin = "0px";
                    btn.querySelector(".icon").classList.remove(
                        "fa-chevron-up"
                    );
                    btn.querySelector(".icon").classList.add("fa-chevron-down");
                    btn.setAttribute("aria-expanded", "false");
                }
            });
        }
    },
    isAdminDesktopLayout: function () {
        return typeof window !== "undefined"
            && window.matchMedia("(min-width: 1024px)").matches;
    },
    toggleSidebar: function () {
        const main = document.querySelector(".db-main");
        const sidebar = document.querySelector(".db-sidebar");
        const backdrop = document.querySelector(".backdrop");
        if (!main || !sidebar) {
            return;
        }

        main.classList.toggle("expand");
        sidebar.classList.toggle("active");

        // Desktop: .active collapses the sidebar — never show the mobile dim overlay.
        // Mobile: .active opens the sidebar — show backdrop only then.
        if (this.isAdminDesktopLayout()) {
            backdrop?.classList.remove("active");
            document.body.style.overflowY = "auto";
            return;
        }

        if (sidebar.classList.contains("active")) {
            backdrop?.classList.add("active");
            document.body.style.overflowY = "hidden";
        } else {
            backdrop?.classList.remove("active");
            document.body.style.overflowY = "auto";
        }
    },
    closeSidebar: function () {
        const main = document.querySelector(".db-main");
        const sidebar = document.querySelector(".db-sidebar");
        const backdrop = document.querySelector(".backdrop");

        // Mobile backdrop click closes the open drawer.
        // Desktop should not use the shared backdrop for sidebar collapse.
        if (this.isAdminDesktopLayout()) {
            backdrop?.classList.remove("active");
            document.body.style.overflowY = "auto";
            return;
        }

        main?.classList.remove("expand");
        sidebar?.classList.remove("active");
        backdrop?.classList.remove("active");
        document.body.style.overflowY = "auto";
    },

    openCanvas: function (targetID) {
        setTimeout(() => {
            const targetElements = document.querySelectorAll(`#${targetID}`);
            if (targetElements.length > 0) {
                targetElements.forEach(el => el.classList.add('active'));
                document.body.classList.add('overflow-hidden');
                document.body.style.overflowY = 'hidden';
            }
        }, 50);
    },

    closeCanvas: function (targetID) {
        const targetElements = document.querySelectorAll(`#${targetID}`);
        if (targetElements.length > 0) {
            targetElements.forEach(el => el.classList.remove('active'));
            document.body.classList.remove('overflow-hidden');
            document.body.style.overflowY = 'auto';
        }
    },

    apiErrorMessage(error, fallback = 'Something went wrong. Please try again.') {
        const data = error?.response?.data;

        if (!data) {
            return error?.message || fallback;
        }

        if (typeof data === 'string') {
            return fallback;
        }

        if (data.message) {
            return data.message;
        }

        if (data.errors && typeof data.errors === 'object') {
            const firstField = Object.keys(data.errors)[0];
            const firstMessage = data.errors[firstField];

            if (Array.isArray(firstMessage) && firstMessage.length > 0) {
                return firstMessage[0];
            }

            if (typeof firstMessage === 'string') {
                return firstMessage;
            }
        }

        return fallback;
    },

    fcmDeviceId: function () {
        const storageKey = 'fcm_device_id';
        let deviceId = localStorage.getItem(storageKey);

        if (!deviceId) {
            deviceId = (typeof crypto !== 'undefined' && crypto.randomUUID)
                ? crypto.randomUUID()
                : `web-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
            localStorage.setItem(storageKey, deviceId);
        }

        return deviceId;
    },

    fcmDeviceName: function () {
        const ua = navigator.userAgent || '';
        if (/Android/i.test(ua)) {
            return 'Android Browser';
        }
        if (/iPhone|iPad|iPod/i.test(ua)) {
            return 'iOS Browser';
        }
        if (/Mobile/i.test(ua)) {
            return 'Mobile Browser';
        }
        return 'Web Browser';
    },
};
