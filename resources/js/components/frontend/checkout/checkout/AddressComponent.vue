<template>
    <div v-if="show" :id="'checkout-section-' + slug"
        :class="highlightInvalid ? 'mb-6 rounded-2xl shadow-card ring-2 ring-red-500 ring-offset-2 transition-shadow min-h-[220px]' : 'mb-6 rounded-2xl shadow-card min-h-[220px]'">
        <div v-if="loading.isActive" class="p-4 space-y-3 animate-pulse min-h-[180px]" aria-busy="true">
            <div class="h-5 w-40 bg-gray-100 rounded"></div>
            <div class="h-24 bg-gray-50 rounded-xl border border-gray-100"></div>
            <div class="h-10 bg-gray-50 rounded-lg"></div>
            <div class="h-10 bg-gray-50 rounded-lg"></div>
        </div>
        <template v-else>
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-b border-gray-100">
            <h4 class="font-bold capitalize">{{ title }}</h4>
            <div v-if="logged" class="flex flex-wrap items-center gap-4">
                <button v-if="Object.keys(selectedAddress).length > 0" type="button"
                    @click.prevent="edit(selectedAddress)"
                    class="px-3 h-8 leading-8 rounded-full flex items-center gap-2 bg-[#E6FFF0] text-success">
                    <i class="lab-fill-edit"></i>
                    <span class="text-sm font-medium capitalize whitespace-nowrap">{{ $t('button.edit') }}</span>
                </button>
                <button type="button" @click.prevent="showTarget(slug + '-address-modal', 'modal-active')"
                    class="px-3 h-8 leading-8 rounded-full flex items-center gap-2 bg-[#FFF4F1] text-primary">
                    <i class="lab-fill-circle-plus"></i>
                    <span class="text-sm font-medium capitalize whitespace-nowrap">{{ $t('button.add_new') }}</span>
                </button>
            </div>
        </div>
        <div v-if="logged" class="grid grid-cols-1 sm:grid-cols-2 gap-6 p-4">
            <div :class="Object.keys(selectedAddress).length > 0 && address.id === selectedAddress.id ? 'border-primary/50 bg-[#FFF4F1]' : 'border-[#F7F7F7] bg-[#F7F7F7]'"
                @click.prevent="activeAddress(address)" v-for="address in addresses" :key="address.id"
                class="py-3 px-4 rounded-lg cursor-pointer border transition-all duration-300">
                <span class="text-base font-medium capitalize mb-1">{{ address.full_name }}</span>
                <span v-if="address.phone" class="block text-sm leading-6">{{
                    address.country_code ?? ''
                    }} {{ address.phone }},</span>
                <span v-if="address.email" class="block text-sm leading-6">{{ address.email }},</span>
                <span v-if="address.state" class="block text-sm leading-6">{{ address.state }},</span>
                <span v-if="address.city" class="block text-sm leading-6">{{ address.city }},</span>
                <span v-if="address.country" class="block text-sm leading-6">{{ address.country }},</span>
                <span v-if="address.address" class="block text-sm leading-6">{{ address.address }}<span
                        v-if="address.zip_code">,</span></span>
                <span v-if="address.zip_code" class="block text-sm leading-6">{{ address.zip_code }}</span>
            </div>
        </div>
        <div v-else class="p-4 pt-0">
             <form class="w-full pt-4" @submit.prevent="save">
                <div class="form-row">
                    <div class="form-col-12 sm:form-col-6">
                        <label for="full_name" class="text-sm font-medium capitalize mb-1 field-title required">
                            {{ $t('label.full_name') }}
                        </label>
                        <input type="text" v-model="address.form.full_name" :class="errors.full_name ? 'invalid' : ''"
                            class="w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 shadow-sm">
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label for="guest-email" class="text-sm font-medium capitalize mb-1 field-title required">
                            {{ $t("label.email") }}
                        </label>
                        <EmailSuggestInput
                            input-id="guest-email"
                            v-model="address.form.email"
                            :input-class="(errors.email ? 'invalid ' : '') + 'w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 shadow-sm'"
                        />
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label for="phone" class="text-sm font-medium capitalize mb-1 field-title required">
                            {{ $t("label.phone") }}
                        </label>
                        <div :class="errors.phone ? 'invalid' : ''" class="field-control flex items-center border border-[#D9DBE9] rounded-lg shadow-sm">
                            <div class="w-fit flex-shrink-0 dropdown-group ml-3">
                                <button type="button" class="flex items-center gap-1 dropdown-btn">
                                    {{ address.flag }}
                                    <span class="whitespace-nowrap flex-shrink-0 text-xs font-semibold">
                                        {{ address.form.country_code }}
                                    </span>
                                </button>
                                <ul
                                    class="p-1.5 w-24 rounded-lg shadow-xl absolute top-8 left-0 z-10 border border-gray-200 bg-white scale-y-0 origin-top dropdown-list !h-52 !overflow-x-hidden !overflow-y-auto thin-scrolling">
                                    <li v-for="countryCode in countryCodes" :key="countryCode.calling_code + (countryCode.country_code || '')"
                                        @click.prevent="changeCountry(countryCode)"
                                        class="flex items-center gap-2 p-1.5 rounded-md cursor-pointer hover:bg-gray-100">
                                        {{ countryCode.flag_emoji }}
                                        <span class="whitespace-nowrap text-xs">{{ countryCode.calling_code }}</span>
                                    </li>
                                </ul>
                            </div>
                            <input
                                :value="address.form.phone"
                                @input="onPhoneInput($event)"
                                @keypress="phoneNumber($event)"
                                :maxlength="phoneDigitLimit"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                :class="errors.phone ? 'invalid' : ''"
                                type="tel"
                                id="phone"
                                class="pl-2 text-sm w-full h-full h-12 outline-none"
                            />
                        </div>
                        <small class="text-[11px] text-slate-400 mt-1 block">
                            {{ phoneDigitLimit }} digits max
                        </small>
                    </div>

                    <div class="form-col-12">
                        <label class="text-sm font-medium capitalize mb-1 field-title required" for="street_address">
                            {{ $t('label.street_address') }}
                        </label>
                        <input type="text" v-model="address.form.address"
                            class="w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 shadow-sm">
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="text-sm font-medium capitalize mb-1 field-title required" for="country">
                            {{ $t('label.country') }}
                        </label>
                        <vue-select
                            class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none shadow-sm"
                            id="country" v-model="address.form.country"
                            @update:modelValue="callStates($event)" :options="countries" label-by="name" value-by="name"
                            :closeOnSelect="true" :searchable="true" :clearOnClose="true" placeholder="--"
                            search-placeholder="--" />
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="text-sm font-medium capitalize mb-1 field-title required" for="state">
                            {{ $t('label.state') }}
                        </label>
                        <vue-select
                            class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none shadow-sm"
                            id="state" v-model="address.form.state"
                            @update:modelValue="callCities($event)" :options="address.states" label-by="name"
                            value-by="name" :closeOnSelect="true" :searchable="true" :clearOnClose="true"
                            placeholder="--" search-placeholder="--" />
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="text-sm font-medium capitalize mb-1 field-title required">
                            {{ $t('label.city') }}
                        </label>
                        <vue-select
                            class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none shadow-sm"
                            id="city" v-model="address.form.city"
                            :options="address.cities" label-by="name" value-by="name" :closeOnSelect="true"
                            :searchable="true" :clearOnClose="true" placeholder="--" search-placeholder="--" />
                    </div>


                </div>
            </form>
        </div>
        </template>
    </div>

    <!-- Above mobile nav (z-50) + checkout sticky bar — sheet with sticky Save footer -->
    <div :id="slug + '-address-modal'"
        class="address-sheet-modal fixed inset-0 z-[80] w-screen h-dvh bg-black/50 transition-all duration-300 opacity-0 invisible flex items-end sm:items-center sm:justify-center sm:p-4">
        <div
            class="w-full max-w-3xl max-h-[92dvh] sm:max-h-[90vh] flex flex-col rounded-t-2xl sm:rounded-xl bg-white shadow-xl transition-all duration-300 overflow-hidden">
            <div class="flex items-center justify-between gap-2 py-3.5 px-4 border-b border-slate-100 shrink-0">
                <h3 class="text-lg font-bold capitalize">{{ $t('label.address') }}</h3>
                <button @click.prevent="reset" type="button"
                    class="lab-line-circle-cross text-lg text-[#E93C3C]" aria-label="Close"></button>
            </div>

            <form class="flex flex-col flex-1 min-h-0" @submit.prevent="save">
                <div class="flex-1 overflow-y-auto overscroll-contain px-4 py-4 sm:px-5 thin-scrolling">
                    <div class="form-row">
                        <div class="form-col-12 sm:form-col-6">
                            <label for="full_name" class="text-sm font-medium capitalize mb-1 field-title required">
                                {{ $t('label.full_name') }}
                            </label>
                            <input type="text" v-model="address.form.full_name" :class="errors.full_name ? 'invalid' : ''"
                                class="w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500">
                            <small class="db-field-alert" v-if="errors.full_name">
                                {{ errors.full_name[0] }}
                            </small>
                        </div>

                        <div class="form-col-12 sm:form-col-6">
                            <label for="modal-email" class="text-sm font-medium capitalize mb-1 field-title">
                                {{ $t("label.email") }}
                            </label>
                            <EmailSuggestInput
                                input-id="modal-email"
                                v-model="address.form.email"
                                :input-class="(errors.email ? 'invalid ' : '') + 'w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500'"
                            />
                            <small class="db-field-alert" v-if="errors.email">
                                {{ errors.email[0] }}
                            </small>
                        </div>

                        <div class="form-col-12 sm:form-col-6">
                            <label for="modal-phone" class="text-sm font-medium capitalize mb-1 field-title required">
                                {{ $t("label.phone") }}
                            </label>
                            <div :class="errors.phone ? 'invalid' : ''" class="field-control flex items-center">
                                <div class="w-fit flex-shrink-0 dropdown-group">
                                    <button type="button" class="flex items-center gap-1 dropdown-btn">
                                        {{ address.flag }}
                                        <span class="whitespace-nowrap flex-shrink-0 text-xs">
                                            {{ address.form.country_code }}
                                        </span>
                                        <i class="fa-solid fa-caret-down text-xs"></i>
                                    </button>
                                    <ul
                                        class="p-1.5 w-24 rounded-lg shadow-xl absolute top-8 -left-4 z-10 border border-gray-200 bg-white scale-y-0 origin-top dropdown-list !h-52 !overflow-x-hidden !overflow-y-auto thin-scrolling">
                                        <li v-for="countryCode in countryCodes" :key="'m-' + countryCode.calling_code + (countryCode.country_code || '')"
                                            @click.prevent="changeCountry(countryCode)"
                                            class="flex items-center gap-2 p-1.5 rounded-md cursor-pointer hover:bg-gray-100">
                                            {{ countryCode.flag_emoji }}
                                            <span class="whitespace-nowrap text-xs">{{ countryCode.calling_code }}</span>
                                        </li>
                                    </ul>
                                </div>
                                <input
                                    :value="address.form.phone"
                                    @input="onPhoneInput($event)"
                                    @keypress="phoneNumber($event)"
                                    :maxlength="phoneDigitLimit"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    :class="errors.phone ? 'invalid' : ''"
                                    type="tel"
                                    id="modal-phone"
                                    class="pl-2 text-sm w-full h-full"
                                />
                            </div>
                            <small class="text-[11px] text-slate-400 mt-1 block">
                                {{ phoneDigitLimit }} digits max
                            </small>
                            <small class="db-field-alert" v-if="errors.phone">
                                {{ errors.phone[0] }}
                            </small>
                        </div>

                        <div class="form-col-12">
                            <label class="text-sm font-medium capitalize mb-1 field-title required" for="street_address">
                                {{ $t('label.street_address') }}
                            </label>
                            <input type="text" :class="errors.address ? 'invalid' : ''" v-model="address.form.address"
                                class="w-full h-12 px-4 rounded-lg text-base border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500">
                            <small class="db-field-alert" v-if="errors.address">
                                {{ errors.address[0] }}
                            </small>
                        </div>

                        <div class="form-col-12 sm:form-col-6">
                            <label class="text-sm font-medium capitalize mb-1 field-title required" for="country">
                                {{ $t('label.country') }}
                            </label>
                            <vue-select
                                class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none"
                                id="country" :class="errors.country ? 'invalid' : ''" v-model="address.form.country"
                                @update:modelValue="callStates($event)" :options="countries" label-by="name" value-by="name"
                                :closeOnSelect="true" :searchable="true" :clearOnClose="true" placeholder="--"
                                search-placeholder="--" />
                            <small class="db-field-alert" v-if="errors.country">
                                {{ errors.country[0] }}
                            </small>
                        </div>

                        <div class="form-col-12 sm:form-col-6">
                            <label class="text-sm font-medium capitalize mb-1 field-title required" for="state">
                                {{ $t('label.state') }}
                            </label>
                            <vue-select
                                class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none"
                                id="state" v-bind:class="errors.state ? 'invalid' : ''" v-model="address.form.state"
                                @update:modelValue="callCities($event)" :options="address.states" label-by="name"
                                value-by="name" :closeOnSelect="true" :searchable="true" :clearOnClose="true"
                                placeholder="--" search-placeholder="--" />
                            <small class="db-field-alert" v-if="errors.state">
                                {{ errors.state[0] }}
                            </small>
                        </div>

                        <div class="form-col-12 sm:form-col-6">
                            <label class="text-sm font-medium capitalize mb-1 field-title required">
                                {{ $t('label.city') }}
                            </label>
                            <vue-select
                                class="w-full h-12 px-4 rounded-lg text-base capitalize border border-[#D9DBE9] hover:border-primary/30 focus-within:border-primary/30 transition-all duration-500 appearance-none"
                                id="city" v-bind:class="errors.city ? 'invalid' : ''" v-model="address.form.city"
                                :options="address.cities" label-by="name" value-by="name" :closeOnSelect="true"
                                :searchable="true" :clearOnClose="true" placeholder="--" search-placeholder="--" />
                            <small class="db-field-alert" v-if="errors.city">
                                {{ errors.city[0] }}
                            </small>
                        </div>
                    </div>
                </div>

                <div
                    class="shrink-0 border-t border-slate-100 bg-white px-4 py-3 sm:px-5 flex flex-col-reverse sm:flex-row gap-2.5 sm:justify-end pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    <button @click.prevent="reset" type="button"
                        class="w-full sm:w-auto font-bold text-center h-12 px-8 rounded-full whitespace-nowrap bg-[#F7F7FC] capitalize">
                        {{ $t('button.cancel') }}
                    </button>
                    <button type="submit"
                        class="w-full sm:w-auto font-bold text-center h-12 px-8 rounded-full whitespace-nowrap bg-primary text-white capitalize shadow-sm">
                        {{ $t('button.save_address') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>


<script>
import orderTypeEnum from "../../../../enums/modules/orderTypeEnum";
import appService from "../../../../services/appService";
import targetService from "../../../../services/targetService";
import alertService from "../../../../services/alertService";
import EmailSuggestInput from "../../components/EmailSuggestInput.vue";
import {
    bootstrapCheckoutAddress,
    getDefaultCheckoutCountry,
    warmCheckoutAddressFormLookups,
} from "../../../../services/checkoutAddressBootstrap";
import {
    getPhoneDigitLimit,
    sanitizePhoneDigits,
    DEFAULT_PHONE_DIGIT_LIMIT,
} from "../../../../utils/phoneNationalLength";

export default {
    name: "AddressComponent",
    props: {
        "show": { type: Boolean, Default: false },
        "slug": { type: String, Default: "shipping" },
        "title": { type: String },
        "selectedAddress": { type: Object },
        "method": { type: Function },
        "highlightInvalid": { type: Boolean, default: false }
    },
    data() {
        const defaultCountry = "Pakistan";
        return {
            loading: {
                isActive: false
            },
            orderTypeEnum: orderTypeEnum,
            address: {
                form: {
                    full_name: "",
                    email: "",
                    country_code: null,
                    phone: "",
                    country: defaultCountry,
                    state: null,
                    city: null,
                    zip_code: "",
                    address: "",
                },
                search: {
                    paginate: 0,
                    order_column: "id",
                    order_type: "asc",

                },
                flag: "",
                calling_code: "",
                states: [],
                cities: []
            },
            worldMapData: [],
            activeAddressId: null,
            errors: {},
            phoneDigitLimit: DEFAULT_PHONE_DIGIT_LIMIT,
            guestFormSyncTimer: null,
        }
    },
    components: {
        EmailSuggestInput,
    },
    computed: {
        logged: function () {
            return this.$store.getters.authStatus;
        },
        addresses: function () {
            return this.$store.getters["frontendAddress/lists"];
        },
        countryCodes: function () {
            return this.$store.getters['frontendCountryCode/lists'];
        },
        countries: function () {
            return this.$store.getters['frontendCountryStateCity/countries'];
        },
        defaultCheckoutCountry: function () {
            return getDefaultCheckoutCountry(this.$store);
        },
    },
    watch: {
        'address.form': {
            deep: true,
            handler() {
                if (this.logged || typeof this.method !== 'function') {
                    return;
                }
                if (this.guestFormSyncTimer) {
                    clearTimeout(this.guestFormSyncTimer);
                }
                this.guestFormSyncTimer = setTimeout(() => {
                    this.method(this.address.form);
                }, 200);
            },
        },
        'address.form.country'(countryName) {
            this.refreshPhoneDigitLimit();
        },
        'address.form.country_code'() {
            this.refreshPhoneDigitLimit();
        },
    },
    beforeUnmount() {
        if (this.guestFormSyncTimer) {
            clearTimeout(this.guestFormSyncTimer);
            this.guestFormSyncTimer = null;
        }
        document.body.classList.remove('address-modal-open');
    },
    mounted() {
        this.loading.isActive = true;
        this.address.form.country = this.defaultCheckoutCountry;
        bootstrapCheckoutAddress(this.$store, { guest: !this.logged })
            .then((results) => {
                const addresses = results[0] || [];
                const countryMeta = results[1] || {};
                const statesRes = results[2];
                const defaultCountry = (countryMeta && countryMeta.default_country) || this.defaultCheckoutCountry;

                this.applyCountryMeta(countryMeta, statesRes);
                this.applyDefaultCountry(defaultCountry, { loadStates: !statesRes?.data?.data?.length });

                if (this.logged) {
                    // Address picker is ready — hide skeleton before form lookups finish.
                    this.loading.isActive = false;
                    this.ensureDefaultSelection(
                        addresses.length ? addresses : this.$store.getters["frontendAddress/lists"]
                    );
                    // Apply default country/flag/states when background warm finishes.
                    this.ensureFormLookups();
                } else {
                    this.refreshPhoneDigitLimit();
                    this.method(this.address.form);
                    this.loading.isActive = false;
                }
            })
            .catch(() => {
                this.loading.isActive = false;
            });
    },
    methods: {
        matchCountryName(preferred) {
            const wanted = String(preferred || this.defaultCheckoutCountry || "Pakistan").trim().toLowerCase();
            const match = (this.countries || []).find(
                (c) => String(c.name || "").trim().toLowerCase() === wanted
            );
            return match?.name || (preferred || this.defaultCheckoutCountry || "Pakistan");
        },
        applyDefaultCountry(preferred, { loadStates = false } = {}) {
            const name = this.matchCountryName(preferred);
            const assign = () => {
                this.address.form.country = name;
                if (loadStates) {
                    this.$store
                        .dispatch("frontendCountryStateCity/statesByCountry", name)
                        .then((res) => {
                            this.address.states = res.data.data || [];
                        })
                        .catch(() => {});
                }
                if (!this.logged && typeof this.method === "function") {
                    this.method(this.address.form);
                }
            };
            // vue-select often blanks if value is set before options exist — re-bind after options load.
            if ((this.countries || []).length > 0) {
                this.address.form.country = null;
                this.$nextTick(assign);
            } else {
                assign();
            }
        },
        applyCountryMeta(countryMeta, statesRes) {
            if (statesRes?.data?.data) {
                this.address.states = statesRes.data.data;
            }
            if (countryMeta?.calling_code) {
                this.address.form.country_code = countryMeta.calling_code;
                this.address.calling_code = countryMeta.calling_code;
                this.address.flag = countryMeta.flag_emoji || "";
            }
            this.refreshPhoneDigitLimit();
        },
        ensureFormLookups() {
            return warmCheckoutAddressFormLookups(this.$store, { guest: !this.logged })
                .then(([countryMeta, statesRes]) => {
                    const defaultCountry = (countryMeta && countryMeta.default_country) || this.defaultCheckoutCountry;
                    this.applyCountryMeta(countryMeta, statesRes);
                    // Only force default when guest form / empty country (don't override edit form).
                    if (!this.logged || !this.address.form.country) {
                        this.applyDefaultCountry(defaultCountry, {
                            loadStates: !this.address.states?.length,
                        });
                    } else {
                        this.applyDefaultCountry(this.address.form.country || defaultCountry, {
                            loadStates: !this.address.states?.length,
                        });
                    }
                })
                .catch(() => {});
        },
        hasValidSelectedAddress: function () {
            const selected = this.selectedAddress || {};
            return !!(selected.id && Number(selected.id) > 0);
        },
        pickDefaultAddress: function (list) {
            if (!list || list.length === 0) {
                return null;
            }
            if (list.length === 1) {
                return list[0];
            }
            return list.reduce((latest, address) => {
                return (parseInt(address.id, 10) > parseInt(latest.id, 10)) ? address : latest;
            }, list[0]);
        },
        /**
         * Auto-select last/saved address when cart has no valid shipping_id.
         * Object.keys(selectedAddress) was wrong — empty guest form leftovers blocked selection.
         */
        ensureDefaultSelection: function (list) {
            if (!this.logged || this.slug !== 'shipping') {
                return;
            }
            const addresses = Array.isArray(list) ? list : [];
            if (!addresses.length) {
                return;
            }

            if (this.hasValidSelectedAddress()) {
                const match = addresses.find(
                    (a) => Number(a.id) === Number(this.selectedAddress.id)
                );
                if (match) {
                    // Re-bind fresh API object so UI highlight + shipping charge stay correct.
                    if (match !== this.selectedAddress) {
                        this.activeAddress(match);
                    }
                    return;
                }
            }

            const defaultAddress = this.pickDefaultAddress(addresses);
            if (defaultAddress) {
                this.activeAddress(defaultAddress);
            }
        },
        resolveCountryIso2(countryName) {
            const match = (this.countries || []).find((c) => c.name === countryName);
            return match?.code || '';
        },
        phoneSanitizeOptions() {
            return {
                limit: this.phoneDigitLimit,
                callingCode: this.address.form.country_code,
                iso2: this.resolveCountryIso2(this.address.form.country),
            };
        },
        refreshPhoneDigitLimit() {
            this.phoneDigitLimit = getPhoneDigitLimit({
                callingCode: this.address.form.country_code,
                iso2: this.resolveCountryIso2(this.address.form.country),
            });
            this.address.form.phone = sanitizePhoneDigits(this.address.form.phone, this.phoneSanitizeOptions());
        },
        onPhoneInput(event) {
            this.address.form.phone = sanitizePhoneDigits(event.target.value, this.phoneSanitizeOptions());
        },
        phoneNumber(e) {
            return appService.phoneNumber(e);
        },
        activeAddress: function (address) {
            this.activeAddressId = address.id;
            this.method(address);
        },
        lockAddressModal: function () {
            document.body.classList.add('address-modal-open');
        },
        unlockAddressModal: function () {
            document.body.classList.remove('address-modal-open');
        },
        showTarget: function (targetID, addClass) {
            this.ensureFormLookups().finally(() => {
                targetService.showTarget(targetID, addClass);
                this.lockAddressModal();
            });
        },
        callCountry: function () {
            this.$store.dispatch('frontendCountryStateCity/countries');
        },
        changeCountry: function (e) {
            this.address.flag = e.flag_emoji;
            this.address.form.country_code = e.calling_code;
            this.address.calling_code = e.calling_code;
            this.refreshPhoneDigitLimit();
        },
        callStates: function (countryName) {
            this.address.form.state = null;
            this.address.cities = [];
            this.address.states = [];
            this.address.form.city = null;
            this.refreshPhoneDigitLimit();

            this.$store.dispatch('frontendCountryStateCity/statesByCountry', countryName)
                .then((res) => {
                    this.address.states = res.data.data;
                })
        },
        callCities: function (stateName) {
            this.address.form.city = null;
            this.address.cities = []

            this.$store.dispatch('frontendCountryStateCity/citiesByState', {
                state: stateName,
                country: this.address.form.country
            })
                .then((res) => {
                    this.address.cities = res.data.data;
                })
        },
        guestForm: function() {
            // For guest, always keep the method updated with the form data
            this.method(this.address.form);
        },
        reset: function () {
            const defaultCountry = this.defaultCheckoutCountry;
            targetService.hideTarget(this.slug + '-address-modal', 'modal-active');
            this.unlockAddressModal();
            this.$store.dispatch("frontendAddress/reset").then().catch();
            this.errors = {};
            this.address.form = {
                full_name: "",
                email: "",
                country_code: this.address.calling_code,
                phone: "",
                country: defaultCountry,
                state: null,
                city: null,
                zip_code: "",
                address: "",
            };
            this.callStates(defaultCountry);
            this.refreshPhoneDigitLimit();
        },
        save: function () {
            if (!this.logged) {
                // For guest, we don't save to DB, we just pass the data up
                this.method(this.address.form);
                return;
            }
            try {
                const tempId = this.$store.getters["frontendAddress/temp"].temp_id;
                const defaultCountry = this.defaultCheckoutCountry;
                this.loading.isActive = true;
                this.$store.dispatch("frontendAddress/save", this.address).then((res) => {
                    targetService.hideTarget(this.slug + '-address-modal', 'modal-active');
                    this.unlockAddressModal();
                    this.loading.isActive = false;
                    alertService.successFlip(tempId === null ? 0 : 1, this.$t("label.address"));
                    this.address.form = {
                        full_name: "",
                        email: "",
                        country_code: this.address.calling_code,
                        phone: "",
                        country: defaultCountry,
                        state: null,
                        city: null,
                        zip_code: "",
                        address: "",
                    };
                    this.callStates(defaultCountry);
                    this.refreshPhoneDigitLimit();
                    this.errors = {};
                    this.activeAddress(res.data.data);
                }).catch((err) => {
                    this.loading.isActive = false;
                    this.errors = err.response.data.errors;
                });
            } catch (err) {
                this.loading.isActive = false;
                alertService.error(err);
            }
        },
        edit: function (address) {
            if (Object.keys(this.selectedAddress).length > 0) {
                targetService.showTarget(this.slug + '-address-modal', 'modal-active');
                this.lockAddressModal();
                this.loading.isActive = true;
                this.$store.dispatch("frontendAddress/edit", address.id).then(async () => {
                    await this.ensureFormLookups();

                    if (address.state !== "") {
                        await this.$store.dispatch('frontendCountryStateCity/statesByCountry', address.country)
                            .then((res) => {
                                this.address.states = res.data.data;
                            });
                        await this.$store.dispatch('frontendCountryStateCity/citiesByState', {
                            state: address.state,
                            country: address.country
                        })
                            .then((res) => {
                                this.address.cities = res.data.data;
                            });

                        if (address.city === "") {
                            this.address.form.city = null;
                        }
                    } else {
                        await this.$store.dispatch('frontendCountryStateCity/statesByCountry', address.country)
                            .then((res) => {
                                this.address.states = res.data.data;
                            });
                        this.address.form.state = null;
                        this.address.form.city = null;
                    }

                    this.address.form = {
                        full_name: address.full_name,
                        email: address.email,
                        country_code: address.country_code,
                        phone: address.phone,
                        country: address.country,
                        state: address.state,
                        city: address.city,
                        zip_code: address.zip_code,
                        address: address.address,
                    };

                    if (address.state === "") {
                        this.address.form.state = null;
                    }

                    if (address.city === "") {
                        this.address.form.city = null;
                    }

                    this.refreshPhoneDigitLimit();

                    this.$store.dispatch('frontendCountryCode/callingCode', address.country_code).then(res => {
                        if (res?.data?.data?.flag_emoji) {
                            this.address.flag = res.data.data.flag_emoji;
                        }
                        this.loading.isActive = false;
                    }).catch(() => {
                        this.loading.isActive = false;
                    });
                }).catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err.response?.data?.message || err);
                });
            }
        }
    }
}
</script>