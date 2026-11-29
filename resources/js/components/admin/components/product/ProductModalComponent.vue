<template>
    <Teleport to="body">
        <div
            v-if="modal.isShowModal"
            class="pim"
            role="dialog"
            aria-modal="true"
            :aria-label="item?.name || 'Product'"
            @keydown.esc.prevent="closeItemModal"
        >
            <div class="pim__backdrop" @click="closeItemModal"></div>

            <div class="pim__sheet" @click.stop>
                <header class="pim__header">
                    <div class="pim__header-copy min-w-0">
                        <p class="pim__eyebrow">{{ item?.is_variation ? ($t('label.variation') || 'Variation') : ($t('label.product') || 'Product') }}</p>
                        <h3 class="pim__title truncate">{{ item?.name }}</h3>
                        <p v-if="selectedSummary" class="pim__subtitle truncate">{{ selectedSummary }}</p>
                    </div>
                    <button
                        type="button"
                        class="pim__close"
                        :aria-label="$t('button.close') || 'Close'"
                        @click="closeItemModal"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>

                <div class="pim__body">
                    <section class="pim__section">
                        <h4 class="pim__section-title">{{ $t('label.details') || 'Details' }}</h4>
                        <div class="pim__grid">
                            <div class="pim__field pim__field--full">
                                <label class="pim__label">{{ $t('label.tax') }}</label>
                                <vue-select
                                    v-model="item.tax_id"
                                    class="db-field-control f-b-custom-select pim__select"
                                    :options="taxes"
                                    label-by="name"
                                    value-by="id"
                                    :closeOnSelect="true"
                                    :searchable="true"
                                    :clearOnClose="true"
                                    :placeholder="$t('label.select_one')"
                                    search-placeholder="--"
                                    :multiple="true"
                                />
                            </div>

                            <div class="pim__field">
                                <label class="pim__label required">{{ $t('label.quantity') }}</label>
                                <input
                                    v-model="item.quantity"
                                    v-on:keypress="onlyNumber($event)"
                                    min="1"
                                    type="number"
                                    inputmode="numeric"
                                    class="pim__input"
                                />
                            </div>

                            <div class="pim__field">
                                <label class="pim__label">{{ $t('label.discount') }}</label>
                                <input
                                    v-model="item.discount"
                                    type="number"
                                    v-on:keypress="floatNumber($event)"
                                    min="0"
                                    inputmode="decimal"
                                    class="pim__input"
                                />
                            </div>

                            <div class="pim__field pim__field--span">
                                <label class="pim__label required">{{ $t('label.unit_cost') }}</label>
                                <input
                                    v-model="item.price"
                                    type="number"
                                    v-on:keypress="floatNumber($event)"
                                    min="0"
                                    inputmode="decimal"
                                    class="pim__input"
                                />
                            </div>
                        </div>
                    </section>

                    <section v-if="item.is_variation" class="pim__section pim__section--variations">
                        <div class="pim__section-head">
                            <h4 class="pim__section-title">{{ $t('label.variation') || 'Variations' }}</h4>
                            <span class="pim__hint">{{ $t('message.select_variation') || 'Select each option to continue' }}</span>
                        </div>

                        <div v-if="initialVariations.length > 0" class="pim__variations">
                            <ProductVariationsComponent
                                v-on:method="selectedVariation"
                                :variations="initialVariations"
                                :mode="item.mode"
                                :item="item"
                            />
                        </div>
                        <div v-else class="pim__empty">
                            <i class="fa-solid fa-layer-group"></i>
                            <p>{{ $t('message.loading') || 'Loading variations…' }}</p>
                        </div>

                        <div v-if="finalVariation" class="pim__selected">
                            <div class="pim__selected-row">
                                <span class="pim__selected-label">{{ $t('label.selected') || 'Selected' }}</span>
                                <strong class="pim__selected-value">{{ item.variation_names || finalVariation.sku || ('#' + finalVariation.id) }}</strong>
                            </div>
                            <div v-if="finalVariation.sku" class="pim__selected-row">
                                <span class="pim__selected-label">SKU</span>
                                <code class="pim__selected-sku">{{ finalVariation.sku }}</code>
                            </div>
                        </div>
                    </section>
                </div>

                <footer class="pim__footer">
                    <button
                        type="button"
                        class="pim__btn pim__btn--ghost"
                        @click="closeItemModal"
                    >
                        <i class="fa-solid fa-xmark"></i>
                        <span>{{ $t('button.close') }}</span>
                    </button>
                    <button
                        type="button"
                        class="pim__btn pim__btn--primary"
                        :disabled="item.is_variation && !finalVariation"
                        @click="submitItem(item)"
                    >
                        <i class="fa-solid fa-check"></i>
                        <span>{{ $t('button.save') }}</span>
                    </button>
                </footer>
            </div>
        </div>
    </Teleport>
