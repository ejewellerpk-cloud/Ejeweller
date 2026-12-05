<template>
    <div class="mixture-card rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm flex flex-col">
        <div class="relative aspect-[4/3] bg-slate-100">
            <div class="absolute inset-0 grid grid-cols-2 gap-0.5">
                <img
                    v-for="(cover, idx) in covers"
                    :key="idx"
                    :src="cover"
                    alt=""
                    class="w-full h-full object-cover"
                    loading="lazy"
                />
            </div>
            <span class="absolute top-2 left-2 bg-emerald-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">
                {{ mixture.savings_percent }}% OFF
            </span>
            <span class="absolute top-2 right-2 bg-black/70 text-white text-[10px] font-semibold px-2 py-0.5 rounded-full">
                Combo
            </span>
        </div>
        <div class="p-3 sm:p-4 flex-1 flex flex-col">
            <h4 class="font-semibold text-sm sm:text-base text-heading line-clamp-2 mb-1">{{ mixture.name }}</h4>
            <p class="text-[11px] text-slate-500 mb-2">{{ mixture.items_count }} products in this deal</p>
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <span class="font-bold text-primary">{{ mixture.currency_fixed_price || mixture.flat_fixed_price }}</span>
                <del class="text-xs text-slate-400">{{ mixture.currency_items_sum || mixture.flat_items_sum }}</del>
            </div>
            <ul class="text-[11px] text-slate-500 mb-3 space-y-0.5 max-h-16 overflow-hidden">
                <li v-for="it in (mixture.items || []).slice(0, 4)" :key="it.product_id">
                    {{ it.quantity }}× {{ it.name }}
                </li>
            </ul>
            <button
                type="button"
                class="mt-auto w-full h-10 rounded-xl bg-primary text-white text-sm font-semibold hover:opacity-95 disabled:opacity-50"
                :disabled="adding"
                @click="addToCart"
            >
                {{ adding ? 'Adding…' : 'Add deal to cart' }}
            </button>
        </div>
    </div>
</template>

<script>
import alertService from "../../../services/alertService";

export default {
    name: "MixtureCardComponent",
    props: {
        mixture: { type: Object, required: true },
    },
    data() {
        return { adding: false };
    },
    computed: {
        covers() {
            const items = this.mixture.items || [];
            const imgs = items.map((i) => i.cover).filter(Boolean);
            if (!imgs.length) return [];
            const out = imgs.slice(0, 4);
            while (out.length < 4) {
                out.push(imgs[out.length % imgs.length]);
            }
            return out;
        },
    },
    methods: {
        addToCart() {
            this.adding = true;
            this.$store
                .dispatch("frontendCart/addMixture", this.mixture)
                .then(() => {
                    this.adding = false;
                    alertService.success("Deal added to cart");
                })
                .catch((err) => {
                    this.adding = false;
                    alertService.error(err?.message || "Could not add deal");
                });
        },
    },
};
</script>
