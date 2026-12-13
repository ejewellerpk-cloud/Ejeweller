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
        <div class="invoice-sheet rounded-none bg-white" id="print">
            <div class="invoice-sheet__body">
                <div class="text-center pb-3">
                    <h3 class="font-bold mb-1 text-base text-heading">{{ company.company_name }}</h3>
                    <h4 class="text-sm font-normal text-heading">{{ company.company_address }}</h4>
                    <h5 class="text-sm font-normal text-heading">{{ $t('label.tel') }}: {{ company.company_calling_code }} {{
                        company.company_phone
                    }}</h5>
                </div>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>

                <div class="py-2">
                    <p class="text-xs text-heading">{{ $t('label.order_id') }} #{{ order.order_serial_no }}</p>
                    <table class="w-full border-collapse">
                        <tbody>
                            <tr>
                                <td class="text-xs text-heading">{{ order.order_date }}</td>
                                <td class="text-xs text-heading text-right">{{ order.order_time }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>

                <table class="w-full border-collapse">
                    <thead>
                        <tr>
                            <th class="py-1.5 pr-2 font-normal text-xs capitalize text-left text-heading w-8">
                                {{ $t('label.qty') }}
                            </th>
                            <th class="py-1.5 font-normal text-xs capitalize text-left text-heading">
                                {{ $t('label.product_description') }}
                            </th>
                            <th class="py-1.5 pl-2 font-normal text-xs capitalize text-right text-heading whitespace-nowrap">
                                {{ $t('label.price') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="orderProducts.length > 0" v-for="product in orderProducts" :key="product.id || product.product_name">
                            <td class="align-top py-1 pr-2 text-xs leading-5 text-heading">{{ product.quantity }}</td>
                            <td class="align-top py-1 text-xs leading-5 text-heading">
                                <p>{{ product.product_name }}</p>
                                <p v-if="product.variation_names">{{ product.variation_names }}</p>
                                <p v-if="Number(product.discount) > 0">
                                    {{ $t('label.discount') }}: {{ product.discount_label || product.discount_currency_price }}
                                </p>
                                <p v-if="product.product_tax && product.product_tax.length > 0"
                                    v-for="tax in product.product_tax" :key="tax.tax_name">
                                    {{ tax.tax_name }} ({{ tax.tax_rate }}%)
                                </p>
                            </td>
                            <td class="align-top py-1 pl-2 text-xs leading-5 text-heading text-right whitespace-nowrap">
                                {{ product.subtotal_currency_price }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>

                <table class="w-full border-collapse my-2">
                    <tbody>
                        <tr>
                            <td class="text-xs py-0.5 uppercase text-heading">{{ $t('label.subtotal') }}:</td>
                            <td class="text-xs py-0.5 text-right text-heading">{{ order.subtotal_currency_price }}</td>
                        </tr>
                        <tr>
                            <td class="text-xs py-0.5 uppercase text-heading">{{ $t('label.tax_fee') }}:</td>
                            <td class="text-xs py-0.5 text-right text-heading">{{ order.tax_currency_price }}</td>
                        </tr>
                        <tr v-if="Number(order.discount) > 0 || hasLineDiscount">
                            <td class="text-xs py-0.5 uppercase text-heading">{{ $t('label.discount') }}:</td>
                            <td class="text-xs py-0.5 text-right text-heading">{{ order.discount_currency_price }}</td>
                        </tr>
                        <tr v-if="order.order_type === enums.orderTypeEnum.DELIVERY">
                            <td class="text-xs py-0.5 uppercase text-heading">{{ $t('label.shipping_charge') }}:</td>
                            <td class="text-xs py-0.5 text-right text-heading">{{ order.shipping_charge_currency_price }}</td>
                        </tr>
                        <tr>
                            <td class="text-xs py-1 font-bold uppercase text-heading">{{ $t('label.total') }}:</td>
                            <td class="text-xs py-1 font-bold text-right text-heading">{{ order.total_currency_price }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>

                <table class="w-full border-collapse text-xs text-heading my-2">
                    <tbody>
                        <tr>
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.order_type') }}:</td>
                            <td class="py-1">{{ enums.orderTypeEnumArray[order.order_type] }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.payment_type') }}:</td>
                            <td class="py-1">{{ paymentTypeLabel }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.order_date_time') }}:</td>
                            <td class="py-1">{{ order.order_datetime }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>

                <table class="w-full border-collapse text-xs text-heading my-2">
                    <tbody>
                        <tr>
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.customer') }}:</td>
                            <td class="py-1">{{ invoiceCustomerName }}</td>
                        </tr>
                        <tr v-if="invoiceCustomerPhone">
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.phone') }}:</td>
                            <td class="py-1">{{ invoiceCustomerPhone }}</td>
                        </tr>
                        <tr v-if="invoiceAddressLine">
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.address') }}:</td>
                            <td class="py-1">{{ invoiceAddressLine }}</td>
                        </tr>
                        <tr v-else-if="order.order_type === enums.orderTypeEnum.PICK_UP">
                            <td class="py-1 pr-2 align-top whitespace-nowrap">{{ $t('label.outlet') }}:</td>
                            <td class="py-1">{{ invoiceOutletLine }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="invoice-rule" aria-hidden="true">
                    <tbody>
                        <tr>
                            <td v-for="n in 36" :key="n" class="invoice-dash"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="text-center pt-3 pb-3">
                <p class="text-xs leading-4 text-heading">{{ $t('message.thank_you') }}</p>
                <p class="text-xs leading-4 text-heading">{{ $t('message.please_come_again') }}</p>
            </div>
            <div class="invoice-powered">
                <p>{{ $t('label.powered_by') }}</p>
                <p>{{ company.company_name }}</p>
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
            host.style.cssText = 'position:fixed;top:0;left:0;width:320px;z-index:2147483646;background:#ffffff;';
            const clone = source.cloneNode(true);
            clone.id = 'print-jpeg-clone';
            host.appendChild(clone);
            document.body.appendChild(host);
            try {
                await new Promise((r) => setTimeout(r, 80));
                const html2canvas = (await import('html2canvas')).default;
                const canvas = await html2canvas(clone, {
                    backgroundColor: '#ffffff',
                    scale: 2,
                    useCORS: true,
                    logging: false,
                    scrollX: 0,
                    scrollY: 0,
                    windowWidth: 320,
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
    width: 320px;
    max-width: 320px;
    padding: 16px 16px 20px;
    box-sizing: border-box;
    overflow: visible;
    color: #111827;
    background: #ffffff;
    font-family: Arial, Helvetica, sans-serif;
}
.invoice-sheet table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
}
.invoice-sheet table.invoice-rule {
    width: 100%;
    margin: 8px 0;
    border-collapse: separate;
    border-spacing: 3px 0;
    height: 8px;
}
.invoice-sheet td.invoice-dash {
    width: 6px;
    height: 2px;
    padding: 0;
    background: #4b5563;
    font-size: 0;
    line-height: 0;
}
.invoice-powered {
    text-align: right;
    padding: 4px 0 8px;
}
.invoice-powered p:first-child {
    margin: 0;
    font-size: 11px;
    line-height: 14px;
    color: #6b7280;
}
.invoice-powered p:last-child {
    margin: 2px 0 0;
    font-size: 13px;
    line-height: 16px;
    color: #111827;
}
@media print {
    .invoice-sheet {
        width: 302px;
        max-width: 302px;
        padding: 8px;
        background: #ffffff;
    }
}
</style>
