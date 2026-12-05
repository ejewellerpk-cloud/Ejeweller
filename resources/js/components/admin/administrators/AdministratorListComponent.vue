<template>
    <LoadingComponent :props="loading" />
    <div class="col-12">
        <div class="db-card" v-if="listView === 'users'">
            <div class="db-card-header border-none">
                <h3 class="db-card-title">{{ $t("menu.administrators") }}</h3>
                <div class="db-card-filter">
                    <TableLimitComponent :method="list" :search="props.search" :page="paginationPage" />
                    <ListFilterPanel as-dropdown v-slot="{ close }">
                        <form class="w-full" @submit.prevent="applySearch(close)">
                            <label for="searchName" class="db-field-title after:hidden">{{ $t('label.name') }}</label>
                            <input id="searchName" v-model="props.search.name" type="text" class="db-field-control">

                            <label for="searchEmail" class="db-field-title after:hidden">{{ $t('label.email') }}</label>
                            <input id="searchEmail" v-model="props.search.email" type="text" class="db-field-control">

                            <label for="searchPhone" class="db-field-title after:hidden">{{ $t('label.phone') }}</label>
                            <input id="searchPhone" v-model="props.search.phone" v-on:keypress="phoneNumber($event)"
                                type="text" class="db-field-control">

                            <label for="searchStatus" class="db-field-title after:hidden">{{ $t('label.status') }}</label>
                            <select id="searchStatus" v-model="props.search.status" class="db-field-control">
                                <option :value="null">--</option>
                                <option :value="enums.statusEnum.ACTIVE">{{ $t('label.active') }}</option>
                                <option :value="enums.statusEnum.INACTIVE">{{ $t('label.inactive') }}</option>
                            </select>

                            <div class="db-card-filter-form-actions">
                                <button type="submit" class="db-btn py-2 text-white bg-primary">
                                    <i class="lab lab-line-search lab-font-size-16"></i>
                                    <span>{{ $t('button.search') }}</span>
                                </button>
                                <button type="button" class="db-btn py-2 text-white bg-gray-600" @click="applyClear(close)">
                                    <i class="lab lab-line-cross lab-font-size-22"></i>
                                    <span>{{ $t('button.clear') }}</span>
                                </button>
                            </div>
                        </form>
                    </ListFilterPanel>
                    <div class="dropdown-group">
                        <ExportComponent />
                        <div class="dropdown-list db-card-filter-dropdown-list">
                            <PrintComponent :props="printObj" />
                            <ExcelComponent :method="xls" />
                        </div>
                    </div>
                    <div class="dropdown-group" v-if="permissionChecker('administrators_show')">
                        <button type="button" class="db-card-filter-btn dropdown-btn">
                            <i class="lab lab-monitor-mobbile lab-font-size-16"></i>
                            <span>{{ $t("button.history") }}</span>
                        </button>
                        <div class="dropdown-list db-card-filter-dropdown-list">
                            <button type="button" class="db-card-filter-dropdown-menu w-full" @click="listView = 'sessions'">
                                <i class="lab lab-monitor-mobbile"></i>
                                <span>{{ $t("label.device_session_history") }}</span>
                            </button>
                            <button type="button" class="db-card-filter-dropdown-menu w-full" @click="listView = 'fcm_tokens'">
                                <i class="lab lab-line-notification"></i>
                                <span>{{ $t("label.push_device_history") }}</span>
                            </button>
                        </div>
                    </div>
                    <AdministratorCreateComponent :props="props" v-if="permissionChecker('administrators_create')" />
                </div>
            </div>

            <div class="db-table-responsive">
                <table class="db-table stripe" id="print">
                    <thead class="db-table-head">
                        <tr class="db-table-head-tr">
                            <th class="db-table-head-th">
                                {{ $t("label.name") }}
                            </th>
                            <th class="db-table-head-th">
                                {{ $t("label.email") }}
                            </th>
                            <th class="db-table-head-th">
                                {{ $t("label.phone") }}
                            </th>
                            <th class="db-table-head-th">
                                {{ $t("label.status") }}
                            </th>
                            <th class="db-table-head-th hidden-print">
                                {{ $t("label.analytics_dashboard") }}
                            </th>
                            <th class="db-table-head-th hidden-print"
                                v-if="permissionChecker('administrators_show') || permissionChecker('administrators_edit') || permissionChecker('administrators_delete')">
                                {{ $t("label.action") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="db-table-body" v-if="administrators.length > 0">
                        <tr class="db-table-body-tr" v-for="administrator in administrators" :key="administrator">
                            <td class="db-table-body-td">
                                {{ textShortener(administrator.name, 20) }}
                            </td>
                            <td class="db-table-body-td">
                                {{ administrator.email }}
                            </td>
                            <td class="db-table-body-td">
                                <span dir="ltr"> {{ administrator.phone ? administrator.country_code + '' + administrator.phone : '' }}</span>
                            </td>
                            <td class="db-table-body-td ">
                                <span :class="statusClass(administrator.status)">
                                    {{
                                        enums.statusEnumArray[administrator.status]
                                    }}
                                </span>
                            </td>
                            <td class="db-table-body-td hidden-print">
                                <label class="inline-flex items-center gap-2 cursor-pointer select-none"
                                    v-if="permissionChecker('administrators_edit')">
                                    <input
                                        type="checkbox"
                                        class="rounded border-gray-300 text-primary focus:ring-primary"
                                        :checked="!!administrator.analytics_access"
                                        :disabled="analyticsToggleBusyId === administrator.id"
                                        @change="toggleAnalyticsAccess(administrator, $event)"
                                    />
                                    <span class="text-sm text-gray-600">
                                        {{ administrator.analytics_access ? $t('label.on') : $t('label.off') }}
                                    </span>
                                </label>
                                <span v-else class="text-sm text-gray-500">
                                    {{ administrator.analytics_access ? $t('label.on') : $t('label.off') }}
                                </span>
                            </td>
                            <td class="db-table-body-td hidden-print"
                                v-if="permissionChecker('administrators_show') || permissionChecker('administrators_edit') || permissionChecker('administrators_delete')">
                                <div class="flex justify-start items-center sm:items-start sm:justify-start gap-1.5">
                                    <SmIconViewComponent :link="'admin.administrators.show'" :id="administrator.id"
                                        v-if="permissionChecker('administrators_show')" />
                                    <SmIconSidebarModalEditComponent @click="edit(administrator)"
                                        v-if="permissionChecker('administrators_edit')" />
                                    <SmIconDeleteComponent @click="destroy(administrator.id)"
                                        v-if="administrator.id !== 1 && permissionChecker('administrators_delete')" />
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tbody class="db-table-body" v-else>
                        <tr class="db-table-body-tr">
                            <td class="db-table-body-td text-center" colspan="6">
                                <div class="p-4">
                                    <div class="max-w-[300px] mx-auto mt-2">
                                        <img class="w-full h-full" :src="ENV.API_URL+'/images/default/not-found/not_found.png'" alt="Not Found">
                                    </div>
                                    <span class="d-block mt-3 text-lg">{{ $t('message.no_data_found') }}</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 bg-white px-4 py-6" v-if="administrators.length > 0">
                <PaginationSMBox :pagination="pagination" :method="list" />
                <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
                    <PaginationTextComponent :props="{ page: paginationPage }" />
                    <PaginationBox :pagination="pagination" :method="list" />
                </div>
            </div>
        </div>

        <AllUserSessionsComponent
            v-if="listView === 'sessions' && permissionChecker('administrators_show')"
            :key="'administrator-sessions'"
            api-prefix="administrator"
            show-route="admin.administrators.show"
            @back="listView = 'users'"
        />

        <AllUserFcmTokensComponent
            v-if="listView === 'fcm_tokens' && permissionChecker('administrators_show')"
            :key="'administrator-fcm-tokens'"
            api-prefix="administrator"
            show-route="admin.administrators.show"
            @back="listView = 'users'"
        />
    </div>
</template>
<script>
import LoadingComponent from "../components/LoadingComponent";
import AdministratorCreateComponent from "./AdministratorCreateComponent";
import alertService from "../../../services/alertService";
import PaginationTextComponent from "../components/pagination/PaginationTextComponent";
import PaginationBox from "../components/pagination/PaginationBox";
import PaginationSMBox from "../components/pagination/PaginationSMBox";
import appService from "../../../services/appService";
import statusEnum from "../../../enums/modules/statusEnum";
import TableLimitComponent from "../components/TableLimitComponent";
import SmIconDeleteComponent from "../components/buttons/SmIconDeleteComponent";
import SmIconViewComponent from "../components/buttons/SmIconViewComponent";
import SmIconSidebarModalEditComponent from "../components/buttons/SmIconSidebarModalEditComponent";
import ListFilterPanel from "../components/ListFilterPanel";
import ExportComponent from "../components/buttons/export/ExportComponent";
import print from 'vue3-print-nb';
import PrintComponent from "../components/buttons/export/PrintComponent";
import ExcelComponent from "../components/buttons/export/ExcelComponent";
import AllUserSessionsComponent from "../components/AllUserSessionsComponent";
import AllUserFcmTokensComponent from "../components/AllUserFcmTokensComponent";
import ENV from "../../../config/env";

export default {
    name: "AdministratorListComponent",
    components: {
        SmIconSidebarModalEditComponent,
        TableLimitComponent,
        PaginationSMBox,
        PaginationBox,
        PaginationTextComponent,
        AdministratorCreateComponent,
        LoadingComponent,
        SmIconDeleteComponent,
        SmIconViewComponent,
        ListFilterPanel,
        ExportComponent,
        print,
        PrintComponent,
        ExcelComponent,
        AllUserSessionsComponent,
        AllUserFcmTokensComponent,
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
            analyticsToggleBusyId: null,
            listView: "users",
            enums: {
                statusEnum: statusEnum,
                statusEnumArray: {
                    [statusEnum.ACTIVE]: this.$t("label.active"),
                    [statusEnum.INACTIVE]: this.$t("label.inactive"),
                },
            },
            printLoading: true,
            printObj: {
                id: "print",
                popTitle: this.$t('menu.administrators')
            },
            props: {
                form: {
                    name: "",
                    email: "",
                    phone: "",
                    password: "",
                    password_confirmation: "",
                    country_code: "",
                    status: statusEnum.ACTIVE,
                },
                search: {
                    paginate: 1,
                    page: 1,
                    per_page: 10,
                    order_column: "id",
                    order_type: "desc",
                    name: "",
                    email: "",
                    phone: "",
                    status: null
                },
                flag: ""
            },
            ENV:ENV
        };
    },
    mounted() {
        this.applyRouteFilters(this.$route.query || {});
        this.list();
    },
    watch: {
        "$route.query"(query) {
            this.applyRouteFilters(query || {});
            this.list();
        },
    },
    computed: {
        administrators: function () {
            return this.$store.getters["administrator/lists"];
        },
        pagination: function () {
            return this.$store.getters["administrator/pagination"];
        },
        paginationPage: function () {
            return this.$store.getters["administrator/page"];
        },
        countryCode: function () {
            return this.$store.getters['countryCode/show'];
        }
    },
    methods: {
        permissionChecker(e) {
            return appService.permissionChecker(e);
        },
        applyRouteFilters(query = {}) {
            if (!Object.prototype.hasOwnProperty.call(query, "status")) {
                return;
            }
            const qStatus = query.status;
            if (qStatus !== undefined && qStatus !== null && qStatus !== "") {
                const parsed = Number(qStatus);
                this.props.search.status = Number.isFinite(parsed) ? parsed : null;
            } else {
                this.props.search.status = null;
            }
            this.props.search.page = 1;
        },
        statusClass: function (status) {
            return appService.statusClass(status);
        },
        textShortener: function (text, number = 30) {
            return appService.textShortener(text, number);
        },
        phoneNumber(e) {
            return appService.phoneNumber(e);
        },
        search: function () {
            this.list();
        },
        applySearch: function (close) {
            this.search();
            if (typeof close === "function") {
                close();
            }
        },
        clear: function () {
            this.props.search.paginate = 1;
            this.props.search.page = 1;
            this.props.search.name = "";
            this.props.search.email = "";
            this.props.search.phone = "";
            this.props.search.status = null;
            if (Object.keys(this.$route.query || {}).length) {
                this.$router.replace({ path: this.$route.path, query: {} });
            }
            this.list();
        },
        applyClear: function (close) {
            this.clear();
            if (typeof close === "function") {
                close();
            }
        },
        list: function (page = 1) {
            this.loading.isActive = true;
            this.props.search.page = page;
            this.$store
                .dispatch("administrator/lists", this.props.search)
                .then((res) => {
                    this.loading.isActive = false;
                })
                .catch((err) => {
                    this.loading.isActive = false;
                });
        },
        edit: function (administrator) {
            appService.sideDrawerShow();
            this.loading.isActive = true;
            this.$store
                .dispatch("administrator/edit", administrator.id)
                .then((res) => {
                    this.loading.isActive = false;
                    this.props.errors = {};
                    this.props.form = {
                        name: administrator.name,
                        email: administrator.email,
                        phone: administrator.phone,
                        password: administrator.password,
                        status: administrator.status,
                        country_code: administrator.country_code,
                    };
                    this.$store.dispatch('countryCode/callingCode', administrator.country_code).then(res => {
                        this.props.flag = res.data.data.flag_emoji;
                        this.loading.isActive = false;
                    }).catch((err) => {
                        this.loading.isActive = false;
                    });
                })
                .catch((err) => {
                    alertService.error(err.response.data.message);
                });
        },
        toggleAnalyticsAccess: function (administrator, event) {
            const enabled = !!event.target.checked;
            const previous = !!administrator.analytics_access;
            this.analyticsToggleBusyId = administrator.id;
            this.$store
                .dispatch("administrator/updateAnalyticsAccess", {
                    id: administrator.id,
                    analytics_access: enabled,
                })
                .then(() => {
                    this.analyticsToggleBusyId = null;
                    alertService.successFlip(
                        null,
                        this.$t("label.analytics_dashboard")
                    );
                })
                .catch((err) => {
                    event.target.checked = previous;
                    this.analyticsToggleBusyId = null;
                    alertService.error(
                        err?.response?.data?.message || this.$t("message.something_wrong")
                    );
                });
        },
        destroy: function (id) {
            appService
                .destroyConfirmation()
                .then((res) => {
                    try {
                        this.loading.isActive = true;
                        this.$store
                            .dispatch("administrator/destroy", {
                                id: id,
                                search: this.props.search,
                            })
                            .then((res) => {
                                this.loading.isActive = false;
                                alertService.successFlip(
                                    null,
                                    this.$t("menu.administrators")
                                );
                            })
                            .catch((err) => {
                                this.loading.isActive = false;
                                alertService.error(err.response.data.message);
                            });
                    } catch (err) {
                        this.loading.isActive = false;
                        alertService.error(err.response.data.message);
                    }
                })
                .catch((err) => {
                    this.loading.isActive = false;
                });
        },

        xls: function () {
            this.loading.isActive = true;
            this.$store.dispatch('administrator/export', this.props.search).then(res => {
                this.loading.isActive = false;
                const blob = new Blob([res.data], {
                    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = this.$t("menu.administrators");
                link.click();
                URL.revokeObjectURL(link.href);
            }).catch((err) => {
                this.loading.isActive = false;
                alertService.error(err.response.data.message);
            });
        }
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