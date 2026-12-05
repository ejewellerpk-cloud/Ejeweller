<template>
    <LoadingComponent :props="loading" />
    <div class="col-12">
        <div class="db-card">
            <div class="db-card-header border-none">
                <h3 class="db-card-title">Mixtures / Combo Deals</h3>
                <div class="db-card-filter">
                    <button
                        v-if="permissionChecker('mixtures_create')"
                        type="button"
                        class="db-btn py-1 h-[35px] text-white bg-primary"
                        @click="openCreate"
                    >
                        <i class="lab lab-line-add-circle text-base lab-font-size-16"></i>
                        <span class="text-sm">Add Mixture</span>
                    </button>
                </div>
            </div>

            <div class="db-table-responsive">
                <table class="db-table stripe">
                    <thead class="db-table-head">
                        <tr>
                            <th class="db-table-head-th">Mixture</th>
                            <th class="db-table-head-th">Products</th>
                            <th class="db-table-head-th">Was</th>
                            <th class="db-table-head-th">Deal</th>
                            <th class="db-table-head-th">Save</th>
                            <th class="db-table-head-th">Status</th>
                            <th class="db-table-head-th">Action</th>
                        </tr>
                    </thead>
                    <tbody class="db-table-body" v-if="mixtures.length">
                        <tr v-for="row in mixtures" :key="row.id" class="db-table-body-tr">
                            <td class="db-table-body-td">
                                <div class="flex items-center gap-3">
                                    <div class="flex -space-x-2">
                                        <img
                                            v-for="(it, idx) in (row.items || []).slice(0, 3)"
                                            :key="idx"
                                            :src="it.cover"
                                            class="w-9 h-9 rounded-full border-2 border-white object-cover"
                                            alt=""
                                        />
                                    </div>
                                    <div>
                                        <div class="font-medium text-heading">{{ row.name }}</div>
                                        <div class="text-[11px] text-slate-400">ID: {{ row.id }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="db-table-body-td">{{ row.items_count }}</td>
                            <td class="db-table-body-td line-through text-slate-400">{{ row.flat_items_sum }}</td>
                            <td class="db-table-body-td font-semibold text-primary">{{ row.flat_fixed_price }}</td>
                            <td class="db-table-body-td">
                                <span class="text-emerald-600 font-semibold">{{ row.savings_percent }}% OFF</span>
                                <div class="text-[11px] text-slate-400">{{ row.flat_savings_amount }}</div>
                            </td>
                            <td class="db-table-body-td">
                                <span :class="statusClass(row.status)">{{ statusLabel(row.status) }}</span>
                            </td>
                            <td class="db-table-body-td">
                                <div class="flex gap-1.5">
                                    <button
                                        v-if="permissionChecker('mixtures_edit')"
                                        type="button"
                                        class="db-btn-outline px-2 py-1 text-xs"
                                        @click="openEdit(row)"
                                    >Edit</button>
                                    <button
                                        v-if="permissionChecker('mixtures_delete')"
                                        type="button"
                                        class="db-btn-outline px-2 py-1 text-xs text-rose-600"
                                        @click="destroy(row.id)"
                                    >Delete</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tbody v-else>
                        <tr>
                            <td colspan="7" class="db-table-body-td text-center py-8 text-slate-500">
                                No mixtures yet. Create a combo of 2+ products.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Drawer -->
    <div v-if="drawerOpen" class="fixed inset-0 z-[80]">
        <div class="absolute inset-0 bg-black/40" @click="closeDrawer"></div>
        <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-xl overflow-y-auto">
            <div class="p-5 border-b flex items-center justify-between">
                <h3 class="font-semibold text-lg">{{ form.id ? 'Edit Mixture' : 'Add Mixture' }}</h3>
                <button type="button" @click="closeDrawer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form class="p-5 space-y-4" @submit.prevent="save">
                <div>
                    <label class="db-field-title">Name</label>
                    <input v-model="form.name" type="text" class="db-field-control" required />
                </div>
                <div>
                    <label class="db-field-title">Deal price (fixed)</label>
                    <input v-model.number="form.fixed_price" type="number" min="0" step="0.01" class="db-field-control" required />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="db-field-title">Start</label>
                        <input v-model="form.start_at" type="datetime-local" class="db-field-control" />
                    </div>
                    <div>
                        <label class="db-field-title">End</label>
                        <input v-model="form.end_at" type="datetime-local" class="db-field-control" />
                    </div>
                </div>
                <div>
                    <label class="db-field-title">Status</label>
                    <select v-model.number="form.status" class="db-field-control">
                        <option :value="statusEnum.ACTIVE">Active</option>
                        <option :value="statusEnum.INACTIVE">Inactive</option>
                    </select>
                </div>
                <div>
                    <label class="db-field-title">Description</label>
                    <textarea v-model="form.description" rows="2" class="db-field-control"></textarea>
                </div>

                <div class="rounded-lg border border-slate-200 p-3 bg-slate-50">
                    <div class="flex justify-between text-sm mb-1">
                        <span>Items sum</span>
                        <span class="line-through text-slate-400">{{ previewSum.toFixed(0) }}</span>
                    </div>
                    <div class="flex justify-between text-sm mb-1">
                        <span>Deal price</span>
                        <span class="font-semibold text-primary">{{ Number(form.fixed_price || 0).toFixed(0) }}</span>
                    </div>
                    <div class="flex justify-between text-sm text-emerald-600 font-semibold">
                        <span>You save (auto)</span>
                        <span>{{ previewPercent }}% · {{ previewSavings.toFixed(0) }}</span>
                    </div>
                </div>

                <div>
                    <label class="db-field-title">Add products (min 2)</label>
                    <div class="flex gap-2 mb-2">
                        <input v-model="productSearch" type="text" class="db-field-control" placeholder="Search product name…" @input="searchProducts" />
                    </div>
                    <div v-if="productResults.length" class="max-h-40 overflow-y-auto border rounded-lg mb-3 divide-y">
                        <button
                            v-for="p in productResults"
                            :key="p.id"
                            type="button"
                            class="w-full text-left px-3 py-2 text-sm hover:bg-slate-50 flex items-center gap-2"
                            @click="addProduct(p)"
                        >
                            <img :src="p.cover" class="w-8 h-8 rounded object-cover" alt="" />
                            <span class="flex-1 truncate">{{ p.name }}</span>
                            <span class="text-xs text-slate-400">#{{ p.id }}</span>
                        </button>
                    </div>
                    <div class="space-y-2">
                        <div
                            v-for="(it, idx) in form.items"
                            :key="it.product_id"
                            class="flex items-center gap-2 border rounded-lg p-2"
                        >
                            <img :src="it.cover" class="w-10 h-10 rounded object-cover" alt="" />
                            <div class="flex-1 min-w-0">
                                <div class="text-sm font-medium truncate">{{ it.name }}</div>
                                <div class="text-[11px] text-slate-400">{{ it.flat_selling_price || it.selling_price }}</div>
                            </div>
                            <input v-model.number="it.quantity" type="number" min="1" class="w-16 db-field-control py-1" />
                            <button type="button" class="text-rose-500" @click="form.items.splice(idx, 1)">
                                <i class="fa-solid fa-trash-can text-xs"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" class="db-btn-outline flex-1" @click="closeDrawer">Cancel</button>
                    <button type="submit" class="db-btn bg-primary text-white flex-1" :disabled="form.items.length < 2">
                        Save Mixture
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import alertService from "../../../services/alertService";
import appService from "../../../services/appService";
import statusEnum from "../../../enums/modules/statusEnum";
import axios from "axios";

export default {
    name: "MixtureListComponent",
    components: { LoadingComponent },
    data() {
        return {
            loading: { isActive: false },
            statusEnum,
            drawerOpen: false,
            productSearch: "",
            productResults: [],
            searchTimer: null,
            searchProps: { paginate: 1, page: 1, per_page: 20, order_column: "id", order_type: "desc" },
            form: this.emptyForm(),
        };
    },
    computed: {
        mixtures() {
            return this.$store.getters["productMixture/lists"] || [];
        },
        previewSum() {
            return (this.form.items || []).reduce((acc, it) => {
                return acc + (Number(it.selling_price) || 0) * (Number(it.quantity) || 1);
            }, 0);
        },
        previewSavings() {
            return Math.max(0, this.previewSum - (Number(this.form.fixed_price) || 0));
        },
        previewPercent() {
            if (this.previewSum <= 0) return 0;
            return Math.round((this.previewSavings / this.previewSum) * 1000) / 10;
        },
    },
    mounted() {
        this.list();
    },
    methods: {
        permissionChecker(e) {
            return appService.permissionChecker(e);
        },
        statusClass(s) {
            return appService.statusClass(s);
        },
        statusLabel(s) {
            return s === statusEnum.ACTIVE ? "Active" : "Inactive";
        },
        emptyForm() {
            return {
                id: null,
                name: "",
                sku: "",
                fixed_price: "",
                start_at: "",
                end_at: "",
                status: statusEnum.ACTIVE,
                description: "",
                items: [],
            };
        },
        list() {
            this.loading.isActive = true;
            this.$store
                .dispatch("productMixture/lists", this.searchProps)
                .then(() => {
                    this.loading.isActive = false;
                })
                .catch(() => {
                    this.loading.isActive = false;
                });
        },
        openCreate() {
            this.$store.dispatch("productMixture/reset");
            this.form = this.emptyForm();
            this.drawerOpen = true;
        },
        openEdit(row) {
            this.$store.dispatch("productMixture/edit", row.id);
            this.form = {
                id: row.id,
                name: row.name,
                sku: row.sku || "",
                fixed_price: row.fixed_price,
                start_at: row.start_at ? String(row.start_at).slice(0, 16).replace(" ", "T") : "",
                end_at: row.end_at ? String(row.end_at).slice(0, 16).replace(" ", "T") : "",
                status: row.status,
                description: row.description || "",
                items: (row.items || []).map((it) => ({
                    product_id: it.product_id,
                    quantity: it.quantity || 1,
                    name: it.name,
                    cover: it.cover,
                    selling_price: it.selling_price,
                    flat_selling_price: it.flat_selling_price,
                })),
            };
            this.drawerOpen = true;
        },
        closeDrawer() {
            this.drawerOpen = false;
            this.$store.dispatch("productMixture/reset");
        },
        searchProducts() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                const q = (this.productSearch || "").trim();
                if (q.length < 1) {
                    this.productResults = [];
                    return;
                }
                axios
                    .get("admin/product" + appService.requestHandler({
                        paginate: 1,
                        page: 1,
                        per_page: 8,
                        name: q,
                        status: statusEnum.ACTIVE,
                    }))
                    .then((res) => {
                        const selected = new Set(this.form.items.map((i) => i.product_id));
                        this.productResults = (res.data.data || []).filter((p) => !selected.has(p.id));
                    })
                    .catch(() => {
                        this.productResults = [];
                    });
            }, 300);
        },
        addProduct(p) {
            this.form.items.push({
                product_id: p.id,
                quantity: 1,
                name: p.name,
                cover: p.cover,
                selling_price: Number(String(p.flat_selling_price || p.selling_price || "0").replace(/[^\d.]/g, "")) || Number(p.selling_price) || 0,
                flat_selling_price: p.flat_selling_price,
            });
            this.productResults = [];
            this.productSearch = "";
        },
        save() {
            if (this.form.items.length < 2) {
                alertService.error("Select at least 2 products");
                return;
            }
            if (!(Number(this.form.fixed_price) > 0)) {
                alertService.error("Enter a valid deal price");
                return;
            }
            if (Number(this.form.fixed_price) >= this.previewSum && this.previewSum > 0) {
                alertService.error("Deal price should be less than items sum");
                return;
            }
            this.loading.isActive = true;
            const payload = {
                name: this.form.name,
                sku: this.form.sku || null,
                fixed_price: this.form.fixed_price,
                start_at: this.form.start_at || null,
                end_at: this.form.end_at || null,
                status: this.form.status,
                description: this.form.description || null,
                items: this.form.items.map((it) => ({
                    product_id: it.product_id,
                    quantity: it.quantity || 1,
                })),
            };
            this.$store
                .dispatch("productMixture/save", { form: payload, search: this.searchProps })
                .then(() => {
                    this.loading.isActive = false;
                    alertService.success("Mixture saved");
                    this.closeDrawer();
                })
                .catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err?.response?.data?.message || "Save failed");
                });
        },
        destroy(id) {
            appService.destroyConfirmation().then(() => {
                this.loading.isActive = true;
                this.$store
                    .dispatch("productMixture/destroy", { id, search: this.searchProps })
                    .then(() => {
                        this.loading.isActive = false;
                        alertService.success("Deleted");
                    })
                    .catch(() => {
                        this.loading.isActive = false;
                    });
            }).catch(() => {});
        },
    },
};
</script>
