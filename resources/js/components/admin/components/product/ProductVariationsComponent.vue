<template>
    <div class="pvr" v-if="variations.length > 0">
        <div class="pvr__group">
            <label
                v-for="variationLabel in variations.slice(0, 1)"
                :key="'lbl-' + (variationLabel.id || variationLabel.product_attribute_name)"
                class="pvr__label"
            >
                {{ variationLabel.product_attribute_name }}
            </label>

            <div class="pvr__chips" role="listbox" :aria-label="attributeName">
                <button
                    v-for="(variation, index) in variations"
                    :key="variation.id || index"
                    type="button"
                    role="option"
                    class="pvr__chip"
                    :class="{ 'is-active': Number(selectedVariationIndex) === index }"
                    :aria-selected="Number(selectedVariationIndex) === index"
                    @click="pickVariation(index)"
                >
                    <span class="pvr__chip-text">{{ variation.product_attribute_option_name }}</span>
                    <i
                        v-if="Number(selectedVariationIndex) === index"
                        class="fa-solid fa-check pvr__chip-check"
                        aria-hidden="true"
                    ></i>
                </button>
            </div>
        </div>

        <ProductVariationsComponent
            v-if="selectedVariations.length > 0"
            v-on:method="getFinalVariation"
            :mode="mode"
            :item="item"
            :key="'child-' + selectedVariationIndex + '-' + (variations[selectedVariationIndex]?.id || 0)"
            :variations="selectedVariations"
        />
    </div>
</template>

<script>
export default {
    name: 'ProductVariationsComponent',
    props: ['variations', 'mode', 'item'],
    emits: ['method'],
    data() {
        return {
            loading: {
                isActive: false
            },
            selectedVariationIndex: -1,
            selectedVariations: [],
            finalSelectedVariation: null
        }
    },
    computed: {
        attributeName() {
            return this.variations?.[0]?.product_attribute_name || 'Variation';
        },
    },
    mounted() {
        if (this.mode === 'edit') {
            this.loading.isActive = true;
            this.$store.dispatch("productVariation/ancestorsAndSelfId", this.item.variation_id).then((resAncestor) => {
                this.loading.isActive = false;
                this.variations.map((variation, variationIndex) => {
                    resAncestor.data.data.map((list) => {
                        if (variation.id === list) {
                            this.loading.isActive = true;
                            this.$store.dispatch("productVariation/childrenVariation", list).then((res) => {
                                this.loading.isActive = false;
                                this.selectedVariationIndex = variationIndex;
                                this.selectedVariations = res.data.data;
                                if (this.selectedVariationIndex !== -1) {
                                    if (!this.variations[this.selectedVariationIndex].sku) {
                                        this.finalSelectedVariation = null;
                                        this.getFinalVariation(this.finalSelectedVariation);
                                    } else {
                                        this.finalSelectedVariation = this.variations[this.selectedVariationIndex];
                                        this.getFinalVariation(this.finalSelectedVariation);
                                    }
                                }
                            }).catch(() => {
                                this.loading.isActive = false;
                            });
                        }
                    });
                });
            }).catch(() => {
                this.loading.isActive = false;
            })
        }
    },
    methods: {
        pickVariation(index) {
            this.selectedVariationIndex = index;
            this.selectVariation();
        },
        selectVariation: function () {
            if (this.selectedVariationIndex !== -1 && this.selectedVariationIndex !== "-1") {
                const selected = this.variations[this.selectedVariationIndex];
                if (!selected.sku) {
                    this.finalSelectedVariation = null;
                    this.getFinalVariation(this.finalSelectedVariation);
                } else {
                    this.finalSelectedVariation = selected;
                    this.getFinalVariation(this.finalSelectedVariation);
                }
                this.$store.dispatch("productVariation/childrenVariation", selected.id).then((res) => {
                    this.selectedVariations = res.data.data;
                }).catch(() => {
                    this.loading.isActive = false;
                });
            } else {
                this.finalSelectedVariation = null;
                this.getFinalVariation(this.finalSelectedVariation);
                this.selectedVariations = [];
            }
        },
        getFinalVariation: function (variation) {
            this.$emit('method', variation);
        }
    }
}
</script>

<style scoped>
.pvr {
    display: grid;
    gap: 0.85rem;
}

.pvr__group {
    display: grid;
    gap: 0.55rem;
}

.pvr__label {
    margin: 0;
    font-size: 0.78rem;
    font-weight: 700;
    color: #475569;
}

.pvr__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.pvr__chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2.35rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    border: 1px solid #e2e8f0;
    background: #fff;
    color: #334155;
    font-size: 0.85rem;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    max-width: 100%;
}

.pvr__chip-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 14rem;
}

.pvr__chip:hover {
    border-color: #cbd5e1;
    background: #f8fafc;
}

.pvr__chip.is-active {
    background: var(--primary, #0f172a);
    border-color: var(--primary, #0f172a);
    color: #fff;
    box-shadow: 0 6px 16px rgba(15, 23, 42, 0.18);
}

.pvr__chip-check {
    font-size: 0.7rem;
    opacity: 0.95;
}

@media (max-width: 480px) {
    .pvr__chips {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.45rem;
    }

    .pvr__chip {
        width: 100%;
        border-radius: 0.7rem;
        justify-content: space-between;
        min-height: 2.55rem;
        padding: 0.55rem 0.75rem;
    }

    .pvr__chip-text {
        max-width: none;
        white-space: normal;
        text-align: left;
    }
}

@media (max-width: 360px) {
    .pvr__chips {
        grid-template-columns: 1fr;
    }
}
</style>
