<template>
    <LoadingComponent :props="loading" />
    <div v-if="demo === 'true' || demo === 'TRUE' || demo === 'True' || demo === '1' || demo === 1"
        class="p-2 pl-4 mb-4 bg-red-100 rounded">
        <h2 class="mb-1">{{ $t('label.reminder') }}</h2>
        <p>{{ $t('label.data_reset') }}</p>
    </div>

    <div class="mb-8">
        <h3 class="capitalize font-bold text-2xl text-primary mb-1.5">{{ visitorMessage() }}</h3>
        <div class="flex items-center justify-between">
            <h4 class="text-xl font-medium capitalize text-secondary">{{ authInfo.name }}</h4>
            <span class="inline-flex items-center px-2 text-xl font-semibold border rounded-full border-primary/20 bg-primary/10 text-primary">
                {{ $t('label.version') }} : {{ setting.app_version }}
            </span>
        </div>
    </div>
    <!--========OVERVIEW START=============-->
    <OverviewComponent />
    <!--========OVERVIEW END=============-->

    <!--========ORDER STATISTIC START=============-->
    <OrderStatisticsComponent />
    <!--========ORDER STATISTIC END=============-->
    <div class="row">
        <LowStockAlertComponent />
        <!--========SALES SUMMARY START=============-->
        <SalesSummaryComponent />
        <!--========SALES SUMMARY END=============-->

        <!--========ORDERS SUMMARY START=============-->
        <OrderSummaryComponent />
        <!--========ORDERS SUMMARY END=============-->

        <!--========CUSTOMER STATS START=============-->
        <CustomerStatsComponent />
        <!--========CUSTOMER STATS END=============-->

        <!--========TOP CUSTOMERS START=============-->
        <TopCustomersComponent />
        <!--========TOP CUSTOMERS END=============-->

        <!--========MOST POPULAR ITEMS START=============-->
        <TopProductsComponent />
        <!--========MOST POPULAR ITEMS END=============-->
    </div>

    <!-- Pending online orders prompt -->
    <div
        v-if="pendingModalOpen"
        class="db-pending-overlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pending-orders-title"
        @click.self="dismissPendingModal"
    >
        <div class="db-pending-modal">
            <button type="button" class="db-pending-modal__close" aria-label="Close" @click="dismissPendingModal">
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="db-pending-modal__icon" aria-hidden="true">
                <i class="lab lab-line-online-orders"></i>
            </div>

            <p class="db-pending-modal__kicker">Action needed</p>
            <h3 id="pending-orders-title" class="db-pending-modal__title">
                {{ pendingCount }} pending order{{ pendingCount === 1 ? '' : 's' }}
            </h3>
            <p class="db-pending-modal__copy">
                These online orders are waiting for confirmation.
                <template v-if="pendingOldestLabel"> Oldest has been waiting {{ pendingOldestLabel }}.</template>
            </p>

            <ul v-if="pendingRecent.length" class="db-pending-modal__list">
                <li v-for="row in pendingRecent" :key="'po-' + row.id">
                    <div class="min-w-0">
                        <strong class="truncate">#{{ row.order_serial_no }}</strong>
                        <span class="truncate">{{ row.customer_name }}</span>
                    </div>
                    <div class="db-pending-modal__meta">
                        <strong>{{ row.total }}</strong>
                        <span>{{ row.order_datetime }}</span>
                    </div>
                </li>
            </ul>

            <div class="db-pending-modal__actions">
                <button type="button" class="db-btn border" @click="dismissPendingModal">Later</button>
                <router-link
                    :to="{ path: '/admin/online-orders', query: { status: String(pendingStatus) } }"
                    class="db-btn bg-primary text-white"
                    @click="dismissPendingModal"
                >
                    Check now
                </router-link>
            </div>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import OverviewComponent from "./OverviewComponent";
import OrderStatisticsComponent from "./OrderStatisticsComponent";
import SalesSummaryComponent from "./SalesSummaryComponent";
import OrderSummaryComponent from "./OrderSummaryComponent";
import CustomerStatsComponent from "./CustomerStatsComponent";
import TopCustomersComponent from "./TopCustomersComponent";
import TopProductsComponent from "./TopProductsComponent";
import LowStockAlertComponent from "./LowStockAlertComponent";
import ENV from "../../../config/env";
import orderStatusEnum from "../../../enums/modules/orderStatusEnum";