</template>

<script lang="js">
import appService from '../../../../services/appService';
import ProductVariationsComponent from './ProductVariationsComponent.vue'

export default {
    components: {
        ProductVariationsComponent,
    },
    name: 'ProductModalComponent',
    props: ['item', 'modal'],
    data() {
        return {
            finalVariation: null,
        }
    },
    mounted() {
        this.taxList();
    },
    computed: {
        taxes: function () {
            return this.$store.getters["tax/lists"];
        },
        initialVariations: function () {
            return this.$store.getters["productVariation/initialVariation"];
        },
        selectedSummary() {
            if (!this.item?.is_variation) return '';
            return this.item.variation_names || '';
        },
    },
    watch: {
        item: function () {
            this.finalVariation = null;
        },
        'modal.isShowModal'(open) {
            if (typeof document === 'undefined') return;
            document.body.style.overflow = open ? 'hidden' : '';
        },
    },
    beforeUnmount() {
        if (typeof document !== 'undefined') {
            document.body.style.overflow = '';
        }
    },
    methods: {
        onlyNumber: function (e) {
            return appService.onlyNumber(e);
        },
        floatNumber: function (e) {
            return appService.floatNumber(e);
        },
        taxList: function (page = 1) {
            this.$store.dispatch("tax/lists", { page });
        },
        taxRateById: function (id) {
            for (let i = 0; i < this.taxes.length; i++) {
                const tax = this.taxes[i];
                if (tax.id === id) {
                    return tax.tax_rate;
                }
            };
            return 0;
        },
        submitItem: function (item) {
            if (this.item.is_variation) {
                this.item.variation_id = this.finalVariation.id;
                this.item.sku = this.finalVariation.sku;
            }

            this.$emit('submitItem');
        },
        selectedVariation: function (variation) {
            this.finalVariation = variation;
            if (this.finalVariation) {
                this.$store.dispatch("productVariation/ancestorsToString", this.finalVariation.id).then((res) => {
                    this.item.variation_names = res.data.data;
                });
            } else if (this.item) {
                this.item.variation_names = '';
            }
        },
        closeItemModal: function () {
            this.modal.isShowModal = false;
        }
    }
}
</script>

<style scoped>
.pim {
    position: fixed;
    inset: 0;
    z-index: 80;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    padding: 0;
}

.pim__backdrop {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(2px);
}

.pim__sheet {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    width: 100%;
    max-width: 40rem;
    max-height: min(92dvh, 920px);
    background: #fff;
    border-radius: 1.1rem 1.1rem 0 0;
    box-shadow: 0 -12px 40px rgba(15, 23, 42, 0.18);
    overflow: hidden;
}

.pim__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1rem 0.85rem;
    border-bottom: 1px solid #eef2f7;
    background: linear-gradient(180deg, #fafbfc 0%, #fff 100%);
}

.pim__eyebrow {
    margin: 0;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #64748b;
}

.pim__title {
    margin: 0.15rem 0 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
}

.pim__subtitle {
    margin: 0.25rem 0 0;
    font-size: 0.8rem;
    color: #64748b;
}

.pim__close {
    flex-shrink: 0;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 999px;
    border: 1px solid #e2e8f0;
    background: #fff;
    color: #64748b;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.pim__close:hover {
    color: #dc2626;
    border-color: #fecaca;
    background: #fef2f2;
}

