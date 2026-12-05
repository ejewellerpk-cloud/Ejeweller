<template>
    <div class="homepage-root relative" :class="homepageThemeClass">
        <!-- Eager hero + categories so first viewport is not hero-only -->
        <SliderComponent />
        <CategoryComponent />
        <!-- Placeholder floors only (cleared once mounted) — keep modest to avoid empty gaps. -->
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="120px 0px">
            <PromotionComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="160px 0px">
            <ProductSectionComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="240px" root-margin="140px 0px">
            <MostPopularComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="240px" root-margin="120px 0px">
            <FlashSaleComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="240px" root-margin="120px 0px">
            <MixturesSectionComponent title="Mixtures & Combos" />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="100px 0px">
            <ProductBrandComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="100px 0px">
            <OutletComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="100px 0px">
            <HomeReviewsComponent />
        </DeferUntilVisible>
        <DeferUntilVisible class="homepage-deferred-section" min-height="1px" root-margin="80px 0px">
            <BenefitComponent />
        </DeferUntilVisible>
    </div>
</template>

<script>
import { defineAsyncComponent } from "vue";
import SliderComponent from "./SliderComponent.vue";
import CategoryComponent from "./CategoryComponent.vue";
import DeferUntilVisible from "../components/DeferUntilVisible.vue";
import statusEnum from "../../../enums/modules/statusEnum";

const PromotionComponent = defineAsyncComponent(() => import("./PromotionComponent.vue"));
const ProductSectionComponent = defineAsyncComponent(() => import("./ProductSectionComponent.vue"));
const MostPopularComponent = defineAsyncComponent(() => import("./MostPopularComponent.vue"));
const FlashSaleComponent = defineAsyncComponent(() => import("./FlashSaleComponent.vue"));
const MixturesSectionComponent = defineAsyncComponent(() => import("../mixtures/MixturesSectionComponent.vue"));
const ProductBrandComponent = defineAsyncComponent(() => import("./ProductBrandComponent.vue"));
const OutletComponent = defineAsyncComponent(() => import("./OutletComponent.vue"));
const BenefitComponent = defineAsyncComponent(() => import("./BenefitComponent.vue"));
const HomeReviewsComponent = defineAsyncComponent(() => import("./HomeReviewsComponent.vue"));

export default {
    name: "HomeComponent",
    components: {
        SliderComponent,
        CategoryComponent,
        DeferUntilVisible,
        PromotionComponent,
        ProductSectionComponent,
        MostPopularComponent,
        FlashSaleComponent,
        MixturesSectionComponent,
        ProductBrandComponent,
        OutletComponent,
        BenefitComponent,
        HomeReviewsComponent,
    },
    computed: {
        setting() {
            return this.$store.getters["frontendSetting/lists"];
        },
        homepageThemeClass() {
            const theme = this.setting?.site_homepage_theme || "default";
            return `homepage-theme--${theme}`;
        },
    },
    created() {
        this.prefetchCriticalHomeData();
        this.warmBelowFoldChunks();
    },
    methods: {
        /** Categories are above-fold; heavier rails wait until after LCP handoff. */
        prefetchCriticalHomeData() {
            const store = this.$store;
            if (!store.getters["frontendProductCategory/lists"]?.length) {
                store.dispatch("frontendProductCategory/lists", {
                    paginate: 0,
                    order_column: "id",
                    order_type: "asc",
                    parent_id: null,
                    status: statusEnum.ACTIVE,
                }).catch(() => {});
            }

            const prefetchRails = () => {
                if (!store.getters["frontendProductSection/lists"]?.length) {
                    store.dispatch("frontendProductSection/lists").catch(() => {});
                }
                if (!store.getters["frontendPromotion/lists"]?.length) {
                    store.dispatch("frontendPromotion/lists", {
                        paginate: 0,
                        order_column: "id",
                        order_type: "asc",
                        status: statusEnum.ACTIVE,
                    }).catch(() => {});
                }
            };

            if (document.documentElement.classList.contains("hero-lcp-ready")) {
                prefetchRails();
                return;
            }
            const onReady = () => {
                document.removeEventListener("app-ready", onReady);
                // Wait a tick past overlay handoff so LCP paint isn't fighting XHRs.
                setTimeout(prefetchRails, 350);
            };
            document.addEventListener("app-ready", onReady, { once: true });
            // Fallback if app-ready already fired before this component created.
            setTimeout(() => {
                if (!store.getters["frontendProductSection/lists"]?.length) {
                    prefetchRails();
                }
            }, 2800);
        },
        warmBelowFoldChunks() {
            const warm = () => {
                import("./PromotionComponent.vue");
                import("./ProductSectionComponent.vue");
                import("./MostPopularComponent.vue");
            };
            const schedule = () => {
                if (typeof requestIdleCallback === "function") {
                    requestIdleCallback(warm, { timeout: 2200 });
                } else {
                    setTimeout(warm, 600);
                }
            };
            if (document.documentElement.classList.contains("hero-lcp-ready")) {
                schedule();
                return;
            }
            document.addEventListener("app-ready", () => setTimeout(schedule, 400), { once: true });
            setTimeout(schedule, 3000);
        },
    },
};
</script>

<style scoped>
.homepage-root {
    min-height: 1px;
}
</style>
