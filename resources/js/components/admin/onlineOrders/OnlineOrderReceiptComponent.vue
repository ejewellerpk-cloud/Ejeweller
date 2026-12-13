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
        <div class="modal-dialog max-w-[302px] rounded-none bg-white" id="print">
            <div class="modal-body">
                <div class="text-center pb-3.5 border-b border-dashed border-gray-400">
                    <h3 class="font-bold mb-1">{{ company.company_name }}</h3>
                    <h4 class="text-sm font-normal">{{ company.company_address }}</h4>
                    <h5 class="text-sm font-normal">{{ $t('label.tel') }}: {{ company.company_calling_code }} {{
                        company.company_phone
                    }}</h5>
                </div>

                <table class="w-full my-1.5">
                    <tbody>
                        <tr>
                            <td class="text-xs text-left py-0.5 text-heading">{{ $t('label.order_id') }}
                                #{{ order.order_serial_no }}
                            </td>
                        </tr>
                        <tr>
                            <td class="text-xs text-left py-0.5 text-heading">{{ order.order_date }}</td>
                            <td class="text-xs text-right py-0.5 text-heading">{{ order.order_time }}</td>
                        </tr>
                    </tbody>

                </table>

                <table class="w-full">
                    <thead class="border-t border-b border-dashed border-gray-400">
                        <tr>
                            <th scope="col" class="py-1 font-normal text-xs capitalize text-left text-heading w-8">
                                {{ $t('label.qty') }}
                            </th>
                            <th scope="col"
                                class="py-1 font-normal text-xs capitalize flex items-center justify-between text-heading">
                                <span>{{ $t('label.product_description') }}</span>
                                <span>{{ $t('label.price') }}</span>
                            </th>
                        </tr>
                    </thead>

                    <tbody class="border-b border-dashed border-gray-400">
                        <tr v-if="orderProducts.length > 0" v-for="product in orderProducts" :key="product">
                            <td class="text-left font-normal align-top py-1">
                                <p class="text-xs leading-5 text-heading">{{ product.quantity }}</p>
                            </td>
                            <td class="text-left font-normal align-top py-1">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs leading-5 text-heading">{{ product.product_name }}
                                    </p>
                                    <p class="text-xs leading-5 text-heading">{{ product.subtotal_currency_price }}
                                    </p>
                                </div>
                                <p v-if="product.variation_names" class="text-xs leading-5 text-heading max-w-[200px]">
                                    {{ product.variation_names }}
                                </p>
                                <p class="text-xs leading-5 text-heading" v-if="product.product_tax.length > 0"
                                    v-for="tax in product.product_tax" :key="tax">
                                    {{ tax.tax_name }} ({{ tax.tax_rate }}%)
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="py-2 pl-7">
                    <table class="w-full">
                        <tbody>


                            <tr>
                                <td class="text-xs text-left py-0.5 uppercase text-heading">{{ $t('label.subtotal') }}:
                                </td>
                                <td class="text-xs text-right py-0.5 text-heading">
                                    {{ order.subtotal_currency_price }}
                                </td>
                            </tr>
                            <tr>
                                <td class="text-xs text-left py-0.5 uppercase text-heading">
                                    {{ $t('label.tax_fee') }}:
                                </td>
                                <td class="text-xs text-right py-0.5 text-heading">
                                    {{ order.tax_currency_price }}
                                </td>
                            </tr>
                            <tr>
                                <td class="text-xs text-left py-0.5 uppercase text-heading">{{ $t('label.discount') }}:
                                </td>
                                <td class="text-xs text-right py-0.5 text-heading">{{ order.discount_currency_price }}
                                </td>
                            </tr>
                            <tr v-if="order.order_type === enums.orderTypeEnum.DELIVERY">
                                <td class="text-xs text-left py-0.5 uppercase text-heading">{{
                                    $t('label.shipping_charge')
                                    }}:
                                </td>
                                <td class="text-xs text-right py-0.5 text-heading">{{
                                    order.shipping_charge_currency_price
                                    }}
                                </td>
                            </tr>

                            <tr>
                                <td class="text-xs text-left py-0.5 font-bold uppercase text-heading">
                                    {{ $t('label.total') }}:
                                </td>
                                <td class="text-xs text-right py-0.5 font-bold text-heading">
                                    {{ order.total_currency_price }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="text-xs py-1 border-t border-b border-dashed border-gray-400 text-heading">
                    <table>
                        <tbody>
                            <tr>
                                <td class="pt-1 pb-1 pr-1"> {{ $t('label.order_type') }}:</td>
                                <td class="pt-1 pb-1">{{ enums.orderTypeEnumArray[order.order_type] }}</td>
                            </tr>
                            <tr>
                                <td class="pt-1 pb-1 pr-1">{{ $t('label.payment_type') }}:</td>
                                <td class="pt-1 pb-1">{{ paymentTypeLabel }}</td>
                            </tr>
                            <tr>
                                <td class="pt-1 pb-1 pr-1">{{ $t('label.order_date_time') }}:</td>
                                <td class="pt-1 pb-1">{{ order.order_datetime }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-xs py-1 border-b border-dashed border-gray-400 text-heading">
                    <table>
                        <tbody>
                            <tr>
                                <td class="pt-1 pb-1 pr-1 align-top">{{ $t('label.customer') }}:</td>
                                <td class="pt-1 pb-1">{{ invoiceCustomerName }}</td>
                            </tr>
                            <tr v-if="invoiceCustomerPhone">
                                <td class="pt-1 pb-1 pr-1 align-top">{{ $t('label.phone') }}:</td>
                                <td class="pt-1 pb-1">{{ invoiceCustomerPhone }}</td>
                            </tr>
                            <tr v-if="invoiceAddressLine">
                                <td class="pt-1 pb-1 pr-1 align-top">{{ $t('label.address') }}:</td>
                                <td class="pt-1 pb-1">{{ invoiceAddressLine }}</td>
                            </tr>
                            <tr v-else-if="order.order_type === enums.orderTypeEnum.PICK_UP">
                                <td class="pt-1 pb-1 pr-1 align-top">{{ $t('label.outlet') }}:</td>
                                <td class="pt-1 pb-1">{{ invoiceOutletLine }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="text-center pt-2 pb-4">
                <p class="text-[11px] leading-[14px] capitalize text-heading">
                    {{ $t('message.thank_you') }}
                </p>
                <p class="text-[11px] leading-[14px] capitalize text-heading">
                    {{ $t('message.please_come_again') }}
                </p>
            </div>
            <div class="flex flex-col items-end">
                <h5 class="text-[8px] font-normal text-left w-[46px] leading-[10px]">
                    {{ $t('label.powered_by') }}
                </h5>
                <h6 class="text-xs font-normal leading-4">{{ company.company_name }}</h6>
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
                const html2canvas = (await import('html2canvas')).default;
                const canvas = await html2canvas(source, {
                    backgroundColor: '#ffffff',
                    scale: 2,
                    useCORS: true,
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
