<template>
    <div id="pushViewModal" class="modal" @click.self="close">
        <div class="modal-dialog !max-w-xl overflow-hidden">
            <div class="modal-header !border-0 !pb-0 items-start">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#FFF0F6] text-primary">
                        <i class="lab lab-line-eye text-xl"></i>
                    </span>
                    <div>
                        <h3 class="modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading">
                            Notification details
                        </h3>
                        <p class="mt-1 text-sm text-[#6E7191]">Preview of a sent push from history.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" @click="close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body space-y-4" v-if="item">
                <div v-if="item.image" class="overflow-hidden rounded-xl border border-[#EFF0F6] bg-[#F7F7FC]">
                    <img :src="item.image" alt="" class="max-h-56 w-full object-cover" />
                </div>

                <div>
                    <h4 class="text-lg font-semibold text-heading leading-7">{{ item.title }}</h4>
                    <p class="mt-2 text-sm leading-6 text-[#4E4B66] whitespace-pre-wrap">{{ item.description }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <span class="pn-chip">
                        <i class="lab lab-line-administrator"></i>
                        {{ item.role || "—" }}
                    </span>
                    <span class="pn-chip">
                        <i class="lab lab-line-user"></i>
                        {{ item.customer || "—" }}
                    </span>
                    <span class="pn-chip" v-if="item.created_at">
                        <i class="lab lab-line-calendar"></i>
                        {{ formatDate(item.created_at) }}
                    </span>
                </div>
            </div>

            <div class="modal-footer !border-[#EFF0F6]">
                <div class="modal-btns">
                    <button type="button" class="modal-btn-outline" @click="close">{{ $t("button.close") }}</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import appService from "../../../services/appService";

export default {
    name: "PushNotificationViewModal",
    data() {
        return {
            item: null,
        };
    },
    methods: {
        open(item) {
            this.item = item;
            appService.modalShow("#pushViewModal");
        },
        close() {
            appService.modalHide("#pushViewModal");
            this.item = null;
        },
        formatDate(value) {
            if (!value) return "—";
            try {
                return new Date(value).toLocaleString();
            } catch (e) {
                return value;
            }
        },
    },
};
</script>

<style scoped>
.pn-chip {
    @apply inline-flex items-center gap-1.5 rounded-full bg-[#F7F7FC] px-3 py-1.5 text-xs font-medium text-[#4E4B66];
}
.pn-chip i {
    @apply text-sm text-primary;
}
</style>
