<template>
    <div id="orderWhatsappMessagesModal" class="modal" @click.self="close">
        <div class="modal-dialog !max-w-2xl overflow-hidden">
            <div class="modal-header !border-0 !pb-0 items-start">
                <div class="flex items-start gap-3 min-w-0">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#25D366]/15 text-[#128C7E]">
                        <i class="fa-brands fa-whatsapp text-xl"></i>
                    </span>
                    <div class="min-w-0">
                        <h3 class="modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading">
                            WhatsApp messages
                        </h3>
                        <p class="mt-1 text-sm text-[#6E7191]">
                            Completed stages are enabled. Copy message or open WhatsApp chat.
                        </p>
                        <p v-if="phone" class="mt-1 text-xs text-heading font-medium" dir="ltr">
                            Customer: {{ phone }}
                        </p>
                        <p v-else class="mt-1 text-xs text-amber-600 font-medium">
                            No customer phone on this order — Copy still works; Open WhatsApp needs a number.
                        </p>
                    </div>
                </div>
                <button type="button" class="modal-close" @click="close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body space-y-3 max-h-[70vh] overflow-y-auto">
                <div
                    v-for="stage in stages"
                    :key="stage.key"
                    class="rounded-xl border px-3.5 py-3 transition"
                    :class="stage.enabled ? 'border-[#D1FADF] bg-[#F6FEF9]' : 'border-[#EFF0F6] bg-[#F7F7FC] opacity-70'"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h4 class="text-sm font-semibold text-heading">{{ stage.title }}</h4>
                                <span
                                    class="text-[10px] uppercase tracking-wide font-semibold px-1.5 py-0.5 rounded"
                                    :class="stage.enabled ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-500'"
                                >
                                    {{ stage.enabled ? "Ready" : "Locked" }}
                                </span>
                            </div>
                            <p class="text-xs text-[#6E7191] mt-0.5">{{ stage.description }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="db-btn h-8 px-3 text-xs"
                                :class="stage.enabled ? 'bg-white border border-[#D9DBE9] text-heading' : 'bg-gray-100 text-gray-400 cursor-not-allowed'"
                                :disabled="!stage.enabled"
                                @click="copyMessage(stage)"
                            >
                                <i class="fa-regular fa-copy"></i>
                                <span>Copy</span>
                            </button>
                            <button
                                type="button"
                                class="db-btn h-8 px-3 text-xs text-white"
                                :class="stage.enabled && stage.waUrl ? 'bg-[#25D366]' : 'bg-gray-300 cursor-not-allowed'"
                                :disabled="!stage.enabled || !stage.waUrl"
                                @click="openWhatsapp(stage)"
                            >
                                <i class="fa-brands fa-whatsapp"></i>
                                <span>WhatsApp</span>
                            </button>
                        </div>
                    </div>

                    <pre
                        class="mt-3 whitespace-pre-wrap break-words rounded-lg bg-white/80 border border-[#EFF0F6] p-3 text-xs text-[#4E4B66] leading-5"
                        :class="{ 'opacity-50': !stage.enabled }"
                    >{{ stage.message }}</pre>
                </div>
            </div>

            <div class="modal-footer !border-[#EFF0F6]">
                <button type="button" class="modal-btn-outline" @click="close">
                    {{ $t("button.close") }}
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import alertService from "../../../services/alertService";
import appService from "../../../services/appService";
import { buildOrderWhatsappStages } from "../../../services/orderWhatsappMessages";

export default {
    name: "OrderWhatsappMessagesModal",
    data() {
        return {
            stages: [],
            phone: "",
        };
    },
    computed: {
        company() {
            return this.$store.getters["company/lists"] || {};
        },
        setting() {
            return this.$store.getters["frontendSetting/lists"] || {};
        },
    },
    methods: {
        open(order) {
            if (!order?.id) {
                return;
            }
            this.$store.dispatch("company/lists").catch(() => {});
            const built = buildOrderWhatsappStages(order, {
                company: this.company,
                setting: this.setting,
            });
            this.stages = built;
            this.phone = built[0]?.phone || "";
            appService.modalShow("#orderWhatsappMessagesModal");
        },
        close() {
            appService.modalHide("#orderWhatsappMessagesModal");
        },
        async copyMessage(stage) {
            if (!stage?.enabled || !stage.message) {
                return;
            }
            try {
                await navigator.clipboard.writeText(stage.message);
                alertService.success("Message copied");
            } catch (e) {
                prompt("Copy message", stage.message);
            }
        },
        openWhatsapp(stage) {
            if (!stage?.enabled || !stage.waUrl) {
                alertService.error("Customer phone missing");
                return;
            }
            window.open(stage.waUrl, "_blank");
        },
    },
};
</script>
