<template>
    <LoadingComponent :props="loading" />
    <PurchaseSupplierQuickModal ref="supplierModal" @created="onSupplierCreated" />

    <div class="col-12">
        <form @submit.prevent="save" class="po-page block w-full">
            <div class="po-header">
                <div class="min-w-0">
                    <h1 class="po-header__title">{{ $t('menu.purchase') }}</h1>
                    <p class="po-header__subtitle">{{ $t('message.purchase_form_hint') }}</p>
                </div>
                <router-link :to="{ name: 'admin.purchase.list' }" class="db-btn h-[37px] text-white bg-gray-600">
                    <i class="lab lab-line-undo"></i>
                    <span>{{ $t('button.back') }}</span>
                </router-link>
            </div>

            <div class="po-grid">
                <section class="po-card po-card--details" :class="{ 'is-open': openSelect === 'status' || openSelect === 'supplier' }">
                    <div class="po-card__head">
                        <h2 class="po-card__title">{{ $t('label.purchase_details') }}</h2>
                    </div>
                    <div class="po-card__body">
                        <div class="row po-details-row">
                            <div class="form-col-12 sm:form-col-6 lg:form-col-3 po-field-overflow">
                                <label class="db-field-title required">{{ $t('label.date') }}</label>
                                <Datepicker
                                    hideInputIcon
                                    autoApply
                                    v-model="props.form.date"
                                    :enableTimePicker="true"
                                    :is24="false"
                                    :monthChangeOnScroll="false"
                                    utc="false"
                                    teleport="body"
                                    :input-class-name="errors.date ? 'invalid' : ''"
                                >
                                    <template #am-pm-button="{ toggle, value }">
                                        <button type="button" @click="toggle">{{ value }}</button>
                                    </template>
                                </Datepicker>
                                <small class="db-field-alert" v-if="errors.date">{{ errors.date[0] }}</small>
                            </div>
                            <div class="form-col-12 sm:form-col-6 lg:form-col-3">
                                <label class="db-field-title">{{ $t('label.reference_no') }}</label>
                                <input name="reference_no" v-model="props.form.reference_no" type="text" class="db-field-control" />
                                <small class="db-field-alert" v-if="errors.reference_no">{{ errors.reference_no[0] }}</small>
                            </div>
                            <div
                                class="form-col-12 sm:form-col-6 lg:form-col-3 po-field-overflow"
                                :class="{ 'is-select-open': openSelect === 'status' }"
                            >
                                <label class="db-field-title required">{{ $t('label.status') }}</label>
                                <vue-select
                                    v-model="props.form.status"
                                    class="db-field-control f-b-custom-select"
                                    :options="enums.statusEnumArray"
                                    label-by="statusKey"
                                    value-by="statusValue"
                                    :closeOnSelect="true"
                                    :searchable="true"
                                    :clearOnClose="true"
                                    :max-height="240"
                                    placeholder="--"
                                    search-placeholder="--"
                                    @opened="openSelect = 'status'"
                                    @closed="closeSelect('status')"
                                />
                                <small class="db-field-alert" v-if="errors.status">{{ errors.status[0] }}</small>
                            </div>
                            <div class="form-col-12 sm:form-col-6 lg:form-col-3">
                                <label class="db-field-title">{{ $t('label.attachments') }}</label>
                                <input
                                    @change="changeFile"
                                    :class="errors.file ? 'invalid' : ''"
                                    type="file"
                                    ref="fileProperty"
                                    accept="image/png,image/jpeg,image/jpg,application/pdf"
                                    class="db-field-control cursor-pointer"
                                    id="purchase_attachment"
                                />
                                <small class="db-field-alert" v-if="errors.file">{{ errors.file[0] }}</small>
                            </div>
                            <div
                                class="form-col-12 lg:form-col-8 po-field-overflow"
                                :class="{ 'is-select-open': openSelect === 'supplier' }"
                            >
                                <label class="db-field-title required">{{ $t('label.supplier') }}</label>
                                <div class="po-supplier">
                                    <vue-select
                                        v-model="props.form.supplier_id"
                                        class="db-field-control f-b-custom-select po-supplier__select"
                                        :options="suppliers"
                                        label-by="name"
                                        value-by="id"
                                        :closeOnSelect="true"
                                        :searchable="true"
                                        :clearOnClose="true"
                                        :max-height="280"
                                        placeholder="--"
                                        search-placeholder="--"
                                        @opened="openSelect = 'supplier'"
                                        @closed="closeSelect('supplier')"
                                    />
                                    <button
                                        type="button"
                                        class="db-btn h-[38px] text-white bg-primary po-supplier__add"
                                        @click="openSupplierModal"
                                    >
                                        <i class="lab lab-add-circle-line"></i>
                                        <span>{{ $t('button.add') }}</span>
                                    </button>
                                </div>
                                <small class="db-field-alert" v-if="errors.supplier_id">{{ errors.supplier_id[0] }}</small>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="po-card po-card--picker" :class="{ 'is-open': openSelect === 'product' }">
                    <div class="po-card__head">
                        <h2 class="po-card__title">{{ $t('label.add_products') }}</h2>
                        <p class="po-card__hint">{{ $t('message.selection_message') }}</p>
                    </div>
                    <div class="po-card__body">
                        <div class="po-product-pick" :class="{ 'is-select-open': openSelect === 'product' }">
                            <i class="lab lab-line-qrcode po-product-pick__icon" aria-hidden="true"></i>
                            <vue-select
                                class="db-field-control f-b-custom-select po-product-pick__select"
                                v-model="productId"
                                :options="products"
                                label-by="name"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                :max-height="320"
                                open-direction="bottom"
                                :placeholder="products.length ? $t('label.select_one') : $t('message.purchase_no_catalog_products')"
                                search-placeholder="--"
                                @opened="openSelect = 'product'"
                                @closed="closeSelect('product')"
                                @update:modelValue="selectProduct($event)"
                            >
                                <template #dropdown-item="{ option }">
                                    <div class="po-option" v-if="option">
                                        <img
                                            class="po-option__thumb"
                                            :src="productImage(option)"
                                            :alt="option.name || ''"
                                            loading="lazy"
                                        />
                                        <div class="po-option__meta">
                                            <span class="po-option__name">{{ option.name }}</span>
                                            <span class="po-option__sku" v-if="option.sku">SKU: {{ option.sku }}</span>
                                        </div>
                                    </div>
                                </template>
                            </vue-select>
                            <p class="po-product-pick__count" v-if="products.length">
                                {{ products.length }} {{ $t('label.products') }}
                            </p>
                        </div>
                        <small class="db-field-alert" v-if="errors.products">{{ errors.products[0] }}</small>
                    </div>
                </section>

                <section class="po-card po-card--table">
                    <div class="po-card__head po-card__head--row">
                        <h2 class="po-card__title">{{ $t('label.products') }}</h2>
                        <span class="po-chip" v-if="datatable.length">{{ datatable.length }} {{ $t('label.items') }}</span>
                    </div>
                    <div class="po-card__body !pt-0 !px-0">
                        <div class="db-table-responsive po-table-scroll">
                            <table class="db-table po-table">
                                <thead class="db-table-head border-t-0">
                                    <tr class="db-table-head-tr">
                                        <th class="db-table-head-th">{{ $t('label.product') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.unit_cost') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.quantity') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.discount') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.taxes') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.sub_total') }}</th>
                                        <th class="db-table-head-th">{{ $t('label.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="db-table-body" v-if="datatable.length">
                                    <tr v-for="(item, index) of datatable" :key="`${item.product_id}-${item.variation_id}-${index}`" class="db-table-body-tr">
                                        <td class="db-table-body-td">
                                            <div class="po-product-cell">
                                                <img
                                                    class="po-product-cell__thumb"
                                                    :src="item.cover || item.thumb || defaultProductImage"
                                                    :alt="item.name"
                                                    loading="lazy"
                                                />
                                                <div class="min-w-0">
                                                    <p class="po-product-cell__name">{{ item.name }}</p>
                                                    <p class="po-product-cell__meta" v-if="item.variation_names || item.sku">
                                                        <span v-if="item.variation_names">{{ $t('label.variation') }}: {{ item.variation_names }}</span>
                                                        <span v-if="item.sku">SKU: {{ item.sku }}</span>
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="db-table-body-td">
                                            <input
                                                v-on:keypress="floatNumber($event)"
                                                @input="updateLineItem(index)"
                                                v-model="item.price"
                                                @click="$event.target.select()"
                                                type="number"
                                                min="0"
                                                step="any"
                                                class="db-field-control po-unit-cost"
                                            />
                                        </td>
                                        <td class="db-table-body-td">
                                            <input
                                                v-on:keypress="onlyNumber($event)"
                                                @keyup="updateLineItem(index)"
                                                v-model="item.quantity"
                                                @click="$event.target.select()"
                                                type="number"
                                                min="1"
                                                class="db-field-control po-qty"
                                            />
                                        </td>
                                        <td class="db-table-body-td">
                                            {{ Number(item.total_discount) === 0 ? '' : '-' }}{{ floatFormat(item.total_discount) }}
                                        </td>
                                        <td class="db-table-body-td">
                                            {{ floatFormat(item.total_tax) }}
                                            <span class="text-slate-400">({{ floatFormat(item.total_tax_rate) }}%)</span>
                                        </td>
                                        <td class="db-table-body-td font-semibold">{{ floatFormat(item.total) }}</td>
                                        <td class="db-table-body-td">
                                            <SmIconSidebarModalEditComponent @click.prevent="editDatatable(index)" />
                                            <SmIconDeleteComponent @click.prevent="removeProduct(index)" />
                                        </td>
                                    </tr>
                                    <tr class="po-totals">
                                        <th class="db-table-body-td" colspan="2">{{ $t('label.total') }}</th>
                                        <th class="db-table-body-td">{{ Number.isInteger(totalQuantity) ? totalQuantity : 0 }}</th>
                                        <th class="db-table-body-td">{{ floatFormat(totalDiscount) }}</th>
                                        <th class="db-table-body-td">{{ floatFormat(totalTax) }}</th>
                                        <th class="db-table-body-td">{{ floatFormat(totalPrice) }}</th>
                                        <th class="db-table-body-td"></th>
                                    </tr>
                                </tbody>
                                <tbody class="db-table-body" v-else>
                                    <tr class="db-table-body-tr">
                                        <td class="db-table-body-td text-center py-10 text-slate-400" colspan="7">
                                            {{ $t('message.purchase_no_products') }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="po-card po-card--note">
                    <div class="po-card__head">
                        <h2 class="po-card__title">{{ $t('label.note') }}</h2>
                    </div>
                    <div class="po-card__body">
                        <div :class="errors.note ? 'invalid textarea-error-box-style' : ''">
                            <quill-editor v-model:value="props.form.note" class="!h-40 textarea-border-radius" />
                            <small class="db-field-alert" v-if="errors.note">{{ errors.note[0] }}</small>
                        </div>
                        <div class="flex flex-wrap gap-3 mt-5">
                            <button
                                v-if="permissionChecker('purchase_create') || permissionChecker('purchase_edit')"
                                type="submit"
                                class="db-btn text-white bg-primary"
                            >
                                <i class="fa-solid fa-circle-check"></i>
                                <span class="tracking-wide">{{ $t('button.save') }}</span>
                            </button>
                            <router-link :to="{ name: 'admin.purchase.list' }" class="db-btn text-white bg-gray-600">
                                <i class="lab lab-fill-close-circle"></i>
                                <span>{{ $t('button.cancel') }}</span>
                            </router-link>
                        </div>
                    </div>
                </section>
            </div>

            <ProductModalComponent
                :item="selectedProduct"
                :modal="modal"
                :productId="productId"
                v-on:submitItem="modalSubmit"
                ref="productModal"
            />
        </form>
    </div>
</template>

<script lang="js">
import purchaseStatusEnum from "../../../enums/modules/purchaseStatusEnum";
import Datepicker from "@vuepic/vue-datepicker";
import "@vuepic/vue-datepicker/dist/main.css";
import { quillEditor } from 'vue3-quill'
import alertService from "../../../services/alertService";
import LoadingComponent from "../components/LoadingComponent";
import ProductModalComponent from "../components/product/ProductModalComponent"
import appService from '../../../services/appService';
import SmIconDeleteComponent from "../components/buttons/SmIconDeleteComponent.vue";
import SmIconSidebarModalEditComponent from "../components/buttons/SmIconSidebarModalEditComponent";
import PurchaseSupplierQuickModal from "./PurchaseSupplierQuickModal.vue";
import ENV from "../../../config/env";

export default {
    name: 'PurchaseCreateAndEditComponent',
    components: {
        Datepicker,
        quillEditor,
        LoadingComponent,
        ProductModalComponent,
        SmIconDeleteComponent,
        SmIconSidebarModalEditComponent,
        PurchaseSupplierQuickModal,
    },
    data() {
        return {
            file: "",
            productId: null,
            errors: {},
            datatable: [],
            loading: {
                isActive: false
            },
            modal: {
                isShowModal: false
            },
            enums: {
                statusEnum: purchaseStatusEnum,
                statusEnumArray: [
                    { statusValue: purchaseStatusEnum.PENDING, statusKey: this.$t('label.pending') },
                    { statusValue: purchaseStatusEnum.ORDERED, statusKey: this.$t('label.ordered') },
                    { statusValue: purchaseStatusEnum.RECEIVED, statusKey: this.$t('label.received') },
                ]
            },
            props: {
                form: {
                    purchase_id: 0,
                    supplier_id: null,
                    date: "",
                    reference_no: '',
                    total: null,
                    status: null,
                    note: "",
                    products: []
                }
            },
            selectedProduct: {
                name: "",
                quantity: 0,
                tax_id: [],
                price: 0,
                discount: 0,
                variation_id: 0,
                variation_names: "",
                product_id: 0,
                sku: "",
                cover: "",
                thumb: "",
                is_variation: false,
                mode: 'add'
            },
            dataTableIndex: null,
            openSelect: null,
            defaultProductImage: (ENV.API_URL || '') + '/images/default/product/thumb.png',
        }
    },
    mounted() {
        this.productList();
        this.$store.dispatch('supplier/lists', { vuex: true });
        this.purchaseInfo();
    },
    computed: {
        setting: function () {
            return this.$store.getters['frontendSetting/lists']
        },
        products: function () {
            return this.$store.getters['product/purchasableList'];
        },
        subtotal: function () {
            return this.datatable.reduce((sum, item) => {
                return sum + +item.subtotal;
            }, 0);
        },
        suppliers: function () {
            return this.$store.getters['supplier/lists'];
        },
        totalPrice: function () {
            return this.datatable.reduce((sum, item) => {
                return sum + +item.total;
            }, 0);
        },
        totalQuantity: function () {
            return this.datatable.reduce((sum, item) => {
                return sum + +item.quantity;
            }, 0);
        },
        totalDiscount: function () {
            return this.datatable.reduce((sum, item) => {
                return sum + +item.total_discount;
            }, 0);
        },
        totalTax: function () {
            return this.datatable.reduce((sum, item) => {
                return sum + +item.total_tax;
            }, 0);
        },
    },
    methods: {
        permissionChecker(e) {
            return appService.permissionChecker(e);
        },
        closeSelect(name) {
            if (this.openSelect === name) {
                this.openSelect = null;
            }
        },
        openSupplierModal() {
            this.$refs.supplierModal?.open?.();
        },
        onSupplierCreated(supplier) {
            if (supplier?.id) {
                this.props.form.supplier_id = supplier.id;
            }
        },
        changeFile: function (e) {
            this.file = e.target.files[0];
        },
        floatFormat: function (num) {
            return appService.floatFormat(num, this.setting.site_digit_after_decimal_point);
        },
        onlyNumber: function (e) {
            return appService.onlyNumber(e);
        },
        floatNumber: function (e) {
            return appService.floatNumber(e);
        },
        taxRateById(id) {
            return this.$refs.productModal.taxRateById(id);
        },
        productImage(product) {
            return product?.cover || product?.thumb || this.defaultProductImage;
        },
        selectProduct: function (id) {
            const product = this.products.find(product => product.id === id);
            if (product) {
                this.selectedProduct = {
                    name: product.name,
                    quantity: 1,
                    sku: product.sku,
                    tax_id: product.taxes,
                    price: product.buying_price,
                    discount: 0,
                    variation_id: 0,
                    variation_names: '',
                    product_id: product.id,
                    cover: product.cover || '',
                    thumb: product.thumb || '',
                    is_variation: product.is_variation,
                    mode: 'add'
                }

                if (product.is_variation) {
                    this.loadInitialVariations(product.id);
                    this.modal.isShowModal = true;
                } else {
                    this.productCheck();
                    this.$nextTick(() => {
                        this.productId = null;
                    });
                }
            }
        },
        modalSubmit: function () {
            this.productCheck();
            this.modal.isShowModal = false;
            this.productId = null;
        },
        productCheck: function () {
            let productExist = null;
            let oldQuantity = null;
            if (this.selectedProduct.mode === 'edit') {
                productExist = this.datatable[this.dataTableIndex];
            } else {
                if (this.datatable.length > 0) {
                    productExist = this.datatable.find(p =>
                        p.product_id === this.selectedProduct.product_id && p.variation_id === this.selectedProduct.variation_id
                    );
                }
            }

            if (productExist) {
                oldQuantity = this.selectedProduct.mode === 'edit' ? 0 : productExist.quantity;
            }

            let tax = 0;
            let total_tax = 0;
            let total_tax_rate = 0;
            let totalDiscount = this.selectedProduct.discount * this.selectedProduct.quantity;
            if (this.selectedProduct.tax_id.length > 0) {
                for (let i = 0; i < this.selectedProduct.tax_id.length; i++) {
                    const id = this.selectedProduct.tax_id[i];
                    const tax_rate = this.taxRateById(id);
                    tax += +((this.selectedProduct.price * tax_rate) / 100);
                    total_tax_rate += +tax_rate;
                }
                total_tax = tax * this.selectedProduct.quantity;
            }

            let finalItem = {
                mode: this.selectedProduct.mode,
                name: this.selectedProduct.name,
                quantity: this.selectedProduct.quantity + oldQuantity,
                tax_id: this.selectedProduct.tax_id,
                price: +this.selectedProduct.price,
                discount: this.selectedProduct.discount,
                variation_id: this.selectedProduct.variation_id,
                variation_names: this.selectedProduct.variation_names,
                product_id: this.selectedProduct.product_id,
                is_variation: this.selectedProduct.is_variation,
                cover: this.selectedProduct.cover || '',
                thumb: this.selectedProduct.thumb || '',
                tax: tax,
                total_tax: total_tax,
                total_tax_rate: total_tax_rate,
                total_discount: totalDiscount,
                subtotal: this.selectedProduct.quantity * this.selectedProduct.price,
                total: (+(this.selectedProduct.quantity * this.selectedProduct.price) + (+total_tax) - (+totalDiscount)).toFixed(2),
                sku: this.selectedProduct.sku,
                item_id: this.selectedProduct.is_variation ? this.selectedProduct.variation_id : this.selectedProduct.product_id
            }

            if (!productExist) {
                this.datatable.push(finalItem);
            } else {
                productExist.quantity = finalItem.quantity;
                productExist.tax_id = finalItem.tax_id;
                productExist.price = finalItem.price;
                productExist.discount = finalItem.discount;
                productExist.tax = finalItem.tax;
                productExist.total_tax = finalItem.total_tax;
                productExist.total_tax_rate = finalItem.total_tax_rate;
                productExist.total_discount = finalItem.total_discount;
                productExist.subtotal = finalItem.subtotal;
                productExist.total = finalItem.total;
                productExist.sku = finalItem.sku;
                productExist.item_id = finalItem.is_variation ? finalItem.variation_id : finalItem.product_id;
                productExist.variation_names = finalItem.variation_names;
                productExist.variation_id = finalItem.variation_id;
                productExist.cover = finalItem.cover || productExist.cover || '';
                productExist.thumb = finalItem.thumb || productExist.thumb || '';
            }
        },
        editDatatable: function (index) {
            const product = this.datatable[index];
            this.selectedProduct = {
                name: product.name,
                quantity: product.quantity,
                tax_id: product.tax_id.length === 0 ? [] : product.tax_id,
                price: product.price,
                discount: product.discount,
                variation_id: product.variation_id,
                variation_names: product.variation_names,
                product_id: product.product_id,
                is_variation: product.is_variation,
                sku: product.sku,
                cover: product.cover || '',
                thumb: product.thumb || '',
                mode: 'edit'
            }

            this.dataTableIndex = index;
            this.loadInitialVariations(product.product_id);
            this.modal.isShowModal = true;
        },
        save: function () {
            try {
                const fd = new FormData();
                fd.append('supplier_id', this.props.form.supplier_id ?? "");
                fd.append('date', this.props.form.date ? this.props.form.date : '');
                fd.append('reference_no', this.props.form.reference_no);
                fd.append('subtotal', this.subtotal);
                fd.append('tax', this.totalTax);
                fd.append('discount', this.totalDiscount);
                fd.append('total', this.totalPrice);
                fd.append('status', this.props.form.status ?? "");
                fd.append('note', this.props.form.note);
                fd.append('products', JSON.stringify(this.datatable));
                if (this.file) {
                    fd.append('file', this.file);
                }
                this.loading.isActive = true;
                const tempId = this.$store.getters['purchase/temp'].temp_id;
                this.$store.dispatch('purchase/save', { form: fd })
                    .then((res) => {
                        this.loading.isActive = false;
                        alertService.successFlip((tempId === null ? 0 : 1), this.$t('menu.purchase'));
                        this.reset();
                        this.$router.push({ name: 'admin.purchase.list' });
                    })
                    .catch((err) => {
                        this.loading.isActive = false;
                        this.errors = err.response.data.errors;
                        if (this.errors.global) {
                            alertService.error(this.errors.global[0]);
                        }
                    })
            } catch (err) {
                this.loading.isActive = false;
                alertService.error(err);
            }
        },
        removeProduct: function (productIndex) {
            this.datatable.splice(productIndex, 1);
        },
        updateLineItem: function (i) {
            const row = this.datatable[i];
            const qty = Number(row.quantity) || 0;
            const price = Number(row.price) || 0;
            let tax = 0;
            let total_tax_rate = 0;
            const taxIds = Array.isArray(row.tax_id) ? row.tax_id : [];
            if (taxIds.length > 0) {
                for (let t = 0; t < taxIds.length; t++) {
                    const tax_rate = Number(this.taxRateById(taxIds[t])) || 0;
                    tax += (price * tax_rate) / 100;
                    total_tax_rate += tax_rate;
                }
            }
            row.tax = tax;
            row.total_tax_rate = total_tax_rate;
            row.total_tax = tax * qty;
            row.total_discount = (Number(row.discount) || 0) * qty;
            row.subtotal = (qty * price).toFixed(2);
            row.total = ((qty * price) + (+row.total_tax) - (+row.total_discount)).toFixed(2);
        },
        updateQuantity: function (i) {
            this.updateLineItem(i);
        },
        productList: function () {
            this.loading.isActive = true;
            this.$store.dispatch('product/getPurchasableProduct').then(() => {
                this.loading.isActive = false;
            }).catch((err) => {
                this.loading.isActive = false;
                alertService.error(err.response?.data?.message || this.$t('message.something_wrong'));
            });
        },
        loadInitialVariations: function (product_id) {
            this.loading.isActive = true;
            this.$store.commit('productVariation/initialVariation', []);
            this.$store.dispatch("productVariation/initialVariation", product_id).then((res) => {
                this.loading.isActive = false;
            }).catch((err) => {
                this.loading.isActive = false;
            });
        },
        purchaseInfo: function () {
            if (!isNaN(this.$route.params.id)) {
                this.$store.dispatch('purchase/edit', this.$route.params.id).then((res) => {
                    this.getPurchase(res.data.data);
                })
            }
        },
        getPurchase: function (purchase) {
            this.props.form.purchase_id = purchase.id;
            this.props.form.date = purchase.date;
            this.props.form.supplier_id = purchase.supplier_id;
            this.props.form.reference_no = purchase.reference_no ? purchase.reference_no : '';
            this.props.form.total = purchase.total;
            this.props.form.status = purchase.status;
            this.props.form.note = purchase.note;
            const products = [];
            for (let i = 0; i < purchase.products.length; i++) {
                const product = purchase.products[i];
                const tax_id = [];
                let total_tax_rate = 0;
                if (product.taxes) {
                    for (let j = 0; j < product.taxes.length; j++) {
                        const tax = product.taxes[j];
                        tax_id.push(tax.tax_id);
                        total_tax_rate = total_tax_rate + +tax.tax_rate;
                    }
                }
                const listed = this.products.find((p) => Number(p.id) === Number(product.product_id));
                products.push({
                    product_id: product.product_id,
                    item_id: product.item_id,
                    variation_names: product.variation_names,
                    sku: product.sku,
                    name: product.product_name,
                    cover: product.cover || listed?.cover || '',
                    thumb: product.thumb || listed?.thumb || '',
                    price: this.floatFormat(product.price),
                    quantity: product.quantity,
                    discount: product.discount > 0 ? product.discount / product.quantity : 0,
                    total_discount: +product.discount,
                    tax: product.tax > 0 ? product.tax / product.quantity : 0,
                    total_tax: product.tax,
                    total_tax_rate: total_tax_rate,
                    tax_id: tax_id,
                    subtotal: product.subtotal,
                    total: product.total,
                    is_variation: !!product.product_variation,
                    variation_id: product.product_variation ? product.item_id : 0
                });
            }
            this.datatable = products;
        },
        reset: function () {
            this.props.form.purchase_id = 0;
            this.props.form.supplier_id = null;
            this.props.form.date = "";
            this.props.form.reference_no = "";
            this.props.form.total = null;
            this.props.form.status = null;
            this.props.form.note = "";
            this.props.form.products = [];
            this.datatable = [];
            this.file = "";
            if (this.$refs.fileProperty) {
                this.$refs.fileProperty.value = "";
            }
            this.errors = {}
        }
    }
}
</script>

<style scoped>
.po-page {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.po-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
}

.po-header__title {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
    color: #111827;
    letter-spacing: -0.02em;
}

.po-header__subtitle {
    margin: 0.35rem 0 0;
    font-size: 0.875rem;
    color: #6b7280;
    max-width: 36rem;
    line-height: 1.45;
}

.po-grid {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    position: relative;
}

.po-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 1rem;
    box-shadow: 0 1px 2px rgba(16, 24, 40, 0.04);
    overflow: visible;
    position: relative;
    z-index: 1;
}

.po-card--details {
    z-index: 5;
}

.po-card--details.is-open {
    z-index: 90;
}

.po-card--picker {
    z-index: 4;
}

.po-card--picker.is-open {
    z-index: 90;
}

.po-card--table,
.po-card--note {
    z-index: 1;
}

.po-details-row {
    position: relative;
    overflow: visible;
    z-index: 1;
}

.po-field-overflow {
    position: relative;
    z-index: 2;
    overflow: visible;
}

.po-field-overflow.is-select-open {
    z-index: 100;
}

.po-card :deep(.vue-select) {
    position: relative;
    z-index: 1;
    width: 100%;
    overflow: visible;
}

.po-card :deep(.vue-dropdown),
.po-card :deep([role="listbox"]) {
    z-index: 200 !important;
    position: absolute !important;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
    overflow-y: auto !important;
    -webkit-overflow-scrolling: touch;
}

.po-card__head {
    padding: 1rem 1.25rem 0.25rem;
}

.po-card__head--row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.75rem;
}

.po-card__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: #111827;
}

.po-card__hint {
    margin: 0.35rem 0 0;
    font-size: 0.8125rem;
    color: #6b7280;
    line-height: 1.4;
}

.po-card__body {
    padding: 1rem 1.25rem 1.25rem;
}

.po-supplier {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
    align-items: stretch;
}

.po-supplier__select {
    flex: 1 1 16rem;
    min-width: 0;
}

.po-supplier__add {
    flex: 0 0 auto;
}

.po-product-pick {
    position: relative;
    z-index: 5;
    max-width: 42rem;
    width: 100%;
}

.po-product-pick.is-select-open {
    z-index: 100;
}

.po-product-pick__icon {
    position: absolute;
    top: 50%;
    left: 0.95rem;
    transform: translateY(-50%);
    z-index: 3;
    color: #6b7280;
    pointer-events: none;
}

.po-product-pick__select {
    width: 100%;
    padding-left: 2.4rem;
}

.po-product-pick__count {
    margin: 0.45rem 0 0;
    font-size: 0.75rem;
    color: #6b7280;
    font-weight: 600;
}

.po-product-pick :deep(.vue-dropdown),
.po-product-pick :deep([role="listbox"]) {
    z-index: 220 !important;
    min-width: 100%;
    max-width: min(42rem, 92vw);
    width: 100%;
}

.po-table-scroll {
    max-height: min(28rem, 58vh);
    overflow: auto;
    -webkit-overflow-scrolling: touch;
}

.po-table-scroll .po-table thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #fff;
}

