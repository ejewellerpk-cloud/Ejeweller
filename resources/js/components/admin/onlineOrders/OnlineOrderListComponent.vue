<template>
    <LoadingComponent :props="loading" />
    <div class="col-12">
        <div class="db-card overflow-hidden">
            <div class="db-card-header border-none">
                <div>
                <h3 class="db-card-title">{{ $t('menu.online_orders') }}</h3>
                    <p class="text-xs text-gray-500 mt-0.5 hidden sm:block">
                        {{ $t('message.bulk_orders_hint') || 'Select orders to confirm, ship, print, mark paid, or delete in one go.' }}
                    </p>
                </div>
                <div class="db-card-filter">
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
                    <router-link
                        v-if="permissionChecker('whatsapp-order')"
                        :to="{ name: 'admin.whatsapp.order', query: { from: 'online-orders' } }"
                        class="db-btn h-[37px] text-white bg-[#25D366] hover:bg-[#1ebe57] border-0 shadow-sm"
                        title="Create WhatsApp order"
                    >
                        <i class="fa-brands fa-whatsapp text-base"></i>
                        <span>{{ $t('menu.whatsapp_order') }}</span>
                    </router-link>
                </div>
            </div>

            <!-- Sticky bulk action bar -->
            <div
                v-if="permissionChecker('online-orders') && selectedOrderIds.length > 0"
                class="sticky top-0 z-20 border-y border-emerald-200/80 bg-gradient-to-r from-emerald-50 via-white to-indigo-50 px-3 sm:px-4 py-3 hidden-print"
            >
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-2 rounded-full bg-emerald-600 text-white text-xs font-bold px-3 py-1.5">
                            <i class="fa-solid fa-check-double text-[10px]"></i>
                            {{ selectedOrderIds.length }} {{ $t('label.selected') || 'selected' }}
                        </span>
                        <button
                            type="button"
                            class="text-xs font-semibold text-slate-600 hover:text-primary underline-offset-2 hover:underline"
                            :disabled="bulkBusy"
                            @click="selectAllPage"
                        >
                            {{ $t('button.select_page') || 'Select this page' }}
                        </button>
                        <button
                            type="button"
                            class="text-xs font-semibold text-slate-500 hover:text-danger"
                            :disabled="bulkBusy"
                            @click="clearSelection"
                        >
                            {{ $t('button.clear_selection') || 'Clear' }}
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500 hidden md:block">
                        {{ $t('message.bulk_auto_book_note') || 'Confirm can auto-book PostEx if that setting is ON.' }}
                    </p>
                </div>

                <div class="flex flex-col gap-2.5">
                    <!-- Status — only actions valid for at least one selected order -->
                    <div v-if="bulkShowStatusRow" class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 w-16 shrink-0">{{ $t('label.status') }}</span>
                        <button
                            v-if="bulkCanConfirm"
                            type="button"
                            class="bulk-btn bg-emerald-600 hover:bg-emerald-700"
                            :disabled="bulkBusy"
                            @click="bulkSetStatus(enums.orderStatusEnum.CONFIRMED)"
                        >
                            <i class="fa-solid fa-check"></i> {{ $t('label.confirmed') }}
                            <span v-if="bulkConfirmCount" class="bulk-count">{{ bulkConfirmCount }}</span>
                        </button>
                        <button
                            v-if="bulkCanShip"
                            type="button"
                            class="bulk-btn bg-sky-600 hover:bg-sky-700"
                            :disabled="bulkBusy"
                            @click="bulkSetStatus(enums.orderStatusEnum.ON_THE_WAY)"
                        >
                            <i class="fa-solid fa-truck-fast"></i> {{ $t('label.on_the_way') }}
                            <span v-if="bulkShipCount" class="bulk-count">{{ bulkShipCount }}</span>
                        </button>
                        <button
                            v-if="bulkCanDeliver"
                            type="button"
                            class="bulk-btn bg-violet-600 hover:bg-violet-700"
                            :disabled="bulkBusy"
                            @click="bulkSetStatus(enums.orderStatusEnum.DELIVERED)"
                        >
                            <i class="fa-solid fa-box-open"></i> {{ $t('label.delivered') }}
                            <span v-if="bulkDeliverCount" class="bulk-count">{{ bulkDeliverCount }}</span>
                        </button>
                        <button
                            v-if="bulkCanCancel"
                            type="button"
                            class="bulk-btn bg-amber-500 hover:bg-amber-600"
                            :disabled="bulkBusy"
                            @click="bulkSetStatus(enums.orderStatusEnum.CANCELED)"
                        >
                            <i class="fa-solid fa-ban"></i> {{ $t('label.canceled') }}
                            <span v-if="bulkCancelCount" class="bulk-count">{{ bulkCancelCount }}</span>
                        </button>
                        <button
                            v-if="bulkCanReject"
                            type="button"
                            class="bulk-btn bg-rose-600 hover:bg-rose-700"
                            :disabled="bulkBusy"
                            @click="bulkSetStatus(enums.orderStatusEnum.REJECTED)"
                        >
                            <i class="fa-solid fa-xmark"></i> {{ $t('label.rejected') }}
                            <span v-if="bulkRejectCount" class="bulk-count">{{ bulkRejectCount }}</span>
                        </button>
                    </div>

                    <!-- Payment -->
                    <div v-if="bulkShowPaymentRow" class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 w-16 shrink-0">{{ $t('label.payment') }}</span>
                        <button
                            v-if="bulkCanMarkPaid"
                            type="button"
                            class="bulk-btn bg-teal-600 hover:bg-teal-700"
                            :disabled="bulkBusy"
                            @click="bulkSetPayment(enums.paymentStatusEnum.PAID)"
                        >
                            <i class="fa-solid fa-money-bill"></i> {{ $t('label.paid') }}
                            <span v-if="bulkMarkPaidCount" class="bulk-count">{{ bulkMarkPaidCount }}</span>
                        </button>
                        <button
                            v-if="bulkCanMarkUnpaid"
                            type="button"
                            class="bulk-btn bg-slate-500 hover:bg-slate-600"
                            :disabled="bulkBusy"
                            @click="bulkSetPayment(enums.paymentStatusEnum.UNPAID)"
                        >
                            <i class="fa-regular fa-circle-xmark"></i> {{ $t('label.unpaid') }}
                            <span v-if="bulkMarkUnpaidCount" class="bulk-count">{{ bulkMarkUnpaidCount }}</span>
                        </button>
                    </div>

                    <!-- Shipping / tools -->
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 w-16 shrink-0">{{ $t('label.action') }}</span>
                        <button
                            v-if="bulkCanBookPostEx"
                            type="button"
                            class="bulk-btn bg-indigo-600 hover:bg-indigo-700"
                            :disabled="bulkBusy"
                            @click="bulkBookPostEx"
                        >
                            <i class="fa-solid fa-truck"></i> {{ $t('button.bulk_book_postex') }}
                            <span v-if="bulkBookPostExCount" class="bulk-count">{{ bulkBookPostExCount }}</span>
                        </button>
                        <button type="button" class="bulk-btn bg-primary hover:opacity-90" :disabled="bulkBusy" @click="printSelectedSlips">
                            <i class="lab lab-line-printer"></i> {{ $t('button.print_selected_slips') }}
                        </button>
                        <button
                            v-if="bulkCanPrintAirwayBill"
                            type="button"
                            class="bulk-btn bg-violet-600 hover:bg-violet-700"
                            :disabled="bulkBusy"
                            @click="printSelectedAirwayBills"
                        >
                            <i class="fa-solid fa-file-invoice"></i> {{ $t('button.print_selected_airway_bills') || 'Print Selected Airway Bill' }}
                            <span v-if="bulkAirwayBillCount" class="bulk-count">{{ bulkAirwayBillCount }}</span>
                        </button>
                        <button type="button" class="bulk-btn bg-red-600 hover:bg-red-700" :disabled="bulkBusy" @click="bulkDeleteOrders">
                            <i class="fa-regular fa-trash-can"></i> {{ $t('button.delete') || 'Delete' }}
                        </button>
                    </div>
                </div>
            </div>

            <ListFilterPanel :show="showFilter">
                <form class="p-4 sm:p-5 mb-5 w-full d-block" @submit.prevent="search">
                    <div class="row">
                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label for="order_id" class="db-field-title after:hidden">{{ $t('label.order_id') }}</label>
                            <input id="order_id" v-model="props.search.order_serial_no" type="text"
                                class="db-field-control">
                        </div>

                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label for="searchStatus" class="db-field-title after:hidden">
                                {{ $t('label.status') }}
                            </label>
                            <vue-select class="db-field-control f-b-custom-select" id="searchStatus"
                                v-model="props.search.status" :options="[
                                    { id: enums.orderStatusEnum.PENDING, name: $t('label.pending') },
                                    { id: enums.orderStatusEnum.CONFIRMED, name: $t('label.confirmed') },
                                    { id: enums.orderStatusEnum.ON_THE_WAY, name: $t('label.on_the_way') },
                                    { id: enums.orderStatusEnum.DELIVERED, name: $t('label.delivered') },
                                    { id: enums.orderStatusEnum.CANCELED, name: $t('label.canceled') },
                                    { id: enums.orderStatusEnum.REJECTED, name: $t('label.rejected') }
                                ]" label-by="name" value-by="id" :closeOnSelect="true" :searchable="true"
                                :clearOnClose="true" placeholder="--" search-placeholder="--" />
                        </div>

                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label for="user_id" class="db-field-title">
                                {{ $t("label.customer") }}
                            </label>
                            <vue-select class="db-field-control f-b-custom-select" id="user_id"
                                v-model="props.search.user_id" :options="customers" label-by="name" value-by="id"
                                :closeOnSelect="true" :searchable="true" :clearOnClose="true" placeholder="--"
                                search-placeholder="--" />
                        </div>

                        <div class="col-12 sm:col-6 md:col-4 xl:col-3">
                            <label for="searchStartDate" class="db-field-title after:hidden">
                                {{ $t('label.date') }}
                            </label>
                            <Datepicker hideInputIcon autoApply :enableTimePicker="false" utc="false" 
                                @update:modelValue="handleDate" v-model="modelValue" :range="true">
                            </Datepicker>
                        </div>

                        <div class="col-12">
                            <div class="flex flex-wrap gap-3 mt-4">
                                <button class="db-btn py-2 text-white bg-primary">
                                    <i class="lab lab-line-search lab-font-size-16"></i>
                                    <span>{{ $t('button.search') }}</span>
                                </button>
                                <button type="button" class="db-btn py-2 text-white bg-gray-600" @click="clear">
                                    <i class="lab lab-line-cross lab-font-size-22"></i>
                                    <span>{{ $t('button.clear') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </ListFilterPanel>

            <!-- Mobile cards -->
            <div class="md:hidden p-3 space-y-3" v-if="orders.length > 0">
                <article
                    v-for="order in orders"
                    :key="'card-' + order.id"
                    class="order-card rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm cursor-pointer"
                    :class="orderRowClass(order)"
                    @click="openOrderView(order)"
                >
                    <div class="flex items-start gap-3">
                        <input
                            v-if="permissionChecker('online-orders')"
                            type="checkbox"
                            class="mt-1 w-4 h-4 accent-emerald-600 shrink-0"
                            :value="order.id"
                            v-model="selectedOrderIds"
                            @click.stop
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 min-w-0 flex-wrap">
                                        <p class="font-bold text-heading text-sm truncate">{{ order.order_serial_no }}</p>
                                        <span
                                            v-if="isWhatsappOrder(order)"
                                            class="shrink-0 inline-flex items-center gap-1 rounded-md bg-[#25D366] px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
                                            :title="$t('label.whatsapp_manual_hint') || 'This order was created manually from WhatsApp'"
                                        >
                                            <i class="fa-brands fa-whatsapp"></i>
                                            {{ $t('label.whatsapp_manual') || 'WhatsApp manual' }}
                                        </span>
                                        <span
                                            v-if="hasCustomerNote(order)"
                                            class="shrink-0 inline-flex items-center gap-1 rounded-md bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
                                            :title="order.note"
                                        >
                                            <i class="fa-solid fa-note-sticky"></i>
                                            {{ $t('label.note') || 'Note' }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-500 mt-0.5 truncate">{{ order.user?.name || '—' }}</p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <router-link
                                        :to="{ name: 'admin.order.show', params: { id: order.id } }"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-heading shadow-sm"
                                        @click.stop
                                    >
                                        <i class="fa-regular fa-eye"></i>
                                        {{ $t('button.view') || 'View' }}
                                    </router-link>
                                    <div v-if="permissionChecker('online-orders')">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-heading shadow-sm"
                                            :class="{ 'ring-2 ring-primary/20 border-primary/40': openActionMenuId === order.id }"
                                            :disabled="bulkBusy"
                                            :aria-expanded="openActionMenuId === order.id"
                                            aria-haspopup="menu"
                                            @click.stop="toggleActionMenu(order.id, $event)"
                                        >
                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                            {{ $t('label.action') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <span class="db-table-badge" :class="orderStatusClass(order.status)">
                                    {{ enums.orderStatusEnumArray[order.status] }}
                                </span>
                                <span
                                    class="db-table-badge"
                                    :class="enums.paymentStatusEnum.PAID === order.payment_status ? 'text-[#2AC769] bg-[#E2FFEE]' : 'text-[#FB4E4E] bg-[#FFE8E8]'"
                                >
                                    {{ enums.paymentStatusEnumArray[order.payment_status] }}
                                </span>
                                <span :class="statusClass(order.order_type)" class="text-[11px]">
                                    {{ enums.orderTypeEnumArray[order.order_type] }}
                                </span>
                            </div>

                            <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <p class="text-slate-400 uppercase tracking-wide text-[10px] font-semibold">{{ $t('label.amount') }}</p>
                                    <p class="font-semibold text-heading mt-0.5">{{ order.total_amount_price }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-slate-400 uppercase tracking-wide text-[10px] font-semibold">{{ $t('label.date') }}</p>
                                    <p class="font-medium text-slate-600 mt-0.5">{{ order.order_datetime }}</p>
                                </div>
                            </div>
                            <p
                                v-if="order.postex_tracking_number"
                                class="mt-2 text-[11px] text-indigo-600 font-medium break-all"
                            >
                                {{ $t('label.tracking_no') }}: {{ order.postex_tracking_number }}
                            </p>
                            <p
                                v-if="hasCustomerNote(order)"
                                class="mt-2 text-[11px] text-amber-800 font-medium leading-snug line-clamp-2"
                            >
                                <i class="fa-solid fa-note-sticky mr-1 opacity-80"></i>{{ order.note }}
                            </p>
                        </div>
                    </div>
                </article>
            </div>

            <div class="md:hidden p-6 text-center" v-else>
                <div class="max-w-[220px] mx-auto">
                    <img class="w-full h-full" :src="ENV.API_URL+'/images/default/not-found/not_found.png'" alt="Not Found">
                </div>
                <span class="d-block mt-3 text-base text-slate-500">{{ $t('message.no_data_found') }}</span>
            </div>

            <!-- Desktop table -->
            <div class="db-table-responsive hidden md:block">
                <table class="db-table stripe" id="print">
                    <thead class="db-table-head">
                        <tr class="db-table-head-tr">
                            <th class="db-table-head-th hidden-print w-10" v-if="permissionChecker('online-orders')">
                                <input
                                    type="checkbox"
                                    class="w-4 h-4 accent-emerald-600"
                                    :checked="allPageSelected"
                                    @change="toggleSelectAllPage"
                                />
                            </th>
                            <th class="db-table-head-th">{{ $t('label.order_id') }}</th>
                            <th class="db-table-head-th">{{ $t('label.order_type') }}</th>
                            <th class="db-table-head-th">{{ $t('label.customer') }}</th>
                            <th class="db-table-head-th">{{ $t('label.amount') }}</th>
                            <th class="db-table-head-th">{{ $t('label.date') }}</th>
                            <th class="db-table-head-th">{{ $t('label.status') }}</th>
                            <th class="db-table-head-th">{{ $t('label.payment') }}</th>
                            <th class="db-table-head-th hidden-print">
                                {{ $t('label.action') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="db-table-body" v-if="orders.length > 0">
                        <tr
                            class="db-table-body-tr cursor-pointer hover:brightness-[0.98]"
                            :class="orderRowClass(order)"
                            v-for="order in orders"
                            :key="order.id"
                            @click="openOrderView(order)"
                        >
                            <td class="db-table-body-td hidden-print" v-if="permissionChecker('online-orders')" @click.stop>
                                <input
                                    type="checkbox"
                                    class="w-4 h-4 accent-emerald-600"
                                    :value="order.id"
                                    v-model="selectedOrderIds"
                                />
                            </td>
                            <td class="db-table-body-td">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <div class="font-semibold">{{ order.order_serial_no }}</div>
                                    <span
                                        v-if="isWhatsappOrder(order)"
                                        class="inline-flex items-center gap-1 rounded-md bg-[#25D366] px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
                                        :title="$t('label.whatsapp_manual_hint') || 'This order was created manually from WhatsApp'"
                                    >
                                        <i class="fa-brands fa-whatsapp"></i>
                                        {{ $t('label.whatsapp_manual') || 'WhatsApp manual' }}
                                    </span>
                                    <span
                                        v-if="hasCustomerNote(order)"
                                        class="inline-flex items-center gap-1 rounded-md bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
                                        :title="order.note"
                                    >
                                        <i class="fa-solid fa-note-sticky"></i>
                                        {{ $t('label.note') || 'Note' }}
                                    </span>
                                </div>
                                <div
                                    v-if="order.postex_tracking_number"
                                    class="mt-0.5 text-[11px] text-indigo-600 font-medium break-all"
                                >
                                    {{ $t('label.tracking_no') }}: {{ order.postex_tracking_number }}
                                </div>
                                <div
                                    v-if="hasCustomerNote(order)"
                                    class="mt-0.5 text-[11px] text-amber-800 font-medium leading-snug line-clamp-2 max-w-xs"
                                    :title="order.note"
                                >
                                    {{ order.note }}
                                </div>
                            </td>
                            <td class="db-table-body-td">
                                <span :class="statusClass(order.order_type)">
                                    {{ enums.orderTypeEnumArray[order.order_type] }}
                                </span>
                            </td>
                            <td class="db-table-body-td">
                                {{ textShortener(order.user?.name, 20) }}
                            </td>
                            <td class="db-table-body-td">{{ order.total_amount_price }}</td>
                            <td class="db-table-body-td">
                                {{ order.order_datetime }}
                            </td>
                            <td class="db-table-body-td">
                                <span class="db-table-badge" :class="orderStatusClass(order.status)">
                                    {{ enums.orderStatusEnumArray[order.status] }}
                                </span>
                            </td>
                            <td class="db-table-body-td">
                                <span
                                    class="db-table-badge"
                                    :class="enums.paymentStatusEnum.PAID === order.payment_status ? 'text-[#2AC769] bg-[#E2FFEE]' : 'text-[#FB4E4E] bg-[#FFE8E8]'"
                                >
                                    {{ enums.paymentStatusEnumArray[order.payment_status] }}
                                </span>
                            </td>
                            <td class="db-table-body-td hidden-print" @click.stop>
                                <div class="inline-flex items-center gap-1.5">
                                    <router-link
                                        :to="{ name: 'admin.order.show', params: { id: order.id } }"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-heading shadow-sm hover:bg-slate-50"
                                    >
                                        <i class="fa-regular fa-eye"></i>
                                        {{ $t('button.view') || 'View' }}
                                    </router-link>
                                    <div v-if="permissionChecker('online-orders')" class="inline-block">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-heading shadow-sm hover:bg-slate-50"
                                            :class="{ 'ring-2 ring-primary/20 border-primary/40': openActionMenuId === order.id }"
                                            :disabled="bulkBusy"
                                            :aria-expanded="openActionMenuId === order.id"
                                            aria-haspopup="menu"
                                            @click.stop="toggleActionMenu(order.id, $event)"
                                        >
                                            <i class="fa-solid fa-ellipsis"></i>
                                            {{ $t('label.action') }}
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tbody class="db-table-body" v-else>
                        <tr class="db-table-body-tr">
                            <td class="db-table-body-td text-center" :colspan="permissionChecker('online-orders') ? 9 : 8">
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

            <div class="flex items-center justify-between border-t border-gray-200 bg-white px-4 py-6" v-if="orders.length > 0">
                <PaginationSMBox :pagination="pagination" :method="list" />
                <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
                    <PaginationTextComponent :props="{ page: paginationPage }" />
                    <PaginationBox :pagination="pagination" :method="list" />
                </div>
            </div>
        </div>
    </div>

    <OnlineOrderShippingSlipPrintComponent ref="shippingSlipPrint" />
    <OnlineOrderCancelModal ref="cancelModal" @done="onCancelModalDone" />

    <Teleport to="body">
        <div
            v-if="actionMenuOrder"
            ref="actionMenuPanel"
            class="order-action-menu"
            :style="actionMenuStyle"
            role="menu"
            @click.stop
        >
            <button
                v-if="canConfirm(actionMenuOrder)"
                type="button"
                class="order-menu-item text-emerald-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => rowSetStatus(actionMenuOrder, enums.orderStatusEnum.CONFIRMED))"
            >
                <i class="fa-solid fa-check w-4"></i> {{ $t('label.confirmed') }}
            </button>
            <button
                v-if="canShip(actionMenuOrder)"
                type="button"
                class="order-menu-item text-sky-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => rowSetStatus(actionMenuOrder, enums.orderStatusEnum.ON_THE_WAY))"
            >
                <i class="fa-solid fa-truck-fast w-4"></i> {{ $t('label.on_the_way') }}
            </button>
            <button
                v-if="canDeliver(actionMenuOrder)"
                type="button"
                class="order-menu-item text-violet-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => rowSetStatus(actionMenuOrder, enums.orderStatusEnum.DELIVERED))"
            >
                <i class="fa-solid fa-box-open w-4"></i> {{ $t('label.delivered') }}
            </button>
            <button
                v-if="canCancel(actionMenuOrder)"
                type="button"
                class="order-menu-item text-amber-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => openCancelModal(actionMenuOrder))"
            >
                <i class="fa-solid fa-ban w-4"></i> {{ $t('label.canceled') }}
            </button>
            <button
                v-if="canBookPostEx(actionMenuOrder)"
                type="button"
                class="order-menu-item text-indigo-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => rowBookPostEx(actionMenuOrder))"
            >
                <i class="fa-solid fa-truck w-4"></i> {{ $t('button.bulk_book_postex') }}
            </button>
            <button
                v-if="canMarkPaid(actionMenuOrder)"
                type="button"
                class="order-menu-item text-teal-700"
                :disabled="bulkBusy"
                @click="runRowAction(() => rowSetPayment(actionMenuOrder, enums.paymentStatusEnum.PAID))"
            >
                <i class="fa-solid fa-money-bill w-4"></i> {{ $t('label.paid') }}
            </button>
            <button
                type="button"
                class="order-menu-item text-primary"
                :disabled="slipPrintLoading || bulkBusy"
                @click="runRowAction(() => printSingleSlip(actionMenuOrder.id))"
            >
                <i class="lab lab-line-printer w-4"></i> {{ $t('button.print_shipping_slip') }}
            </button>
            <button
                type="button"
                class="order-menu-item text-indigo-700"
                @click="runRowAction(() => openTrackOrder(actionMenuOrder))"
            >
                <i class="fa-solid fa-location-dot w-4"></i> {{ $t('label.track_order') || 'Track Order' }}
            </button>
            <button
                type="button"
                class="order-menu-item text-red-600"
                :disabled="bulkBusy"
                @click="runRowAction(() => destroy(actionMenuOrder.id))"
            >
                <i class="fa-regular fa-trash-can w-4"></i> {{ $t('button.delete') || 'Delete' }}
            </button>
        </div>
    </Teleport>
</template>
<script>
import LoadingComponent from "../components/LoadingComponent";
import alertService from "../../../services/alertService";
import PaginationTextComponent from "../components/pagination/PaginationTextComponent";
import PaginationBox from "../components/pagination/PaginationBox";
import PaginationSMBox from "../components/pagination/PaginationSMBox";
import appService from "../../../services/appService";
import orderStatusEnum from "../../../enums/modules/orderStatusEnum";
import orderTypeEnum from "../../../enums/modules/orderTypeEnum";
import paymentStatusEnum from "../../../enums/modules/paymentStatusEnum";
import sourceEnum from "../../../enums/modules/sourceEnum";
import TableLimitComponent from "../components/TableLimitComponent";
import ListFilterPanel from "../components/ListFilterPanel";
import ExportComponent from "../components/buttons/export/ExportComponent";
import PrintComponent from "../components/buttons/export/PrintComponent";
import ExcelComponent from "../components/buttons/export/ExcelComponent";
import statusEnum from "../../../enums/modules/statusEnum";
import Datepicker from "@vuepic/vue-datepicker";
import "@vuepic/vue-datepicker/dist/main.css";
import ENV from "../../../config/env";
import axios from "axios";
import OnlineOrderShippingSlipPrintComponent from "./OnlineOrderShippingSlipPrintComponent.vue";
import OnlineOrderCancelModal from "./OnlineOrderCancelModal.vue";

export default {
    name: "OnlineOrderListComponent",
    components: {
        TableLimitComponent,
        PaginationSMBox,
        PaginationBox,
        PaginationTextComponent,
        LoadingComponent,
        ListFilterPanel,
        ExportComponent,
        PrintComponent,
        ExcelComponent,
        Datepicker,
        OnlineOrderShippingSlipPrintComponent,
        OnlineOrderCancelModal,
    },
    data() {
        return {
            loading: {
                isActive: false
            },
            showFilter: false,
            enums: {
                orderStatusEnum: orderStatusEnum,
                orderTypeEnum: orderTypeEnum,
                paymentStatusEnum: paymentStatusEnum,
                orderStatusEnumArray: {
                    [orderStatusEnum.PENDING]: this.$t("label.pending"),
                    [orderStatusEnum.CONFIRMED]: this.$t("label.confirmed"),
                    [orderStatusEnum.ON_THE_WAY]: this.$t("label.on_the_way"),
                    [orderStatusEnum.DELIVERED]: this.$t("label.delivered"),
                    [orderStatusEnum.CANCELED]: this.$t("label.canceled"),
                    [orderStatusEnum.REJECTED]: this.$t("label.rejected"),
                },
                paymentStatusEnumArray: {
                    [paymentStatusEnum.PAID]: this.$t("label.paid"),
                    [paymentStatusEnum.UNPAID]: this.$t("label.unpaid"),
                },
                orderTypeEnumArray: {
                    [orderTypeEnum.DELIVERY]: this.$t("label.delivery"),
                    [orderTypeEnum.PICK_UP]: this.$t("label.pick_up")
                }
            },
            printLoading: true,
            printObj: {
                id: "print",
                popTitle: this.$t("menu.online_orders"),
            },
            props: {
                search: {
                    paginate: 1,
                    page: 1,
                    per_page: 10,
                    order_column: 'id',
                    order_by: "desc",
                    order_serial_no: "",
                    user_id: null,
                    excepts: orderTypeEnum.POS,
                    status: null,
                    active: statusEnum.ACTIVE,
                    from_date: "",
                    to_date: "",
                }
            },
            modelValue: null,
            ENV: ENV,
            selectedOrderIds: [],
            slipPrintLoading: false,
            bulkBusy: false,
            openActionMenuId: null,
            actionMenuStyle: {},
            actionMenuAnchorEl: null,
        }
    },
    mounted() {
        this.applyRouteFilters(this.$route?.query || {});
        this.list();
        this.$store.dispatch('onlineOrder/pendingSummary').catch(() => {});
        this.$store.dispatch('user/lists', {
            order_column: 'id',
            order_type: 'asc',
            status: statusEnum.ACTIVE
        });
        document.addEventListener('click', this.closeActionMenu);
        window.addEventListener('resize', this.repositionActionMenu, { passive: true });
        window.addEventListener('scroll', this.repositionActionMenu, true);
    },
    beforeUnmount() {
        document.removeEventListener('click', this.closeActionMenu);
        window.removeEventListener('resize', this.repositionActionMenu);
        window.removeEventListener('scroll', this.repositionActionMenu, true);
    },
    watch: {
        '$route.query': {
            deep: true,
            handler(query) {
                this.applyRouteFilters(query || {});
                this.list();
            },
        },
    },
    computed: {
        actionMenuOrder() {
            if (!this.openActionMenuId) return null;
            return (this.orders || []).find((o) => o.id === this.openActionMenuId) || null;
        },
        orders: function () {
            return this.$store.getters['onlineOrder/lists'];
        },
        customers: function () {
            return this.$store.getters['user/lists'];
        },
        pagination: function () {
            return this.$store.getters['onlineOrder/pagination'];
        },
        paginationPage: function () {
            return this.$store.getters['onlineOrder/page'];
        },
        allPageSelected: function () {
            if (!this.orders.length) {
                return false;
            }
            return this.orders.every((order) => this.selectedOrderIds.includes(order.id));
        },
        /** Selected rows visible on the current page (status known). */
        selectedOrdersOnPage: function () {
            if (!this.selectedOrderIds.length) {
                return [];
            }
            const idSet = new Set(this.selectedOrderIds);
            return (this.orders || []).filter((order) => idSet.has(order.id));
        },
        bulkConfirmCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canConfirm(o)).length;
        },
        bulkShipCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canShip(o)).length;
        },
        bulkDeliverCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canDeliver(o)).length;
        },
        bulkCancelCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canCancel(o)).length;
        },
        bulkRejectCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canReject(o)).length;
        },
        bulkMarkPaidCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canMarkPaid(o)).length;
        },
        bulkMarkUnpaidCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canMarkUnpaid(o)).length;
        },
        bulkBookPostExCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canBookPostEx(o)).length;
        },
        bulkAirwayBillCount() {
            return this.selectedOrdersOnPage.filter((o) => this.canPrintAirwayBill(o)).length;
        },
        bulkCanConfirm() {
            return this.bulkConfirmCount > 0;
        },
        bulkCanShip() {
            return this.bulkShipCount > 0;
        },
        bulkCanDeliver() {
            return this.bulkDeliverCount > 0;
        },
        bulkCanCancel() {
            return this.bulkCancelCount > 0;
        },
        bulkCanReject() {
            return this.bulkRejectCount > 0;
        },
        bulkCanMarkPaid() {
            return this.bulkMarkPaidCount > 0;
        },
        bulkCanMarkUnpaid() {
            return this.bulkMarkUnpaidCount > 0;
        },
        bulkCanBookPostEx() {
            return this.bulkBookPostExCount > 0;
        },
        bulkCanPrintAirwayBill() {
            return this.bulkAirwayBillCount > 0;
        },
        bulkShowStatusRow() {
            return this.bulkCanConfirm
                || this.bulkCanShip
                || this.bulkCanDeliver
                || this.bulkCanCancel
                || this.bulkCanReject;
        },
        bulkShowPaymentRow() {
            return this.bulkCanMarkPaid || this.bulkCanMarkUnpaid;
        },
    },
    methods: {
        permissionChecker(e) {
            return appService.permissionChecker(e);
        },
        statusClass: function (status) {
            return appService.statusClass(status);
        },
        orderStatusClass: function (status) {
            return appService.orderStatusClass(status);
        },
        textShortener: function (text, number = 30) {
            return appService.textShortener(text, number);
        },
        openOrderView(order) {
            if (!order?.id) {
                return;
            }
            this.$router.push({ name: 'admin.order.show', params: { id: order.id } });
        },
        orderRowClass(order) {
            const status = this.orderStatusInt(order);
            const selected = this.selectedOrderIds.includes(order.id);
            const hasNote = this.hasCustomerNote(order);

            return {
                'bg-emerald-50/60': selected && status !== orderStatusEnum.DELIVERED && status !== orderStatusEnum.CANCELED && status !== orderStatusEnum.REJECTED,
                'order-row-delivered': status === orderStatusEnum.DELIVERED,
                'order-row-canceled': status === orderStatusEnum.CANCELED || status === orderStatusEnum.REJECTED,
                'order-has-note bg-amber-50/80': hasNote && !selected && status !== orderStatusEnum.DELIVERED && status !== orderStatusEnum.CANCELED && status !== orderStatusEnum.REJECTED,
                'order-has-note': hasNote && (selected || status === orderStatusEnum.DELIVERED || status === orderStatusEnum.CANCELED || status === orderStatusEnum.REJECTED),
                'ring-2 ring-emerald-400/50 border-emerald-300': selected && status !== orderStatusEnum.DELIVERED && status !== orderStatusEnum.CANCELED && status !== orderStatusEnum.REJECTED,
            };
        },
        orderStatusInt(order) {
            return parseInt(order?.status, 10);
        },
        orderPaymentInt(order) {
            return parseInt(order?.payment_status, 10);
        },
        canConfirm(order) {
            return this.orderStatusInt(order) === orderStatusEnum.PENDING;
        },
        canShip(order) {
            return this.orderStatusInt(order) === orderStatusEnum.CONFIRMED;
        },
        canDeliver(order) {
            return this.orderStatusInt(order) === orderStatusEnum.ON_THE_WAY;
        },
        canCancel(order) {
            const status = this.orderStatusInt(order);
            return status !== orderStatusEnum.CANCELED
                && status !== orderStatusEnum.REJECTED
                && status !== orderStatusEnum.DELIVERED;
        },
        canReject(order) {
            // Same eligibility as cancel — hide once already rejected/canceled/delivered.
            return this.canCancel(order);
        },
        canBookPostEx(order) {
            const status = this.orderStatusInt(order);
            return !order?.postex_tracking_number
                && status !== orderStatusEnum.DELIVERED
                && status !== orderStatusEnum.CANCELED
                && status !== orderStatusEnum.REJECTED;
        },
        canPrintAirwayBill(order) {
            return !!String(order?.postex_tracking_number || '').trim();
        },
        canMarkPaid(order) {
            return this.orderPaymentInt(order) !== paymentStatusEnum.PAID;
        },
        canMarkUnpaid(order) {
            return this.orderPaymentInt(order) === paymentStatusEnum.PAID;
        },
        openCancelModal(order) {
            this.$refs.cancelModal?.open(order);
        },
        onCancelModalDone() {
            this.list(this.props.search.page);
            this.$store.dispatch('onlineOrder/pendingSummary').catch(() => {});
        },
        hasCustomerNote(order) {
            return String(order?.note || '').trim() !== '';
        },
        isWhatsappOrder(order) {
            return Number(order?.source) === sourceEnum.WHATSAPP;
        },
        toggleActionMenu(orderId, event) {
            if (this.openActionMenuId === orderId) {
                this.closeActionMenu();
                return;
            }
            this.openActionMenuId = orderId;
            this.actionMenuAnchorEl = event?.currentTarget || null;
            this.$nextTick(() => this.positionActionMenu());
        },
        closeActionMenu() {
            this.openActionMenuId = null;
            this.actionMenuAnchorEl = null;
            this.actionMenuStyle = {};
        },
        repositionActionMenu() {
            if (!this.openActionMenuId || !this.actionMenuAnchorEl) return;
            this.positionActionMenu();
        },
        positionActionMenu() {
            const anchor = this.actionMenuAnchorEl;
            if (!anchor || typeof anchor.getBoundingClientRect !== 'function') return;

            const rect = anchor.getBoundingClientRect();
            const menuWidth = 208; // w-52
            const gap = 6;
            const viewportPad = 8;
            const vw = window.innerWidth || document.documentElement.clientWidth;
            const vh = window.innerHeight || document.documentElement.clientHeight;
            const panel = this.$refs.actionMenuPanel;
            const measuredHeight = panel?.offsetHeight || 0;

            let left = rect.right - menuWidth;
            left = Math.max(viewportPad, Math.min(left, vw - menuWidth - viewportPad));

            const spaceBelow = vh - rect.bottom - gap - viewportPad;
            const spaceAbove = rect.top - gap - viewportPad;
            const needed = measuredHeight || 220;
            const preferBelow = spaceBelow >= needed || spaceBelow >= spaceAbove;

            let top;
            let maxHeight;
            if (preferBelow) {
                top = rect.bottom + gap;
                maxHeight = Math.max(120, Math.min(360, spaceBelow));
            } else {
                maxHeight = Math.max(120, Math.min(360, spaceAbove));
                const height = measuredHeight
                    ? Math.min(measuredHeight, maxHeight)
                    : maxHeight;
                top = Math.max(viewportPad, rect.top - gap - height);
            }

            this.actionMenuStyle = {
                position: 'fixed',
                top: `${Math.round(top)}px`,
                left: `${Math.round(left)}px`,
                width: `${menuWidth}px`,
                maxHeight: `${Math.round(maxHeight)}px`,
                zIndex: 90,
            };

            // Second pass once the teleported panel has real height.
            if (!measuredHeight) {
                this.$nextTick(() => {
                    if (this.openActionMenuId && this.actionMenuAnchorEl) {
                        this.positionActionMenu();
                    }
                });
            }
        },
        runRowAction(fn) {
            // Run while menu is still open — actionMenuOrder is cleared by closeActionMenu().
            try {
                if (typeof fn === 'function') {
                    fn();
                }
            } finally {
                this.closeActionMenu();
            }
        },
        openTrackOrder(order) {
            const ref = String(order?.postex_tracking_number || order?.order_serial_no || '').trim();
            if (!ref) {
                alertService.error(this.$t('message.no_data_found') || 'Order reference not found');
                return;
            }
            const base = String(window.location.origin || ENV.API_URL || '').replace(/\/$/, '');
            window.open(`${base}/track-order?order=${encodeURIComponent(ref)}`, '_blank', 'noopener,noreferrer');
        },
        applyRouteFilters(query = {}) {
            // Dashboard deep-links always send `filter`; sync search from those params.
            const fromDashboard = Object.prototype.hasOwnProperty.call(query, 'filter')
                || Object.prototype.hasOwnProperty.call(query, 'status')
                || Object.prototype.hasOwnProperty.call(query, 'from_date')
                || Object.prototype.hasOwnProperty.call(query, 'to_date');

            if (!fromDashboard) {
                return;
            }

            const qStatus = query.status;
            if (qStatus !== undefined && qStatus !== null && qStatus !== '') {
                const parsed = Number(qStatus);
                this.props.search.status = Number.isFinite(parsed) ? parsed : null;
            } else {
                this.props.search.status = null;
            }

            const from = query.from_date || null;
            const to = query.to_date || null;
            this.props.search.from_date = from;
            this.props.search.to_date = to;
            this.modelValue = from && to ? [from, to] : null;
            this.props.search.page = 1;
        },
        search: function () {
            this.list();
        },
        handleDate: function (e) {
            if (e) {
                this.props.search.from_date = e[0];
                this.props.search.to_date = e[1];
            } else {
                this.props.search.from_date = null;
                this.props.search.to_date = null;
            }
        },
        clear: function () {
            this.props.search.paginate = 1;
            this.props.search.page = 1;
            this.props.search.order_by = "desc";
            this.props.search.order_serial_no = "";
            this.props.search.status = null;
            this.props.search.excepts = orderTypeEnum.POS;
            this.props.search.from_date = null;
            this.props.search.to_date = null;
            this.props.search.user_id = null;
            this.modelValue = null;
            if (Object.keys(this.$route.query || {}).length) {
                this.$router.replace({ path: this.$route.path, query: {} });
            }
            this.list();
        },
        list: function (page = 1) {
            this.loading.isActive = true;
            this.props.search.page = page;
            this.$store.dispatch('onlineOrder/lists', this.props.search).then(res => {
                this.loading.isActive = false;
            }).catch((err) => {
                this.loading.isActive = false;
            });
        },
        toggleSelectAllPage: function (event) {
            const pageIds = this.orders.map((order) => order.id);
            if (event.target.checked) {
                this.selectedOrderIds = [...new Set([...this.selectedOrderIds, ...pageIds])];
            } else {
                this.selectedOrderIds = this.selectedOrderIds.filter((id) => !pageIds.includes(id));
            }
        },
        selectAllPage: function () {
            const pageIds = this.orders.map((order) => order.id);
            this.selectedOrderIds = [...new Set([...this.selectedOrderIds, ...pageIds])];
        },
        clearSelection: function () {
            this.selectedOrderIds = [];
        },
        handleBulkResult: function (res, fallbackOk) {
            const data = res.data?.data || {};
            const success = data.success || 0;
            const failed = data.failed || 0;
            const firstError = (data.results || []).find((row) => !row.ok && row.message);
            if (success > 0) {
                alertService.success(res.data?.message || `${fallbackOk} ${success}. Failed: ${failed}.`);
                if (firstError && failed > 0) {
                    alertService.error(firstError.message);
                }
            } else {
                alertService.error(firstError?.message || res.data?.message || this.$t('message.something_wrong'));
            }
            this.selectedOrderIds = [];
            this.list(this.props.search.page);
            this.$store.dispatch('onlineOrder/pendingSummary').catch(() => {});
        },
        rowSetStatus: function (order, status) {
            if (!order?.id || !status) {
                return;
            }
            if (status === orderStatusEnum.CANCELED) {
                this.openCancelModal(order);
                return;
            }
            const needsReason = status === orderStatusEnum.REJECTED;
            let reason = null;
            if (needsReason) {
                reason = window.prompt(this.$t('label.reason') || 'Reason');
                if (!reason || !String(reason).trim()) {
                    alertService.error(this.$t('message.reason_required') || 'Reason is required.');
                    return;
                }
                reason = String(reason).trim();
            }
            this.bulkBusy = true;
            this.loading.isActive = true;
            axios.post(`admin/online-order/change-status/${order.id}`, {
                status: status,
                reason: reason,
            }).then(() => {
                alertService.successFlip(1, this.$t('label.status'));
                this.list(this.props.search.page);
                this.$store.dispatch('onlineOrder/pendingSummary').catch(() => {});
            }).catch((err) => {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            }).finally(() => {
                this.bulkBusy = false;
                this.loading.isActive = false;
            });
        },
        rowSetPayment: function (order, paymentStatus) {
            if (!order?.id || !paymentStatus) {
                return;
            }
            this.bulkBusy = true;
            this.loading.isActive = true;
            axios.post(`admin/online-order/change-payment-status/${order.id}`, {
                payment_status: paymentStatus,
            }).then(() => {
                alertService.successFlip(1, this.$t('label.payment_status'));
                this.list(this.props.search.page);
            }).catch((err) => {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            }).finally(() => {
                this.bulkBusy = false;
                this.loading.isActive = false;
            });
        },
        rowBookPostEx: function (order) {
            if (!order?.id || !this.canBookPostEx(order)) {
                alertService.error(
                    this.$t('message.postex_not_allowed_terminal')
                    || 'PostEx booking is not allowed for delivered, canceled, or rejected orders.'
                );
                return;
            }
            appService.submitConfirmation().then(() => {
                this.bulkBusy = true;
                this.loading.isActive = true;
                axios.post(`admin/online-order/${order.id}/postex/create`)
                    .then((res) => {
                        alertService.success(res.data?.message || this.$t('message.postex_booked') || 'PostEx booked');
                        this.list(this.props.search.page);
                    })
                    .catch((err) => {
                        const networkFail = !err?.response && (err?.code === 'ERR_NETWORK' || /HTTP2|Network Error|protocol/i.test(String(err?.message || '')));
                        alertService.error(
                            err?.response?.data?.message
                            || (networkFail ? 'Connection dropped while booking PostEx. Refresh and check if tracking was created, then retry if needed.' : null)
                            || err?.message
                            || this.$t('message.something_wrong')
                        );
                    })
                    .finally(() => {
                        this.bulkBusy = false;
                        this.loading.isActive = false;
                    });
            }).catch(() => {});
        },
        printSingleSlip: function (orderId) {
            this.runSlipPrint([orderId]);
        },
        printSelectedSlips: function () {
            this.runSlipPrint(this.selectedOrderIds);
        },
        runSlipPrint: async function (orderIds) {
            if (!orderIds.length) {
                return;
            }
            this.slipPrintLoading = true;
            this.bulkBusy = true;
            this.loading.isActive = true;
            try {
                await this.$refs.shippingSlipPrint.printOrders(orderIds);
            } catch (err) {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            } finally {
                this.slipPrintLoading = false;
                this.bulkBusy = false;
                this.loading.isActive = false;
            }
        },
        /**
         * PostEx multi-invoice PDF (~3 airway bills per A4 page). Max 10 trackings per API call.
         */
        printSelectedAirwayBills: async function () {
            if (!this.selectedOrderIds.length) {
                return;
            }

            const chunkSize = 10;
            const chunks = [];
            for (let i = 0; i < this.selectedOrderIds.length; i += chunkSize) {
                chunks.push(this.selectedOrderIds.slice(i, i + chunkSize));
            }

            this.bulkBusy = true;
            this.loading.isActive = true;
            let opened = 0;
            let lastError = null;

            try {
                for (const ids of chunks) {
                    try {
                        const res = await axios.post(
                            'admin/online-order/postex/bulk-airway-bill',
                            { ids },
                            { responseType: 'blob', timeout: 60000 }
                        );
                        const contentType = String(res.headers?.['content-type'] || '');
                        if (contentType.includes('application/json')) {
                            const text = await res.data.text();
                            const json = JSON.parse(text);
                            throw new Error(json.message || 'Unable to open airway bills.');
                        }
                        const { openPostExPdfWithLabelSettings } = await import("../../../services/labelPrintSettings");
                        await openPostExPdfWithLabelSettings(
                            new Blob([res.data], { type: "application/pdf" }),
                            `postex-airway-bills-${ids.length}.pdf`,
                            { trackingCount: ids.length }
                        );
                        opened += 1;
                    } catch (err) {
                        lastError = err;
                        // Continue other chunks when one batch fails (e.g. none booked in that slice).
                        if (err?.response?.data instanceof Blob) {
                            try {
                                const text = await err.response.data.text();
                                const json = JSON.parse(text);
                                lastError = new Error(json.message || lastError.message);
                            } catch (_) { /* keep lastError */ }
                        }
                    }
                }

                if (!opened) {
                    let message = this.$t('message.postex_bulk_airway_none')
                        || 'None of the selected orders have a PostEx tracking number. Book PostEx first.';
                    if (lastError?.response?.status === 504) {
                        message = 'Server timed out fetching airway bills. Wait a minute after booking, then retry.';
                    } else if (lastError?.message) {
                        message = lastError.message;
                    } else if (lastError?.response?.data?.message) {
                        message = lastError.response.data.message;
                    }
                    alertService.error(message);
                } else if (lastError && chunks.length > 1) {
                    alertService.info(
                        this.$t('message.postex_bulk_airway_partial')
                        || `Opened ${opened} airway bill PDF(s). Some batches could not be printed.`
                    );
                }
            } finally {
                this.bulkBusy = false;
                this.loading.isActive = false;
            }
        },
        bulkBookPostEx: function () {
            if (!this.selectedOrderIds.length) {
                return;
            }
            const bookableIds = this.orders
                .filter((o) => this.selectedOrderIds.includes(o.id) && this.canBookPostEx(o))
                .map((o) => o.id);
            const skipped = this.selectedOrderIds.length - bookableIds.length;
            if (!bookableIds.length) {
                alertService.error(
                    this.$t('message.postex_bulk_none_bookable')
                    || 'None of the selected orders can be booked on PostEx (already booked / delivered / canceled).'
                );
                return;
            }
            const confirmMsg = skipped > 0
                ? `Book PostEx for ${bookableIds.length} order(s)? ${skipped} selected order(s) will be skipped.`
                : null;
            const run = () => {
                this.bulkBusy = true;
                this.loading.isActive = true;
                axios.post('admin/online-order/postex/bulk-create', {
                    ids: bookableIds,
                }).then((res) => {
                    this.handleBulkResult(res, 'Booked');
                }).catch((err) => {
                    alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
                }).finally(() => {
                    this.bulkBusy = false;
                    this.loading.isActive = false;
                });
            };
            if (confirmMsg) {
                if (window.confirm(confirmMsg)) {
                    run();
                }
                return;
            }
            appService.submitConfirmation().then(run).catch(() => {});
        },
        eligibleIdsForBulkStatus(status) {
            const selected = this.selectedOrdersOnPage;
            if (status === orderStatusEnum.CONFIRMED) {
                return selected.filter((o) => this.canConfirm(o)).map((o) => o.id);
            }
            if (status === orderStatusEnum.ON_THE_WAY) {
                return selected.filter((o) => this.canShip(o)).map((o) => o.id);
            }
            if (status === orderStatusEnum.DELIVERED) {
                return selected.filter((o) => this.canDeliver(o)).map((o) => o.id);
            }
            if (status === orderStatusEnum.CANCELED) {
                return selected.filter((o) => this.canCancel(o)).map((o) => o.id);
            }
            if (status === orderStatusEnum.REJECTED) {
                return selected.filter((o) => this.canReject(o)).map((o) => o.id);
            }
            return selected.map((o) => o.id);
        },
        bulkSetStatus: function (status) {
            if (!this.selectedOrderIds.length || !status) {
                return;
            }

            const eligibleIds = this.eligibleIdsForBulkStatus(status);
            if (!eligibleIds.length) {
                alertService.error(
                    this.$t('message.bulk_status_none_eligible')
                    || 'None of the selected orders can use this status action.'
                );
                return;
            }

            if (status === orderStatusEnum.CANCELED && eligibleIds.length === 1) {
                const order = this.orders.find((o) => o.id === eligibleIds[0]);
                if (order) {
                    this.openCancelModal(order);
                    return;
                }
            }

            const needsReason = status === orderStatusEnum.CANCELED || status === orderStatusEnum.REJECTED;
            let reason = null;
            if (needsReason) {
                reason = window.prompt(this.$t('label.reason') || 'Reason');
                if (!reason || !String(reason).trim()) {
                    alertService.error(this.$t('message.reason_required') || 'Reason is required.');
                    return;
                }
                reason = String(reason).trim();
            }

            const eligible = this.orders.filter((o) => eligibleIds.includes(o.id));
            const deliveryRisk = eligible.filter((o) =>
                this.orderStatusInt(o) === orderStatusEnum.ON_THE_WAY || !!o.postex_tracking_number
            );
            const postExIds = eligible.filter((o) => o.postex_tracking_number).map((o) => o.id);

            if (status === orderStatusEnum.CANCELED && deliveryRisk.length > 0) {
                const warn = this.$t('message.cancel_delivery_warning_body')
                    || 'Some selected orders may already be out for delivery / booked on PostEx. Shop cancel will not stop the courier unless you also cancel PostEx.';
                if (!window.confirm(warn + `\n\n(${deliveryRisk.length} at-risk order(s))`)) {
                    return;
                }
            }

            let alsoCancelPostEx = false;
            if (status === orderStatusEnum.CANCELED && postExIds.length > 0) {
                alsoCancelPostEx = window.confirm(
                    (this.$t('message.bulk_also_cancel_postex')
                        || 'Also cancel PostEx for booked shipments?')
                    + `\n(${postExIds.length} PostEx shipment(s))`
                );
            }

            const skipped = this.selectedOrderIds.length - eligibleIds.length;
            const confirmMsg = skipped > 0
                ? `Apply to ${eligibleIds.length} eligible order(s)? ${skipped} selected order(s) will be skipped.`
                : null;

            const run = () => {
                this.bulkBusy = true;
                this.loading.isActive = true;
                axios.post('admin/online-order/bulk-change-status', {
                    ids: eligibleIds,
                    status: status,
                    reason: reason,
                }).then(async (res) => {
                    if (alsoCancelPostEx && postExIds.length) {
                        for (const id of postExIds) {
                            try {
                                await axios.put(`admin/online-order/${id}/postex/cancel`);
                            } catch (e) {
                                // continue; show aggregate below
                            }
                        }
                    }
                    this.handleBulkResult(res, 'Updated');
                }).catch((err) => {
                    alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
                }).finally(() => {
                    this.bulkBusy = false;
                    this.loading.isActive = false;
                });
            };

            if (confirmMsg) {
                if (window.confirm(confirmMsg)) {
                    run();
                }
                return;
            }
            appService.submitConfirmation().then(run).catch(() => {});
        },
        bulkSetPayment: function (paymentStatus) {
            if (!this.selectedOrderIds.length || !paymentStatus) {
                return;
            }
            const eligibleIds = this.selectedOrdersOnPage
                .filter((o) => (
                    paymentStatus === paymentStatusEnum.PAID
                        ? this.canMarkPaid(o)
                        : this.canMarkUnpaid(o)
                ))
                .map((o) => o.id);
            if (!eligibleIds.length) {
                alertService.error(
                    this.$t('message.bulk_payment_none_eligible')
                    || 'None of the selected orders need this payment change.'
                );
                return;
            }
            const skipped = this.selectedOrderIds.length - eligibleIds.length;
            const confirmMsg = skipped > 0
                ? `Update payment for ${eligibleIds.length} order(s)? ${skipped} will be skipped.`
                : null;
            const run = () => {
                this.bulkBusy = true;
                this.loading.isActive = true;
                axios.post('admin/online-order/bulk-change-payment-status', {
                    ids: eligibleIds,
                    payment_status: paymentStatus,
                }).then((res) => {
                    this.handleBulkResult(res, 'Payment updated');
                }).catch((err) => {
                    alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
                }).finally(() => {
                    this.bulkBusy = false;
                    this.loading.isActive = false;
                });
            };
            if (confirmMsg) {
                if (window.confirm(confirmMsg)) {
                    run();
                }
                return;
            }
            appService.submitConfirmation().then(run).catch(() => {});
        },
        bulkDeleteOrders: function () {
            if (!this.selectedOrderIds.length) {
                return;
            }
            appService.destroyConfirmation().then(() => {
                this.bulkBusy = true;
                this.loading.isActive = true;
                axios.post('admin/online-order/bulk-delete', {
                    ids: this.selectedOrderIds,
                }).then((res) => {
                    this.handleBulkResult(res, 'Deleted');
                }).catch((err) => {
                    alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
                }).finally(() => {
                    this.bulkBusy = false;
                    this.loading.isActive = false;
                });
            }).catch(() => {});
        },
        xls: function () {
            this.loading.isActive = true;
            this.$store.dispatch("onlineOrder/export", this.props.search).then((res) => {
                this.loading.isActive = false;
                const blob = new Blob([res.data], {
                    type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                });
                const link = document.createElement("a");
                link.href = URL.createObjectURL(blob);
                link.download = this.$t("menu.online_orders");
                link.click();
                URL.revokeObjectURL(link.href);
            }).catch((err) => {
                this.loading.isActive = false;
                alertService.error(err.response.data.message);
            });
        },
        destroy: function (id) {
            appService.destroyConfirmation().then((res) => {
                try {
                    this.loading.isActive = true;
                    this.$store.dispatch('onlineOrder/destroy', { id: id, search: this.props.search }).then((res) => {
                        this.loading.isActive = false;
                        this.selectedOrderIds = this.selectedOrderIds.filter((oid) => oid !== id);
                        alertService.successFlip(null, this.$t('menu.online_orders'));
                    }).catch((err) => {
                        this.loading.isActive = false;
                        alertService.error(err.response.data.message);
                    });
                } catch (e) {
                    this.loading.isActive = false;
                    alertService.error(e.response.data.message);
                }
            }).catch((err) => {
                this.loading.isActive = false;
            })
        }
    }
}
</script>

