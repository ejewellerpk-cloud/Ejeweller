<template>
    <div class="bg-white rounded-2xl shadow-card checkout-order-summary min-h-[280px]">
        <div class="p-4 border-b border-[#EFF0F6]">
            <h3 class="text-lg font-semibold capitalize">{{ $t('label.order_summery') }}</h3>
        </div>

        <ul v-if="cartItems.length > 0" class="flex flex-col gap-3 p-4 border-b border-[#EFF0F6] max-h-52 overflow-y-auto thin-scrolling">
            <li v-for="(item, index) in cartItems" :key="cartLineKey(item, index)" class="flex items-start gap-2.5">
                <img :src="item.image" :alt="item.name" width="48" height="48" loading="lazy" decoding="async" class="w-12 h-12 rounded-lg object-cover shrink-0 bg-gray-50 border border-gray-100" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold capitalize leading-tight line-clamp-2">{{ item.name }}</p>
                    <p v-if="item.variation_id > 0" class="text-[11px] text-gray-500 truncate">{{ item.variation_names }}</p>
                    <div v-if="allowQuantityEdit" class="mt-1.5 flex items-center gap-1 w-[5.5rem] p-1 rounded-full bg-[#F7F7FC]">
                        <button
                            type="button"
                            @click.prevent="quantityDecrement(index, item)"
                            :class="Number(item.quantity) <= 1 ? 'cursor-not-allowed opacity-40' : ''"
                            class="lab-fill-circle-minus text-base leading-none transition-all duration-300 hover:text-primary"
                            :aria-label="$t('label.quantity') + ' -'"
                        ></button>
                        <input
                            type="number"
                            min="1"
                            :value="item.quantity"
                            @keypress="onlyNumber($event)"
                            @keyup="quantityUp(index, item, $event)"
                            class="text-center w-full h-5 text-sm font-medium bg-transparent outline-none"
                        />
                        <button
                            type="button"
                            @click.prevent="quantityIncrement(index, item)"
                            :class="isAtMax(item) ? 'cursor-not-allowed opacity-40' : ''"
                            class="lab-fill-circle-plus text-base leading-none transition-all duration-300 hover:text-primary"
                            :aria-label="$t('label.quantity') + ' +'"
                        ></button>
                    </div>
                    <p v-else class="text-[11px] text-gray-500 mt-0.5">{{ $t('label.quantity') }}: {{ item.quantity }}</p>
                </div>
                <span class="text-sm font-semibold text-primary shrink-0 leading-tight">
                    {{ currencyFormat(lineTotal(item), setting.site_digit_after_decimal_point,
                        setting.site_default_currency_symbol, setting.site_currency_position) }}
                </span>
            </li>
        </ul>

        <ul class="flex flex-col gap-3 p-4 border-b border-[#EFF0F6]">
            <li class="flex items-center justify-between">
                <span class="capitalize">{{ $t('label.subtotal') }}</span>
                <span class="font-medium">{{ currencyFormat(subtotal, setting.site_digit_after_decimal_point,
                    setting.site_default_currency_symbol, setting.site_currency_position) }}</span>
            </li>
            <li class="flex items-center justify-between">
                <span class="capitalize">{{ $t('label.tax') }}</span>
                <span class="font-medium">{{ currencyFormat(totalTax, setting.site_digit_after_decimal_point,
                    setting.site_default_currency_symbol, setting.site_currency_position) }}</span>
            </li>
            <li class="flex items-center justify-between">
                <span class="capitalize">{{ $t('label.shipping_charge') }}</span>
                <span class="font-medium">{{ currencyFormat(shippingCharge, setting.site_digit_after_decimal_point,
                    setting.site_default_currency_symbol, setting.site_currency_position) }}</span>
            </li>
            <li class="flex items-center justify-between">
                <span class="capitalize">{{ $t('label.discount') }}</span>
                <span class="font-medium">{{ currencyFormat(discount, setting.site_digit_after_decimal_point,
                    setting.site_default_currency_symbol, setting.site_currency_position) }}</span>
            </li>
        </ul>
        <div class="p-4">
            <dl class="flex items-center justify-between">
                <dt class="font-semibold capitalize text-base text-gray-800">{{ $t('label.total') }}</dt>
                <dd class="font-bold text-lg text-primary">{{ currencyFormat(total, setting.site_digit_after_decimal_point,
                    setting.site_default_currency_symbol, setting.site_currency_position) }}</dd>
            </dl>

            <!-- Reserved slot avoids CLS when savings banner mounts after totals settle -->
            <div class="mt-3 min-h-[52px]">
                <div v-if="mixtureSavings > 0" class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 shadow-sm">
                    <p class="text-emerald-800 font-bold text-xs leading-snug">
                        Is deal par aapko
                        <span class="font-black text-emerald-700 font-sans">
                            {{ currencyFormat(mixtureSavings, setting.site_digit_after_decimal_point, setting.site_default_currency_symbol, setting.site_currency_position) }}
                        </span>
                        bach rahi hai
                    </p>
                </div>
                <div v-else-if="totalSavings > 0" class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 flex items-center justify-between shadow-sm">
                    <div class="flex items-center gap-1.5 text-emerald-800 font-bold text-xs">
                        <i class="fa-solid fa-gift text-emerald-600 text-sm"></i>
                        <span>Total Savings on this order:</span>
                    </div>
                    <span class="text-sm font-black text-emerald-700 font-sans">
                        {{ currencyFormat(totalSavings, setting.site_digit_after_decimal_point, setting.site_default_currency_symbol, setting.site_currency_position) }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import appService from "../../../services/appService";
import alertService from "../../../services/alertService";

export default {
    name: "SummeryComponent",
    props: {
        allowQuantityEdit: {
            type: Boolean,
            default: false,
        },
    },
    computed: {
        setting: function () {
            return this.$store.getters['frontendSetting/lists'];
        },
        subtotal: function () {
            return this.$store.getters['frontendCart/subtotal'];
        },
        discount: function () {
            return this.$store.getters['frontendCart/discount'];
        },
        totalTax: function () {
            return this.$store.getters['frontendCart/totalTax'];
        },
        shippingCharge: function () {
            return this.$store.getters['frontendCart/shippingCharge'];
        },
        total: function () {
            return this.$store.getters['frontendCart/total'];
        },
        totalSavings: function () {
            return this.$store.getters['frontendCart/totalSavings'];
        },
        mixtureSavings: function () {
            return this.$store.getters['frontendCart/mixtureSavings'] || 0;
        },
        cartItems: function () {
            return this.$store.getters['frontendCart/lists'] || [];
        },
    },
    methods: {
        currencyFormat(amount, decimal, currency, position) {
            return appService.currencyFormat(amount, decimal, currency, position);
        },
        onlyNumber(e) {
            return appService.onlyNumber(e);
        },
        cartLineKey(item, index) {
            return `${item.product_id || 'p'}-${item.variation_id || 0}-${index}`;
        },
        lineTotal: function (item) {
            if (item.total_price != null && item.total_price !== '') {
                return item.total_price;
            }
            const qty = parseInt(item.quantity, 10) || 1;
            return (parseFloat(item.price) || 0) * qty;
        },
        quantityCeiling(product) {
            const stock = product.stock != null && Number(product.stock) > 0
                ? parseInt(product.stock, 10)
                : Infinity;
            const maxVal = parseInt(product.maximum_purchase_quantity, 10);
            const max = maxVal > 0 ? maxVal : Infinity;
            return Math.min(stock, max);
        },
        isAtMax(product) {
            const ceiling = this.quantityCeiling(product);
            return ceiling !== Infinity && Number(product.quantity) >= ceiling;
        },
        quantityUp(id, product, e) {
            let quantity = parseInt(e.target.value, 10) || 1;
            const ceiling = this.quantityCeiling(product);
            if (quantity < 1) {
                quantity = 1;
            }
            if (quantity > ceiling && ceiling !== Infinity) {
                alertService.error(this.$t('message.purchase_limit_exceeded'));
                quantity = ceiling;
            }
            this.$store.dispatch('frontendCart/quantity', { id, status: quantity }).then().catch();
        },
        quantityIncrement(id, product) {
            const qty = parseInt(product.quantity, 10) || 1;
            const stock = product.stock != null ? parseInt(product.stock, 10) : Infinity;
            if (qty >= stock) {
                alertService.error(this.$t('message.out_of_stock'));
                return;
            }
            if (this.isAtMax(product)) {
                alertService.error(this.$t('message.purchase_limit_exceeded'));
                return;
            }
            this.$store.dispatch('frontendCart/quantity', { id, status: 'increment' })
                .then()
                .catch(() => alertService.error(this.$t('message.something_wrong')));
        },
        quantityDecrement(id, product) {
            const qty = parseInt(product.quantity, 10) || 1;
            if (qty <= 1) {
                alertService.error(this.$t('message.minimum_quantity') || 'Minimum quantity is 1!');
                return;
            }
            this.$store.dispatch('frontendCart/quantity', { id, status: 'decrement' })
                .then()
                .catch(() => alertService.error(this.$t('message.something_wrong')));
        },
    }
}
</script>
