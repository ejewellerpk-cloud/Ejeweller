<template>
    <LoadingComponent :props="loading" />
    <div class="mb-9">
        <h4 class="font-semibold text-xl mb-3 capitalize text-heading">{{ $t("menu.overview") }}</h4>
        <div class="row">
            <div
                v-for="card in overviewCards"
                :key="card.key"
                class="col-12 sm:col-6 xl:col-3"
            >
                <button
                    type="button"
                    class="w-full text-left p-4 rounded-lg flex items-center gap-4 transition hover:brightness-105 hover:-translate-y-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/50"
                    :class="card.bg"
                    @click="openCard(card)"
                >
                    <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white shrink-0">
                        <i :class="[card.icon, card.iconColor]" class="text-2xl lab-font-size-24"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-medium tracking-wide capitalize text-white">{{ card.label }}</h3>
                        <h4 class="font-semibold text-[22px] leading-[34px] text-white">{{ card.value }}</h4>
                        <p class="text-[11px] text-white/80 mt-0.5">{{ card.hint }}</p>
                    </div>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import statusEnum from "../../../enums/modules/statusEnum";
import { prefetchAdminRoute } from "../../../services/adminRoutePrefetch";

export default {
    name: "OverviewComponent",
    components: { LoadingComponent },
    data() {
        return {
            loading: {
                isActive: false,
            },
            total_sales: null,
            total_orders: null,
            total_customers: null,
            total_products: null,
            active_admins: 0,
            active_customers: 0,
            pendingLoads: 0,
        };
    },
    computed: {
        overviewCards() {
            return [
                {
                    key: "earnings",
                    label: this.$t("label.total_earnings"),
                    value: this.total_sales,
                    hint: "View sales →",
                    bg: "bg-admin-pink",
                    icon: "lab-fill-dollar-circle",
                    iconColor: "text-admin-pink",
                    path: "/admin/sales-report",
                },
                {
                    key: "orders",
                    label: this.$t("label.total_orders"),
                    value: this.total_orders,
                    hint: "View orders →",
                    bg: "bg-primary",
                    icon: "lab-fill-box",
                    iconColor: "text-primary",
                    path: "/admin/online-orders",
                },
                {
                    key: "customers",
                    label: this.$t("label.total_customers"),
                    value: this.total_customers,
                    hint: "View customers →",
                    bg: "bg-admin-purple",
                    icon: "lab-fill-users",
                    iconColor: "text-admin-purple",
                    path: "/admin/customers",
                },
                {
                    key: "products",
                    label: this.$t("label.total_products"),
                    value: this.total_products,
                    hint: "View products →",
                    bg: "bg-admin-blue",
                    icon: "lab-fill-document",
                    iconColor: "text-admin-blue",
                    path: "/admin/products",
                },
                {
                    key: "active_admins",
                    label: "Active Admins",
                    value: this.active_admins,
                    hint: "View admins →",
                    bg: "bg-[#00b074]",
                    icon: "lab-fill-users",
                    iconColor: "text-[#00b074]",
                    path: "/admin/administrators",
                    query: { status: String(statusEnum.ACTIVE) },
                },
                {
                    key: "active_customers",
                    label: "Active Customers",
                    value: this.active_customers,
                    hint: "View customers →",
                    bg: "bg-[#ff9f43]",
                    icon: "lab-fill-users",
                    iconColor: "text-[#ff9f43]",
                    path: "/admin/customers",
                    query: { status: String(statusEnum.ACTIVE) },
                },
            ];
        },
    },
    mounted() {
        this.overviewCards.forEach((card) => {
            prefetchAdminRoute(this.$router, { path: card.path, query: card.query || {} });
        });
        this.totalSales();
        this.totalOrders();
        this.totalCustomers();
        this.totalProducts();
        this.activeUsers();
    },
    methods: {
        beginLoad() {
            this.pendingLoads += 1;
            this.loading.isActive = true;
        },
        endLoad() {
            this.pendingLoads = Math.max(0, this.pendingLoads - 1);
            if (this.pendingLoads === 0) {
                this.loading.isActive = false;
            }
        },
        openCard(card) {
            const location = { path: card.path, query: card.query || {} };
            prefetchAdminRoute(this.$router, location);
            this.$router.push(location).catch(() => {});
        },
        totalSales() {
            this.beginLoad();
            this.$store.dispatch("dashboard/totalSales").then((res) => {
                this.total_sales = res.data.data.total_sales;
                this.endLoad();
            }).catch(() => {
                this.endLoad();
            });
        },
        totalOrders() {
            this.beginLoad();
            this.$store.dispatch("dashboard/totalOrders").then((res) => {
                this.total_orders = res.data.data.total_orders;
                this.endLoad();
            }).catch(() => {
                this.endLoad();
            });
        },
        totalCustomers() {
            this.beginLoad();
            this.$store.dispatch("dashboard/totalCustomers").then((res) => {
                this.total_customers = res.data.data.total_customers;
                this.endLoad();
            }).catch(() => {
                this.endLoad();
            });
        },
        totalProducts() {
            this.beginLoad();
            this.$store.dispatch("dashboard/totalProducts").then((res) => {
                this.total_products = res.data.data.total_products;
                this.endLoad();
            }).catch(() => {
                this.endLoad();
            });
        },
        activeUsers() {
            this.beginLoad();
            this.$store.dispatch("dashboard/activeUsers").then((res) => {
                this.active_admins = res.data.data.active_admins;
                this.active_customers = res.data.data.active_customers;
                this.endLoad();
            }).catch(() => {
                this.endLoad();
            });
        },
    },
};
</script>
