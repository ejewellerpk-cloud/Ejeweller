/**
 * Prefetch Vue Router lazy route chunks so sidebar clicks feel instant.
 * Root cause of admin click lag: every admin page is `() => import(...)`,
 * so the first visit waits on chunk download + parse before the view mounts.
 */

const prefetched = new Set();

function componentLoaders(record) {
    const components = record?.components || {};
    return Object.values(components).flatMap((comp) => {
        if (!comp) return [];
        if (typeof comp === "function") return [comp];
        if (typeof comp.__asyncLoader === "function") return [comp.__asyncLoader];
        return [];
    });
}

/**
 * @param {import('vue-router').Router} router
 * @param {string|object} location path string or route location
 */
export function prefetchAdminRoute(router, location) {
    if (!router || !location) return Promise.resolve();

    let key = "";
    try {
        const resolved = router.resolve(location);
        key = resolved?.fullPath || resolved?.path || String(location);
        if (!key || prefetched.has(key)) {
            return Promise.resolve();
        }
        prefetched.add(key);

        const loaders = resolved.matched.flatMap(componentLoaders);
        if (!loaders.length) {
            return Promise.resolve();
        }

        return Promise.all(
            loaders.map((load) =>
                Promise.resolve()
                    .then(() => load())
                    .catch(() => null)
            )
        );
    } catch (_) {
        if (key) prefetched.delete(key);
        return Promise.resolve();
    }
}

/**
 * Idle-prefetch common admin destinations after the shell is up.
 * @param {import('vue-router').Router} router
 * @param {string[]} paths
 */
export function prefetchAdminRoutesIdle(router, paths = []) {
    if (!router || !paths.length) return;

    const run = () => {
        paths.forEach((path, index) => {
            window.setTimeout(() => {
                prefetchAdminRoute(router, path);
            }, index * 120);
        });
    };

    if (typeof window !== "undefined" && "requestIdleCallback" in window) {
        window.requestIdleCallback(run, { timeout: 2500 });
    } else {
        window.setTimeout(run, 800);
    }
}

export const ADMIN_IDLE_PREFETCH_PATHS = [
    "/admin/online-orders",
    "/admin/products",
    "/admin/customers",
    "/admin/administrators",
    "/admin/transactions",
    "/admin/sales-report",
    "/admin/pos",
    "/admin/campaigns",
    "/admin/whatsapp-orders",
    "/admin/stock",
];
