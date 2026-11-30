<template>
    <LoadingComponent :props="loading" />
    <div class="col-12" v-if="Object.keys(pushNotification || {}).length">
        <div class="overflow-hidden rounded-2xl border border-[#EFF0F6] bg-white shadow-xs">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#EFF0F6] px-5 py-4 sm:px-6">
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-primary">Push notification</div>
                    <h3 class="mt-1 text-xl font-semibold text-heading">{{ pushNotification.title }}</h3>
                </div>
                <router-link
                    :to="{ name: 'admin.push-notification.list' }"
                    class="modal-btn-outline"
                >
                    Back to list
                </router-link>
            </div>

            <div class="grid grid-cols-1 gap-6 p-5 sm:p-6 lg:grid-cols-5">
                <div class="lg:col-span-2" v-if="pushNotification.image">
                    <div class="overflow-hidden rounded-xl border border-[#EFF0F6] bg-[#F7F7FC]">
                        <img class="w-full object-cover" alt="push_notification" :src="pushNotification.image" />
                    </div>
                </div>
                <div :class="pushNotification.image ? 'lg:col-span-3' : 'lg:col-span-5'">
                    <p class="text-sm leading-6 text-[#4E4B66] whitespace-pre-wrap">
                        {{ pushNotification.description }}
                    </p>
                    <div class="mt-5 flex flex-wrap gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F0F4FF] px-3 py-1.5 text-xs font-semibold text-[#1A56DB]">
                            <i class="lab lab-line-administrator"></i>
                            {{ pushNotification.role }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F3FAF7] px-3 py-1.5 text-xs font-semibold text-[#057A55]">
                            <i class="lab lab-line-user"></i>
                            {{ pushNotification.customer }}
                        </span>
                        <span
                            v-if="pushNotification.created_at"
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#F7F7FC] px-3 py-1.5 text-xs font-semibold text-[#4E4B66]"
                        >
                            <i class="lab lab-line-calendar"></i>
                            {{ formatDate(pushNotification.created_at) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";

export default {
    name: "PushNotificationShowComponent",
    components: {
        LoadingComponent,
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
        };
    },
    computed: {
        pushNotification() {
            return this.$store.getters["pushNotification/show"];
        },
    },
    mounted() {
        this.loading.isActive = true;
        this.$store
            .dispatch("pushNotification/show", this.$route.params.id)
            .then(() => {
                this.loading.isActive = false;
            })
            .catch(() => {
                this.loading.isActive = false;
            });
    },
    methods: {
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
