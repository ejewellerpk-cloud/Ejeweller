<template>
    <div id="pushSendModal" class="modal" @click.self="close">
        <div class="modal-dialog !max-w-2xl overflow-hidden">
            <div class="modal-header !border-0 !pb-0 items-start">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <i class="lab lab-line-notification text-xl"></i>
                    </span>
                    <div>
                        <h3 class="modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading">
                            {{ $t("button.send_push_notification") || "Send notification" }}
                        </h3>
                        <p class="mt-1 text-sm text-[#6E7191]">
                            Choose an audience, write the message, and deliver instantly.
                        </p>
                    </div>
                </div>
                <button type="button" class="modal-close" @click="close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="save">
                <div class="modal-body space-y-5">
                    <div>
                        <label class="db-field-title after:hidden">Audience</label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <button
                                type="button"
                                class="pn-audience-card"
                                :class="{ active: audienceMode === 'all' }"
                                @click="setAudience('all')"
                            >
                                <i class="lab lab-line-users"></i>
                                <span>Everyone</span>
                                <small>All active devices</small>
                            </button>
                            <button
                                type="button"
                                class="pn-audience-card"
                                :class="{ active: audienceMode === 'role' }"
                                @click="setAudience('role')"
                            >
                                <i class="lab lab-line-administrator"></i>
                                <span>By role</span>
                                <small>Customers, staff…</small>
                            </button>
                            <button
                                type="button"
                                class="pn-audience-card"
                                :class="{ active: audienceMode === 'user' }"
                                @click="setAudience('user')"
                            >
                                <i class="lab lab-line-user"></i>
                                <span>One user</span>
                                <small>Specific account</small>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" v-if="audienceMode !== 'all'">
                        <div v-if="audienceMode === 'role' || audienceMode === 'user'">
                            <label for="send_role_id" class="db-field-title">{{ $t("label.role") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                id="send_role_id"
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
                            <small class="db-field-alert" v-if="errors.role_id">{{ errors.role_id[0] }}</small>
                        </div>
                        <div v-if="audienceMode === 'user'">
                            <label for="send_user_id" class="db-field-title required">{{ $t("label.user") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                id="send_user_id"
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
                            <div v-if="form.user_id" class="mt-2 rounded-lg border border-[#EFF0F6] bg-[#F7F7FC] px-3 py-2 text-xs text-[#4E4B66]">
                                <span v-if="deviceCountLoading">Checking saved devices…</span>
                                <span v-else-if="selectedDeviceCount === 0" class="text-amber-700 font-medium">
                                    0 saved tokens · no devices registered for this user
                                </span>
                                <span v-else class="text-emerald-700 font-medium">
                                    {{ selectedDeviceCount }} saved token{{ selectedDeviceCount === 1 ? '' : 's' }}
                                    · {{ selectedDeviceCount }} device{{ selectedDeviceCount === 1 ? '' : 's' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="send_title" class="db-field-title required">{{ $t("label.title") }}</label>
                        <input
                            id="send_title"
                            v-model="form.title"
                            v-bind:class="errors.title ? 'invalid' : ''"
                            type="text"
                            class="db-field-control"
                            maxlength="255"
                            placeholder="Short, clear headline"
                        />
                        <small class="db-field-alert" v-if="errors.title">{{ errors.title[0] }}</small>
                    </div>

                    <div>
                        <label for="send_description" class="db-field-title required">{{ $t("label.description") }}</label>
                        <textarea
                            id="send_description"
                            v-model="form.description"
                            v-bind:class="errors.description ? 'invalid' : ''"
                            class="db-field-control min-h-[110px]"
                            placeholder="Message body shown on the device"
                        ></textarea>
                        <small class="db-field-alert" v-if="errors.description">{{ errors.description[0] }}</small>
                    </div>

                    <div>
                        <label class="db-field-title after:hidden">{{ $t("label.image") }}</label>
                        <div class="rounded-xl border border-dashed border-[#D9DBE9] bg-[#F7F7FC] p-4">
                            <div class="flex flex-wrap items-center gap-3">
                                <div
                                    v-if="previewUrl"
                                    class="h-16 w-16 overflow-hidden rounded-lg border border-[#EFF0F6] bg-white"
                                >
                                    <img :src="previewUrl" alt="preview" class="h-full w-full object-cover" />
                                </div>
                                <div class="flex-1 min-w-[180px]">
                                    <input
                                        ref="imageProperty"
                                        type="file"
                                        accept="image/png, image/jpeg, image/jpg, image/webp"
                                        class="db-field-control"
                                        @change="changeImage"
                                    />
                                    <div class="mt-2">
                                        <ImageUploadSourceButtons
                                            @selected="handleMediaSelected"
                                            @loading="$emit('loading', $event)"
                                        />
                                    </div>
                                </div>
                                <button
                                    v-if="image || previewUrl"
                                    type="button"
                                    class="modal-btn-outline"
                                    @click="clearImage"
                                >
                                    Remove
                                </button>
                            </div>
                            <small class="db-field-alert" v-if="errors.image">{{ errors.image[0] }}</small>
                        </div>
                    </div>
                </div>

                <div class="modal-footer !border-[#EFF0F6] flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-[#6E7191]">Saved to history and delivered via FCM.</p>
                    <div class="modal-btns !mt-0">
                        <button type="button" class="modal-btn-outline" @click="close">
                            {{ $t("button.close") }}
                        </button>
                        <button type="submit" class="modal-btn-fill" :disabled="saving">
                            <i class="lab lab-line-notification"></i>
                            <span>{{ saving ? "Sending…" : ($t("button.send_now") || "Send now") }}</span>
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
import ImageUploadSourceButtons from "../media/ImageUploadSourceButtons";
import { assetToFile } from "../../../services/imageUploadService";

export default {
    name: "PushNotificationSendModal",
    components: { ImageUploadSourceButtons },
    emits: ["loading", "sent"],
    props: {
        search: {
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            saving: false,
            audienceMode: "all",
            form: {
                title: "",
                description: "",
                role_id: null,
                user_id: null,
            },
            image: null,
            previewUrl: null,
            errors: {},
            selectedDeviceCount: 0,
            deviceCountLoading: false,
            deviceCountReq: 0,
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
            this.loadUserDeviceCount(userId);
        },
    },
    methods: {
        open() {
            this.resetForm(false);
            this.$store.dispatch("role/lists", { order_column: "id", order_type: "asc" });
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
            });
            appService.modalShow("#pushSendModal");
        },
        close() {
            appService.modalHide("#pushSendModal");
            this.resetForm(true);
        },
        setAudience(mode) {
            this.audienceMode = mode;
            if (mode === "all") {
                this.form.role_id = null;
                this.form.user_id = null;
                this.selectedDeviceCount = 0;
            }
            if (mode === "role") {
                this.form.user_id = null;
                this.selectedDeviceCount = 0;
            }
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
        changeImage(e) {
            const file = e.target.files?.[0];
            if (!file) {
                return;
            }
            this.image = file;
            this.previewUrl = URL.createObjectURL(file);
        },
        async handleMediaSelected(asset) {
            const items = Array.isArray(asset) ? asset : [asset];
            if (!items.length) {
                return;
            }
            try {
                this.$emit("loading", true);
                this.image = await assetToFile(items[0]);
                this.previewUrl = items[0].url || this.previewUrl;
            } catch (e) {
                alertService.error("Failed to load image");
            } finally {
                this.$emit("loading", false);
            }
        },
        clearImage() {
            this.image = null;
            this.previewUrl = null;
            if (this.$refs.imageProperty) {
                this.$refs.imageProperty.value = null;
            }
        },
        resetForm(full = true) {
            this.errors = {};
            this.saving = false;
            this.selectedDeviceCount = 0;
            this.deviceCountLoading = false;
            if (!full) {
                return;
            }
            this.audienceMode = "all";
            this.form = { title: "", description: "", role_id: null, user_id: null };
            this.clearImage();
        },
        save() {
            if (this.audienceMode === "user" && !this.form.user_id) {
                this.errors = { user_id: ["Please select a user."] };
                return;
            }
            if (this.audienceMode === "user" && this.selectedDeviceCount < 1 && !this.deviceCountLoading) {
                this.errors = { user_id: ["Selected user has no saved FCM devices."] };
                alertService.error("Selected user has 0 saved tokens / devices.");
                return;
            }

            const fd = new FormData();
            fd.append("title", this.form.title || "");
            fd.append("description", this.form.description || "");
            fd.append("role_id", this.audienceMode === "all" ? 0 : this.form.role_id || 0);
            fd.append("user_id", this.audienceMode === "user" ? this.form.user_id || 0 : 0);
            if (this.image) {
                fd.append("image", this.image);
            }

            this.saving = true;
            this.$emit("loading", true);
            this.$store
                .dispatch("pushNotification/save", {
                    form: fd,
                    search: this.search,
                })
                .then((res) => {
                    this.saving = false;
                    this.$emit("loading", false);
                    const msg = res?.data?.message;
                    if (msg) {
                        alertService.success(msg);
                    } else {
                        alertService.successFlip(0, this.$t("label.push_notification"));
                    }
                    this.close();
                    this.$emit("sent");
                })
                .catch((err) => {
                    this.saving = false;
                    this.$emit("loading", false);
                    this.errors = err.response?.data?.errors || {};
                    if (err.response?.data?.message) {
                        alertService.error(err.response.data.message);
                    }
                });
        },
    },
};
</script>

<style scoped>
.pn-audience-card {
    @apply flex flex-col items-start gap-1 rounded-xl border border-[#EFF0F6] bg-white px-3.5 py-3 text-left transition hover:border-primary/40 hover:bg-primary/[0.03];
}
.pn-audience-card i {
    @apply text-lg text-primary mb-0.5;
}
.pn-audience-card span {
    @apply text-sm font-semibold text-heading;
}
.pn-audience-card small {
    @apply text-[11px] text-[#6E7191];
}
.pn-audience-card.active {
    @apply border-primary bg-primary/[0.06] ring-1 ring-primary/20;
}
</style>
