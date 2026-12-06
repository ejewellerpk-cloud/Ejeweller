<template>
    <LoadingComponent :props="loading" />

    <div class="db-card db-tab-div active">
        <div class="db-card-header">
            <h3 class="db-card-title">Label / Slip Print Size</h3>
        </div>
        <div class="db-card-body">
            <p class="text-sm text-gray-500 mb-4">
                Set label size, margins and scale. Saved settings apply immediately to shipping slips and/or PostEx airway bills.
            </p>

            <form @submit.prevent="save">
                <div class="form-row">
                    <div class="form-col-12">
                        <label class="db-field-title">Apply settings to</label>
                        <div class="flex flex-wrap gap-6 mt-2">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" :true-value="enums.activityEnum.ENABLE"
                                    :false-value="enums.activityEnum.DISABLE"
                                    v-model="form.label_print_apply_shipping_slip" />
                                <span>Shipping slip (print slip)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" :true-value="enums.activityEnum.ENABLE"
                                    :false-value="enums.activityEnum.DISABLE"
                                    v-model="form.label_print_apply_postex_airway" />
                                <span>PostEx airway bill</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title">Size mode</label>
                        <select v-model="form.label_print_size_mode" class="db-field-control">
                            <option value="preset">Preset (2.75 × 5.5 in)</option>
                            <option value="percent">Scale % of 2.75 × 5.5</option>
                            <option value="manual">Manual width / height</option>
                        </select>
                    </div>

                    <div class="form-col-12 sm:form-col-6" v-if="form.label_print_size_mode === 'preset'">
                        <label class="db-field-title">Preset</label>
                        <select v-model="form.label_print_preset" class="db-field-control">
                            <option value="2.75x5.5">2.75 × 5.5 in (default)</option>
                            <option value="4x6">4 × 6 in</option>
                            <option value="4x3">4 × 3 in</option>
                            <option value="3x2">3 × 2 in</option>
                        </select>
                    </div>

                    <div class="form-col-12 sm:form-col-6"
                        v-if="form.label_print_size_mode === 'percent' || form.label_print_size_mode === 'manual'">
                        <label class="db-field-title">Scale %</label>
                        <input v-model.number="form.label_print_scale_percent" type="number" min="10" max="200"
                            step="1" class="db-field-control" />
                        <small class="text-xs text-gray-400">10–200. 100 = normal size.</small>
                    </div>

                    <template v-if="form.label_print_size_mode === 'manual'">
                        <div class="form-col-12 sm:form-col-6">
                            <label class="db-field-title">Width (inches)</label>
                            <input v-model.number="form.label_print_width_in" type="number" min="0.5" max="12"
                                step="0.01" class="db-field-control" />
                        </div>
                        <div class="form-col-12 sm:form-col-6">
                            <label class="db-field-title">Height (inches)</label>
                            <input v-model.number="form.label_print_height_in" type="number" min="0.5" max="18"
                                step="0.01" class="db-field-control" />
                        </div>
                    </template>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title">Page mode</label>
                        <select v-model="form.label_print_page_mode" class="db-field-control">
                            <option value="label">One label page (custom size)</option>
                            <option value="a4">Pack on A4 sheet</option>
                        </select>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title">Labels per page</label>
                        <input v-model.number="form.label_print_labels_per_page" type="number" min="1" max="6"
                            class="db-field-control" />
                    </div>

                    <div class="form-col-6 sm:form-col-3">
                        <label class="db-field-title">Left margin (mm)</label>
                        <input v-model.number="form.label_print_margin_left_mm" type="number" min="0" max="50"
                            step="0.5" class="db-field-control" />
                    </div>
                    <div class="form-col-6 sm:form-col-3">
                        <label class="db-field-title">Right margin (mm)</label>
                        <input v-model.number="form.label_print_margin_right_mm" type="number" min="0" max="50"
                            step="0.5" class="db-field-control" />
                    </div>
                    <div class="form-col-6 sm:form-col-3">
                        <label class="db-field-title">Top margin (mm)</label>
                        <input v-model.number="form.label_print_margin_top_mm" type="number" min="0" max="50"
                            step="0.5" class="db-field-control" />
                    </div>
                    <div class="form-col-6 sm:form-col-3">
                        <label class="db-field-title">Bottom margin (mm)</label>
                        <input v-model.number="form.label_print_margin_bottom_mm" type="number" min="0" max="50"
                            step="0.5" class="db-field-control" />
                    </div>

                    <div class="form-col-12">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                            <strong>Preview size:</strong>
                            {{ previewWidth }} × {{ previewHeight }} in
                            <span class="text-slate-400 ml-2">({{ Math.round(previewWidth * 25.4) }} × {{ Math.round(previewHeight * 25.4) }} mm)</span>
                        </div>
                    </div>

                    <div class="form-col-12 flex gap-3">
                        <button type="submit" class="db-btn py-2 text-white bg-primary">
                            <i class="lab lab-line-save"></i>
                            <span>{{ $t("button.save") || "Save" }}</span>
                        </button>
                        <button type="button" class="db-btn py-2 bg-gray-200" @click="resetPreset">
                            Reset to 2.75 × 5.5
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
                label_print_size_mode: "preset",
                label_print_preset: "2.75x5.5",
                label_print_width_in: 2.75,
                label_print_height_in: 5.5,
                label_print_scale_percent: 100,
                label_print_margin_left_mm: 0,
                label_print_margin_right_mm: 0,
                label_print_margin_top_mm: 0,
                label_print_margin_bottom_mm: 0,
                label_print_page_mode: "label",
                label_print_labels_per_page: 1,
            },
            errors: {},
        };
    },
    computed: {
        previewWidth() {
            return this.computePreview().w;
        },
        previewHeight() {
            return this.computePreview().h;
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        computePreview() {
            const mode = this.form.label_print_size_mode;
            let w = Number(this.form.label_print_width_in) || 2.75;
            let h = Number(this.form.label_print_height_in) || 5.5;
            const scale = Number(this.form.label_print_scale_percent) || 100;
            if (mode === "preset") {
                const p = String(this.form.label_print_preset || "2.75x5.5");
                const m = p.match(/^([\d.]+)x([\d.]+)$/);
                if (m) {
                    w = Number(m[1]);
                    h = Number(m[2]);
                }
            } else if (mode === "percent") {
                const f = Math.max(10, Math.min(200, scale)) / 100;
                w = +(2.75 * f).toFixed(3);
                h = +(5.5 * f).toFixed(3);
            } else if (scale !== 100) {
                const f = Math.max(10, Math.min(200, scale)) / 100;
                w = +(w * f).toFixed(3);
                h = +(h * f).toFixed(3);
            }
            return { w, h };
        },
        load() {
            this.loading.isActive = true;
            this.$store
                .dispatch("labelPrint/lists")
                .then((res) => {
                    const d = res.data.data || {};
                    Object.keys(this.form).forEach((k) => {
                        if (d[k] !== undefined && d[k] !== null) {
                            this.form[k] = typeof this.form[k] === "number" ? Number(d[k]) : d[k];
                        }
                    });
                })
                .catch((err) => alertService.error(err.response?.data?.message || err.message))
                .finally(() => {
                    this.loading.isActive = false;
                });
        },
        resetPreset() {
            this.form.label_print_size_mode = "preset";
            this.form.label_print_preset = "2.75x5.5";
            this.form.label_print_width_in = 2.75;
            this.form.label_print_height_in = 5.5;
            this.form.label_print_scale_percent = 100;
            this.form.label_print_margin_left_mm = 0;
            this.form.label_print_margin_right_mm = 0;
            this.form.label_print_margin_top_mm = 0;
            this.form.label_print_margin_bottom_mm = 0;
            this.form.label_print_page_mode = "label";
            this.form.label_print_labels_per_page = 1;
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
