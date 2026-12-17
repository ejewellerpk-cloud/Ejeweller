<template>
    <div id="pushTestModal" class="modal" @click.self="close">
        <div class="modal-dialog !max-w-xl overflow-hidden">
            <div class="modal-header !border-0 !pb-0 items-start">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <i class="lab lab-line-notification-alert text-xl"></i>
                    </span>
                    <div>
                        <h3 class="modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading">
                            {{ $t("button.send_test_push") || "Test push" }}
                        </h3>
                        <p class="mt-1 text-sm text-[#6E7191]">
                            Safe self-test: use <strong>Me</strong> on your phone, then close the PWA and send again. Never blast customers.
                        </p>
                    </div>
                </div>
                <button type="button" class="modal-close" @click="close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="send">
                <div class="modal-body space-y-5">
                    <div>
                        <label class="db-field-title after:hidden">Target</label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <button type="button" class="pn-target-card" :class="{ active: form.target === 'me' }" @click="form.target = 'me'">
                                <i class="lab lab-line-user"></i>
                                <span>Me</span>
                            </button>
                            <button type="button" class="pn-target-card" :class="{ active: form.target === 'user' }" @click="form.target = 'user'">
                                <i class="lab lab-line-users"></i>
                                <span>User</span>
                            </button>
                            <button type="button" class="pn-target-card" :class="{ active: form.target === 'token' }" @click="form.target = 'token'">
                                <i class="lab lab-line-key"></i>
                                <span>Token</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" v-if="form.target === 'user'">
                        <div>
                            <label class="db-field-title after:hidden">{{ $t("label.role") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                v-model="form.role_id"
                                :options="roles"
                                label-by="name"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                placeholder="--"
                                search-placeholder="--"
                                @search:change="onRoleChange"
                            />
                        </div>
                        <div>
                            <label class="db-field-title required">{{ $t("label.user") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                v-bind:class="errors.user_id ? 'invalid' : ''"
                                v-model="form.user_id"
                                :options="userOptions"
                                label-by="label"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                placeholder="--"
                                search-placeholder="--"
                                @update:modelValue="onUserSelected"
                            />
                            <small class="db-field-alert" v-if="errors.user_id">{{ errors.user_id[0] }}</small>
                            <div v-if="form.user_id" class="mt-2 rounded-lg border border-emerald-100 bg-emerald-50/70 px-3 py-2 text-xs text-emerald-900">
                                <span v-if="deviceCountLoading">Checking saved devices…</span>
                                <span v-else-if="selectedDeviceCount === 0" class="font-medium text-amber-700">
                                    0 saved tokens · no devices for this user
                                </span>
                                <span v-else class="font-medium">
                                    {{ selectedDeviceCount }} saved token{{ selectedDeviceCount === 1 ? '' : 's' }}
                                    · {{ selectedDeviceCount }} device{{ selectedDeviceCount === 1 ? '' : 's' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-if="form.target === 'token'">
                        <label class="db-field-title required">FCM token</label>
                        <textarea
                            v-model="form.fcm_token"
                            v-bind:class="errors.fcm_token ? 'invalid' : ''"
                            class="db-field-control font-mono text-xs min-h-[96px]"
                            placeholder="Paste device token"
                        ></textarea>
                        <small class="db-field-alert" v-if="errors.fcm_token">{{ errors.fcm_token[0] }}</small>
                    </div>

                    <div>
                        <label class="db-field-title required">{{ $t("label.title") }}</label>
                        <input v-model="form.title" v-bind:class="errors.title ? 'invalid' : ''" type="text" class="db-field-control" />
                        <small class="db-field-alert" v-if="errors.title">{{ errors.title[0] }}</small>
                    </div>

                    <div>
                        <label class="db-field-title required">{{ $t("label.description") }}</label>
                        <textarea
                            v-model="form.description"
                            v-bind:class="errors.description ? 'invalid' : ''"
                            class="db-field-control min-h-[90px]"
                        ></textarea>
                        <small class="db-field-alert" v-if="errors.description">{{ errors.description[0] }}</small>
                    </div>

                    <div v-if="lastResult" class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-800">
                        <div class="font-medium mb-1">{{ lastResult.message }}</div>
                        <div class="text-xs opacity-80">
                            Tokens: {{ lastResult.tokens }}
                            · FCM accepted: {{ lastResult.accepted ?? lastResult.sent }}
                            · Failed: {{ lastResult.failed }}
                            <span v-if="lastResult.deactivated"> · Deactivated: {{ lastResult.deactivated }}</span>
                        </div>
                        <div class="text-xs opacity-70 mt-1">
                            Accepted ≠ tray shown. Confirm the system notification on the device.
                        </div>
                    </div>
                </div>

                <div class="modal-footer !border-[#EFF0F6]">
                    <div class="modal-btns">
                        <button type="button" class="modal-btn-outline" @click="close">{{ $t("button.close") }}</button>
                        <button type="submit" class="modal-btn-fill !bg-emerald-600 !border-emerald-600" :disabled="sending">
                            <i class="lab lab-line-notification-alert"></i>
                            <span>{{ sending ? "Sending…" : ($t("button.send_test_push") || "Send test") }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import axios from "axios";
import statusEnum from "../../../enums/modules/statusEnum";
import alertService from "../../../services/alertService";
import appService from "../../../services/appService";

export default {
    name: "PushNotificationTestModal",
    emits: ["loading"],
    data() {
        return {
            sending: false,
            errors: {},
            lastResult: null,
            selectedDeviceCount: 0,
            deviceCountLoading: false,
            deviceCountReq: 0,
            form: {
                target: "me",
                role_id: null,
                user_id: null,
                fcm_token: "",
                title: "Test push",
                description: "This is a manual test push from admin.",
            },
        };
    },
    computed: {
        roles() {
            return this.$store.getters["role/lists"] || [];
        },
        userOptions() {
            const list = this.$store.getters["user/lists"] || [];
            return list.map((u) => {
                const devices = Number(u.active_fcm_tokens_count || 0);
                const deviceHint = devices > 0 ? ` · ${devices} device${devices === 1 ? "" : "s"}` : " · 0 devices";
                return {
                    ...u,
                    label: `${u.name || "User"}${u.email ? " · " + u.email : ""}${deviceHint}`,
                };
            });
        },
    },
    watch: {
        "form.user_id"(userId) {
            if (this.form.target === "user") {
                this.loadUserDeviceCount(userId);
            }
        },
        "form.target"(target) {
            if (target !== "user") {
                this.selectedDeviceCount = 0;
            } else if (this.form.user_id) {
                this.loadUserDeviceCount(this.form.user_id);
            }
        },
    },
    methods: {
        open(defaults = {}) {
            this.errors = {};
            this.lastResult = null;
            this.selectedDeviceCount = 0;
            this.form = {
                target: defaults.target || "me",
                role_id: null,
                user_id: defaults.user_id || null,
                fcm_token: defaults.fcm_token || "",
                title: defaults.title || "Test push",
                description: defaults.description || "This is a manual test push from admin.",
            };
            this.$store.dispatch("role/lists", { order_column: "id", order_type: "asc" });
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
            });
            if (this.form.user_id) {
                this.loadUserDeviceCount(this.form.user_id);
            }
            appService.modalShow("#pushTestModal");
        },
        close() {
            appService.modalHide("#pushTestModal");
            this.sending = false;
            this.selectedDeviceCount = 0;
        },
        onRoleChange() {
            this.form.user_id = null;
            this.selectedDeviceCount = 0;
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
                role_id: this.form.role_id || undefined,
            });
        },
        onUserSelected(userId) {
            this.loadUserDeviceCount(userId);
        },
        async loadUserDeviceCount(userId) {
            if (!userId) {
                this.selectedDeviceCount = 0;
                this.deviceCountLoading = false;
                return;
            }
            const reqId = ++this.deviceCountReq;
            this.deviceCountLoading = true;
            try {
                const res = await axios.get(`admin/push-notification/user-devices/${userId}`);
                if (reqId !== this.deviceCountReq) return;
                this.selectedDeviceCount = Number(res.data?.total_devices || 0);
            } catch (e) {
                if (reqId !== this.deviceCountReq) return;
                const fromList = (this.$store.getters["user/lists"] || []).find((u) => Number(u.id) === Number(userId));
                this.selectedDeviceCount = Number(fromList?.active_fcm_tokens_count || 0);
            } finally {
                if (reqId === this.deviceCountReq) {
                    this.deviceCountLoading = false;
                }
            }
        },
        send() {
            if (this.form.target === "user" && !this.form.user_id) {
                this.errors = { user_id: ["Please select a user."] };
                return;
            }
            if (
                this.form.target === "user" &&
                this.selectedDeviceCount < 1 &&
                !this.deviceCountLoading
            ) {
                this.errors = { user_id: ["Selected user has no saved FCM devices."] };
                alertService.error("Selected user has 0 saved tokens / devices.");
                return;
            }

            const payload = {
                target: this.form.target,
                title: this.form.title,
                description: this.form.description,
            };
            if (this.form.target === "user") {
                payload.user_id = this.form.user_id;
            }
            if (this.form.target === "token") {
                payload.fcm_token = this.form.fcm_token;
            }

            this.sending = true;
            this.$emit("loading", true);
            this.errors = {};
            this.lastResult = null;

            this.$store
                .dispatch("pushNotification/test", payload)
                .then((res) => {
                    this.sending = false;
                    this.$emit("loading", false);
                    this.lastResult = res.data.data || res.data;
                    alertService.success(res.data.message || this.lastResult.message || "Test push sent");
                })
                .catch((err) => {
                    this.sending = false;
                    this.$emit("loading", false);
                    this.errors = err.response?.data?.errors || {};
                    alertService.error(err.response?.data?.message || "Failed to send test push");
                });
        },
    },
};
</script>

<style scoped>
.pn-target-card {
    @apply flex items-center gap-2 rounded-xl border border-[#EFF0F6] bg-white px-3 py-3 text-sm font-medium text-heading transition hover:border-emerald-300;
}
.pn-target-card i {
    @apply text-base text-emerald-600;
}
.pn-target-card.active {
    @apply border-emerald-500 bg-emerald-50 text-emerald-800;
}
</style>
