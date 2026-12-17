<template>
    <aside class="db-sidebar">
        <div class="db-sidebar-header">
            <a class="w-24" href="/" title="Storefront">
                <img :src="setting.theme_logo" alt="logo">
            </a>
            <button type="button" @click="closeSidebar" class="fa-solid fa-xmark xmark-btn close-db-menu"></button>
        </div>

        <div class="db-sidebar-search">
            <i class="fa-solid fa-magnifying-glass db-sidebar-search-icon" aria-hidden="true"></i>
            <input
                ref="menuSearchInput"
                v-model="menuSearch"
                type="search"
                class="db-sidebar-search-input"
                placeholder="Search pages…"
                autocomplete="off"
                spellcheck="false"
                aria-label="Search sidebar pages"
            />
            <button
                v-if="menuSearch"
                type="button"
                class="db-sidebar-search-clear"
                title="Clear"
                @click="clearMenuSearch"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <nav class="db-sidebar-nav">
            <p v-if="isSearching && !filteredMenus.length && !showMediaInSearch" class="db-sidebar-search-empty">
                No pages found
            </p>

            <ul class="db-sidebar-nav-list">
                <template v-for="(menu, menuIndex) in filteredMenus" :key="menuKey(menu, menuIndex)">
                    <!-- Expandable section (title or parent with children) -->
                    <li
                        v-if="hasChildren(menu)"
                        class="db-sidebar-nav-group"
                        :class="{ 'is-open': isGroupOpen(menuKey(menu, menuIndex)) || isSearching, 'has-active': groupHasActiveRoute(menu) }"
                    >
                        <button
                            type="button"
                            class="db-sidebar-nav-group-toggle"
                            @click="toggleGroup(menuKey(menu, menuIndex))"
                        >
                            <i class="db-sidebar-icon text-sm" :class="[resolveMenuIcon(menu), iconToneClass(menu)]"></i>
                            <span class="db-sidebar-nav-group-label">{{ menuTitle(menu) }}</span>
                            <span
                                v-if="groupPendingCounts[menuKey(menu, menuIndex)]"
                                class="db-sidebar-badge"
                            >{{ formatBadge(groupPendingCounts[menuKey(menu, menuIndex)]) }}</span>
                            <i class="fa-solid fa-chevron-right db-sidebar-nav-group-chevron"></i>
                        </button>

                        <ul class="db-sidebar-nav-dropdown" :class="{ 'is-open': isGroupOpen(menuKey(menu, menuIndex)) || isSearching }">
                            <li
                                v-if="!isSectionTitle(menu) && menu.url && menu.url !== '#' && (!isSearching || menuMatchesQuery(menu))"
                                class="db-sidebar-nav-item"
                            >
                                <router-link
                                    :to="'/admin/' + menu.url"
                                    class="db-sidebar-nav-menu"
                                    @mouseenter="prefetchNav('/admin/' + menu.url)"
                                    @focusin="prefetchNav('/admin/' + menu.url)"
                                    @click="onNavClick"
                                >
                                    <i class="db-sidebar-icon text-sm" :class="[resolveMenuIcon(menu), iconToneClass(menu)]"></i>
                                    <span class="text-base flex-auto">{{ menuTitle(menu) }}</span>
                                    <span
                                        v-if="menuPendingCount(menu)"
                                        class="db-sidebar-badge"
                                        :title="menuPendingCount(menu) + ' pending'"
                                    >{{ formatBadge(menuPendingCount(menu)) }}</span>
                                </router-link>
                            </li>
                            <li
                                v-for="(child, childIndex) in visibleChildren(menu)"
                                :key="menuKey(child, childIndex)"
                                class="db-sidebar-nav-item"
                            >
                                <router-link
                                    :to="'/admin/' + child.url"
                                    class="db-sidebar-nav-menu"
                                    @mouseenter="prefetchNav('/admin/' + child.url)"
                                    @focusin="prefetchNav('/admin/' + child.url)"
                                    @click="onNavClick"
                                >
                                    <i class="db-sidebar-icon text-sm" :class="[resolveMenuIcon(child), iconToneClass(child)]"></i>
                                    <span class="text-base flex-auto">{{ menuTitle(child) }}</span>
                                    <span
                                        v-if="menuPendingCount(child)"
                                        class="db-sidebar-badge"
                                        :title="menuPendingCount(child) + ' pending'"
                                    >{{ formatBadge(menuPendingCount(child)) }}</span>
                                </router-link>
                            </li>
                        </ul>
                    </li>

                    <!-- Direct top-level link -->
                    <li
                        v-else
                        class="db-sidebar-nav-item"
                    >
                        <router-link
                            :to="'/admin/' + menu.url"
                            class="db-sidebar-nav-menu"
                            @mouseenter="prefetchNav('/admin/' + menu.url)"
                            @focusin="prefetchNav('/admin/' + menu.url)"
                            @click="onNavClick"
                        >
                            <i class="db-sidebar-icon text-sm" :class="[resolveMenuIcon(menu), iconToneClass(menu)]"></i>
                            <span class="text-base flex-auto">{{ menuTitle(menu) }}</span>
                            <span
                                v-if="menuPendingCount(menu)"
                                class="db-sidebar-badge"
                                :title="menuPendingCount(menu) + ' pending'"
                            >{{ formatBadge(menuPendingCount(menu)) }}</span>
                        </router-link>
                    </li>
                </template>
            </ul>

            <!-- Static Media Menu -->
            <ul v-if="showMediaInSearch" class="db-sidebar-nav-list db-sidebar-nav-list--footer">
                <li class="db-sidebar-nav-item">
                    <router-link
                        :to="{ name: 'admin.media' }"
                        class="db-sidebar-nav-menu"
                        @mouseenter="prefetchNav({ name: 'admin.media' })"
                        @focusin="prefetchNav({ name: 'admin.media' })"
                        @click="onNavClick"
                    >
                        <i class="db-sidebar-icon fa-solid fa-photo-film text-sm db-sidebar-icon--rose"></i>
                        <span class="text-base flex-auto">Media Manager</span>
                    </router-link>
                </li>
            </ul>
        </nav>
    </aside>
