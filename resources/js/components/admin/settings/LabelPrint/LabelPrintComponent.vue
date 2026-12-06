<template>
    <LoadingComponent :props="loading" />

    <div class="db-card db-tab-div active">
        <div class="db-card-header">
            <h3 class="db-card-title">Label / Slip Print Size</h3>
        </div>
        <div class="db-card-body">
            <p class="text-sm text-gray-500 mb-4">
                Original size = 100%. Use percentage to print smaller or larger (top-left).
                Shipping slip and PostEx airway bill both use these settings.
                PostEx still opens in the normal PDF viewer.
            </p>

            <form @submit.prevent="save">
                <div class="form-row">
                    <div class="form-col-12">
                        <label class="db-field-title">Apply settings to</label>
                        <div class="flex flex-wrap gap-6 mt-2">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    :true-value="enums.activityEnum.ENABLE"
                                    :false-value="enums.activityEnum.DISABLE"
                                    v-model="form.label_print_apply_shipping_slip"
                                />
                                <span>Shipping slip (print slip)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    :true-value="enums.activityEnum.ENABLE"
                                    :false-value="enums.activityEnum.DISABLE"
                                    v-model="form.label_print_apply_postex_airway"
                                />
                                <span>PostEx airway bill</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title">Size %</label>
                        <input
                            v-model.number="form.label_print_scale_percent"
                            type="number"
                            min="10"
                            max="200"
                            step="1"
                            class="db-field-control"
                        />
                        <small class="text-xs text-gray-400">
                            100 = original (3/page) · ~75 = 4/page · smaller packs more on one page
                        </small>
                    </div>

                    <div class="form-col-12 sm:form-col-3">
                        <label class="db-field-title">Left margin (mm)</label>
                        <input
                            v-model.number="form.label_print_margin_left_mm"
                            type="number"
                            min="0"
                            max="50"
                            step="0.5"
                            class="db-field-control"
                        />
                    </div>
                    <div class="form-col-12 sm:form-col-3">
                        <label class="db-field-title">Right margin (mm)</label>
                        <input
                            v-model.number="form.label_print_margin_right_mm"
                            type="number"
                            min="0"
                            max="50"
                            step="0.5"
                            class="db-field-control"
                        />
                    </div>

                    <div class="form-col-12">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                            <strong>Current:</strong>
                            {{ form.label_print_scale_percent }}%
                            <span class="text-slate-500">
                                ({{ scaleHint }})
                            </span>
                        </div>
                    </div>

                    <div class="form-col-12 flex gap-3">
                        <button type="submit" class="db-btn py-2 text-white bg-primary">
                            <i class="lab lab-line-save"></i>
                            <span>{{ $t("button.save") || "Save" }}</span>
                        </button>
                        <button type="button" class="db-btn py-2 bg-gray-200" @click="resetOriginal">
                            Reset to original (100%)
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../../components/LoadingComponent.vue";
import alertService from "../../../../services/alertService";
import appService from "../../../../services/appService";
import activityEnum from "../../../../enums/modules/activityEnum";
import { clearLabelPrintCache } from "../../../../services/labelPrintSettings";

export default {
    name: "LabelPrintComponent",
    components: { LoadingComponent },
    data() {
        return {
            loading: { isActive: false },
            enums: { activityEnum },
            form: {
                label_print_apply_shipping_slip: activityEnum.ENABLE,
                label_print_apply_postex_airway: activityEnum.ENABLE,
                label_print_scale_percent: 100,
                label_print_margin_left_mm: 3,
                label_print_margin_right_mm: 0,
            },
            errors: {},
        };
    },
    computed: {
        scaleHint() {
            const p = Number(this.form.label_print_scale_percent) || 100;
            if (p === 100) return "original size";
            if (p < 100) return `${100 - p}% smaller`;
            return `${p - 100}% larger`;
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        load() {
            this.loading.isActive = true;
            this.$store
                .dispatch("labelPrint/lists")
                .then((res) => {
                    const d = res.data.data || {};
                    Object.keys(this.form).forEach((k) => {
                        if (d[k] !== undefined && d[k] !== null) {
                            this.form[k] = Number(d[k]);
                        }
                    });
                })
                .catch((err) => alertService.error(err.response?.data?.message || err.message))
                .finally(() => {
                    this.loading.isActive = false;
                });
        },
        resetOriginal() {
            this.form.label_print_scale_percent = 100;
            this.form.label_print_margin_left_mm = 3; // small left inset so border prints fully
            this.form.label_print_margin_right_mm = 0;
        },
        save() {
            this.loading.isActive = true;
            this.errors = {};
            this.$store
                .dispatch("labelPrint/save", this.form)
                .then(() => {
                    clearLabelPrintCache();
                    alertService.success(this.$t("message.update_successfully") || "Saved. Print settings apply now.");
                })
                .catch((err) => {
                    this.errors = appService.requestHandler(err.response?.data?.errors || {});
                    alertService.error(err.response?.data?.message || err.message);
                })
                .finally(() => {
                    this.loading.isActive = false;
                });
        },
    },
};
</script>
