<template>
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" v-print="printObj"
            class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-primary">
            <i class="lab lab-line-printer lab-font-size-16 text-white"></i>
            <span class="text-sm capitalize text-white"> {{ $t('button.print_invoice') }}</span>
        </button>
        <button type="button" :disabled="jpegDownloading" @click="downloadJpeg"
            class="flex items-center justify-center gap-2 px-4 h-[38px] rounded shadow-db-card bg-heading">
            <i class="fa-solid fa-download text-white"></i>
            <span class="text-sm capitalize text-white">{{ $t('button.download_jpeg') || 'Download Invoice' }}</span>
        </button>
    </div>

    <div id="receipt" class="modal">
        <div class="invoice-sheet" id="print">
            <div class="invoice-head__gold"></div>
            <div class="invoice-head">
                <div class="invoice-head__row">
                    <div class="invoice-brand">
                        <img
                            v-if="themeLogo"
                            class="invoice-logo"
                            :src="themeLogo"
                            alt=""
                            @error="themeLogo = ''"
                        />
                        <h3 class="invoice-brand__name">{{ company.company_name }}</h3>
                        <p class="invoice-brand__meta">{{ company.company_address }}</p>
                        <p class="invoice-brand__meta">
                            {{ $t('label.tel') }}: {{ company.company_calling_code }} {{ company.company_phone }}
                        </p>
                    </div>
                    <table class="invoice-badge"><tbody><tr><td>INVOICE</td></tr></tbody></table>
                </div>
            </div>

            <div class="invoice-body">
                <div class="invoice-meta">
                    <div>
                        <span class="invoice-kicker">{{ $t('label.order_id') }}</span>
                        <strong>#{{ order.order_serial_no }}</strong>
                    </div>
                    <div class="invoice-meta__right">
                        <span class="invoice-kicker">{{ $t('label.order_date_time') }}</span>
                        <strong>{{ order.order_date }} · {{ order.order_time }}</strong>
                    </div>
                </div>

                <table class="invoice-chips">
                    <tbody>
                        <tr>
                            <td class="invoice-chip">{{ enums.orderTypeEnumArray[order.order_type] }}</td>
                            <td class="invoice-chip invoice-chip--gold">{{ paymentTypeLabel }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-items">
                    <thead>
                        <tr>
                            <th class="qty">Qty</th>
                            <th>Item</th>
                            <th class="amt">Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="orderProducts.length > 0" v-for="product in orderProducts" :key="product.id || product.product_name">
                            <td class="qty">{{ product.quantity }}</td>
                            <td>
                                <p class="item-name">{{ product.product_name }}</p>
                                <p v-if="product.variation_names" class="item-var">{{ product.variation_names }}</p>
                                <p v-if="Number(product.discount) > 0" class="item-disc">
                                    Discount: {{ product.discount_label || product.discount_currency_price }}
                                </p>
                                <p v-if="product.product_tax && product.product_tax.length > 0"
                                    v-for="tax in product.product_tax" :key="tax.tax_name" class="item-var">
                                    {{ tax.tax_name }} ({{ tax.tax_rate }}%)
                                </p>
                            </td>
                            <td class="amt">{{ product.subtotal_currency_price }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-totals">
                    <tbody>
                        <tr>
                            <td>{{ $t('label.subtotal') }}</td>
                            <td>{{ order.subtotal_currency_price }}</td>
                        </tr>
                        <tr>
                            <td>{{ $t('label.tax_fee') }}</td>
                            <td>{{ order.tax_currency_price }}</td>
                        </tr>
                        <tr v-if="Number(order.discount) > 0 || hasLineDiscount">
                            <td>{{ $t('label.discount') }}</td>
                            <td>{{ order.discount_currency_price }}</td>
                        </tr>
                        <tr v-if="order.order_type === enums.orderTypeEnum.DELIVERY">
                            <td>{{ $t('label.shipping_charge') }}</td>
                            <td>{{ order.shipping_charge_currency_price }}</td>
                        </tr>
                    </tbody>
                </table>

                <div class="invoice-totalbar">
                    <span>{{ $t('label.total') }}</span>
                    <strong>{{ order.total_currency_price }}</strong>
                </div>

                <div class="invoice-customer">
                    <p class="invoice-kicker">{{ $t('label.customer') }}</p>
                    <p class="invoice-customer__name">{{ invoiceCustomerName }}</p>
                    <p v-if="invoiceCustomerPhone">{{ invoiceCustomerPhone }}</p>
                    <p v-if="invoiceAddressLine">{{ invoiceAddressLine }}</p>
                    <p v-else-if="order.order_type === enums.orderTypeEnum.PICK_UP">{{ invoiceOutletLine }}</p>
                </div>

                <div class="invoice-thanks">
                    <p>{{ $t('message.thank_you') }}</p>
                    <p>{{ $t('message.please_come_again') }}</p>
                </div>
            </div>

            <div class="invoice-foot">
                <span>{{ $t('label.powered_by') }}</span>
                <strong>{{ company.company_name }}</strong>
            </div>
        </div>
    </div>
</template>

<script>
import print from "vue3-print-nb";
import appService from "../../../services/appService";
import orderTypeEnum from "../../../enums/modules/orderTypeEnum";
import addressTypeEnum from "../../../enums/modules/addressTypeEnum";
import paymentTypeEnum from "../../../enums/modules/paymentTypeEnum";

export default {
    name: "OnlineOrderReceiptComponent",
    props: {
        order: Object,
        orderProducts: Object,
        orderUser: Object,
        orderAddress: Object
    },
    directives: {
        print
    },
    data() {
        return {
            jpegDownloading: false,
            themeLogo: '',
            loading: {
                isActive: false
            },
            printObj: {
                id: "print",
                popTitle: this.$t("menu.order_receipt"),
            },
            enums: {
                orderTypeEnum: orderTypeEnum,
                addressTypeEnum: addressTypeEnum,
                orderTypeEnumArray: {
                    [orderTypeEnum.DELIVERY]: this.$t("label.delivery"),
                    [orderTypeEnum.PICK_UP]: this.$t("label.pick_up")
                },
            }
        }
    },
    mounted() {
        this.$store.dispatch("company/lists").then().catch();
        this.$store.dispatch("frontendSetting/lists").then((res) => {
            this.themeLogo = res?.data?.data?.theme_logo || this.$store.getters['frontendSetting/lists']?.theme_logo || '';
        }).catch(() => {
            this.themeLogo = this.$store.getters['frontendSetting/lists']?.theme_logo || '';
        });
    },
    computed: {
        company: function () {
            return this.$store.getters['company/lists'];
        },
        outletAddress: function () {
            return this.$store.getters['onlineOrder/outletAddress'];
        },
        addressList: function () {
            const raw = this.orderAddress;
            if (Array.isArray(raw)) {
                return raw;
            }
            if (raw && typeof raw === 'object') {
                return Object.values(raw).filter((row) => row && typeof row === 'object');
            }
            return [];
        },
        shippingAddress: function () {
            return this.addressList.find((a) => Number(a.address_type) === Number(addressTypeEnum.SHIPPING))
                || this.addressList[0]
                || null;
        },
        invoiceCustomerName: function () {
            return this.shippingAddress?.full_name || this.orderUser?.name || '';
        },
        invoiceCustomerPhone: function () {
            if (this.shippingAddress) {
                return this.formatPhone(this.shippingAddress.country_code, this.shippingAddress.phone);
            }
            return this.formatPhone(this.orderUser?.country_code, this.orderUser?.phone);
        },
        invoiceAddressLine: function () {
            const address = this.shippingAddress;
            if (!address) {
                return '';
            }
            return [address.address, address.city, address.state, address.country, address.zip_code]
                .filter(Boolean)
                .join(', ');
        },
        invoiceOutletLine: function () {
            const address = this.outletAddress || {};
            return [address.address, address.city, address.state, address.country, address.zip_code]
                .filter(Boolean)
                .join(', ');
        },
        hasLineDiscount: function () {
            const list = Array.isArray(this.orderProducts) ? this.orderProducts : [];
            return list.some((row) => Number(row?.discount) > 0);
        },
        paymentTypeLabel: function () {
            const order = this.order || {};
            if (order.is_cod || Number(order.payment_method) === paymentTypeEnum.CASH_ON_DELIVERY) {
                return this.$t('label.cash_on_delivery');
            }
            return order.payment_method_name
                || order.swich_payin?.method_label
                || this.$t('label.payment_type');
        },
    },
    methods: {
        formatPhone(countryCode, phone) {
            return appService.formatPhone(countryCode, phone);
        },
        async downloadJpeg() {
            const source = document.getElementById('print');
            if (!source || this.jpegDownloading) {
                return;
            }
            this.jpegDownloading = true;
            const receipt = document.getElementById('receipt');
            const prevReceipt = receipt ? receipt.getAttribute('style') : null;
            if (receipt) {
                receipt.style.cssText = 'display:block !important;position:fixed;left:-12000px;top:0;opacity:1;visibility:visible;z-index:-1;';
            }
            try {
                await this.$nextTick();
                const html2canvas = (await import('html2canvas')).default;
                const canvas = await html2canvas(source, {
                    backgroundColor: '#F7F3EA',
                    scale: 2,
                    useCORS: true,
                    logging: false,
                    width: source.scrollWidth,
                    height: source.scrollHeight,
                    windowWidth: source.scrollWidth,
                    windowHeight: source.scrollHeight,
                });
                const link = document.createElement('a');
                const serial = this.order?.order_serial_no || this.order?.id || 'invoice';
                link.download = `invoice-${serial}.jpg`;
                link.href = canvas.toDataURL('image/jpeg', 0.92);
                link.click();
            } catch (e) {
                console.error(e);
            } finally {
                if (receipt) {
                    if (prevReceipt === null) {
                        receipt.removeAttribute('style');
                    } else {
                        receipt.setAttribute('style', prevReceipt);
                    }
                }
                this.jpegDownloading = false;
            }
        },
    },
}
</script>

<style>
.invoice-sheet {
    width: 400px;
    max-width: 400px;
    box-sizing: border-box;
    overflow: visible;
    background: #F7F3EA;
    color: #1F2937;
    font-family: Arial, Helvetica, sans-serif;
}
.invoice-head {
    background: #1A2744;
    color: #F7F3EA;
    padding: 16px;
}
.invoice-head__gold {
    height: 5px;
    background: #C4A35A;
}
.invoice-head__row {
    display: table;
    width: 100%;
}
.invoice-brand {
    display: table-cell;
    vertical-align: top;
    padding-right: 10px;
}
.invoice-logo {
    display: block;
    max-height: 36px;
    max-width: 140px;
    margin-bottom: 8px;
    object-fit: contain;
    background: #ffffff;
    padding: 4px 6px;
}
.invoice-brand__name {
    margin: 0 0 6px;
    font-size: 18px;
    line-height: 22px;
    font-weight: 700;
    color: #F7F3EA;
}
.invoice-brand__meta {
    margin: 0;
    font-size: 12px;
    line-height: 16px;
    color: #D6CBB2;
}
.invoice-badge {
    display: table;
    float: right;
    border-collapse: collapse;
    background: #C4A35A;
}
.invoice-badge td {
    background: #C4A35A;
    color: #1A2744;
    font-size: 12px;
    font-weight: 700;
    padding: 8px 12px;
    line-height: 16px;
    white-space: nowrap;
}
.invoice-body {
    padding: 16px;
}
.invoice-meta {
    display: table;
    width: 100%;
    margin-bottom: 12px;
}
.invoice-meta > div {
    display: table-cell;
    vertical-align: top;
}
.invoice-meta__right {
    text-align: right;
}
.invoice-kicker {
    display: block;
    font-size: 11px;
    line-height: 14px;
    text-transform: uppercase;
    color: #C4A35A;
    font-weight: 700;
    margin-bottom: 3px;
}
.invoice-meta strong {
    display: block;
    font-size: 13px;
    line-height: 18px;
    color: #1A2744;
    font-weight: 700;
}
.invoice-chips {
    border-collapse: separate;
    border-spacing: 8px 0;
    margin: 0 0 14px -8px;
}
.invoice-chip {
    background: #1A2744;
    color: #F7F3EA;
    font-size: 12px;
    font-weight: 700;
    padding: 8px 12px;
    line-height: 16px;
    white-space: nowrap;
    border: 0;
}
.invoice-chip--gold {
    background: #C4A35A;
    color: #1A2744;
}
.invoice-items {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 8px;
}
.invoice-items thead th {
    background: #1A2744;
    color: #F7F3EA;
    font-size: 12px;
    font-weight: 700;
    text-align: left;
    padding: 10px 8px;
    line-height: 16px;
}
.invoice-items thead th.amt,
.invoice-items td.amt {
    text-align: right;
    white-space: nowrap;
}
.invoice-items thead th.qty,
.invoice-items td.qty {
    width: 36px;
    text-align: center;
}
.invoice-items tbody td {
    font-size: 12px;
    line-height: 16px;
    padding: 8px;
    border-bottom: 1px solid #E6DCC8;
    vertical-align: top;
    color: #1F2937;
    background: #FFFdf8;
}
.item-name {
    margin: 0;
    font-weight: 600;
}
.item-var {
    margin: 2px 0 0;
    font-size: 11px;
    line-height: 14px;
    color: #6B7280;
}
.item-disc {
    margin: 3px 0 0;
    font-size: 11px;
    line-height: 14px;
    font-weight: 700;
    color: #1A2744;
}
.invoice-totals {
    width: 100%;
    border-collapse: collapse;
    margin: 4px 0 8px;
}
.invoice-totals td {
    font-size: 12px;
    line-height: 16px;
    padding: 4px 2px;
    color: #4B5563;
}
.invoice-totals td:last-child {
    text-align: right;
    color: #1A2744;
}
.invoice-totalbar {
    background: #C4A35A;
    color: #1A2744;
    padding: 10px 12px;
    margin-bottom: 12px;
    overflow: hidden;
}
.invoice-totalbar span {
    float: left;
    font-size: 12px;
    font-weight: 700;
    line-height: 20px;
}
.invoice-totalbar strong {
    float: right;
    font-size: 16px;
    font-weight: 700;
    line-height: 20px;
}
.invoice-customer {
    background: #ffffff;
    border-left: 3px solid #C4A35A;
    padding: 10px 12px;
    margin-bottom: 12px;
}
.invoice-customer__name {
    margin: 0 0 4px;
    font-size: 14px;
    line-height: 18px;
    font-weight: 700;
    color: #1A2744;
}
.invoice-customer p {
    margin: 0;
    font-size: 12px;
    line-height: 16px;
    color: #374151;
}
.invoice-thanks {
    text-align: center;
    padding: 4px 0 8px;
    color: #1A2744;
}
.invoice-thanks p {
    margin: 0;
    font-size: 12px;
    line-height: 16px;
    font-style: italic;
}
.invoice-foot {
    background: #1A2744;
    color: #D6CBB2;
    padding: 12px 16px;
    overflow: hidden;
    font-size: 12px;
    line-height: 16px;
}
.invoice-foot span {
    float: left;
}
.invoice-foot strong {
    float: right;
    color: #C4A35A;
    font-size: 13px;
}
@media print {
    .invoice-sheet {
        width: 400px;
        max-width: 400px;
    }
}
</style>