.po-table-scroll .po-totals th {
    position: sticky;
    bottom: 0;
    z-index: 2;
}

.po-option {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.15rem 0;
    min-width: 0;
}

.po-option__thumb {
    width: 2.25rem;
    height: 2.25rem;
    object-fit: cover;
    border-radius: 0.45rem;
    border: 1px solid #e5e7eb;
    background: #f8fafc;
    flex-shrink: 0;
}

.po-option__meta {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.po-option__name {
    font-size: 0.875rem;
    font-weight: 600;
    color: #111827;
    line-height: 1.25;
}

.po-option__sku {
    font-size: 0.7rem;
    color: #6b7280;
}

.po-chip {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    background: #eef2ff;
    color: #4338ca;
    font-size: 0.75rem;
    font-weight: 700;
}

.po-product-cell {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 14rem;
}

.po-product-cell__thumb {
    width: 3rem;
    height: 3rem;
    object-fit: cover;
    border-radius: 0.65rem;
    border: 1px solid #e5e7eb;
    background: #f8fafc;
    flex-shrink: 0;
}

.po-product-cell__name {
    margin: 0;
    font-size: 0.875rem;
    font-weight: 600;
    color: #111827;
    line-height: 1.3;
}

.po-product-cell__meta {
    margin: 0.2rem 0 0;
    font-size: 0.75rem;
    color: #6b7280;
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.po-qty {
    max-width: 5.5rem;
}

.po-unit-cost {
    max-width: 7.5rem;
}

.po-totals th {
    background: #f8fafc;
    font-weight: 700;
}

@media (max-width: 767px) {
    .po-product-pick {
        max-width: 100%;
    }

    .po-product-pick :deep(.vue-dropdown),
    .po-product-pick :deep([role="listbox"]) {
        max-width: 100%;
    }

    .po-table-scroll {
        max-height: min(22rem, 52vh);
    }
}
</style>
