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
            <div class="inv-goldbar"></div>
            <table class="inv-head">
                <tbody>
                    <tr>
                        <td class="inv-head-left">
                            <div class="inv-head-pad">
                                <img
                                    v-if="themeLogo"
                                    class="inv-logo"
                                    :src="themeLogo"
                                    alt=""
                                    @error="themeLogo = ''"
                                />
                                <p class="inv-name">{{ company.company_name }}</p>
                                <p class="inv-meta-line">{{ company.company_address }}</p>
                                <p class="inv-meta-line">
                                    Tel: {{ company.company_calling_code }} {{ company.company_phone }}
                                </p>
                            </div>
                        </td>
                        <td class="inv-head-right">
                            <div class="inv-head-pad inv-head-pad-right">
                                <div class="inv-badge">INVOICE</div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="inv-body">
                <table class="inv-meta">
                    <tbody>
                        <tr>
                            <td>
                                <p class="inv-kicker">ORDER ID</p>
                                <p class="inv-strong">#{{ order.order_serial_no }}</p>
                            </td>
                            <td class="inv-right">
                                <p class="inv-kicker">DATE / TIME</p>
                                <p class="inv-strong">{{ order.order_date }} · {{ order.order_time }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="inv-chips">
                    <tbody>
                        <tr>
                            <td>
                                <div class="inv-tag inv-tag-navy">{{ enums.orderTypeEnumArray[order.order_type] }}</div>
                            </td>
                            <td>
                                <div class="inv-tag inv-tag-gold">{{ paymentTypeLabel }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="inv-items">
                    <tbody>
                        <tr>
                            <td class="inv-qty">
                                <div class="inv-th">Qty</div>
                            </td>
                            <td>
                                <div class="inv-th">Item</div>
                            </td>
                            <td class="inv-amt">
                                <div class="inv-th inv-th-right">Price</div>
                            </td>
                        </tr>
                        <tr v-if="orderProducts.length > 0" v-for="product in orderProducts" :key="product.id || product.product_name">
                            <td class="inv-qty">
                                <div class="inv-td">{{ product.quantity }}</div>
                            </td>
                            <td>
                                <div class="inv-td">
                                    <p class="item-name">{{ product.product_name }}</p>
                                    <p v-if="product.variation_names" class="item-var">{{ product.variation_names }}</p>
                                    <p v-if="Number(product.discount) > 0" class="item-disc">
                                        Discount: {{ product.discount_label || product.discount_currency_price }}
                                    </p>
                                </div>
                            </td>
                            <td class="inv-amt">
                                <div class="inv-td inv-td-right">{{ product.subtotal_currency_price }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="inv-sums">
                    <tbody>
                        <tr>
                            <td>Subtotal</td>
                            <td class="inv-right">{{ order.subtotal_currency_price }}</td>
                        </tr>
                        <tr>
                            <td>Tax Fee</td>
                            <td class="inv-right">{{ order.tax_currency_price }}</td>
                        </tr>
                        <tr v-if="Number(order.discount) > 0 || hasLineDiscount">
                            <td>Discount</td>
                            <td class="inv-right">{{ order.discount_currency_price }}</td>
                        </tr>
                        <tr v-if="order.order_type === enums.orderTypeEnum.DELIVERY">
                            <td>Shipping Charge</td>
                            <td class="inv-right">{{ order.shipping_charge_currency_price }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="inv-total">
                    <tbody>
                        <tr>
                            <td><div class="inv-total-pad">TOTAL</div></td>
                            <td><div class="inv-total-pad inv-right">{{ order.total_currency_price }}</div></td>
                        </tr>
                    </tbody>
                </table>

                <div class="inv-customer">
                    <p class="inv-kicker">CUSTOMER</p>
                    <p class="inv-customer-name">{{ invoiceCustomerName }}</p>
                    <p v-if="invoiceCustomerPhone">{{ invoiceCustomerPhone }}</p>
                    <p v-if="invoiceAddressLine">{{ invoiceAddressLine }}</p>
                    <p v-else-if="order.order_type === enums.orderTypeEnum.PICK_UP">{{ invoiceOutletLine }}</p>
                </div>

                <div class="inv-thanks">
                    <p>Thank You</p>
                    <p>Please Come Again</p>
                </div>
            </div>

            <table class="inv-foot">
                <tbody>
                    <tr>
                        <td><div class="inv-foot-pad">Powered by</div></td>
                        <td><div class="inv-foot-pad inv-right inv-foot-brand">{{ company.company_name }}</div></td>
                    </tr>
                </tbody>
            </table>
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
            const host = document.createElement('div');
            host.style.cssText = 'position:fixed;top:0;left:0;width:420px;z-index:2147483646;background:#F7F3EA;';
            const clone = source.cloneNode(true);
            clone.id = 'print-jpeg-clone';
            host.appendChild(clone);
            document.body.appendChild(host);
            try {
                await new Promise((r) => setTimeout(r, 80));
                const html2canvas = (await import('html2canvas')).default;
                const canvas = await html2canvas(clone, {
                    backgroundColor: '#F7F3EA',
                    scale: 2,
                    useCORS: true,
                    logging: false,
                    scrollX: 0,
                    scrollY: 0,
                    windowWidth: 420,
                    windowHeight: Math.max(clone.scrollHeight, 800),
                });
                const link = document.createElement('a');
                const serial = this.order?.order_serial_no || this.order?.id || 'invoice';
                link.download = `invoice-${serial}.jpg`;
                link.href = canvas.toDataURL('image/jpeg', 0.92);
                link.click();
            } catch (e) {
                console.error(e);
            } finally {
                host.remove();
                this.jpegDownloading = false;
            }
        },
    },
}
</script>

<style>
.invoice-sheet {
    width: 420px;
    max-width: 420px;
    box-sizing: border-box;
    background: #F7F3EA;
    color: #1F2937;
    font-family: Arial, Helvetica, sans-serif;
}
.invoice-sheet table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
}
.invoice-sheet td {
    padding: 0;
    vertical-align: top;
    border: 0;
}
.inv-goldbar {
    height: 6px;
    background: #C4A35A;
}
.inv-head {
    background: #1A2744;
    width: 100%;
}
.inv-head-left {
    width: 70%;
}
.inv-head-right {
    width: 30%;
    text-align: right;
}
.inv-head-pad {
    padding: 16px;
}
.inv-head-pad-right {
    padding-left: 0;
}
.inv-logo {
    display: block;
    max-height: 36px;
    max-width: 140px;
    margin-bottom: 10px;
    background: #ffffff;
    padding: 4px 6px;
}
.inv-name {
    margin: 0 0 6px;
    font-size: 18px;
    line-height: 24px;
    font-weight: 700;
    color: #F7F3EA;
}
.inv-meta-line {
    margin: 0;
    font-size: 12px;
    line-height: 18px;
    color: #D6CBB2;
}
.inv-badge {
    display: inline-block;
    background: #C4A35A;
    color: #1A2744;
    font-size: 13px;
    font-weight: 700;
    line-height: 20px;
    padding: 8px 14px;
}
.inv-body {
    padding: 16px;
}
.inv-kicker {
    margin: 0 0 4px;
    font-size: 11px;
    line-height: 16px;
    font-weight: 700;
    color: #C4A35A;
}
.inv-strong {
    margin: 0;
    font-size: 13px;
    line-height: 20px;
    font-weight: 700;
    color: #1A2744;
}
.inv-meta {
    margin-bottom: 12px;
}
.inv-right {
    text-align: right;
}
.inv-chips {
    margin-bottom: 12px;
}
.inv-chips td {
    width: 50%;
    padding-right: 8px;
}
.inv-chips td:last-child {
    padding-right: 0;
    padding-left: 8px;
}
.inv-tag {
    font-size: 13px;
    font-weight: 700;
    line-height: 20px;
    padding: 10px 14px;
}
.inv-tag-navy {
    background: #1A2744;
    color: #F7F3EA;
}
.inv-tag-gold {
    background: #C4A35A;
    color: #1A2744;
}
.inv-items {
    margin-bottom: 8px;
}
.inv-qty {
    width: 48px;
}
.inv-amt {
    width: 90px;
}
.inv-th {
    background: #1A2744;
    color: #F7F3EA;
    font-size: 13px;
    font-weight: 700;
    line-height: 20px;
    padding: 10px 12px;
}
.inv-th-right {
    text-align: right;
}
.inv-td {
    background: #FFFdf8;
    font-size: 13px;
    line-height: 20px;
    padding: 10px 12px;
    color: #1F2937;
    border-bottom: 1px solid #E6DCC8;
}
.inv-td-right {
    text-align: right;
    white-space: nowrap;
}
.item-name {
    margin: 0;
    font-weight: 700;
    line-height: 20px;
}
.item-var {
    margin: 4px 0 0;
    font-size: 12px;
    line-height: 18px;
    color: #6B7280;
}
.item-disc {
    margin: 4px 0 0;
    font-size: 12px;
    line-height: 18px;
    font-weight: 700;
    color: #1A2744;
}
.inv-sums {
    margin: 8px 0;
}
.inv-sums td {
    font-size: 13px;
    line-height: 20px;
    padding: 4px 2px;
    color: #4B5563;
}
.inv-sums td.inv-right {
    color: #1A2744;
}
.inv-total {
    margin-bottom: 12px;
}
.inv-total td {
    width: 50%;
    background: #C4A35A;
}
.inv-total-pad {
    background: #C4A35A;
    color: #1A2744;
    font-size: 14px;
    font-weight: 700;
    line-height: 22px;
    padding: 12px 14px;
}
.inv-customer {
    background: #ffffff;
    border-left: 4px solid #C4A35A;
    padding: 12px 14px;
    margin-bottom: 12px;
}
.inv-customer-name {
    margin: 0 0 4px;
    font-size: 14px;
    line-height: 20px;
    font-weight: 700;
    color: #1A2744;
}
.inv-customer p {
    margin: 0;
    font-size: 13px;
    line-height: 20px;
    color: #374151;
}
.inv-thanks {
    text-align: center;
    padding: 6px 0 10px;
    color: #1A2744;
}
.inv-thanks p {
    margin: 0;
    font-size: 13px;
    line-height: 20px;
    font-style: italic;
}
.inv-foot {
    background: #1A2744;
    width: 100%;
}
.inv-foot td {
    width: 50%;
    background: #1A2744;
}
.inv-foot-pad {
    background: #1A2744;
    color: #D6CBB2;
    font-size: 13px;
    line-height: 20px;
    padding: 12px 16px;
}
.inv-foot-brand {
    color: #C4A35A;
    font-weight: 700;
}
@media print {
    .invoice-sheet {
        width: 420px;
        max-width: 420px;
    }
}
</style>