</template>

<script>
import appService from "../../../services/appService";
import { prefetchAdminRoute } from "../../../services/adminRoutePrefetch";

const MENU_ICON_FALLBACKS = {
    dashboard: 'lab lab-line-dashboard',
    products: 'lab lab-line-items',
    online_orders: 'lab lab-line-online-orders',
    postex_shipments: 'lab lab-line-truck-check',
    campaigns: 'fa-brands fa-meta',
    catalog: 'lab lab-line-item-categories',
    product_categories: 'lab lab-line-item-categories',
    product_attributes: 'lab lab-line-item-attributes',
    product_brands: 'lab lab-line-brand',
    product_sections: 'lab lab-line-product-section',
    reviews: 'lab lab-line-rating-star',
    units: 'lab lab-line-unit',
    taxes: 'lab lab-line-taxes',
    stock: 'lab lab-line-stock',
    purchase: 'lab lab-line-add-purchase',
    damages: 'lab lab-line-addons',
    pos_and_orders: 'lab lab-line-pos',
    pos: 'lab lab-line-pos',
    pos_orders: 'lab lab-line-push-notification',
    whatsapp_order: 'lab lab-whatsapp',
    whatsapp_orders: 'lab lab-line-push-notification',
    return_orders: 'lab lab-line-order-setup',
    return_and_refunds: 'lab lab-line-3d-rotate',
    promo: 'lab lab-line-promotion',
    coupons: 'lab lab-line-coupon',
    promotions: 'lab lab-line-promotion',
    mixtures: 'lab lab-line-promotion',
    communications: 'lab lab-line-notification',
    push_notifications: 'lab lab-line-notification-alert',
    subscribers: 'lab lab-line-social',
    users: 'lab lab-line-users',
    administrators: 'lab lab-line-administrator',
    customers: 'lab lab-line-cunstomers',
    employees: 'lab lab-line-users',
    accounts: 'lab lab-line-transactions',
    transactions: 'lab lab-line-transactions',
    reports: 'lab lab-line-report',
    sales_report: 'lab lab-line-sales-report',
    products_report: 'lab lab-line-items-report',
    credit_balance_report: 'lab lab-line-report',
    setup: 'lab lab-line-settings',
    settings: 'lab lab-line-settings',
};

