<template>
    <div class="related-marquee-viewport" aria-hidden="true">
        <div class="related-skeleton-track">
            <div v-for="n in count" :key="n" class="related-skeleton-item">
                <ProductCardSkeleton />
            </div>
        </div>
    </div>
</template>

<script>
import ProductCardSkeleton from "../components/skeleton/ProductCardSkeleton.vue";

export default {
    name: "RelatedProductsSliderSkeleton",
    components: { ProductCardSkeleton },
    props: {
        count: { type: Number, default: 4 },
    },
};
</script>

<style scoped>
/* Mirror RelatedProductsSection marquee item widths so loading matches the live rail. */
.related-marquee-viewport {
    overflow: hidden;
    width: 100%;
    container-type: inline-size;
}

.related-skeleton-track {
    display: flex;
    gap: 6px;
    width: max-content;
}

.related-skeleton-item {
    flex: 0 0 calc((100cqw - 6px) / 2);
    min-width: 0;
}

@container (min-width: 640px) {
    .related-skeleton-track {
        gap: 20px;
    }

    .related-skeleton-item {
        flex: 0 0 calc((100cqw - 20px) / 2);
    }
}

@container (min-width: 768px) {
    .related-skeleton-track {
        gap: 24px;
    }

    .related-skeleton-item {
        flex: 0 0 calc((100cqw - 48px) / 3);
    }
}

@container (min-width: 1024px) {
    .related-skeleton-item {
        flex: 0 0 calc((100cqw - 72px) / 4);
    }
}
</style>