<style scoped>
.dp__main:has(.box) .dp__input {
    border-color: inherit;
}

@media print {
    .hidden-print {
        display: none !important;
    }
}

.db-table-action.print i {
    @apply text-primary bg-primary/10 hover:bg-primary/20;
}

.bulk-btn {
    @apply inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold text-white transition disabled:opacity-50 disabled:cursor-not-allowed;
}

.bulk-count {
    @apply inline-flex min-w-[1.15rem] items-center justify-center rounded-full bg-white/25 px-1.5 py-0.5 text-[10px] font-bold leading-none;
}

.order-menu-item {
    @apply flex w-full items-center gap-2 px-3 py-2.5 text-left text-xs font-semibold hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed;
}

.order-action-menu {
    position: fixed;
    z-index: 90;
    width: 13rem;
    max-height: min(70vh, 360px);
    overflow-y: auto;
    overscroll-behavior: contain;
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
    background: #fff;
    padding: 0.25rem 0;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
}

.order-has-note {
    box-shadow: inset 3px 0 0 #f59e0b;
}

.order-row-delivered,
.order-row-delivered > td {
    background-color: #ecfdf5 !important;
}

.order-row-canceled,
.order-row-canceled > td {
    background-color: #fee2e2 !important;
}

.order-card.order-row-delivered {
    border-color: #a7f3d0;
    background-color: #ecfdf5;
}

.order-card.order-row-canceled {
    border-color: #fecaca;
    background-color: #fee2e2;
}
</style>
