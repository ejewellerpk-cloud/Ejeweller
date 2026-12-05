<template>
    <section v-if="mixtures.length" class="mb-10 sm:mb-14">
        <div :class="containerClass">
            <div class="flex items-end justify-between gap-3 mb-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-primary mb-1">Combo Deals</p>
                    <h3 class="text-2xl sm:text-3xl font-bold capitalize">{{ title }}</h3>
                    <p class="text-sm text-slate-500 mt-1">Save more when you buy these sets together</p>
                </div>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
                <MixtureCardComponent
                    v-for="m in mixtures"
                    :key="m.id"
                    :mixture="m"
                />
            </div>
        </div>
    </section>
</template>

<script>
import MixtureCardComponent from "./MixtureCardComponent.vue";

export default {
    name: "MixturesSectionComponent",
    components: { MixtureCardComponent },
    props: {
        title: { type: String, default: "Mixtures & Combos" },
        containerClass: { type: String, default: "container" },
    },
    computed: {
        mixtures() {
            return this.$store.getters["frontendProductMixture/lists"] || [];
        },
    },
    mounted() {
        if (!(this.mixtures || []).length) {
            this.$store.dispatch("frontendProductMixture/lists").catch(() => {});
        }
    },
};
</script>