.pim__body {
    flex: 1 1 auto;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 1rem;
    -webkit-overflow-scrolling: touch;
}

.pim__section + .pim__section {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #eef2f7;
}

.pim__section-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.35rem 0.75rem;
    margin-bottom: 0.75rem;
}

.pim__section-title {
    margin: 0 0 0.75rem;
    font-size: 0.82rem;
    font-weight: 700;
    color: #0f172a;
    letter-spacing: 0.02em;
}

.pim__section-head .pim__section-title {
    margin-bottom: 0;
}

.pim__hint {
    font-size: 0.75rem;
    color: #94a3b8;
}

.pim__grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
}

.pim__field {
    min-width: 0;
}

.pim__field--full {
    grid-column: 1 / -1;
}

.pim__field--span {
    grid-column: 1 / -1;
}

.pim__label {
    display: block;
    margin-bottom: 0.35rem;
    font-size: 0.78rem;
    font-weight: 600;
    color: #475569;
}

.pim__label.required::after {
    content: " *";
    color: #dc2626;
}

.pim__input {
    width: 100%;
    height: 2.6rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.7rem;
    padding: 0 0.85rem;
    font-size: 0.95rem;
    color: #0f172a;
    background: #fff;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.pim__input:focus {
    border-color: #94a3b8;
    box-shadow: 0 0 0 3px rgba(148, 163, 184, 0.25);
}

.pim__select {
    min-height: 2.6rem;
}

.pim__variations {
    display: grid;
    gap: 0.85rem;
}

.pim__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 1.25rem 0.75rem;
    border: 1px dashed #e2e8f0;
    border-radius: 0.85rem;
    color: #94a3b8;
    font-size: 0.85rem;
}

.pim__selected {
    margin-top: 0.9rem;
    padding: 0.75rem 0.85rem;
    border-radius: 0.85rem;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    display: grid;
    gap: 0.4rem;
}

.pim__selected-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    min-width: 0;
}

.pim__selected-label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    flex-shrink: 0;
}

.pim__selected-value {
    font-size: 0.88rem;
    color: #0f172a;
    text-align: right;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pim__selected-sku {
    font-size: 0.8rem;
    color: #334155;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 0.4rem;
    padding: 0.15rem 0.45rem;
}

.pim__footer {
    display: flex;
    align-items: center;
    justify-content: stretch;
    gap: 0.65rem;
    padding: 0.85rem 1rem calc(0.85rem + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid #eef2f7;
    background: #fff;
}

.pim__btn {
    flex: 1 1 0;
    height: 2.7rem;
    border-radius: 0.75rem;
    border: 1px solid transparent;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    transition: opacity 0.15s ease, background 0.15s ease;
}

.pim__btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.pim__btn--ghost {
    background: #fff;
    border-color: #e2e8f0;
    color: #475569;
}

.pim__btn--ghost:hover {
    background: #f8fafc;
}

.pim__btn--primary {
    background: var(--primary, #0f172a);
    color: #fff;
}

.pim__btn--primary:hover:not(:disabled) {
    filter: brightness(1.05);
}

@media (min-width: 640px) {
    .pim {
        align-items: center;
        padding: 1.25rem;
    }

    .pim__sheet {
        border-radius: 1rem;
        max-height: min(88vh, 860px);
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);
    }

    .pim__header,
    .pim__body,
    .pim__footer {
        padding-left: 1.25rem;
        padding-right: 1.25rem;
    }

    .pim__title {
        font-size: 1.15rem;
    }

    .pim__field--span {
        grid-column: auto;
    }

    .pim__footer {
        justify-content: flex-end;
    }

    .pim__btn {
        flex: 0 0 auto;
        min-width: 8.5rem;
        padding: 0 1.1rem;
    }
}

@media (max-width: 379px) {
    .pim__grid {
        grid-template-columns: 1fr;
    }

    .pim__field--span {
        grid-column: 1 / -1;
    }
}
</style>