const URL_ICON_FALLBACKS = {
    dashboard: 'lab lab-line-dashboard',
    products: 'lab lab-line-items',
    'online-orders': 'lab lab-line-online-orders',
    'postex-shipments': 'lab lab-line-truck-check',
    campaigns: 'fa-brands fa-meta',
    'product-categories': 'lab lab-line-item-categories',
    'product-attributes': 'lab lab-line-item-attributes',
    'product-brands': 'lab lab-line-brand',
    'product-sections': 'lab lab-line-product-section',
    reviews: 'lab lab-line-rating-star',
    units: 'lab lab-line-unit',
    taxes: 'lab lab-line-taxes',
    stock: 'lab lab-line-stock',
    purchase: 'lab lab-line-add-purchase',
    damages: 'lab lab-line-addons',
    pos: 'lab lab-line-pos',
    'pos-orders': 'lab lab-line-push-notification',
    'whatsapp-order': 'lab lab-whatsapp',
    'whatsapp-orders': 'lab lab-line-push-notification',
    'return-orders': 'lab lab-line-order-setup',
    'return-and-refunds': 'lab lab-line-3d-rotate',
    coupons: 'lab lab-line-coupon',
    promotions: 'lab lab-line-promotion',
    mixtures: 'lab lab-line-promotion',
    'push-notifications': 'lab lab-line-notification-alert',
    subscribers: 'lab lab-line-social',
    administrators: 'lab lab-line-administrator',
    customers: 'lab lab-line-cunstomers',
    employees: 'lab lab-line-users',
    transactions: 'lab lab-line-transactions',
    'sales-report': 'lab lab-line-sales-report',
    'products-report': 'lab lab-line-items-report',
    'credit-balance-report': 'lab lab-line-report',
    settings: 'lab lab-line-settings',
    media: 'fa-solid fa-photo-film',
};

