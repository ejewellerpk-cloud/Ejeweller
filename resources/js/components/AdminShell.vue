<template>
    <div>
        <main class="db-main" v-if="logged">
            <BackendNavbarComponent />
            <BackendMenuComponent />
            <router-view></router-view>
            <BackendAiSidebarComponent />
        </main>
        <div v-else>
            <router-view></router-view>
        </div>
    </div>
</template>

<script>
import BackendNavbarComponent from "./layouts/backend/BackendNavbarComponent";
import BackendMenuComponent from "./layouts/backend/BackendMenuComponent";
import BackendAiSidebarComponent from "./layouts/backend/BackendAiSidebarComponent.vue";
import DisplayModeEnum from "../enums/modules/displayModeEnum";
import {
    ADMIN_IDLE_PREFETCH_PATHS,
    prefetchAdminRoutesIdle,
} from "../services/adminRoutePrefetch";

export default {
    name: "AdminShell",
    components: {
        BackendNavbarComponent,
        BackendMenuComponent,
        BackendAiSidebarComponent,
    },
    data() {
        return {
            pendingPollTimer: null,
        };
    },
    beforeMount() {
        document.body.classList.remove("theme-frontend");
        this.displayModeDefine();
        this.$store.dispatch("frontendSetting/lists").then((res) => {
            this.$store.dispatch("globalState/init", {
                language_id: res.data.data.site_default_language,
                search_restaurant: "",
                location: null,
                latitude: null,
                longitude: null,
            });
        }).catch(() => {});
    },
    mounted() {
        if (this.logged) {
            this.startPendingOrderPoll();
            prefetchAdminRoutesIdle(this.$router, ADMIN_IDLE_PREFETCH_PATHS);
        }
    },
    beforeUnmount() {
        this.stopPendingOrderPoll();
    },
    computed: {
        logged() {
            return this.$store.getters.authStatus;
        },
        displayMode() {
            return this.$store.getters["globalState/lists"].display_mode;
        },
        canSeeOnlineOrders() {
            const permissions = this.$store.getters.authPermission || [];
            return permissions.some((p) => p.name === 'online-orders' && p.access === true);
        },
    },
    methods: {
        displayModeDefine() {
            let dir = "ltr";
            if (this.$store.getters["globalState/lists"].display_mode === DisplayModeEnum.RTL) {
                dir = "rtl";
            }
            document.documentElement.setAttribute("dir", dir);
        },
        refreshPendingOrders() {
            if (!this.logged || !this.canSeeOnlineOrders) return;
            this.$store.dispatch('onlineOrder/pendingSummary').catch(() => {});
        },
        startPendingOrderPoll() {
            this.stopPendingOrderPoll();
            if (!this.logged || !this.canSeeOnlineOrders) return;
            this.refreshPendingOrders();
            this.pendingPollTimer = setInterval(() => {
                if (document.hidden) return;
                this.refreshPendingOrders();
            }, 45000);
        },
        stopPendingOrderPoll() {
            if (this.pendingPollTimer) {
                clearInterval(this.pendingPollTimer);
                this.pendingPollTimer = null;
            }
        },
    },
    watch: {
        displayMode() {
            this.displayModeDefine();
        },
        logged(isLogged) {
            if (isLogged) {
                this.startPendingOrderPoll();
                prefetchAdminRoutesIdle(this.$router, ADMIN_IDLE_PREFETCH_PATHS);
            } else {
                this.stopPendingOrderPoll();
            }
        },
    },
};
</script>
