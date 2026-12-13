<template>
    <LoadingComponent :props="loading" />
    <div class="col-12">
        <div class="db-card p-4">
            <div class="flex flex-wrap gap-y-5 items-end justify-between">
                <div>
                    <div class="flex flex-wrap items-start gap-y-2 gap-x-6 mb-5">
                        <p class="text-2xl font-medium">{{ $t('label.order_id') }}:
                            <span class="text-heading">
                                #{{ order.order_serial_no }}
                            </span>
                        </p>
                        <div class="flex items-center gap-2 mt-1.5 flex-wrap">
                            <span
                                v-if="isWhatsappOrder"
                                class="inline-flex items-center gap-1 text-sm h-5 leading-5 px-2 rounded-3xl bg-[#25D366] text-white"
                                :title="$t('label.whatsapp_manual_hint') || 'This order was created manually from WhatsApp'"
                            >
                                <i class="fa-brands fa-whatsapp"></i>
                                {{ $t('label.whatsapp_manual') || 'WhatsApp manual' }}
                            </span>
                            <span
                                :class="'text-sm capitalize h-5 leading-5 px-2 rounded-3xl text-[#FB4E4E] bg-[#FFDADA]' + statusClass(order.payment_status)">
                                {{ order.payment_status_label || paymentStatusEnumArray[order.payment_status] }}
                            </span>
                            <span :class="'text-sm capitalize px-2 rounded-3xl ' + orderStatusClass(order.status)">
                                {{ orderStatusEnumArray[order.status] }}
                            </span>
                        </div>
                    </div>
                    <ul class="flex flex-col gap-2">
                        <li class="flex items-center gap-2">
                            <i class="lab lab-line-calendar lab-font-size-16"></i>
                            <span class="text-xs">{{ order.order_datetime }}</span>
                        </li>
                        <li class="text-xs">
                            {{ $t('label.payment_type') }}:
                            <span class="text-heading">
                                {{ paymentTypeLabel }}
                            </span>
                        </li>
                        <li class="text-xs">
                            {{ $t('label.order_type') }}:
                            <span class="text-heading">
                                {{ orderTypeEnumArray[order.order_type] }}
                            </span>
                        </li>
                        <li class="text-xs" v-if="isWhatsappOrder">
                            {{ $t('label.source') }}:
                            <span class="text-[#25D366] font-medium">
                                <i class="fa-brands fa-whatsapp"></i>
                                {{ $t('label.whatsapp_manual') || 'WhatsApp manual' }}
                            </span>
                        </li>
                        <li class="text-xs" v-if="customerDisplayName">
                            {{ $t('label.customer') }}:
                            <span class="text-heading">{{ customerDisplayName }}</span>
                        </li>
                        <li class="text-xs" v-if="customerPhoneDisplay">
                            {{ $t('label.phone') }}:
                            <a
                                v-if="customerWhatsappUrl"
                                :href="customerWhatsappUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-medium text-[#25D366] hover:underline"
                                :title="'Open WhatsApp chat'"
                            >
                                {{ customerPhoneDisplay }}
                            </a>
                            <span v-else class="text-heading">{{ customerPhoneDisplay }}</span>
                        </li>
                    </ul>
                </div>

                <div class="flex flex-wrap gap-3" v-if="order.status === enums.orderStatusEnum.PENDING">
                    <OnlineOrderReasonComponent />
                    <button type="button" @click="changeStatus(enums.orderStatusEnum.CONFIRMED)"
                        class="flex items-center justify-center text-white gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#2AC769]">
                        <i class="lab lab-fill-save"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.accept') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="openWhatsappMessages"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#25D366] text-white"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        <span class="text-sm capitalize text-white">WhatsApp</span>
                    </button>
                    <OnlineOrderReceiptComponent :order="order" :orderProducts="orderProducts" :orderUser="orderUser"
                        :orderAddress="orderAddress" />
                    <button
                        type="button"
                        :disabled="slipPrintLoading"
                        @click="printShippingSlip"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-gray-700"
                    >
                        <i class="lab lab-line-printer lab-font-size-16 text-white"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.print_shipping_slip') }}</span>
                    </button>
                </div>

                <!-- Delivered: no cancel / status change / Book PostEx -->
                <div class="flex flex-wrap gap-3" v-else-if="order.status === enums.orderStatusEnum.DELIVERED">
                    <button
                        type="button"
                        @click="openWhatsappMessages"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#25D366] text-white"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        <span class="text-sm capitalize text-white">WhatsApp</span>
                    </button>
                    <div class="relative">
                        <select v-model="payment_status" @change="changePaymentStatus($event)"
                            class="text-sm capitalize appearance-none pl-4 pr-10 h-[38px] rounded border border-primary bg-white text-primary">
                            <option v-for="paymentStatus in paymentStatusObject" :value="paymentStatus.value">
                                {{ paymentStatus.name }}
                            </option>
                        </select>
                        <i
                            class="lab lab-line-chevron-down lab-font-size-16 absolute top-1/2 right-3.5 -translate-y-1/2 text-primary"></i>
                    </div>
                    <OnlineOrderReceiptComponent :order="order" :orderProducts="orderProducts" :orderUser="orderUser"
                        :orderAddress="orderAddress" />
                    <button
                        type="button"
                        :disabled="slipPrintLoading"
                        @click="printShippingSlip"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-gray-700"
                    >
                        <i class="lab lab-line-printer lab-font-size-16 text-white"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.print_shipping_slip') }}</span>
                    </button>
                    <button
                        type="button"
                        :disabled="returnProcessLoading"
                        @click="processManualReturn"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-amber-600 text-white"
                    >
                        <i class="fa-solid fa-rotate-left"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.process_return') || 'Process return' }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap gap-3"
                    v-else-if="order.status !== enums.orderStatusEnum.REJECTED && order.status !== enums.orderStatusEnum.CANCELED">
                    <button
                        type="button"
                        @click="openWhatsappMessages"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#25D366] text-white"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        <span class="text-sm capitalize text-white">WhatsApp</span>
                    </button>
                    <div class="relative">
                        <select v-model="payment_status" @change="changePaymentStatus($event)"
                            class="text-sm capitalize appearance-none pl-4 pr-10 h-[38px] rounded border border-primary bg-white text-primary">
                            <option v-for="paymentStatus in paymentStatusObject" :value="paymentStatus.value">
                                {{ paymentStatus.name }}
                            </option>
                        </select>
                        <i
                            class="lab lab-line-chevron-down lab-font-size-16 absolute top-1/2 right-3.5 -translate-y-1/2 text-primary"></i>
                    </div>

                    <div class="relative" v-if="order.order_type === enums.orderTypeEnum.DELIVERY">
                        <select v-model="order_status" @change="orderStatus($event)"
                            class="text-sm capitalize appearance-none pl-4 pr-10 h-[38px] rounded border border-primary bg-white text-primary">
                            <option v-for="orderStatus in orderStatusObject" :value="orderStatus.value">
                                {{ orderStatus.name }}
                            </option>
                        </select>
                        <i
                            class="lab lab-line-chevron-down lab-font-size-16 absolute top-1/2 right-3.5 -translate-y-1/2 text-primary"></i>
                    </div>

                    <div class="relative" v-if="order.order_type === enums.orderTypeEnum.PICK_UP">
                        <select v-model="order_status" @change="orderStatus($event)"
                            class="text-sm capitalize appearance-none pl-4 pr-10 h-[38px] rounded border border-primary bg-white text-primary">
                            <option v-for="orderStatus in orderStatusPickupObject" :value="orderStatus.value">
                                {{ orderStatus.name }}
                            </option>
                        </select>
                        <i
                            class="lab lab-line-chevron-down lab-font-size-16 absolute top-1/2 right-3.5 -translate-y-1/2 text-primary"></i>
                    </div>

                    <button type="button" @click="openCancelModal"
                        class="flex items-center justify-center text-white gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#FB4E4E]">
                        <i class="lab lab-fill-close-circle"></i>
                        <span class="text-sm capitalize text-white">{{ $t('label.canceled') || 'Cancel' }}</span>
                    </button>

                    <OnlineOrderReceiptComponent :order="order" :orderProducts="orderProducts" :orderUser="orderUser"
                        :orderAddress="orderAddress" />
                    <button
                        type="button"
                        :disabled="slipPrintLoading"
                        @click="printShippingSlip"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-gray-700"
                    >
                        <i class="lab lab-line-printer lab-font-size-16 text-white"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.print_shipping_slip') }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap gap-3"
                    v-else-if="order.id && (order.status === enums.orderStatusEnum.REJECTED || order.status === enums.orderStatusEnum.CANCELED)">
                    <button
                        type="button"
                        @click="openWhatsappMessages"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-[#25D366] text-white"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        <span class="text-sm capitalize text-white">WhatsApp</span>
                    </button>
                    <button
                        v-if="order.postex_tracking_number && !isPostExAlreadyCancelled"
                        type="button"
                        :disabled="postexLoading"
                        @click="cancelPostEx"
                        class="flex items-center justify-center text-white gap-2 px-4 h-[38px] rounded shadow-db-card bg-rose-600"
                    >
                        <i class="fa-solid fa-truck"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.cancel_postex') || 'Cancel PostEx' }}</span>
                    </button>
                    <OnlineOrderReceiptComponent :order="order" :orderProducts="orderProducts" :orderUser="orderUser"
                        :orderAddress="orderAddress" />
                    <button
                        type="button"
                        :disabled="slipPrintLoading"
                        @click="printShippingSlip"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-gray-700"
                    >
                        <i class="lab lab-line-printer lab-font-size-16 text-white"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.print_shipping_slip') }}</span>
                    </button>
                    <button
                        v-if="order.status === enums.orderStatusEnum.REJECTED"
                        type="button"
                        :disabled="returnProcessLoading"
                        @click="processManualReturn"
                        class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-amber-600 text-white"
                    >
                        <i class="fa-solid fa-rotate-left"></i>
                        <span class="text-sm capitalize text-white">{{ $t('button.process_return') || 'Process return' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 sm:col-6">
        <div class="row">
            <div class="col-12">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">{{ $t('label.order_details') }}</h3>
                    </div>
                    <div class="db-card-body">
                        <div class="pl-3">
                            <div class="mb-3 pb-3 border-b last:mb-0 last:pb-0 last:border-b-0 border-gray-2"
                                v-if="orderProducts.length > 0" v-for="product in orderProducts" :key="product">
                                <div class="flex items-center gap-3 relative">
                                    <h3
                                        class="absolute top-5 ltr:-left-3 rtl:-right-3 text-sm w-[26px] h-[26px] leading-[26px] text-center rounded-full text-white bg-heading">
                                        {{ product.quantity }}</h3>
                                    <img class="w-16 h-16 rounded-lg flex-shrink-0" :src="product.product_image"
                                        alt="thumbnail">
                                    <div class="flex-auto overflow-hidden">
                                        <h4 :class="!product.variation_names ? 'mb-4' : ''"
                                            class="text-sm capitalize whitespace-nowrap overflow-hidden text-ellipsis">
                                            {{ product.product_name }}</h4>
                                        <p class="text-sm overflow-hidden">{{ product.variation_names }}</p>
                                        <div class="flex flex-wrap items-center justify-between gap-4">
                                            <div class="flex items-center gap-8">
                                                <span class="text-sm font-semibold">{{
                                                    product.subtotal_currency_price
                                                }}</span>
                                                <span
                                                    v-if="Number(product.discount) > 0"
                                                    class="text-xs font-medium text-emerald-600"
                                                >− {{ product.discount_label || product.discount_currency_price }}</span>
                                            </div>
                                        </div>
                                        <div v-if="canEditLineDiscount" class="mt-3 flex flex-wrap items-end gap-2">
                                            <div>
                                                <label class="block text-[10px] uppercase text-paragraph mb-1">Discount</label>
                                                <select
                                                    class="text-xs h-8 px-2 rounded border border-gray-2 bg-white"
                                                    :value="lineDiscountDraft(product).type"
                                                    @change="setLineDiscountDraft(product, 'type', Number($event.target.value))"
                                                >
                                                    <option :value="10">Percent %</option>
                                                    <option :value="5">Fixed amount</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-[10px] uppercase text-paragraph mb-1">Value</label>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    class="text-xs h-8 w-24 px-2 rounded border border-gray-2"
                                                    :value="lineDiscountDraft(product).value"
                                                    @input="setLineDiscountDraft(product, 'value', $event.target.value)"
                                                />
                                            </div>
                                            <button
                                                type="button"
                                                class="text-xs h-8 px-3 rounded bg-primary text-white"
                                                :disabled="discountBusyId === product.id"
                                                @click="applyLineDiscount(product)"
                                            >Apply</button>
                                            <button
                                                v-if="Number(product.discount) > 0"
                                                type="button"
                                                class="text-xs h-8 px-3 rounded border border-gray-2"
                                                :disabled="discountBusyId === product.id"
                                                @click="clearLineDiscount(product)"
                                            >Remove</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12" v-if="order.swich_payin">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">Payment attempt</h3>
                    </div>
                    <div class="db-card-body">
                        <ul class="flex flex-col gap-2 text-sm">
                            <li>Method: <span class="font-semibold text-heading">{{ order.swich_payin.method_label }}</span></li>
                            <li>Swich status: <span class="font-semibold text-heading capitalize">{{ order.swich_payin.status }}</span></li>
                            <li v-if="order.swich_payin.msisdn">Wallet: <span class="font-semibold text-heading">{{ order.swich_payin.msisdn }}</span></li>
                            <li v-if="order.swich_payin.consumer_number">PSID: <span class="font-semibold text-heading select-all">{{ order.swich_payin.consumer_number }}</span></li>
                            <li v-if="order.swich_payin.customer_transaction_id">Txn ID: <span class="font-semibold text-heading break-all">{{ order.swich_payin.customer_transaction_id }}</span></li>
                            <li v-if="order.swich_payin.swich_order_id">Swich order: <span class="font-semibold text-heading">{{ order.swich_payin.swich_order_id }}</span></li>
                            <li v-if="order.swich_payin.last_inquired_at">Last inquire: <span class="font-semibold text-heading">{{ order.swich_payin.last_inquired_at }}</span></li>
                            <li v-else-if="order.swich_payin.updated_at">Last update: <span class="font-semibold text-heading">{{ order.swich_payin.updated_at }}</span></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-12" v-if="order.reason && (order.status === enums.orderStatusEnum.REJECTED || order.status === enums.orderStatusEnum.CANCELED)">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">{{ $t('label.reason') }}</h3>
                    </div>
                    <div class="db-card-body">
                        <p>{{ order.reason }}</p>
                    </div>
                </div>
            </div>
            <div class="col-12" v-if="order.note">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">Order Note</h3>
                    </div>
                    <div class="db-card-body">
                        <p>{{ order.note }}</p>
                    </div>
                </div>
            </div>
            <div class="col-12" v-if="postexEnabled && order.order_type === enums.orderTypeEnum.DELIVERY">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">{{ $t('menu.postex_cod') }}</h3>
                    </div>
                    <div class="db-card-body space-y-3">
                        <div v-if="orderCanceledWithActivePostEx"
                            class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            <p class="font-semibold mb-1">
                                {{ $t('message.order_canceled_postex_active_title')
                                    || 'Order is canceled, but PostEx may still be active' }}
                            </p>
                            <p class="leading-relaxed mb-3">
                                {{ $t('message.order_canceled_postex_active_body')
                                    || 'Cancel PostEx as well if the parcel should not continue with the courier.' }}
                            </p>
                            <button type="button" :disabled="postexLoading" @click="cancelPostEx"
                                class="db-btn py-2 text-white bg-rose-600">
                                {{ $t('button.cancel_postex') }}
                            </button>
                        </div>
                        <div v-if="order.postex_tracking_number" class="text-sm space-y-1">
                            <p>
                                <span class="font-medium">{{ $t('label.postex_tracking') }}:</span>
                                {{ order.postex_tracking_number }}
                            </p>
                            <p v-if="order.postex_status">
                                <span class="font-medium">{{ $t('label.postex_shipment_status') }}:</span>
                                {{ order.postex_status }}
                            </p>
                            <p v-if="order.postex_booked_at">
                                <span class="font-medium">{{ $t('label.booked_at') }}:</span>
                                {{ order.postex_booked_at }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button v-if="canBookPostEx" type="button" :disabled="postexLoading"
                                @click="bookPostEx"
                                class="db-btn py-2 text-white bg-primary">
                                {{ $t('button.book_postex') }}
                            </button>
                            <button v-if="order.postex_tracking_number && !isPostExAlreadyCancelled" type="button" :disabled="postexLoading"
                                @click="trackPostEx"
                                class="db-btn py-2 text-white bg-gray-700">
                                {{ $t('button.track_postex') }}
                            </button>
                            <button v-if="order.postex_tracking_number && !isPostExAlreadyCancelled" type="button" :disabled="postexLoading"
                                @click="openPostExAirwayBill"
                                class="db-btn py-2 text-white bg-gray-600">
                                {{ $t('button.postex_airway_bill') }}
                            </button>
                            <button v-if="order.postex_tracking_number && !isPostExAlreadyCancelled" type="button" :disabled="postexLoading"
                                @click="fetchPostExPaymentStatus"
                                class="db-btn py-2 text-white bg-gray-500">
                                {{ $t('button.postex_payment_status') }}
                            </button>
                            <button v-if="canCancelPostEx" type="button"
                                :disabled="postexLoading"
                                @click="cancelPostEx"
                                class="db-btn py-2 text-white bg-[#FB4E4E]">
                                {{ $t('button.cancel_postex') }}
                            </button>
                            <button v-if="canClearPostExBooking" type="button"
                                :disabled="postexLoading"
                                @click="clearPostExBooking"
                                class="db-btn py-2 text-white bg-amber-600">
                                Clear local booking
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div class="col-12 sm:col-6">
        <div class="row">
            <div class="col-12">
                <div class="db-card p-1">
                    <ul class="flex flex-col gap-2 p-3 border-b border-dashed border-[#EFF0F6]">
                        <li class="flex items-center justify-between text-heading">
                            <span class="text-sm leading-6 capitalize">{{ $t('label.subtotal') }}</span>
                            <span class="text-sm leading-6 capitalize">{{ order.subtotal_currency_price }}</span>
                        </li>
                        <li class="flex items-center justify-between text-heading">
                            <span class="text-sm leading-6 capitalize">{{ $t('label.tax_fee') }}</span>
                            <span class="text-sm leading-6 capitalize">{{ order.tax_currency_price }}</span>
                        </li>
                        <li class="flex items-center justify-between text-heading">
                            <span class="text-sm leading-6 capitalize">{{ $t('label.discount') }}</span>
                            <span class="text-sm leading-6 capitalize">{{ order.discount_currency_price }}</span>
                        </li>
                        <li class="flex items-center justify-between text-heading">
                            <span class="text-sm leading-6 capitalize">{{ $t('label.shipping_charge') }}</span>
                            <span class="text-sm leading-6 capitalize font-semibold text-[#1AB759]">
                                {{ order.shipping_charge_currency_price }}
                            </span>
                        </li>
                    </ul>
                    <div class="flex items-center justify-between p-3">
                        <h4 class="text-sm leading-6 font-bold capitalize">{{ $t('label.total') }}</h4>
                        <h5 class="text-sm leading-6 font-bold capitalize">
                            {{ order.total_currency_price }}
                        </h5>
                    </div>
                </div>
            </div>
            <div
                class="col-12"
                v-if="order.order_type === enums.orderTypeEnum.DELIVERY && displayAddresses.length > 0"
                v-for="(entry, addrIdx) in displayAddresses"
                :key="'oa-' + addrIdx"
            >
                <div class="db-card">
                    <div class="db-card-header !items-center">
                        <h3 class="db-card-title">
                            {{ addressTitle(entry.kind) }}
                            <span
                                v-if="entry.kind === 'both'"
                                class="ml-2 text-[10px] font-semibold uppercase tracking-wide text-emerald-600"
                            >{{ $t('label.same_as_billing') }}</span>
                        </h3>
                        <button
                            v-if="entry.kind !== 'billing'"
                            type="button"
                            class="db-btn text-xs h-8 px-3 bg-primary text-white"
                            @click="openEditAddress(entry.address)"
                        >
                            <i class="lab lab-line-edit"></i>
                            <span>Edit address</span>
                        </button>
                    </div>
                    <div class="db-card-body">
                        <div class="flex items-center gap-3 mb-4">
                            <img class="w-8 rounded-full" alt="avatar" :src="orderUser.image">
                            <h4 class="font-semibold text-sm capitalize text-[#374151]">
                                {{ textShortener(entry.address.full_name, 20) }}
                            </h4>
                        </div>
                        <ul class="flex flex-col gap-3 py-4 border-t border-[#EFF0F6]">
                            <li v-if="entry.address.email" class="flex items-center gap-2.5">
                                <i class="lab lab-line-mail lab-font-size-14"></i>
                                <span class="text-xs">{{ entry.address.email }}</span>
                            </li>
                            <li class="flex items-center gap-2.5" v-if="entry.address.phone">
                                <i class="lab lab-line-call-calling lab-font-size-14"></i>
                                <a
                                    v-if="whatsappUrl(entry.address.country_code, entry.address.phone)"
                                    :href="whatsappUrl(entry.address.country_code, entry.address.phone)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-xs font-medium text-[#25D366] hover:underline"
                                    dir="ltr"
                                    :title="'Open WhatsApp chat'"
                                >{{ formatPhone(entry.address.country_code, entry.address.phone) }}</a>
                                <span v-else class="text-xs" dir="ltr">{{ formatPhone(entry.address.country_code, entry.address.phone) }}</span>
                            </li>

                            <li class="flex items-center gap-2.5">
                                <i class="lab lab-line-location lab-font-size-14"></i>
                                <span class="text-xs">
                                    <span v-if="entry.address.address">{{ entry.address.address }},</span>
                                    <span v-if="entry.address.city" class="font-semibold text-heading">{{ entry.address.city }},</span>
                                    <span v-else class="font-semibold text-amber-600">City missing,</span>
                                    <span v-if="entry.address.state">{{ entry.address.state }},</span>
                                    <span v-if="entry.address.country">{{ entry.address.country }},</span>
                                    <span v-if="entry.address.zip_code">{{ entry.address.zip_code }}</span>
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-12" v-if="order.order_type === enums.orderTypeEnum.PICK_UP">
                <div class="db-card">
                    <div class="db-card-header">
                        <h3 class="db-card-title">
                            {{ $t('label.pick_up_address') }}
                        </h3>
                    </div>

                    <div class="db-card-body">
                        <div class="flex items-center gap-3 mb-4">
                            <img class="w-8 rounded-full" alt="avatar" :src="orderUser.image">
                            <h4 class="font-semibold text-sm capitalize text-[#374151]">
                                {{ textShortener(orderUser.name, 20) }}
                            </h4>
                        </div>
                        <ul class="flex flex-col gap-3 py-4 border-t border-[#EFF0F6]">
                            <li v-if="orderUser.email" class="flex items-center gap-2.5">
                                <i class="lab lab-line-mail lab-font-size-14"></i>
                                <span class="text-xs">{{ orderUser.email }}</span>
                            </li>
                            <li v-if="orderUser.phone" class="flex items-center gap-2.5">
                                <i class="lab lab-line-call-calling lab-font-size-14"></i>
                                <a
                                    v-if="whatsappUrl(orderUser.country_code, orderUser.phone)"
                                    :href="whatsappUrl(orderUser.country_code, orderUser.phone)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-xs font-medium text-[#25D366] hover:underline"
                                    dir="ltr"
                                    :title="'Open WhatsApp chat'"
                                >{{ formatPhone(orderUser.country_code, orderUser.phone) }}</a>
                                <span v-else class="text-xs" dir="ltr">{{ formatPhone(orderUser.country_code, orderUser.phone) }}</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <i class="lab lab-line-location lab-font-size-14"></i>
                                <span class="text-xs">
                                    <span v-if="outletAddress.address">{{ outletAddress.address }},</span>
                                    <span v-if="outletAddress.city">{{ outletAddress.city }},</span>
                                    <span v-if="outletAddress.state">{{ outletAddress.state }},</span>
                                    <span v-if="outletAddress.country">{{ outletAddress.country }},</span>
                                    <span v-if="outletAddress.zip_code">{{ outletAddress.zip_code }}</span>
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <OnlineOrderShippingSlipPrintComponent ref="shippingSlipPrint" />
    <OnlineOrderCancelModal ref="cancelModal" @done="onCancelModalDone" />
    <OnlineOrderAddressEditModal
        ref="addressEditModal"
        @loading="loading.isActive = $event"
        @saved="onAddressSaved"
    />
    <OrderWhatsappMessagesModal ref="whatsappMessagesModal" />
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import appService from "../../../services/appService";
import paymentStatusEnum from "../../../enums/modules/paymentStatusEnum";
import addressTypeEnum from "../../../enums/modules/addressTypeEnum";
import orderStatusEnum from "../../../enums/modules/orderStatusEnum";
import orderTypeEnum from "../../../enums/modules/orderTypeEnum";
import paymentTypeEnum from "../../../enums/modules/paymentTypeEnum";
import sourceEnum from "../../../enums/modules/sourceEnum";
import alertService from "../../../services/alertService";
import axios from "axios";
import activityEnum from "../../../enums/modules/activityEnum";
import OnlineOrderReasonComponent from "./OnlineOrderReasonComponent";
import OnlineOrderReceiptComponent from "./OnlineOrderReceiptComponent";
import OnlineOrderShippingSlipPrintComponent from "./OnlineOrderShippingSlipPrintComponent.vue";
import OnlineOrderCancelModal from "./OnlineOrderCancelModal.vue";
import OnlineOrderAddressEditModal from "./OnlineOrderAddressEditModal.vue";
import OrderWhatsappMessagesModal from "../components/OrderWhatsappMessagesModal.vue";
import { addressKindTitleKey, getDisplayOrderAddresses } from "../../../utils/orderAddresses";

export default {
    name: "OnlineOrderShowComponent",
    components: {
        OnlineOrderReceiptComponent,
        OnlineOrderShippingSlipPrintComponent,
        OnlineOrderCancelModal,
        OnlineOrderAddressEditModal,
        OrderWhatsappMessagesModal,
        LoadingComponent,
        OnlineOrderReasonComponent
    },
    data() {
        return {
            loading: {
                isActive: false
            },
            slipPrintLoading: false,
            returnProcessLoading: false,
            postexLoading: false,
            postexEnabled: false,
            discountBusyId: null,
            discountDrafts: {},
            payment_status: null,
            delivery_boy: null,
            order_status: null,
            enums: {
                paymentStatusEnum: paymentStatusEnum,
                addressTypeEnum: addressTypeEnum,
                orderStatusEnum: orderStatusEnum,
                orderTypeEnum: orderTypeEnum
            }
        }
    },
    computed: {
        order: function () {
            return this.$store.getters['onlineOrder/show'];
        },
        orderProducts: function () {
            return this.$store.getters['onlineOrder/orderProducts'];
        },
        orderUser: function () {
            return this.$store.getters['onlineOrder/orderUser'];
        },
        orderAddress: function () {
            return this.$store.getters['onlineOrder/orderAddress'];
        },
        displayAddresses: function () {
            return getDisplayOrderAddresses(this.orderAddress, addressTypeEnum);
        },
        outletAddress: function () {
            return this.$store.getters['onlineOrder/outletAddress'];
        },

        paymentStatusEnumArray: function() {
            return {
                    [paymentStatusEnum.PAID]: this.$t("label.paid"),
                    [paymentStatusEnum.UNPAID]: this.$t("label.unpaid")
            }
        },
        paymentStatusObject: function() {
            return [
                    {
                        name: this.$t("label.paid"),
                        value: paymentStatusEnum.PAID
                    },
                    {
                        name: this.$t("label.unpaid"),
                        value: paymentStatusEnum.UNPAID,
                    },
            ]
        },
        orderStatusEnumArray: function() {
            return  {
                    [orderStatusEnum.PENDING]: this.$t("label.pending"),
                    [orderStatusEnum.CONFIRMED]: this.$t("label.confirmed"),
                    [orderStatusEnum.ON_THE_WAY]: this.$t("label.on_the_way"),
                    [orderStatusEnum.DELIVERED]: this.$t("label.delivered"),
                    [orderStatusEnum.CANCELED]: this.$t("label.canceled"),
                    [orderStatusEnum.REJECTED]: this.$t("label.rejected"),
                }
        },
        orderStatusObject: function(){
          return   [
                    {
                        name: this.$t("label.confirmed"),
                        value: orderStatusEnum.CONFIRMED,
                    },
                    {
                        name: this.$t("label.on_the_way"),
                        value: orderStatusEnum.ON_THE_WAY,
                    },
                    {
                        name: this.$t("label.delivered"),
                        value: orderStatusEnum.DELIVERED,
                    },
                ]
        },
        orderStatusPickupObject: function(){
            return [
                    {
                        name: this.$t("label.confirmed"),
                        value: orderStatusEnum.CONFIRMED,
                    },
                    {
                        name: this.$t("label.delivered"),
                        value: orderStatusEnum.DELIVERED,
                    },
                ]
        },
        orderTypeEnumArray: function () {
            return {
                    [orderTypeEnum.DELIVERY]: this.$t("label.delivery"),
                    [orderTypeEnum.PICK_UP]: this.$t("label.pick_up")
                }
        },
        isWhatsappOrder: function () {
            return Number(this.order?.source) === sourceEnum.WHATSAPP;
        },
        isPostExAlreadyCancelled: function () {
            const s = String(this.order?.postex_status || "").toLowerCase();
            return s.includes("cancel");
        },
        isOrderTerminal: function () {
            const status = Number(this.order?.status);
            return status === orderStatusEnum.DELIVERED
                || status === orderStatusEnum.CANCELED
                || status === orderStatusEnum.REJECTED;
        },
        canBookPostEx: function () {
            if (this.isOrderTerminal) {
                return false;
            }
            return !this.order?.postex_tracking_number || this.isPostExAlreadyCancelled;
        },
        canCancelPostEx: function () {
            // Delivered parcels should not be cancelled on PostEx from admin.
            return !!this.order?.postex_tracking_number
                && !this.isPostExAlreadyCancelled
                && Number(this.order?.status) !== orderStatusEnum.DELIVERED;
        },
        canClearPostExBooking: function () {
            return !!this.order?.postex_tracking_number
                && Number(this.order?.status) !== orderStatusEnum.DELIVERED;
        },
        orderCanceledWithActivePostEx: function () {
            const canceled = this.order?.status === orderStatusEnum.CANCELED
                || this.order?.status === orderStatusEnum.REJECTED;
            return canceled && !!this.order?.postex_tracking_number && !this.isPostExAlreadyCancelled;
        },
        shippingAddress: function () {
            const list = Array.isArray(this.orderAddress) ? this.orderAddress : [];
            return list.find((a) => Number(a.address_type) === Number(addressTypeEnum.SHIPPING))
                || list[0]
                || null;
        },
        customerDisplayName: function () {
            return this.shippingAddress?.full_name || this.orderUser?.name || '';
        },
        customerPhoneDisplay: function () {
            if (this.shippingAddress?.phone) {
                return this.formatPhone(this.shippingAddress.country_code, this.shippingAddress.phone);
            }
            return this.formatPhone(this.orderUser?.country_code, this.orderUser?.phone);
        },
        canEditLineDiscount: function () {
            const status = Number(this.order?.status);
            return !!this.order?.id
                && status !== orderStatusEnum.CANCELED
                && status !== orderStatusEnum.REJECTED;
        },
        customerWhatsappUrl: function () {
            if (this.shippingAddress?.phone) {
                return appService.whatsappUrl(this.shippingAddress.country_code, this.shippingAddress.phone);
            }
            return appService.whatsappUrl(this.orderUser?.country_code, this.orderUser?.phone);
        },
        paymentTypeLabel: function () {
            const order = this.order || {};
            if (order.is_cod || Number(order.payment_method) === paymentTypeEnum.CASH_ON_DELIVERY) {
                return this.$t('label.cash_on_delivery');
            }
            return order.payment_method_name
                || order.swich_payin?.method_label
                || '';
        },
    },
    mounted() {
        this.loading.isActive = true;
        this.$store.dispatch('onlineOrder/show', this.$route.params.id).then(res => {
            this.payment_status = res.data.data.payment_status;
            this.order_status = res.data.data.status;
            this.loading.isActive = false;
        }).catch((error) => {
            this.loading.isActive = false;
        });
        this.$store.dispatch('postex/lists').then((res) => {
            this.postexEnabled = Number(res.data.data.postex_status) === activityEnum.ENABLE
                && Boolean(res.data.data.postex_api_token);
        }).catch(() => {
            this.postexEnabled = false;
        });
    },
    methods: {
        addressTitle: function (kind) {
            return this.$t(addressKindTitleKey(kind));
        },
        openEditAddress: function (address) {
            if (!this.order?.id) {
                return;
            }
            this.$refs.addressEditModal?.open(this.order.id, address || {});
        },
        openWhatsappMessages: function () {
            if (!this.order?.id) {
                return;
            }
            this.$refs.whatsappMessagesModal?.open(this.order);
        },
        onAddressSaved: function () {
            if (this.order?.postex_tracking_number && !this.isPostExAlreadyCancelled) {
                alertService.info(
                    "Address saved. Cancel PostEx and book again so the airway bill picks up the new city."
                );
            }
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
        formatPhone(countryCode, phone) {
            return appService.formatPhone(countryCode, phone);
        },
        whatsappUrl(countryCode, phone) {
            return appService.whatsappUrl(countryCode, phone);
        },
        lineDiscountDraft(product) {
            const id = product?.id;
            if (id && this.discountDrafts[id]) {
                return this.discountDrafts[id];
            }
            return {
                type: Number(product?.admin_discount_type) || 10,
                value: product?.admin_discount_value || '',
            };
        },
        setLineDiscountDraft(product, key, value) {
            const current = this.lineDiscountDraft(product);
            this.discountDrafts = {
                ...this.discountDrafts,
                [product.id]: {
                    ...current,
                    [key]: value,
                },
            };
        },
        applyLineDiscount(product) {
            if (!this.order?.id || !product?.id) {
                return;
            }
            const draft = this.lineDiscountDraft(product);
            this.discountBusyId = product.id;
            this.loading.isActive = true;
            this.$store.dispatch('onlineOrder/applyLineDiscount', {
                orderId: this.order.id,
                stockId: product.id,
                discount_type: Number(draft.type) || 10,
                discount_value: draft.value === '' ? 0 : Number(draft.value),
            }).then(() => {
                alertService.successFlip(1, this.$t('label.discount'));
            }).catch((err) => {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            }).finally(() => {
                this.discountBusyId = null;
                this.loading.isActive = false;
            });
        },
        clearLineDiscount(product) {
            if (!this.order?.id || !product?.id) {
                return;
            }
            this.discountBusyId = product.id;
            this.loading.isActive = true;
            this.$store.dispatch('onlineOrder/applyLineDiscount', {
                orderId: this.order.id,
                stockId: product.id,
                discount_type: 0,
                discount_value: 0,
            }).then(() => {
                this.discountDrafts = {
                    ...this.discountDrafts,
                    [product.id]: { type: 10, value: '' },
                };
                alertService.successFlip(1, this.$t('label.discount'));
            }).catch((err) => {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            }).finally(() => {
                this.discountBusyId = null;
                this.loading.isActive = false;
            });
        },
        printShippingSlip: async function () {
            if (!this.order?.id) {
                return;
            }
            this.slipPrintLoading = true;
            this.loading.isActive = true;
            try {
                await this.$refs.shippingSlipPrint.printOrders([this.order.id]);
            } catch (err) {
                alertService.error(err?.response?.data?.message || err?.message || this.$t('message.something_wrong'));
            } finally {
                this.slipPrintLoading = false;
                this.loading.isActive = false;
            }
        },
        openCancelModal: function () {
            this.$refs.cancelModal?.open(this.order);
        },
        onCancelModalDone: function () {
            this.loading.isActive = true;
            this.$store.dispatch("onlineOrder/show", this.$route.params.id)
                .then((res) => {
                    this.order_status = res.data.data.status;
                    this.payment_status = res.data.data.payment_status;
                })
                .finally(() => {
                    this.loading.isActive = false;
                });
        },
        changeStatus: function (status) {
            appService.acceptOrder().then((res) => {
                try {
                    this.loading.isActive = true;
                    this.$store.dispatch("onlineOrder/changeStatus", {
                        id: this.$route.params.id,
                        status: status,
                    }).then((res) => {
                        this.order_status = res.data.data.status;
                        this.loading.isActive = false;
                        alertService.successFlip(
                            1,
                            this.$t("label.status")
                        );
                    }).catch((err) => {
                        this.loading.isActive = false;
                        alertService.error(err.response.data.message);
                    });
                } catch (err) {
                    this.loading.isActive = false;
                    alertService.error(err.response.data.message);
                }
            }).catch((err) => {
                this.loading.isActive = false;
            });
        },
        processManualReturn: async function () {
            if (!this.order?.id) return;
            const ok = window.confirm(
                this.$t('message.confirm_process_return')
                || 'Process return for this order? Stock will be restored and (non-COD) wallet credited if enabled.'
            );
            if (!ok) return;
            this.returnProcessLoading = true;
            this.loading.isActive = true;
            try {
                await axios.post(`admin/return-and-refund/process-order/${this.order.id}`, {
                    note: 'Admin manual return from order page',
                });
                alertService.success(
                    this.$t('message.return_processed')
                    || 'Return processed: stock restored / wallet updated.'
                );
                await this.$store.dispatch('onlineOrder/show', this.$route.params.id);
            } catch (err) {
                alertService.error(err?.response?.data?.message || err?.message || 'Return failed');
            } finally {
                this.returnProcessLoading = false;
                this.loading.isActive = false;
            }
        },
        changePaymentStatus: function (e) {
            try {
                this.loading.isActive = true;
                this.$store.dispatch("onlineOrder/changePaymentStatus", {
                    id: this.$route.params.id,
                    payment_status: e.target.value,
                }).then((res) => {
                    this.loading.isActive = false;
                    alertService.successFlip(
                        1,
                        this.$t("label.status")
                    );
                }).catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err.response.data.message);
                });
            } catch (err) {
                this.loading.isActive = false;
                alertService.error(err.response.data.message);
            }
        },
        orderStatus: function (e) {
            try {
                this.loading.isActive = true;
                this.$store.dispatch("onlineOrder/changeStatus", {
                    id: this.$route.params.id,
                    status: e.target.value,
                }).then((res) => {
                    this.loading.isActive = false;
                    alertService.successFlip(
                        1,
                        this.$t("label.status")
                    );
                }).catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err.response.data.message);
                });
            } catch (err) {
                this.loading.isActive = false;
                alertService.error(err.response.data.message);
            }
        },
        bookPostEx: function () {
            this.postexLoading = true;
            axios.post(`admin/online-order/${this.$route.params.id}/postex/create`)
                .then((res) => {
                    this.$store.commit('onlineOrder/show', res.data.data);
                    alertService.success(res.data?.message || this.$t('message.postex_booked'));
                })
                .catch((err) => {
                    const networkFail = !err?.response && (err?.code === 'ERR_NETWORK' || /HTTP2|Network Error|protocol/i.test(String(err?.message || '')));
                    alertService.error(
                        err?.response?.data?.message
                        || (networkFail ? 'Connection dropped while booking PostEx. Refresh the order — if no tracking number, try again.' : null)
                        || err?.message
                        || this.$t('message.something_wrong')
                    );
                })
                .finally(() => { this.postexLoading = false; });
        },
        trackPostEx: function () {
            this.postexLoading = true;
            axios.get(`admin/online-order/${this.$route.params.id}/postex/track`)
                .then((res) => {
                    const status = res.data?.data?.transactionStatus;
                    alertService.success(status || 'OK');
                })
                .catch((err) => alertService.error(err.response?.data?.message || err))
                .finally(() => { this.postexLoading = false; });
        },
        cancelPostEx: function () {
            if (!window.confirm(this.$t('button.cancel_postex') + '?')) {
                return;
            }
            this.postexLoading = true;
            axios.put(`admin/online-order/${this.$route.params.id}/postex/cancel`)
                .then(() => {
                    return this.$store.dispatch('onlineOrder/show', this.$route.params.id);
                })
                .then(() => alertService.success('OK'))
                .catch((err) => {
                    const networkFail = !err?.response && (err?.code === 'ERR_NETWORK' || /HTTP2|Network Error|protocol/i.test(String(err?.message || '')));
                    alertService.error(
                        networkFail
                            ? 'PostEx cancel API failed (already cancelled on PostEx?). Use “Clear local booking”, then Book again.'
                            : (err.response?.data?.message || err)
                    );
                })
                .finally(() => { this.postexLoading = false; });
        },
        clearPostExBooking: function () {
            if (!window.confirm('Clear PostEx tracking from this shop order only? (No call to PostEx — use if you already cancelled there.)')) {
                return;
            }
            this.postexLoading = true;
            axios.post(`admin/online-order/${this.$route.params.id}/postex/clear-booking`)
                .then((res) => {
                    this.$store.commit('onlineOrder/show', res.data.data);
                    alertService.success(res.data?.message || 'Local booking cleared');
                })
                .catch((err) => alertService.error(err.response?.data?.message || err))
                .finally(() => { this.postexLoading = false; });
        },
        openPostExAirwayBill: async function () {
            this.postexLoading = true;
            try {
                const res = await axios.get(
                    `admin/online-order/${this.$route.params.id}/postex/airway-bill`,
                    { responseType: 'blob', timeout: 45000 }
                );
                const contentType = String(res.headers?.['content-type'] || '');
                if (contentType.includes('application/json')) {
                    const text = await res.data.text();
                    const json = JSON.parse(text);
                    throw new Error(json.message || 'Unable to open airway bill.');
                }
                const { openPostExPdfWithLabelSettings } = await import("../../../services/labelPrintSettings");
                await openPostExPdfWithLabelSettings(
                    new Blob([res.data], { type: "application/pdf" }),
                    `postex-airway-bill-${this.order?.order_serial_no || "order"}.pdf`,
                    { trackingCount: 1 }
                );
            } catch (err) {
                let message = 'Unable to open airway bill.';
                if (err?.response?.status === 504) {
                    message = 'Server timed out fetching the airway bill. Wait a minute after booking, then retry.';
                } else if (err?.response?.data instanceof Blob) {
                    try {
                        const text = await err.response.data.text();
                        const json = JSON.parse(text);
                        message = json.message || message;
                    } catch (_) {
                        message = err?.message || message;
                    }
                } else {
                    message = err?.response?.data?.message || err?.message || message;
                }
                alertService.error(message);
            } finally {
                this.postexLoading = false;
            }
        },
        fetchPostExPaymentStatus: function () {
            this.postexLoading = true;
            axios.get(`admin/online-order/${this.$route.params.id}/postex/payment-status`)
                .then((res) => {
                    const settled = res.data?.data?.settle;
                    alertService.info(settled ? 'Settled' : 'Not settled yet');
                })
                .catch((err) => alertService.error(err.response?.data?.message || err))
                .finally(() => { this.postexLoading = false; });
        },
    }

}
</script>