export default {
    name: "BackendMenuComponent",
    data() {
        return {
            openGroups: {},
            menuSearch: '',
        };
    },
    computed: {
        setting() {
            return this.$store.getters['frontendSetting/lists'];
        },
        menus() {
            return this.$store.getters.authMenu || [];
        },
        searchQuery() {
            return String(this.menuSearch || '').trim().toLowerCase();
        },
        isSearching() {
            return this.searchQuery.length > 0;
        },
        filteredMenus() {
            const menus = this.menus || [];
            if (!this.isSearching) {
                return menus;
            }
            return menus
                .map((menu) => {
                    if (!this.hasChildren(menu)) {
                        return this.menuMatchesQuery(menu) ? menu : null;
                    }
                    const children = this.visibleChildren(menu);
                    const parentHit = this.menuMatchesQuery(menu);
                    if (!parentHit && children.length < 1) {
                        return null;
                    }
                    return { ...menu, children };
                })
                .filter(Boolean);
        },
        showMediaInSearch() {
            if (!this.isSearching) {
                return true;
            }
            const haystack = 'media manager';
            return haystack.includes(this.searchQuery) || this.searchQuery.includes('media');
        },
        pendingOnlineOrders() {
            return Number(this.$store.getters['onlineOrder/pendingCount'] || 0);
        },
        groupPendingCounts() {
            const counts = {};
            (this.menus || []).forEach((menu, index) => {
                if (!this.hasChildren(menu)) return;
                let sum = this.menuPendingCount(menu);
                (menu.children || []).forEach((child) => {
                    sum += this.menuPendingCount(child);
                });
                if (sum > 0) {
                    counts[this.menuKey(menu, index)] = sum;
                }
            });
            return counts;
        },
    },
    watch: {
        menus: {
            immediate: true,
            handler() {
                this.$nextTick(() => this.expandActiveGroups());
            },
        },
        '$route.fullPath'() {
            this.$nextTick(() => this.expandActiveGroups());
        },
        menuSearch() {
            if (!this.isSearching) {
                this.$nextTick(() => this.expandActiveGroups());
            }
        },
    },
    mounted() {
        this.expandActiveGroups();
    },
    methods: {
        menuKey(item, index) {
            return item?.id || item?.language || item?.url || `menu-${index}`;
        },
        isSectionTitle(menu) {
            return !menu?.url || menu.url === '#';
        },
        hasChildren(menu) {
            return Array.isArray(menu?.children) && menu.children.length > 0;
        },
        isGroupOpen(key) {
            return Boolean(this.openGroups[key]);
        },
        toggleGroup(key) {
            this.openGroups = {
                ...this.openGroups,
                [key]: !this.openGroups[key],
            };
        },
        groupHasActiveRoute(menu) {
            const path = this.$route?.path || '';
            if (menu?.url && menu.url !== '#' && path.includes('/admin/' + menu.url)) {
                return true;
            }
            return (menu?.children || []).some((child) => child?.url && path.includes('/admin/' + child.url));
        },
        expandActiveGroups() {
            let changed = false;
            const next = { ...this.openGroups };
            (this.menus || []).forEach((menu, index) => {
                if (!this.hasChildren(menu)) {
                    return;
                }
                const key = this.menuKey(menu, index);
                if (this.groupHasActiveRoute(menu) && !next[key]) {
                    next[key] = true;
                    changed = true;
                }
            });
            if (changed) {
                this.openGroups = next;
            }
        },
        menuMatchesQuery(item) {
            if (!this.isSearching) {
                return true;
            }
            const q = this.searchQuery;
            const title = String(this.menuTitle(item) || '').toLowerCase();
            const lang = String(item?.language || '').toLowerCase().replace(/_/g, ' ');
            const url = String(item?.url || '').toLowerCase().replace(/-/g, ' ');
            const name = String(item?.name || '').toLowerCase();
            return title.includes(q) || lang.includes(q) || url.includes(q) || name.includes(q);
        },
        visibleChildren(menu) {
            const children = menu?.children || [];
            if (!this.isSearching) {
                return children;
            }
            // Parent match → show all children; otherwise only matching children.
            if (this.menuMatchesQuery(menu)) {
                return children;
            }
            return children.filter((child) => this.menuMatchesQuery(child));
        },
        clearMenuSearch() {
            this.menuSearch = '';
            this.$nextTick(() => this.$refs.menuSearchInput?.focus?.());
        },
        prefetchNav(location) {
            prefetchAdminRoute(this.$router, location);
        },
        onNavClick() {
            // Desktop sidebar stays open; only close the mobile drawer.
            if (!appService.isAdminDesktopLayout()) {
                this.closeSidebar();
            }
        },
        closeSidebar() {
            return appService.closeSidebar();
        },
        menuTitle(item) {
            if (!item) {
                return '';
            }
            const key = 'menu.' + item.language;
            if (this.$te(key)) {
                return this.$t(key);
            }
            return item.name || item.language || '';
        },
        isValidIcon(icon) {
            if (!icon || typeof icon !== 'string') {
                return false;
            }
            const trimmed = icon.trim();
            if (!trimmed || trimmed === 'lab') {
                return false;
            }
            return trimmed.split(/\s+/).length >= 2 || trimmed.startsWith('fa-');
        },
        normalizeIcon(icon) {
            if (!icon || typeof icon !== 'string') {
                return '';
            }
            const trimmed = icon.trim();
            // Iconly ships lab-line-pos only — "lab lab-pos" renders blank.
            if (trimmed === 'lab lab-pos' || trimmed === 'lab-pos') {
                return 'lab lab-line-pos';
            }
            return trimmed;
        },
        resolveMenuIcon(item) {
            const fromDb = this.normalizeIcon(item?.icon);
            if (this.isValidIcon(fromDb)) {
                return fromDb;
            }
            if (item?.language && MENU_ICON_FALLBACKS[item.language]) {
                return MENU_ICON_FALLBACKS[item.language];
            }
            if (item?.url && item.url !== '#' && URL_ICON_FALLBACKS[item.url]) {
                return URL_ICON_FALLBACKS[item.url];
            }
            return 'fa-solid fa-circle';
        },
        iconToneClass(item) {
            const lang = String(item?.language || '').toLowerCase();
            const url = String(item?.url || '').toLowerCase();
            const icon = this.resolveMenuIcon(item);
            if (icon.includes('fa-meta') || lang === 'campaigns' || url === 'campaigns') {
                return 'db-sidebar-icon--meta';
            }

            const byKey = {
                dashboard: 'db-sidebar-icon--sky',
                products: 'db-sidebar-icon--orange',
                online_orders: 'db-sidebar-icon--emerald',
                postex_shipments: 'db-sidebar-icon--cyan',
                catalog: 'db-sidebar-icon--amber',
                product_categories: 'db-sidebar-icon--amber',
                product_attributes: 'db-sidebar-icon--lime',
                product_brands: 'db-sidebar-icon--orange',
                product_sections: 'db-sidebar-icon--sky',
                reviews: 'db-sidebar-icon--amber',
                units: 'db-sidebar-icon--slate',
                taxes: 'db-sidebar-icon--rose',
                stock: 'db-sidebar-icon--teal',
                purchase: 'db-sidebar-icon--blue',
                damages: 'db-sidebar-icon--red',
                pos_and_orders: 'db-sidebar-icon--pink',
                pos: 'db-sidebar-icon--orange',
                pos_orders: 'db-sidebar-icon--pink',
                whatsapp_order: 'db-sidebar-icon--whatsapp',
                whatsapp_orders: 'db-sidebar-icon--whatsapp',
                return_orders: 'db-sidebar-icon--amber',
                return_and_refunds: 'db-sidebar-icon--red',
                promo: 'db-sidebar-icon--rose',
                coupons: 'db-sidebar-icon--rose',
                promotions: 'db-sidebar-icon--pink',
                communications: 'db-sidebar-icon--sky',
                push_notifications: 'db-sidebar-icon--blue',
                subscribers: 'db-sidebar-icon--cyan',
                users: 'db-sidebar-icon--blue',
                administrators: 'db-sidebar-icon--slate',
                customers: 'db-sidebar-icon--teal',
                guests: 'db-sidebar-icon--cyan',
                employees: 'db-sidebar-icon--sky',
                accounts: 'db-sidebar-icon--emerald',
                transactions: 'db-sidebar-icon--emerald',
                reports: 'db-sidebar-icon--amber',
                sales_report: 'db-sidebar-icon--orange',
                products_report: 'db-sidebar-icon--lime',
                credit_balance_report: 'db-sidebar-icon--teal',
                setup: 'db-sidebar-icon--slate',
                settings: 'db-sidebar-icon--slate',
                intelligence: 'db-sidebar-icon--blue',
            };

            if (byKey[lang]) return byKey[lang];

            const byUrl = {
                dashboard: 'db-sidebar-icon--sky',
                products: 'db-sidebar-icon--orange',
                'online-orders': 'db-sidebar-icon--emerald',
                'postex-shipments': 'db-sidebar-icon--cyan',
                pos: 'db-sidebar-icon--orange',
                'pos-orders': 'db-sidebar-icon--pink',
                'whatsapp-order': 'db-sidebar-icon--whatsapp',
                'whatsapp-orders': 'db-sidebar-icon--whatsapp',
                campaigns: 'db-sidebar-icon--meta',
                intelligence: 'db-sidebar-icon--blue',
                media: 'db-sidebar-icon--rose',
            };
            if (byUrl[url]) return byUrl[url];

            return 'db-sidebar-icon--orange';
        },
        isOnlineOrdersMenu(item) {
            if (!item) return false;
            const url = String(item.url || '').toLowerCase();
            const lang = String(item.language || '').toLowerCase();
            return url === 'online-orders' || lang === 'online_orders';
        },
        menuPendingCount(item) {
            if (!this.isOnlineOrdersMenu(item)) return 0;
            return this.pendingOnlineOrders > 0 ? this.pendingOnlineOrders : 0;
        },
        formatBadge(n) {
            const count = Number(n || 0);
            if (count > 99) return '99+';
            return String(count);
        },
    },
};
</script>

