<template>
    <LoadingComponent :props="loading" />

    <div class="col-12">
        <section class="pn-hero mb-6 overflow-hidden rounded-2xl border border-[#EFF0F6] bg-white shadow-xs">
            <div class="relative px-5 py-6 sm:px-7 sm:py-8">
                <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,_rgba(255,0,107,0.08),_transparent_55%),linear-gradient(135deg,#ffffff_0%,#FFF7FA_100%)]"></div>
                <div class="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                    <div class="max-w-2xl">
                        <div class="mb-3 inline-flex items-center gap-2 rounded-full border border-primary/15 bg-white/80 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-primary">
                            <i class="lab lab-line-notification"></i>
                            Push Center
                        </div>
                        <h2 class="text-[28px] sm:text-[32px] font-semibold leading-tight text-heading font-rubik">
                            {{ $t("menu.push_notifications") }}
                        </h2>
                        <p class="mt-2 text-sm sm:text-[15px] leading-6 text-[#6E7191]">
                            Send promotions, alert specific users, or run a quick device test — all from one place.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            v-if="permissionChecker('push-notifications_create')"
                            type="button"
                            class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#D9DBE9] bg-white px-4 text-sm font-medium text-[#4E4B66] transition hover:border-emerald-400 hover:text-emerald-700"
                            @click="openTest"
                        >
                            <i class="lab lab-line-notification-alert"></i>
                            <span>{{ $t("button.send_test_push") || "Test Push" }}</span>
                        </button>
                        <button
                            v-if="permissionChecker('push-notifications_create')"
                            type="button"
                            class="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-white shadow-[0_10px_24px_rgba(255,0,107,0.22)] transition hover:opacity-95"
                            @click="openSend"
                        >
                            <i class="lab lab-line-add-circle"></i>
                            <span>{{ $t("button.send_push_notification") || "Send Notification" }}</span>
                        </button>
                    </div>
                </div>

                <div class="relative mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="rounded-xl border border-[#EFF0F6] bg-white/90 px-4 py-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-[#A0A3BD]">Campaign history</div>
                        <div class="mt-1 text-2xl font-semibold text-heading">{{ totalCount }}</div>
                        <div class="text-xs text-[#6E7191]">Saved promotions</div>
                    </div>
                    <div class="rounded-xl border border-[#EFF0F6] bg-white/90 px-4 py-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-[#A0A3BD]">FCM accepted ({{ delivery.window_days || 7 }}d)</div>
                        <div class="mt-1 text-2xl font-semibold text-heading">{{ delivery.fcm_accepted ?? "—" }}</div>
                        <div class="text-xs text-[#6E7191]">Not proof of tray display</div>
                    </div>
                    <div class="rounded-xl border border-[#EFF0F6] bg-white/90 px-4 py-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-[#A0A3BD]">Failed / retried</div>
                        <div class="mt-1 text-2xl font-semibold text-heading">{{ delivery.failed ?? 0 }} / {{ delivery.retried ?? 0 }}</div>
                        <div class="text-xs text-[#6E7191]">Delivery attempts</div>
                    </div>
                    <div class="rounded-xl border border-[#EFF0F6] bg-white/90 px-4 py-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-[#A0A3BD]">Display ack rate</div>
                        <div class="mt-1 text-2xl font-semibold text-heading">{{ delivery.display_ack_rate_pct ?? 0 }}%</div>
                        <div class="text-xs text-[#6E7191]">Client displayed ÷ accepted</div>
                    </div>
                </div>
                <p class="relative mt-3 text-[11px] text-[#A0A3BD]" v-if="delivery.note">{{ delivery.note }}</p>
            </div>
        </section>

        <div class="db-card overflow-hidden !rounded-2xl !border-[#EFF0F6]">
            <div class="db-card-header border-none !items-start !gap-3 flex-col sm:flex-row sm:!items-center">
                <div>
                    <h3 class="db-card-title">Delivery history</h3>
                    <p class="mt-1 text-xs text-[#6E7191]">Recently sent pushes saved in your store.</p>
                </div>
                <div class="db-card-filter !ms-0 sm:!ms-auto">
                    <TableLimitComponent :method="list" :search="props.search" :page="paginationPage" />
                    <button type="button" class="db-card-filter-btn table-filter-btn" @click="showFilter = !showFilter">
                        <i class="lab lab-line-filter lab-font-size-14"></i>
                        <span>{{ $t("button.filter") }}</span>
                    </button>
                    <div class="dropdown-group">
                        <ExportComponent />
                        <div class="dropdown-list db-card-filter-dropdown-list">
                            <PrintComponent :props="printObj" />
                            <ExcelComponent :method="xls" />
                        </div>
                    </div>
                </div>
            </div>

            <ListFilterPanel :show="showFilter">
                <form class="p-4 sm:p-5 mb-2 w-full d-block" @submit.prevent="search">
                    <div class="row">
                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label for="searchTitle" class="db-field-title after:hidden">{{ $t("label.title") }}</label>
                            <input id="searchTitle" v-model="props.search.title" type="text" class="db-field-control" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label class="db-field-title after:hidden">{{ $t("label.role") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                v-model="props.search.role_id"
                                :options="roles"
                                label-by="name"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                placeholder="--"
                                search-placeholder="--"
                                @search:change="selectUser"
                            />
                        </div>
                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label class="db-field-title after:hidden">{{ $t("label.user") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                v-model="props.search.user_id"
                                :options="users"
                                label-by="name"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                placeholder="--"
                                search-placeholder="--"
                            />
                        </div>
                        <div class="col-12">
                            <div class="flex flex-wrap gap-3 mt-2">
                                <button class="db-btn py-2 text-white bg-primary">
                                    <i class="lab lab-line-search lab-font-size-16"></i>
                                    <span>{{ $t("button.search") }}</span>
                                </button>
                                <button type="button" class="db-btn py-2 text-white bg-gray-600" @click="clear">
                                    <i class="lab lab-line-cross lab-font-size-22"></i>
                                    <span>{{ $t("button.clear") }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </ListFilterPanel>

            <div class="px-4 pb-4 sm:px-5" v-if="pushNotifications.length > 0">
                <!-- Mobile cards -->
                <div class="grid grid-cols-1 gap-3 md:hidden">
                    <article
                        v-for="pushNotification in pushNotifications"
                        :key="'card-' + pushNotification.id"
                        class="rounded-xl border border-[#EFF0F6] bg-white p-3.5 shadow-xs"
                    >
                        <div class="flex items-start gap-3">
                            <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl border border-[#EFF0F6] bg-[#F7F7FC]">
                                <img
                                    v-if="pushNotification.image"
                                    :src="pushNotification.image"
                                    alt=""
                                    class="h-full w-full object-cover"
                                />
                                <div v-else class="flex h-full w-full items-center justify-center text-primary">
                                    <i class="lab lab-line-notification text-lg"></i>
                                </div>
                            </div>
                            <div class="min-w-0 flex-1">
                                <h4 class="text-sm font-semibold leading-5 text-heading">
                                    {{ textShortener(pushNotification.title, 42) }}
                                </h4>
                                <p class="mt-1 text-xs leading-5 text-[#6E7191]">
                                    {{ textShortener(pushNotification.description, 90) }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            <span class="inline-flex rounded-full bg-[#F0F4FF] px-2.5 py-1 text-[11px] font-semibold text-[#1A56DB]">
                                {{ pushNotification.role }}
                            </span>
                            <span class="inline-flex rounded-full bg-[#F3FAF7] px-2.5 py-1 text-[11px] font-semibold text-[#057A55]">
                                {{ pushNotification.customer }}
                            </span>
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-[#EFF0F6] pt-3">
                            <span class="text-[11px] text-[#6E7191]">
                                {{ formatDate(pushNotification.created_at) }}
                            </span>
                            <div
                                class="flex items-center gap-1.5"
                                v-if="permissionChecker('push-notifications_show') || permissionChecker('push-notifications_delete')"
                            >
                                <button
                                    v-if="permissionChecker('push-notifications_show')"
                                    type="button"
                                    class="db-btn-outline h-[30px] text-xs"
                                    @click="openView(pushNotification)"
                                >
                                    <i class="lab lab-line-eye"></i>
                                    <span>View</span>
                                </button>
                                <SmIconDeleteComponent
                                    @click="destroy(pushNotification.id)"
                                    v-if="permissionChecker('push-notifications_delete')"
                                />
                            </div>
                        </div>
                    </article>
                </div>

                <!-- Desktop table -->
                <div class="hidden overflow-hidden rounded-xl border border-[#EFF0F6] md:block" id="print">
                    <table class="db-table stripe !mb-0">
                        <thead class="db-table-head">
                            <tr class="db-table-head-tr">
                                <th class="db-table-head-th">Notification</th>
                                <th class="db-table-head-th">{{ $t("label.role") }}</th>
                                <th class="db-table-head-th">{{ $t("label.user") }}</th>
                                <th class="db-table-head-th">Sent</th>
                                <th
                                    class="db-table-head-th hidden-print"
                                    v-if="permissionChecker('push-notifications_show') || permissionChecker('push-notifications_delete')"
                                >
                                    {{ $t("label.action") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="db-table-body">
                            <tr
                                class="db-table-body-tr"
                                v-for="pushNotification in pushNotifications"
                                :key="pushNotification.id"
                            >
                                <td class="db-table-body-td">
                                    <div class="flex items-start gap-3 min-w-[220px]">
                                        <div class="h-12 w-12 shrink-0 overflow-hidden rounded-lg border border-[#EFF0F6] bg-[#F7F7FC]">
                                            <img
                                                v-if="pushNotification.image"
                                                :src="pushNotification.image"
                                                alt=""
                                                class="h-full w-full object-cover"
                                            />
                                            <div v-else class="flex h-full w-full items-center justify-center text-primary">
                                                <i class="lab lab-line-notification"></i>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="font-medium text-heading leading-5">
                                                {{ textShortener(pushNotification.title, 48) }}
                                            </div>
                                            <div class="mt-0.5 text-xs text-[#6E7191] leading-5">
                                                {{ textShortener(pushNotification.description, 72) }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="db-table-body-td">
                                    <span class="inline-flex rounded-full bg-[#F0F4FF] px-2.5 py-1 text-[11px] font-semibold text-[#1A56DB]">
                                        {{ pushNotification.role }}
                                    </span>
                                </td>
                                <td class="db-table-body-td">
                                    <span class="inline-flex rounded-full bg-[#F3FAF7] px-2.5 py-1 text-[11px] font-semibold text-[#057A55]">
                                        {{ pushNotification.customer }}
                                    </span>
                                </td>
                                <td class="db-table-body-td text-xs text-[#6E7191] whitespace-nowrap">
                                    {{ formatDate(pushNotification.created_at) }}
                                </td>
                                <td
                                    class="db-table-body-td hidden-print"
                                    v-if="permissionChecker('push-notifications_show') || permissionChecker('push-notifications_delete')"
                                >
                                    <div class="flex justify-start items-center gap-1.5">
                                        <button
                                            v-if="permissionChecker('push-notifications_show')"
                                            type="button"
                                            class="db-btn-outline h-[30px] text-xs"
                                            @click="openView(pushNotification)"
                                            title="View"
                                        >
                                            <i class="lab lab-line-eye"></i>
                                        </button>
                                        <SmIconDeleteComponent
                                            @click="destroy(pushNotification.id)"
                                            v-if="permissionChecker('push-notifications_delete')"
                                        />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="px-4 pb-8 sm:px-5" v-else>
                <div class="rounded-xl border border-dashed border-[#D9DBE9] bg-[#FCFCFD] px-6 py-12 text-center">
                    <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                        <i class="lab lab-line-notification text-2xl"></i>
                    </div>
                    <h4 class="text-base font-semibold text-heading">No notifications yet</h4>
                    <p class="mx-auto mt-1 max-w-md text-sm text-[#6E7191]">
                        Send your first push to customers, or run a test to confirm devices are receiving alerts.
                    </p>
                    <div class="mt-5 flex flex-wrap items-center justify-center gap-2.5" v-if="permissionChecker('push-notifications_create')">
                        <button type="button" class="modal-btn-outline" @click="openTest">Test Push</button>
                        <button type="button" class="modal-btn-fill" @click="openSend">Send Notification</button>
                    </div>
                </div>
            </div>

            <div
                class="flex items-center justify-between border-t border-gray-200 bg-white px-4 py-6"
                v-if="pushNotifications.length > 0"
            >
                <PaginationSMBox :pagination="pagination" :method="list" />
                <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
                    <PaginationTextComponent :props="{ page: paginationPage }" />
                    <PaginationBox :pagination="pagination" :method="list" />
                </div>
            </div>
        </div>
    </div>

    <PushNotificationSendModal
        ref="sendModal"
        :search="props.search"
        @loading="loading.isActive = $event"
        @sent="list(props.search.page)"
    />
    <PushNotificationTestModal ref="testModal" @loading="loading.isActive = $event" />
    <PushNotificationViewModal ref="viewModal" />
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import PushNotificationSendModal from "./PushNotificationSendModal";
import PushNotificationTestModal from "./PushNotificationTestModal";
import PushNotificationViewModal from "./PushNotificationViewModal";
import alertService from "../../../services/alertService";
import PaginationTextComponent from "../components/pagination/PaginationTextComponent";
import PaginationBox from "../components/pagination/PaginationBox";
import PaginationSMBox from "../components/pagination/PaginationSMBox";
import appService from "../../../services/appService";
import statusEnum from "../../../enums/modules/statusEnum";
import TableLimitComponent from "../components/TableLimitComponent";
import SmIconDeleteComponent from "../components/buttons/SmIconDeleteComponent";
import ListFilterPanel from "../components/ListFilterPanel";
import ExportComponent from "../components/buttons/export/ExportComponent";
import PrintComponent from "../components/buttons/export/PrintComponent";
import ExcelComponent from "../components/buttons/export/ExcelComponent";
import axios from "axios";

export default {
    name: "PushNotificationListComponent",
    components: {
        TableLimitComponent,
        PaginationSMBox,
        PaginationBox,
        PaginationTextComponent,
        PushNotificationSendModal,
        PushNotificationTestModal,
        PushNotificationViewModal,
        LoadingComponent,
        SmIconDeleteComponent,
        ListFilterPanel,
        ExportComponent,
        PrintComponent,
        ExcelComponent,
    },
    data() {
        return {
            loading: { isActive: false },
            showFilter: false,
            delivery: {},
            printObj: {
                id: "print",
                popTitle: this.$t("menu.push_notifications"),
            },
            props: {
                search: {
                    paginate: 1,
                    page: 1,
                    per_page: 10,
                    order_column: "id",
                    order_type: "desc",
                    title: "",
                    role_id: null,
                    user_id: null,
                },
            },
        };
    },
    mounted() {
        this.list();
        this.loadDeliverySummary();
        this.$store.dispatch("role/lists", { order_column: "id", order_type: "asc" });
        this.$store.dispatch("user/lists", {
            order_column: "id",
            order_type: "asc",
            status: statusEnum.ACTIVE,
        });
    },
    computed: {
        pushNotifications() {
            return this.$store.getters["pushNotification/lists"] || [];
        },
        pagination() {
            return this.$store.getters["pushNotification/pagination"];
        },
        paginationPage() {
            return this.$store.getters["pushNotification/page"];
        },
        totalCount() {
            return this.paginationPage?.total ?? this.pushNotifications.length ?? 0;
        },
        roles() {
            return this.$store.getters["role/lists"];
        },
        users() {
            return this.$store.getters["user/lists"];
        },
    },
    methods: {
        loadDeliverySummary() {
            axios
                .get("admin/push-notification/delivery-summary", { params: { days: 7 } })
                .then((res) => {
                    this.delivery = res.data?.data || {};
                })
                .catch(() => {
                    this.delivery = {};
                });
        },
        permissionChecker(e) {
            return appService.permissionChecker(e);
        },
        textShortener(text, number = 30) {
            return appService.textShortener(text, number);
        },
        formatDate(value) {
            if (!value) return "—";
            try {
                return new Date(value).toLocaleString();
            } catch (e) {
                return value;
            }
        },
        openSend() {
            this.$refs.sendModal?.open();
        },
        openTest() {
            this.$refs.testModal?.open();
        },
        openView(item) {
            this.$refs.viewModal?.open(item);
        },
        search() {
            this.list();
        },
        selectUser() {
            this.props.search.user_id = null;
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
                role_id: this.props.search.role_id,
            });
        },
        clear() {
            this.props.search.paginate = 1;
            this.props.search.page = 1;
            this.props.search.per_page = 10;
            this.props.search.order_column = "id";
            this.props.search.order_type = "desc";
            this.props.search.title = "";
            this.props.search.role_id = null;
            this.props.search.user_id = null;
            this.list();
        },
        list(page = 1) {
            this.loading.isActive = true;
            this.props.search.page = page;
            this.$store
                .dispatch("pushNotification/lists", this.props.search)
                .then(() => {
                    this.loading.isActive = false;
                })
                .catch(() => {
                    this.loading.isActive = false;
                });
        },
        destroy(id) {
            appService
                .destroyConfirmation()
                .then(() => {
                    this.loading.isActive = true;
                    this.$store
                        .dispatch("pushNotification/destroy", {
                            id,
                            search: this.props.search,
                        })
                        .then(() => {
                            this.loading.isActive = false;
                            alertService.successFlip(null, this.$t("label.push_notification"));
                        })
                        .catch((err) => {
                            this.loading.isActive = false;
                            alertService.error(err.response?.data?.message);
                        });
                })
                .catch(() => {
                    this.loading.isActive = false;
                });
        },
        xls() {
            this.loading.isActive = true;
            this.$store
                .dispatch("pushNotification/export", this.props.search)
                .then((res) => {
                    this.loading.isActive = false;
                    const blob = new Blob([res.data], {
                        type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                    });
                    const link = document.createElement("a");
                    link.href = URL.createObjectURL(blob);
                    link.download = this.$t("menu.push_notifications");
                    link.click();
                    URL.revokeObjectURL(link.href);
                })
                .catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err.response?.data?.message);
                });
        },
    },
};
</script>

<style scoped>
@media print {
    .hidden-print {
        display: none !important;
    }
}
</style>
