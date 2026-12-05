<template>
    <LoadingComponent :props="loading" />
    <div class="flex items-center justify-between gap-3 mb-4">
        <h4 class="font-semibold text-xl capitalize text-heading">{{ $t('menu.order_statistics') }}</h4>
        <div class="relative cursor-pointer">
            <Datepicker hideInputIcon autoApply :enableTimePicker="false" utc="false"
                :placeholder="$t('label.select_date_range')" @update:modelValue="handleDate" v-model="modelValue"
                :range="true">
            </Datepicker>
        </div>
    </div>
    <div class="row mb-3">
        <div
            v-for="card in statCards"
            :key="card.key"
            class="col-12 sm:col-6 md:col-4 lg:col-6 xl:col-3"
        >
            <button
                type="button"
                class="db-stat-card w-full text-left flex items-center gap-4 p-4 rounded-lg shadow-xs bg-white transition hover:shadow-md hover:-translate-y-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                @click="openFilteredOrders(card)"
            >
                <div :class="card.iconWrap" class="w-12 h-12 rounded-full flex items-center justify-center shrink-0">
                    <i :class="card.icon" class="text-2xl lab-font-size-24"></i>
                </div>
                <div class="min-w-0">
                    <h3 class="font-medium text-sm capitalize tracking-wide mb-1">{{ card.label }}</h3>
                    <h4 class="font-bold text-lg text-secondary">{{ card.value }}</h4>
                    <p class="text-[11px] text-slate-400 mt-0.5">View orders →</p>
                </div>
            </button>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import Datepicker from "@vuepic/vue-datepicker";
import "@vuepic/vue-datepicker/dist/main.css";
import orderStatusEnum from "../../../enums/modules/orderStatusEnum";

export default {
    name: "OrderStatisticsComponent",
    components: { LoadingComponent, Datepicker },
    data() {
        return {
            loading: {
                isActive: false,
            },
            first_date: null,
            last_date: null,
            total_order: null,
            pending_order: null,
            confirmed_order: null,
            ongoing_order: null,
            delivered_order: null,
            canceled_order: null,
            returned_order: null,
            rejected_order: null,
            modelValue: null,
            orderStatusEnum,
        };
    },
    computed: {
        statCards() {
            return [
                {
                    key: 'total',
                    label: this.$t('label.total_orders'),
                    value: this.total_order,
                    status: null,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-orange/10',
                    icon: 'lab-fill-box text-admin-orange',
                },
                {
                    key: 'pending',
                    label: this.$t('label.pending'),
                    value: this.pending_order,
                    status: orderStatusEnum.PENDING,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-yellow/10',
                    icon: 'lab-fill-box-time text-admin-yellow',
                },
                {
                    key: 'confirmed',
                    label: this.$t('label.confirmed'),
                    value: this.confirmed_order,
                    status: orderStatusEnum.CONFIRMED,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-green/10',
                    icon: 'lab-fill-box-search text-admin-green',
                },
                {
                    key: 'ongoing',
                    label: this.$t('label.ongoing'),
                    value: this.ongoing_order,
                    status: orderStatusEnum.ON_THE_WAY,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-sky/10',
                    icon: 'lab-fill-shipping text-admin-sky',
                },
                {
                    key: 'delivered',
                    label: this.$t('label.delivered'),
                    value: this.delivered_order,
                    status: orderStatusEnum.DELIVERED,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-purple/10',
                    icon: 'lab-fill-box-tick text-admin-purple',
                },
                {
                    key: 'canceled',
                    label: this.$t('label.canceled'),
                    value: this.canceled_order,
                    status: orderStatusEnum.CANCELED,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-red/10',
                    icon: 'lab-fill-box-cross text-admin-red',
                },
                {
                    key: 'returned',
                    label: this.$t('label.returned'),
                    value: this.returned_order,
                    status: null,
                    path: '/admin/return-and-refunds',
                    iconWrap: 'bg-admin-blue/10',
                    icon: 'lab-fill-box-rotate text-admin-blue',
                },
                {
                    key: 'rejected',
                    label: this.$t('label.rejected'),
                    value: this.rejected_order,
                    status: orderStatusEnum.REJECTED,
                    path: '/admin/online-orders',
                    iconWrap: 'bg-admin-red/10',
                    icon: 'lab-fill-box-cross text-admin-red',
                },
            ];
        },
    },
    mounted() {
        this.orderStatistic();
    },
    methods: {
        formatQueryDate(value) {
            if (!value) return '';
            const d = value instanceof Date ? value : new Date(value);
            if (Number.isNaN(d.getTime())) {
                return String(value);
            }
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        },
        openFilteredOrders(card) {
            const query = { filter: card.key };
            if (card.status !== null && card.status !== undefined) {
                query.status = String(card.status);
            }
            if (card.path === '/admin/online-orders' && this.first_date && this.last_date) {
                query.from_date = this.formatQueryDate(this.first_date);
                query.to_date = this.formatQueryDate(this.last_date);
            }
            this.$router.push({ path: card.path, query }).catch(() => {});
        },
        handleDate: function (e) {
            if (e) {
                this.first_date = e[0];
                this.last_date = e[1];

                this.loading.isActive = true;
                this.$store.dispatch("dashboard/orderStatistics", {
                    first_date: this.first_date,
                    last_date: this.last_date,
                }).then((res) => {
                    this.applyStats(res.data.data);
                    this.loading.isActive = false;
                }).catch(() => {
                    this.loading.isActive = false;
                });
            } else {
                this.first_date = null;
                this.last_date = null;
                this.orderStatistic();
            }
        },
        applyStats(data = {}) {
            this.total_order = data.total_order;
            this.pending_order = data.pending_order;
            this.confirmed_order = data.confirmed_order;
            this.ongoing_order = data.ongoing_order;
            this.delivered_order = data.delivered_order;
            this.canceled_order = data.canceled_order;
            this.returned_order = data.returned_order;
            this.rejected_order = data.rejected_order;
        },
        orderStatistic: function () {
            this.loading.isActive = true;
            this.$store.dispatch("dashboard/orderStatistics").then((res) => {
                this.applyStats(res.data.data);
                this.loading.isActive = false;
            }).catch(() => {
                this.loading.isActive = false;
            });
        }
    }
}
</script>

<style scoped>
.db-stat-card {
    cursor: pointer;
    border: 1px solid transparent;
}
.db-stat-card:hover {
    border-color: rgb(253 186 116 / 0.55);
}
</style>
