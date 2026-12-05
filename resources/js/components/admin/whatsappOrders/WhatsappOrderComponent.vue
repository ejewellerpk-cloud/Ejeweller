<template>
    <LoadingComponent :props="loading" />
    <PoscustomerComponent store-module="whatsappOrder" v-on:onCustomverCreate="onCustomverCreate" />
    <ReceiptComponent :order="order" />

    <div class="row">
        <div class="col-12 pb-20 xl:pb-6">
        <div class="db-card mb-6">
            <div class="db-card-header flex-wrap gap-3">
                <div>
                    <h3 class="db-card-title flex items-center gap-2">
                        <i class="fa-brands fa-whatsapp text-[#25D366]"></i>
                        {{ $t('menu.whatsapp_order') }}
                    </h3>
                    <p class="text-xs text-gray-500 mt-1">
                        Create a delivery order from WhatsApp chat — customer, products, shipping, then choose payment.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <router-link
                        v-if="cameFromOnlineOrders"
                        :to="{ name: 'admin.order.list' }"
                        class="db-btn-outline py-1.5 text-sm"
                    >
                        <i class="lab lab-line-arrow-left"></i>
                        <span>{{ $t('menu.online_orders') }}</span>
                    </router-link>
                    <router-link :to="{ name: 'admin.whatsapp.orders.list' }" class="db-btn-outline py-1.5 text-sm">
                        <i class="lab lab-line-bag"></i>
                        <span>{{ $t('menu.whatsapp_orders') }}</span>
                    </router-link>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap -m-3">
            <div class="w-full p-3 xl:w-8/12 min-w-0">
                <div class="db-card mb-6">
                    <div class="db-card-header">
                        <h3 class="db-card-title">{{ $t('label.customer') }} & {{ $t('label.shipping_address') }}</h3>
                    </div>
                    <div class="db-card-body">
                        <div class="form-row">
                            <div class="form-col-12">
                                <label class="db-field-title required">{{ $t('label.customer') }}</label>
                                <div class="flex flex-col gap-2 sm:flex-row min-w-0">
                                    <vue-select v-model="checkoutProps.form.customer_id" class="db-field-control flex-1 min-w-0 f-b-custom-select"
                                        :options="customers" label-by="name" value-by="id" :closeOnSelect="true"
                                        :searchable="true" :clearOnClose="true" :placeholder="$t('label.select_customer')"
                                        :search-placeholder="$t('label.search_customer')"
                                        @update:modelValue="fillShippingFromCustomer" />
                                    <button type="button" class="db-btn h-[38px] w-full sm:w-auto flex-shrink-0 bg-primary text-white"
                                        @click="addCustomer">
                                        <i class="lab lab-add-circle-line"></i>
                                        <span>{{ $t('button.add') }}</span>
                                    </button>
                                </div>
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title required">{{ $t('label.full_name') }}</label>
                                <input v-model="shippingForm.shipping_full_name" type="text" class="db-field-control" />
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title required">{{ $t('label.phone') }}</label>
                                <div class="db-field-control flex items-center">
                                    <span class="pl-2 text-sm text-slate-500 shrink-0" dir="ltr">{{ shippingForm.shipping_country_code || '+92' }}</span>
                                    <input
                                        v-model="shippingForm.shipping_phone"
                                        type="text"
                                        class="pl-2 text-sm w-full h-full"
                                        dir="ltr"
                                        inputmode="numeric"
                                        maxlength="10"
                                        placeholder="3XXXXXXXXX"
                                        @keypress="phoneNumber($event)"
                                        @input="onShippingPhoneInput"
                                    />
                                </div>
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title">{{ $t('label.email') }}</label>
                                <input v-model="shippingForm.shipping_email" type="email" class="db-field-control" />
                            </div>
                            <div class="form-col-12">
                                <label class="db-field-title required">{{ $t('label.address') }}</label>
                                <textarea v-model="shippingForm.shipping_address" rows="2" class="db-field-control"></textarea>
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title required">{{ $t('label.country') }}</label>
                                <vue-select
                                    class="db-field-control f-b-custom-select"
                                    v-model="shippingForm.shipping_country"
                                    :options="countries"
                                    label-by="name"
                                    value-by="name"
                                    :closeOnSelect="true"
                                    :searchable="true"
                                    :clearOnClose="true"
                                    placeholder="--"
                                    search-placeholder="--"
                                    @update:modelValue="onCountryChange"
                                />
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title required">{{ $t('label.state') }}</label>
                                <vue-select
                                    class="db-field-control f-b-custom-select"
                                    v-model="shippingForm.shipping_state"
                                    :options="states"
                                    label-by="name"
                                    value-by="name"
                                    :closeOnSelect="true"
                                    :searchable="true"
                                    :clearOnClose="true"
                                    placeholder="--"
                                    search-placeholder="--"
                                    @update:modelValue="onStateChange"
                                />
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title required">{{ $t('label.city') }}</label>
                                <vue-select
                                    class="db-field-control f-b-custom-select"
                                    v-model="shippingForm.shipping_city"
                                    :options="cities"
                                    label-by="name"
                                    value-by="name"
                                    :closeOnSelect="true"
                                    :searchable="true"
                                    :clearOnClose="true"
                                    placeholder="--"
                                    search-placeholder="--"
                                />
                            </div>
                            <div class="w-full sm:w-1/2 px-1 py-2">
                                <label class="db-field-title">{{ $t('label.zip_code') }}</label>
                                <input v-model="shippingForm.shipping_zip_code" type="text" class="db-field-control" />
                            </div>
                            <div class="form-col-12">
                                <label class="db-field-title">{{ $t('label.note') }}</label>
                                <textarea v-model="shippingForm.note" rows="2" class="db-field-control"
                                    :placeholder="$t('label.note')"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <WhatsappOrderProductCatalog :products="products" :categories="categories" :brands="brands"
                    :name="props.search.name" :category-id="checkoutProps.form.category" :brand-id="checkoutProps.form.brand"
                    @search="search" @reset="reset" @setCategory="setCategory" @setBrand="setBrand"
                    @update:name="props.search.name = $event" />

                <WhatsappOrderLineItemsTable :carts="carts" :setting="setting" @increment="quantityIncrement"
                    @decrement="quantityDecrement" @quantityUp="quantityUp" @remove="removeProduct"
                    @onlyNumber="onlyNumber" />
            </div>

            <div class="w-full p-3 xl:w-4/12 min-w-0">
                <div class="w-full xl:sticky xl:top-24">
                    <div class="db-card w-full overflow-hidden">
                        <div class="db-card-header !items-start sm:!items-center">
                            <h3 class="db-card-title">{{ $t('label.order_summary') }}</h3>
                        </div>
                        <div class="db-card-body !p-4 sm:!p-5 space-y-4">
                            <div v-if="carts.length > 0" class="w-full min-w-0">
                                <label class="db-field-title">{{ $t('label.discount') }}</label>
                                <div class="flex w-full min-w-0 flex-col gap-2 sm:h-[38px] sm:flex-row sm:gap-0">
                                    <div class="db-field-down-arrow w-full sm:w-auto sm:flex-shrink-0">
                                        <select v-model="discountType"
                                            class="h-10 w-full cursor-pointer appearance-none rounded-md border border-[#EFF0F6] bg-white ltr:pl-3 rtl:pr-3 text-sm sm:h-full sm:w-[108px] sm:rounded-none ltr:sm:rounded-tl ltr:sm:rounded-bl rtl:sm:rounded-tr rtl:sm:rounded-br">
                                            <option :value="discountTypeEnum.PERCENTAGE">{{ $t('label.percentage') }}</option>
                                            <option :value="discountTypeEnum.FIXED">{{ $t('label.fixed') }}</option>
                                        </select>
                                    </div>
                                    <input v-model="discount" type="text"
                                        class="h-10 w-full min-w-0 flex-1 rounded-md border border-[#EFF0F6] px-3 text-sm sm:h-full sm:rounded-none sm:border-x-0 sm:border-y"
                                        :placeholder="$t('label.add_discount')" @keypress="floatNumber($event)" />
                                    <button type="button"
                                        class="h-10 w-full flex-shrink-0 rounded-md bg-primary text-sm text-white sm:h-full sm:w-16 sm:rounded-none ltr:sm:rounded-tr ltr:sm:rounded-br rtl:sm:rounded-tl rtl:sm:rounded-bl"
                                        @click.prevent="applyDiscount">
                                        {{ $t('button.apply') }}
                                    </button>
                                </div>
                                <p v-if="discountErrorMessage" class="db-field-alert mt-1">{{ discountErrorMessage }}</p>
                            </div>

                            <div class="w-full min-w-0">
                                <label class="db-field-title">{{ $t('label.shipping_charge') }}</label>
                                <input v-model="shippingForm.shipping_charge" type="text" class="db-field-control w-full"
                                    @keypress="floatNumber($event)" />
                            </div>

                            <div class="w-full min-w-0">
                                <label class="db-field-title required">{{ $t('label.payment_type') || 'Payment' }}</label>
                                <div class="wa-pay-grid">
                                    <button
                                        type="button"
                                        class="wa-pay-card"
                                        :class="{ 'is-active': paymentMode === 'cod' }"
                                        @click="selectPaymentMode('cod')"
                                    >
                                        <i class="fa-solid fa-truck"></i>
                                        <strong>Cash on Delivery</strong>
                                        <span>Collect on delivery</span>
                                    </button>
                                    <button
                                        type="button"
                                        class="wa-pay-card"
                                        :class="{ 'is-active': paymentMode === 'online' }"
                                        @click="selectPaymentMode('online')"
                                    >
                                        <i class="fa-solid fa-globe"></i>
                                        <strong>Online Payment</strong>
                                        <span>Link / gateway unpaid</span>
                                    </button>
                                    <button
                                        type="button"
                                        class="wa-pay-card"
                                        :class="{ 'is-active': paymentMode === 'advance' }"
                                        @click="selectPaymentMode('advance')"
                                    >
                                        <i class="fa-solid fa-money-bill-transfer"></i>
                                        <strong>Advance Paid</strong>
                                        <span>Already received</span>
                                    </button>
                                </div>

                                <div v-if="paymentMode === 'online'" class="mt-3 space-y-2">
                                    <p class="text-xs text-slate-500">Select online gateway for this order:</p>
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            v-for="gw in onlineGateways"
                                            :key="'wa-gw-' + gw.id"
                                            type="button"
                                            class="wa-pay-chip"
                                            :class="{ 'is-active': selectedGatewayId === gw.id }"
                                            @click="selectedGatewayId = gw.id"
                                        >
                                            {{ gw.name }}
                                        </button>
                                    </div>
                                    <p v-if="!onlineGateways.length" class="text-xs text-amber-600">
                                        No online gateways enabled. Enable one in Settings → Payment Gateway.
                                    </p>
                                </div>

                                <div v-if="paymentMode === 'advance'" class="mt-3 space-y-2">
                                    <label class="db-field-title">How was advance paid?</label>
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            v-for="opt in advanceChannels"
                                            :key="opt"
                                            type="button"
                                            class="wa-pay-chip"
                                            :class="{ 'is-active': advanceChannel === opt }"
                                            @click="advanceChannel = opt"
                                        >
                                            {{ opt }}
                                        </button>
                                    </div>
                                    <input
                                        v-model="paymentNote"
                                        type="text"
                                        class="db-field-control w-full"
                                        placeholder="Txn ID / reference (optional)"
                                    />
                                    <p class="text-xs text-emerald-700">Order will be marked as Paid.</p>
                                </div>
                            </div>

                            <ul class="w-full space-y-2.5 border-y border-[#EFF0F6] py-4">
                                <li class="flex items-start justify-between gap-3 text-sm">
                                    <span class="text-slate-500 shrink-0">{{ $t('label.sub_total') }}</span>
                                    <span class="font-medium text-right break-all">{{ currencyFormat(subtotal) }}</span>
                                </li>
                                <li class="flex items-start justify-between gap-3 text-sm">
                                    <span class="text-slate-500 shrink-0">{{ $t('label.tax') }}</span>
                                    <span class="font-medium text-right break-all">{{ currencyFormat(totalTax) }}</span>
                                </li>
                                <li class="flex items-start justify-between gap-3 text-sm">
                                    <span class="text-slate-500 shrink-0">{{ $t('label.discount') }}</span>
                                    <span class="font-medium text-right break-all text-[#FB4E4E]">- {{ currencyFormat(posDiscount) }}</span>
                                </li>
                                <li class="flex items-start justify-between gap-3 text-sm">
                                    <span class="text-slate-500 shrink-0">{{ $t('label.shipping_charge') }}</span>
                                    <span class="font-medium text-right break-all">{{ currencyFormat(shippingChargeAmount) }}</span>
                                </li>
                                <li class="flex items-start justify-between gap-3 border-t border-[#EFF0F6] pt-3 text-base font-semibold">
                                    <span class="shrink-0">{{ $t('label.total') }}</span>
                                    <span class="text-right break-all text-primary">{{ currencyFormat(orderGrandTotal) }}</span>
                                </li>
                            </ul>

                            <div class="flex w-full flex-col gap-2">
                                <button type="button" class="db-btn w-full justify-center bg-[#FB4E4E] text-white"
                                    :disabled="carts.length === 0" @click.prevent="resetCart">
                                    <i class="lab lab-line-reset"></i>
                                    <span>{{ $t('button.cancel') }}</span>
                                </button>
                                <button type="button" class="db-btn w-full justify-center bg-primary text-white"
                                    :disabled="carts.length === 0" @click.prevent="placeOrder">
                                    <i class="lab lab-fill-bag"></i>
                                    <span>{{ $t('button.order') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </div>

    <div v-if="carts.length > 0"
        class="fixed bottom-0 left-0 right-0 z-40 flex items-center gap-3 border-t bg-white p-3 shadow-lg xl:hidden">
        <div class="min-w-0 flex-1">
            <p class="truncate text-xs text-gray-500">{{ totalProducts() }} {{ $t('label.products') }}</p>
            <p class="text-base font-bold">{{ currencyFormat(orderGrandTotal) }}</p>
        </div>
        <button type="button" class="db-btn flex-shrink-0 bg-primary px-5 text-white" @click.prevent="placeOrder">
            {{ $t('button.order') }}
        </button>
    </div>

    <div
        v-if="lastCreatedOrderId"
        class="fixed bottom-4 right-4 z-50 max-w-sm rounded-xl border border-emerald-200 bg-white p-4 shadow-xl"
    >
        <p class="text-sm font-semibold text-emerald-700 mb-2">WhatsApp order created</p>
        <div class="flex flex-wrap gap-2">
            <router-link
                :to="{ name: 'admin.order.show', params: { id: lastCreatedOrderId } }"
                class="db-btn py-1.5 text-sm text-white bg-primary"
            >
                View in Online Orders
            </router-link>
            <button type="button" class="db-btn-outline py-1.5 text-sm" @click="lastCreatedOrderId = null">
                Dismiss
            </button>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import WhatsappOrderProductCatalog from "./WhatsappOrderProductCatalog";
import WhatsappOrderLineItemsTable from "./WhatsappOrderLineItemsTable";
import sourceEnum from "../../../enums/modules/sourceEnum";
import orderTypeEnum from "../../../enums/modules/orderTypeEnum";
import statusEnum from "../../../enums/modules/statusEnum";
import paymentTypeEnum from "../../../enums/modules/paymentTypeEnum";
import paymentStatusEnum from "../../../enums/modules/paymentStatusEnum";
import roleEnum from "../../../enums/modules/roleEnum";
import appService from "../../../services/appService";
import discountTypeEnum from "../../../enums/modules/discountTypeEnum";
import alertService from "../../../services/alertService";
import activityEnum from "../../../enums/modules/activityEnum";
import ReceiptComponent from "../pos/ReceiptComponent";
import PoscustomerComponent from "../pos/PosCustomerComponent";

export default {
    name: "WhatsappOrderComponent",
    components: {
        ReceiptComponent,
        LoadingComponent,
        PoscustomerComponent,
        WhatsappOrderProductCatalog,
        WhatsappOrderLineItemsTable,
    },
    data() {
        return {
            loading: { isActive: false },
            order: {},
            discount: null,
            checkoutProps: {
                form: {
                    customer_id: null,
                    category: null,
                    brand: null,
                    discount: 0,
                },
            },
            shippingForm: {
                shipping_full_name: "",
                shipping_phone: "",
                shipping_email: "",
                shipping_country_code: "",
                shipping_address: "",
                shipping_city: null,
                shipping_state: null,
                shipping_country: null,
                shipping_zip_code: "",
                shipping_charge: "",
                note: "",
            },
            states: [],
            cities: [],
            props: {
                search: {
                    paginate: 0,
                    order_column: "id",
                    order_type: "asc",
                    name: "",
                    product_category_id: "",
                    product_brand_id: "",
                    status: statusEnum.ACTIVE,
                },
            },
            searchProps: {
                paginate: 0,
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
            },
            discountTypeEnum: discountTypeEnum,
            discountType: discountTypeEnum.PERCENTAGE,
            discountErrorMessage: "",
            lastCreatedOrderId: null,
            paymentMode: 'cod', // cod | online | advance
            selectedGatewayId: null,
            paymentGateways: [],
            paymentNote: '',
            advanceChannel: 'JazzCash',
            advanceChannels: ['JazzCash', 'EasyPaisa', 'Bank Transfer', 'Raast', 'Cash (Advance)', 'Other'],
        };
    },
    computed: {
        cameFromOnlineOrders() {
            return this.$route?.query?.from === 'online-orders';
        },
        setting() {
            return this.$store.getters["frontendSetting/lists"];
        },
        cashOnDeliveryGateway() {
            return (this.paymentGateways || []).find((g) => String(g.slug || '').toLowerCase().includes('cash'))
                || null;
        },
        onlineGateways() {
            return (this.paymentGateways || []).filter((g) => {
                const slug = String(g.slug || '').toLowerCase();
                return !slug.includes('cashondelivery') && !slug.includes('cash_on_delivery') && slug !== 'cod';
            });
        },
        categories() {
            return this.$store.getters["productCategory/depthTrees"];
        },
        brands() {
            return this.$store.getters["productBrand/lists"];
        },
        products() {
            return this.$store.getters["product/lists"];
        },
        customers() {
            return this.$store.getters["user/lists"];
        },
        carts() {
            return this.$store.getters["posCart/lists"];
        },
        subtotal() {
            return this.$store.getters["posCart/subtotal"];
        },
        total() {
            return this.$store.getters["posCart/total"];
        },
        totalTax() {
            return this.$store.getters["posCart/totalTax"];
        },
        posCartProducts() {
            return this.$store.getters["posCart/lists"];
        },
        posDiscount() {
            return this.$store.getters["posCart/discount"];
        },
        shippingChargeAmount() {
            const charge = parseFloat(this.shippingForm.shipping_charge);
            return isNaN(charge) ? 0 : charge;
        },
        orderGrandTotal() {
            return this.total + this.shippingChargeAmount;
        },
        countries() {
            return this.$store.getters["country/lists"] || [];
        },
    },
    mounted() {
        this.loadCountries();
        this.loadPaymentGateways();
        this.productCategories();
        this.productBrands();
        this.productList();
        this.customerList();
    },
    methods: {
        loadCountries() {
            this.$store.dispatch("country/lists", {
                paginate: 0,
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
            }).catch(() => {});
        },
        loadPaymentGateways() {
            this.$store.dispatch('frontendPaymentGateway/lists', {
                paginate: 0,
                order_column: 'id',
                order_type: 'asc',
                status: activityEnum.ENABLE,
            }).then((res) => {
                this.paymentGateways = res.data?.data || [];
                if (!this.selectedGatewayId && this.onlineGateways.length) {
                    this.selectedGatewayId = this.onlineGateways[0].id;
                }
            }).catch(() => {
                this.paymentGateways = [];
            });
        },
        selectPaymentMode(mode) {
            this.paymentMode = mode;
            if (mode === 'online' && !this.selectedGatewayId && this.onlineGateways.length) {
                this.selectedGatewayId = this.onlineGateways[0].id;
            }
        },
        matchGatewayByChannel(channel) {
            const needle = String(channel || '').toLowerCase().replace(/\s+/g, '');
            if (!needle) return null;
            return (this.paymentGateways || []).find((g) => {
                const name = String(g.name || '').toLowerCase().replace(/\s+/g, '');
                const slug = String(g.slug || '').toLowerCase().replace(/[_-]/g, '');
                return name.includes(needle) || slug.includes(needle) || needle.includes(name) || needle.includes(slug);
            }) || null;
        },
        resolvePaymentPayload() {
            const codId = this.cashOnDeliveryGateway?.id || paymentTypeEnum.CASH_ON_DELIVERY;
            if (this.paymentMode === 'cod') {
                return {
                    payment_method: codId,
                    payment_status: paymentStatusEnum.UNPAID,
                    payment_note: '',
                };
            }
            if (this.paymentMode === 'online') {
                return {
                    payment_method: this.selectedGatewayId || codId,
                    payment_status: paymentStatusEnum.UNPAID,
                    payment_note: this.paymentNote || 'Online payment pending',
                };
            }
            // Advance already received — mark Paid; prefer matching gateway, else COD.
            const matched = this.matchGatewayByChannel(this.advanceChannel);
            const noteParts = [this.advanceChannel, this.paymentNote].map((v) => String(v || '').trim()).filter(Boolean);
            return {
                payment_method: matched?.id || codId,
                payment_status: paymentStatusEnum.PAID,
                payment_note: noteParts.join(' · ') || 'Advance paid',
            };
        },
        onCountryChange(countryName) {
            this.states = [];
            this.cities = [];
            this.shippingForm.shipping_state = null;
            this.shippingForm.shipping_city = null;
            if (!countryName) {
                return;
            }
            this.$store
                .dispatch("state/statesByCountry", countryName)
                .then((res) => {
                    this.states = res.data?.data || [];
                })
                .catch(() => {
                    this.states = [];
                });
        },
        onStateChange(stateName) {
            this.cities = [];
            this.shippingForm.shipping_city = null;
            if (!stateName) {
                return;
            }
            this.$store
                .dispatch("city/citiesByState", {
                    state: stateName,
                    country: this.shippingForm.shipping_country,
                })
                .then((res) => {
                    this.cities = res.data?.data || [];
                })
                .catch(() => {
                    this.cities = [];
                });
        },
        async hydrateLocationDropdowns(address = {}) {
            const country = address.country || null;
            const state = address.state || null;
            const city = address.city || null;

            this.shippingForm.shipping_country = country;
            this.shippingForm.shipping_state = null;
            this.shippingForm.shipping_city = null;
            this.states = [];
            this.cities = [];

            if (!country) {
                return;
            }

            try {
                const stateRes = await this.$store.dispatch("state/statesByCountry", country);
                this.states = stateRes.data?.data || [];
                this.shippingForm.shipping_state = state;
            } catch (e) {
                this.states = [];
            }

            if (!state) {
                return;
            }

            try {
                const cityRes = await this.$store.dispatch("city/citiesByState", {
                    state,
                    country,
                });
                this.cities = cityRes.data?.data || [];
                this.shippingForm.shipping_city = city;
            } catch (e) {
                this.cities = [];
            }
        },
        onlyNumber(e) {
            return appService.onlyNumber(e);
        },
        phoneNumber(e) {
            return appService.phoneNumber(e);
        },
        onShippingPhoneInput(e) {
            this.shippingForm.shipping_phone = appService.sanitizeNationalPhone(
                e?.target?.value ?? this.shippingForm.shipping_phone,
                this.shippingForm.shipping_country_code || '+92'
            );
        },
        floatNumber(e) {
            return appService.floatNumber(e);
        },
        currencyFormat(amount) {
            return appService.currencyFormat(
                amount,
                this.setting.site_digit_after_decimal_point,
                this.setting.site_default_currency_symbol,
                this.setting.site_currency_position
            );
        },
        reset() {
            this.props.search.name = "";
            this.checkoutProps.form.category = null;
            this.props.search.product_category_id = "";
            this.checkoutProps.form.brand = null;
            this.props.search.product_brand_id = "";
            this.productList();
        },
        search() {
            this.productList();
        },
        addCustomer() {
            appService.modalShow("#customerModal");
        },
        productCategories() {
            this.loading.isActive = true;
            this.$store.dispatch("productCategory/depthTrees", this.searchProps).finally(() => {
                this.loading.isActive = false;
            });
        },
        productBrands() {
            this.loading.isActive = true;
            this.$store.dispatch("productBrand/lists", this.searchProps).finally(() => {
                this.loading.isActive = false;
            });
        },
        customerList(id = null) {
            this.loading.isActive = true;
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
                role_id: roleEnum.CUSTOMER,
            }).then((res) => {
                if (res.data.data.length > 0) {
                    this.checkoutProps.form.customer_id = id === null ? res.data.data[0].id : id;
                    this.fillShippingFromCustomer(this.checkoutProps.form.customer_id);
                }
            }).finally(() => {
                this.loading.isActive = false;
            });
        },
        fillShippingFromCustomer(customerId) {
            if (!customerId) return;
            const customer = this.customers.find((c) => c.id === customerId);
            if (!customer) return;
            this.shippingForm.shipping_full_name = customer.name || "";
            const code = customer.country_code;
            this.shippingForm.shipping_country_code = (code && String(code).toLowerCase() !== 'null') ? code : "+92";
            this.shippingForm.shipping_phone = appService.sanitizeNationalPhone(
                customer.phone || "",
                this.shippingForm.shipping_country_code
            );
            this.shippingForm.shipping_email = customer.email || "";

            this.$store
                .dispatch("customerAddress/lists", {
                    id: customerId,
                    search: { paginate: 0, order_column: "id", order_type: "desc" },
                    vuex: false,
                })
                .then((res) => {
                    const addresses = res.data?.data || [];
                    const address = addresses[0];
                    if (!address) {
                        return;
                    }
                    this.shippingForm.shipping_full_name = address.full_name || this.shippingForm.shipping_full_name;
                    const addrCode = address.country_code;
                    if (addrCode && String(addrCode).toLowerCase() !== 'null') {
                        this.shippingForm.shipping_country_code = addrCode;
                    }
                    this.shippingForm.shipping_phone = appService.sanitizeNationalPhone(
                        address.phone || this.shippingForm.shipping_phone,
                        this.shippingForm.shipping_country_code || '+92'
                    );
                    this.shippingForm.shipping_email = address.email || this.shippingForm.shipping_email;
                    this.shippingForm.shipping_address = address.address || "";
                    this.shippingForm.shipping_zip_code = address.zip_code || "";
                    this.hydrateLocationDropdowns(address);
                })
                .catch(() => {});
        },
        productList() {
            this.loading.isActive = true;
            this.$store.dispatch("product/lists", this.props.search).finally(() => {
                this.loading.isActive = false;
            });
        },
        setCategory(id) {
            this.checkoutProps.form.category = id;
            this.props.search.product_category_id = id || "";
            this.productList();
        },
        setBrand(id) {
            this.checkoutProps.form.brand = id;
            this.props.search.product_brand_id = id || "";
            this.productList();
        },
        quantityUp(id, product, e) {
            let quantity = e.target.value;
            if (quantity === 0 || quantity < 0 || quantity === "0") quantity = 1;
            if (quantity > product.stock) quantity = product.stock;
            this.$store.dispatch("posCart/quantity", { id, status: quantity }).then().catch();
            this.resetDiscount();
        },
        quantityIncrement(id, product) {
            let quantity = product.quantity + 1;
            if (quantity > product.stock) quantity = product.stock;
            this.$store.dispatch("posCart/quantity", { id, status: quantity }).then().catch();
            this.resetDiscount();
        },
        quantityDecrement(id, product) {
            let quantity = product.quantity - 1;
            if (quantity <= 0) quantity = 1;
            this.$store.dispatch("posCart/quantity", { id, status: quantity }).then().catch();
            this.resetDiscount();
        },
        removeProduct(id) {
            this.$store.dispatch("posCart/remove", { id }).then().catch();
            this.resetDiscount();
        },
        resetDiscount() {
            this.checkoutProps.form.discount = 0;
            this.$store.dispatch("posCart/discount", this.checkoutProps.form.discount).then().catch();
        },
        applyDiscount() {
            this.discountErrorMessage = "";
            if (this.discountType === discountTypeEnum.FIXED) {
                if (this.subtotal < this.discount) {
                    this.discountErrorMessage = this.$t("message.discount_fixed_error_message");
                    this.resetDiscount();
                } else {
                    this.checkoutProps.form.discount = parseFloat(+this.discount).toFixed(this.setting.site_digit_after_decimal_point);
                    this.$store.dispatch("posCart/discount", this.checkoutProps.form.discount).then().catch();
                }
            } else if (this.discount > 100) {
                this.discountErrorMessage = this.$t("message.discount_error_message");
                this.resetDiscount();
            } else {
                this.checkoutProps.form.discount = parseFloat((this.subtotal * this.discount) / 100).toFixed(this.setting.site_digit_after_decimal_point);
                this.$store.dispatch("posCart/discount", this.checkoutProps.form.discount).then().catch();
            }
        },
        resetCart() {
            this.$store.dispatch("posCart/resetCart").then().catch();
            this.discount = null;
            this.discountErrorMessage = "";
        },
        validateShipping() {
            if (!this.checkoutProps.form.customer_id) {
                alertService.error(this.$t("label.select_customer"));
                return false;
            }
            if (!this.shippingForm.shipping_full_name?.trim()) {
                alertService.error(this.$t("label.full_name"));
                return false;
            }
            if (!this.shippingForm.shipping_phone?.trim()) {
                alertService.error(this.$t("label.phone"));
                return false;
            }
            if (!this.shippingForm.shipping_address?.trim()) {
                alertService.error(this.$t("label.address"));
                return false;
            }
            if (!this.shippingForm.shipping_country) {
                alertService.error(this.$t("label.country"));
                return false;
            }
            if (!this.shippingForm.shipping_state) {
                alertService.error(this.$t("label.state"));
                return false;
            }
            if (!this.shippingForm.shipping_city) {
                alertService.error(this.$t("label.city"));
                return false;
            }
            if (this.carts.length === 0) {
                alertService.error(this.$t("label.products"));
                return false;
            }
            if (this.paymentMode === 'online' && !this.selectedGatewayId) {
                alertService.error('Select an online payment gateway.');
                return false;
            }
            if (this.paymentMode === 'advance' && !this.advanceChannel) {
                alertService.error('Select how advance payment was received.');
                return false;
            }
            return true;
        },
        placeOrder() {
            if (!this.validateShipping()) return;
            appService.submitConfirmation().then(() => {
                this.orderSubmit();
            }).catch(() => {});
        },
        orderSubmit() {
            this.loading.isActive = true;
            const payment = this.resolvePaymentPayload();
            const dialCode = String(this.shippingForm.shipping_country_code || '').trim();
            const form = {
                customer_id: this.checkoutProps.form.customer_id,
                subtotal: this.subtotal,
                discount: parseFloat(this.posDiscount),
                tax: this.totalTax,
                shipping_charge: this.shippingChargeAmount,
                total: this.orderGrandTotal,
                order_type: orderTypeEnum.DELIVERY,
                source: sourceEnum.WHATSAPP,
                payment_method: payment.payment_method,
                payment_status: payment.payment_status,
                payment_note: payment.payment_note,
                products: JSON.stringify(this.posCartProducts),
                note: this.shippingForm.note,
                shipping_full_name: this.shippingForm.shipping_full_name,
                shipping_phone: this.shippingForm.shipping_phone,
                shipping_email: this.shippingForm.shipping_email,
                shipping_country_code: (!dialCode || dialCode.toLowerCase() === 'null') ? '' : dialCode,
                shipping_address: this.shippingForm.shipping_address,
                shipping_city: this.shippingForm.shipping_city,
                shipping_state: this.shippingForm.shipping_state,
                shipping_country: this.shippingForm.shipping_country,
                shipping_zip_code: this.shippingForm.shipping_zip_code,
            };
            this.$store.dispatch("whatsappOrder/save", form).then((orderResponse) => {
                this.$store.dispatch("posCart/resetCart").then(() => {
                    this.discount = null;
                    this.discountErrorMessage = "";
                    this.shippingForm.note = "";
                    this.shippingForm.shipping_charge = "";
                }).catch();
                alertService.success(this.$t("message.whatsapp_order_created"));
                const createdId = orderResponse.data?.data?.id;
                this.lastCreatedOrderId = createdId || null;
                this.$store.dispatch("whatsappOrder/show", createdId).then((res) => {
                    this.order = res.data.data;
                    this.loading.isActive = false;
                    appService.modalShow("#posReceiptModal");
                }).catch((error) => {
                    this.loading.isActive = false;
                    alertService.error(error.response?.data?.message);
                });
            }).catch((err) => {
                this.loading.isActive = false;
                if (err.response?.data?.errors) {
                    _.forEach(err.response.data.errors, (error) => {
                        alertService.error(error[0]);
                    });
                } else if (err.response?.data?.message) {
                    alertService.error(err.response.data.message);
                }
            });
        },
        totalProducts() {
            if (this.carts.length > 0) {
                return this.carts.reduce((sum, cart) => sum + cart.quantity, 0);
            }
            return 0;
        },
        onCustomverCreate(customerId) {
            appService.modalHide("#customerModal");
            this.customerList(customerId);
        },
    },
};
</script>

<style scoped>
.wa-pay-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.5rem;
}

.wa-pay-card {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.15rem;
    width: 100%;
    text-align: left;
    padding: 0.7rem 0.8rem;
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
    background: #fff;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}

.wa-pay-card i {
    color: #64748b;
    margin-bottom: 0.15rem;
}

.wa-pay-card strong {
    font-size: 0.84rem;
    color: #0f172a;
}

.wa-pay-card span {
    font-size: 0.7rem;
    color: #64748b;
}

.wa-pay-card.is-active {
    border-color: #fb7185;
    background: #fff4f1;
    box-shadow: 0 0 0 1px rgba(251, 113, 133, 0.25);
}

.wa-pay-card.is-active i {
    color: #e11d48;
}

.wa-pay-chip {
    border: 1px solid #e2e8f0;
    background: #fff;
    border-radius: 999px;
    padding: 0.3rem 0.7rem;
    font-size: 0.75rem;
    font-weight: 600;
    color: #475569;
    cursor: pointer;
}

.wa-pay-chip.is-active {
    border-color: #fb7185;
    background: #fff1f2;
    color: #be123c;
}
</style>