export default {
    name: "DashboardComponent",
    components: {
        LoadingComponent,
        OverviewComponent,
        OrderStatisticsComponent,
        SalesSummaryComponent,
        OrderSummaryComponent,
        CustomerStatsComponent,
        TopCustomersComponent,
        TopProductsComponent,
        LowStockAlertComponent,
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
            demo: ENV.DEMO,
            pendingModalOpen: false,
            pendingStatus: orderStatusEnum.PENDING,
        };
    },
    mounted(){
            this.$store.dispatch("frontendSetting/lists").then((res) => {
                this.loading.isActive = false;
            }).catch((err) => {
                this.loading.isActive = false;
            });
            this.maybeShowPendingModal();
    },
    computed: {
        authInfo: function () {
            return this.$store.getters.authInfo;
        },
        setting: function () {
            return this.$store.getters["frontendSetting/lists"];
        },
        pendingCount() {
            return Number(this.$store.getters['onlineOrder/pendingCount'] || 0);
        },
        pendingRecent() {
            return this.$store.getters['onlineOrder/pendingRecent'] || [];
        },
        pendingOldestMinutes() {
            return this.$store.getters['onlineOrder/pendingOldestMinutes'];
        },
        pendingOldestLabel() {
            const m = Number(this.pendingOldestMinutes);
            if (!Number.isFinite(m) || m < 0) return '';
            if (m < 60) return `${Math.max(1, Math.round(m))} min`;
            const h = Math.floor(m / 60);
            const rem = Math.round(m % 60);
            return rem ? `${h}h ${rem}m` : `${h}h`;
        },
        canSeeOnlineOrders() {
            const permissions = this.$store.getters.authPermission || [];
            return permissions.some((p) => p.name === 'online-orders' && p.access === true);
        },
    },
    methods: {
        visitorMessage: function () {
            let greet;
            let myDate = new Date();
            let hrs = myDate.getHours();
            if (hrs < 12) {
                greet = this.$t('message.good_morning');
            } else if (hrs >= 12 && hrs <= 17) {
                greet = this.$t('message.good_afternoon');
            } else if (hrs >= 17 && hrs <= 24) {
                greet = this.$t('message.good_evening');
            }
            return greet;
        },
        async maybeShowPendingModal() {
            if (!this.canSeeOnlineOrders) return;
            try {
                await this.$store.dispatch('onlineOrder/pendingSummary');
            } catch (e) {
                return;
            }
            if (this.pendingCount <= 0) return;

            const key = `pending_orders_modal_${this.pendingCount}`;
            if (sessionStorage.getItem(key) === '1') return;

            this.pendingModalOpen = true;
        },
        dismissPendingModal() {
            this.pendingModalOpen = false;
            if (this.pendingCount > 0) {
                sessionStorage.setItem(`pending_orders_modal_${this.pendingCount}`, '1');
            }
        },
    },
    watch: {
        pendingCount(count, prev) {
            if (!this.canSeeOnlineOrders) return;
            if (count === 0) {
                this.pendingModalOpen = false;
                return;
            }
            if (count !== prev && !sessionStorage.getItem(`pending_orders_modal_${count}`) && this.$route?.name === 'admin.dashboard') {
                this.pendingModalOpen = true;
            }
        },
    },
}
</script>

<style scoped>
.db-pending-overlay {
    position: fixed;
    inset: 0;
    z-index: 80;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    background: rgba(15, 23, 42, 0.45);
    backdrop-filter: blur(2px);
}

.db-pending-modal {
    position: relative;
    width: min(100%, 28rem);
    border-radius: 1.1rem;
    background: #fff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);
    padding: 1.35rem 1.25rem 1.2rem;
    text-align: center;
}

.db-pending-modal__close {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    border: 0;
    background: #f1f5f9;
    color: #64748b;
    cursor: pointer;
}

.db-pending-modal__icon {
    width: 3.25rem;
    height: 3.25rem;
    margin: 0.15rem auto 0.85rem;
    border-radius: 1rem;
    display: grid;
    place-items: center;
    background: linear-gradient(180deg, #fee2e2, #fecaca);
    color: #b91c1c;
    font-size: 1.35rem;
}

.db-pending-modal__kicker {
    margin: 0;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #b91c1c;
}

.db-pending-modal__title {
    margin: 0.35rem 0 0.45rem;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #0f172a;
}

.db-pending-modal__copy {
    margin: 0 auto 1rem;
    max-width: 24rem;
    font-size: 0.9rem;
    line-height: 1.45;
    color: #64748b;
}

.db-pending-modal__list {
    list-style: none;
    margin: 0 0 1rem;
    padding: 0;
    text-align: left;
    display: grid;
    gap: 0.45rem;
    max-height: 11rem;
    overflow: auto;
}

.db-pending-modal__list li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.55rem 0.65rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    background: #f8fafc;
}

.db-pending-modal__list strong {
    display: block;
    font-size: 0.85rem;
    color: #0f172a;
}

.db-pending-modal__list span {
    display: block;
    font-size: 0.72rem;
    color: #64748b;
}

.db-pending-modal__meta {
    text-align: right;
    flex: 0 0 auto;
}

.db-pending-modal__actions {
    display: flex;
    justify-content: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.db-pending-modal__actions .db-btn {
    min-width: 7.5rem;
    justify-content: center;
}
</style>
