import axios from 'axios';

function makeEventId(eventName, seed = '') {
    const base = String(seed || `${eventName}_${Date.now()}_${Math.floor(Math.random() * 1e6)}`);
    return String(base).replace(/\s+/g, '_').slice(0, 100);
}

function getCookie(name) {
    try {
        const match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : '';
    } catch (e) {
        return '';
    }
}

function setCookie(name, value, days = 90) {
    try {
        const maxAge = days * 24 * 60 * 60;
        document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${maxAge}; SameSite=Lax`;
    } catch (e) {
        // ignore
    }
}

/**
 * Persist fbclid into Meta's _fbc cookie so CAPI can attribute paid clicks.
 * Format: fb.1.{creationTime}.{fbclid}
 * Also stash in sessionStorage so SPA navigations / cookie stripping still keep fbc for CAPI.
 */
function ensureFbcFromUrl() {
    try {
        const params = new URLSearchParams(window.location.search || '');
        const fbclid = params.get('fbclid');
        let fbc = getCookie('_fbc') || '';

        if (!fbc) {
            try {
                fbc = sessionStorage.getItem('meta_fbc') || '';
            } catch (e) { /* ignore */ }
        }

        if (fbclid) {
            if (!fbc || fbc.indexOf(fbclid) === -1) {
                fbc = `fb.1.${Date.now()}.${fbclid}`;
            }
        }

        if (fbc) {
            setCookie('_fbc', fbc);
            try {
                sessionStorage.setItem('meta_fbc', fbc);
            } catch (e) { /* ignore */ }
        }

        return fbc;
    } catch (e) {
        return getCookie('_fbc');
    }
}

function readClickIds() {
    const fbp = getCookie('_fbp') || '';
    const fbc = ensureFbcFromUrl() || getCookie('_fbc') || '';
    return { fbp, fbc };
}

function readAdvancedMatching() {
    const user = window.__PIXEL_USER__ || {};
    const em = (user.email || '').trim().toLowerCase();
    const ph = String(user.phone || '').replace(/\D+/g, '');
    const fn = (user.first_name || '').trim().toLowerCase();
    const ln = (user.last_name || '').trim().toLowerCase();
    const externalId = user.user_id || user.external_id || '';
    const ct = (user.city || user.ct || '').trim().toLowerCase();
    const st = (user.state || user.st || '').trim().toLowerCase();
    const zp = String(user.zip || user.zp || '').trim();
    const country = (user.country || '').trim().toLowerCase();
    const match = {};
    if (em) match.em = em;
    if (ph) match.ph = ph;
    if (fn) match.fn = fn;
    if (ln) match.ln = ln;
    if (ct) match.ct = ct;
    if (st) match.st = st;
    if (zp) match.zp = zp;
    if (country) match.country = country;
    if (externalId) match.external_id = String(externalId);
    return match;
}

/**
 * Meta Manual Advanced Matching: fbq('init', pixelId, { em, ph, ... }).
 * Safe to call again after login / checkout when PII becomes available.
 * Pixel hashes values with SHA-256 before send.
 */
function applyAdvancedMatchingInit() {
    const id = pixelId();
    if (!id || typeof window.fbq !== 'function') {
        return false;
    }
    const advanced = readAdvancedMatching();
    if (!Object.keys(advanced).length) {
        return false;
    }
    try {
        window.fbq('init', id, advanced);
        window.__FB_PIXEL_AM_APPLIED__ = true;
        return true;
    } catch (e) {
        return false;
    }
}

function toContentIds(items) {
    if (!Array.isArray(items)) {
        return [];
    }
    return items
        .map((item) => {
            if (item == null) return null;
            if (typeof item === 'string' || typeof item === 'number') {
                return String(item);
            }
            const id = item.product_id ?? item.id;
            return id != null && id !== '' ? String(id) : null;
        })
        .filter(Boolean);
}

function parseMoney(value) {
    if (typeof value === 'number' && Number.isFinite(value)) {
        return value;
    }
    const raw = String(value ?? '')
        .replace(/[^\d.-]/g, '')
        .trim();
    const n = parseFloat(raw);
    return Number.isFinite(n) ? n : 0;
}

function currencyCode() {
    const raw = String(window.FACEBOOK_PIXEL_CURRENCY || 'PKR').trim().toUpperCase();
    // Meta requires ISO-4217; store may use display code "Rs".
    if (!raw || raw === 'RS' || raw === 'RS.' || raw === 'PKR.' || raw === 'RUPEE' || raw === 'RUPEES') {
        return 'PKR';
    }
    return /^[A-Z]{3}$/.test(raw) ? raw : 'PKR';
}

function pixelId() {
    return String(window.FACEBOOK_PIXEL_ID || import.meta.env.VITE_FACEBOOK_PIXEL_ID || '').trim();
}

export const pixelService = {
    getClickIds: function () {
        return readClickIds();
    },

    init: function () {
        if (typeof window.fbq === 'function') {
            return true;
        }

        const id = pixelId();
        if (!id) {
            return false;
        }

        !function (f, b, e, v, n, t, s) {
            if (f.fbq) return; n = f.fbq = function () {
                n.callMethod ?
                    n.callMethod.apply(n, arguments) : n.queue.push(arguments)
            };
            if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0';
            n.queue = []; t = b.createElement(e); t.async = !0;
            t.src = v; s = b.getElementsByTagName(e)[0];
            s.parentNode.insertBefore(t, s)
        }(window, document, 'script',
            'https://connect.facebook.net/en_US/fbevents.js');

        const advanced = readAdvancedMatching();
        if (Object.keys(advanced).length) {
            window.fbq('init', id, advanced);
            window.__FB_PIXEL_AM_APPLIED__ = true;
        } else {
            window.fbq('init', id);
        }
        // Do NOT fire PageView here — head bootstrap or trackPageView owns it.
        return true;
    },

    setUserData: function (userData = {}) {
        window.__PIXEL_USER__ = { ...(window.__PIXEL_USER__ || {}), ...userData };
        // Re-init with 3rd-arg PII so Events Manager Manual Advanced Matching clears.
        if (typeof window.fbq === 'function' && pixelId()) {
            applyAdvancedMatchingInit();
        }
    },

    track: function (eventName, properties = {}, options = {}) {
        ensureFbcFromUrl();
        this.init();

        const eventId = options.eventID || options.event_id || makeEventId(
            eventName,
            properties.transaction_id || properties.order_id || ''
        );

        const payload = {
            ...properties,
            currency: properties.currency || currencyCode(),
        };
        if (Array.isArray(payload.content_ids)) {
            payload.content_ids = payload.content_ids.map((id) => String(id));
        }

        if (typeof window.fbq === 'function') {
            window.fbq('track', eventName, payload, { eventID: eventId });
        }

        // Purchase CAPI is server-outbox only (same event_id). Mirroring here is ignored and
        // can confuse coverage diagnostics if a stray payload ever got accepted.
        if (String(eventName).toLowerCase() !== 'purchase' && options.capi !== false) {
            this.sendCapiEvent(eventName, payload, eventId);
        }
        return eventId;
    },

    sendCapiEvent: function (eventName, customData, eventId) {
        if (!pixelId()) {
            return;
        }
        if (String(eventName).toLowerCase() === 'purchase') {
            return;
        }
        const clickIds = readClickIds();
        const userData = {
            ...(window.__PIXEL_USER__ || {}),
            fbp: clickIds.fbp || undefined,
            fbc: clickIds.fbc || undefined,
        };
        axios.post('frontend/capi/event', {
            event_name: eventName,
            custom_data: customData,
            event_id: eventId || makeEventId(eventName),
            user_data: userData,
            event_source_url: window.location.href,
            fbp: clickIds.fbp || null,
            fbc: clickIds.fbc || null,
        }).catch((err) => console.error('CAPI Event Error:', err));
    },

    trackPageView: function () {
        ensureFbcFromUrl();
        this.init();

        const isFirstSettle = !window.__FB_PIXEL_SPA_READY__;
        window.__FB_PIXEL_SPA_READY__ = true;

        // First SPA settle: mirror the SAME head event_id to CAPI only (browser already fired).
        // Skip if head already sent early CAPI with this boot id (dedupe-safe either way).
        if (isFirstSettle && window.__FB_PIXEL_BOOT_EVENT_ID__) {
            if (!window.__FB_PIXEL_BOOT_CAPI_SENT__) {
                this.sendCapiEvent('PageView', {}, window.__FB_PIXEL_BOOT_EVENT_ID__);
            }
            window.__FB_PIXEL_PV_SENT__ = true;
            return;
        }

        // Genuine SPA navigations: browser + CAPI with matching unique event_id.
        const eventId = makeEventId('PageView', 'pv_' + Date.now() + '_' + (window.location.pathname || ''));
        this.track('PageView', {}, { eventID: eventId });
        window.__FB_PIXEL_PV_SENT__ = true;
    },

    trackViewContent: function (product) {
        if (!product) return;
        const id = product.id ?? product.product_id;
        if (id == null) return;
        // Unique per product-page lifecycle (shared browser + CAPI).
        const eventId = makeEventId('ViewContent', 'vc_' + id + '_' + Date.now());
        this.track('ViewContent', {
            content_name: product.name,
            content_category: product.category_slug || product.category_name || 'Products',
            content_ids: [String(id)],
            content_type: 'product',
            value: parseMoney(product.price ?? product.flat_price ?? product.totalPrice),
            currency: currencyCode(),
        }, { eventID: eventId });
    },

    trackAddToCart: function (product, quantity = 1) {
        if (!product) return;
        const id = product.product_id || product.id;
        if (id == null) return;
        const qty = Number(quantity) || 1;
        this.track('AddToCart', {
            content_name: product.name,
            content_ids: [String(id)],
            content_type: 'product',
            value: parseMoney(product.price) * qty,
            currency: currencyCode(),
            contents: [{ id: String(id), quantity: qty }],
        }, { eventID: makeEventId('AddToCart', 'atc_' + id + '_' + Date.now()) });
    },

    trackInitiateCheckout: function (cartItems, totalValue) {
        if (!cartItems || cartItems.length === 0) return;
        const ids = toContentIds(cartItems);
        const fingerprint = ids.slice().sort().join('-') + '_' + String(parseMoney(totalValue));
        try {
            const key = 'meta_ic_' + fingerprint;
            const last = sessionStorage.getItem(key);
            const now = Date.now();
            // Suppress remount duplicates within 60s for the same cart fingerprint.
            if (last && now - Number(last) < 60000) {
                return;
            }
            sessionStorage.setItem(key, String(now));
        } catch (e) { /* ignore */ }

        const eventId = makeEventId('InitiateCheckout', 'ic_' + fingerprint + '_' + Date.now());
        this.track('InitiateCheckout', {
            content_ids: ids,
            content_type: 'product',
            value: parseMoney(totalValue),
            currency: currencyCode(),
            num_items: cartItems.reduce((sum, item) => sum + (Number(item.quantity) || 1), 0),
            contents: cartItems.map((item) => ({
                id: String(item.product_id || item.id),
                quantity: Number(item.quantity) || 1,
            })),
        }, { eventID: eventId });
    },

    trackPurchase: function (order) {
        if (!order) return;

        // OrderDetailsResource uses order_products / products; older code expected order_items array.
        const lineItems = Array.isArray(order.order_products)
            ? order.order_products
            : (Array.isArray(order.products)
                ? order.products
                : (Array.isArray(order.order_items) ? order.order_items : []));

        const ids = toContentIds(lineItems);
        const serial = order.order_serial_no || order.id_serial || order.id;
        if (!serial) return;

        const eventId = 'purchase_' + serial;
        // Success-page refresh / COD+success double call: one browser Purchase per order per tab.
        try {
            const key = 'meta_purchase_fired_' + eventId;
            if (sessionStorage.getItem(key)) {
                return;
            }
            sessionStorage.setItem(key, '1');
        } catch (e) { /* ignore */ }

        const value = parseMoney(
            order.total ?? order.total_amount_price ?? order.total_currency_price
        );

        const buyer = order.user || {};
        if (buyer.email || buyer.phone) {
            const parts = String(buyer.name || '').trim().split(/\s+/);
            this.setUserData({
                email: buyer.email || undefined,
                phone: buyer.phone || undefined,
                first_name: parts[0] || undefined,
                last_name: parts.slice(1).join(' ') || undefined,
                user_id: order.user_id || buyer.id || undefined,
            });
        }

        // Browser Pixel Purchase. Server CAPI Purchase is authoritative (outbox); public CAPI ignores Purchase mirrors.
        this.track('Purchase', {
            content_ids: ids,
            content_type: 'product',
            value,
            currency: order.currency_code || currencyCode(),
            transaction_id: String(serial),
            order_id: String(serial),
            num_items: lineItems.reduce((sum, item) => sum + (Number(item.quantity || item.order_quantity) || 1), 0),
            contents: lineItems.map((item) => ({
                id: String(item.product_id || item.id),
                quantity: Number(item.quantity || item.order_quantity) || 1,
                item_price: parseMoney(item.price || item.total),
            })),
        }, { eventID: eventId });
    },
};