<style scoped>
.db-sidebar-search {
    position: relative;
    flex: 0 0 auto;
    margin: 0.35rem 0.85rem 0.65rem;
}

.db-sidebar-search-icon {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 0.75rem;
    color: #94a3b8;
    pointer-events: none;
}

.db-sidebar-search-input {
    width: 100%;
    height: 2.25rem;
    padding: 0 2rem 0 2.1rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.65rem;
    background: #f8fafc;
    color: #0f172a;
    font-size: 0.8125rem;
    line-height: 1.2;
    outline: none;
    transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
}

.db-sidebar-search-input::placeholder {
    color: #94a3b8;
}

.db-sidebar-search-input:focus {
    border-color: #fdba74;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(251, 146, 60, 0.18);
}

.db-sidebar-search-clear {
    position: absolute;
    right: 0.4rem;
    top: 50%;
    transform: translateY(-50%);
    width: 1.5rem;
    height: 1.5rem;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #94a3b8;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.db-sidebar-search-clear:hover {
    color: #475569;
    background: #e2e8f0;
}

.db-sidebar-search-empty {
    margin: 0.75rem 1rem;
    font-size: 0.8125rem;
    color: #94a3b8;
    text-align: center;
}

.db-sidebar-badge {
    flex: 0 0 auto;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.4rem;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.01em;
    line-height: 1;
    color: #fff;
    background: linear-gradient(180deg, #ef4444, #dc2626);
    box-shadow: 0 4px 10px rgba(220, 38, 38, 0.28);
}

.db-sidebar-nav-group-toggle .db-sidebar-badge {
    margin-inline-start: auto;
    margin-inline-end: 0.35rem;
}
</style>
