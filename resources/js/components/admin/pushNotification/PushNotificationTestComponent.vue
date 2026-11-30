<template>
    <LoadingComponent :props="loading" />

    <button
        type="button"
        class="db-card-filter-btn"
        @click="open"
    >
        <i class="lab lab-line-notification lab-font-size-16"></i>
        <span>{{ $t("button.send_test_push") || "Test Push" }}</span>
    </button>

    <div
        id="test-push-sidebar"
        @click.self="reset"
        class="fixed inset-0 z-50 bg-black/50 duration-500 transition-all invisible opacity-0"
    >
        <div class="w-full max-w-xl h-screen overflow-x-hidden thin-scrolling bg-white ms-auto ltr:translate-x-full rtl:-translate-x-full">
            <div class="drawer-header">
                <h3 class="drawer-title">{{ $t("button.send_test_push") || "Test Push" }}</h3>
                <button @click="reset" class="fa-solid fa-xmark close-btn" type="button"></button>
            </div>
            <div class="drawer-body">
                <form @submit.prevent="send">
                    <div class="row">
                        <div class="col-12">
                            <label class="db-field-title required">Target</label>
                            <div class="db-field-radio-group flex flex-wrap gap-4">
                                <label class="db-field-radio flex items-center gap-2 cursor-pointer">
                                    <input v-model="form.target" type="radio" value="me" class="custom-radio-field" />
                                    <span>Me (this admin)</span>
                                </label>
                                <label class="db-field-radio flex items-center gap-2 cursor-pointer">
                                    <input v-model="form.target" type="radio" value="user" class="custom-radio-field" />
                                    <span>Specific user</span>
                                </label>
                                <label class="db-field-radio flex items-center gap-2 cursor-pointer">
                                    <input v-model="form.target" type="radio" value="token" class="custom-radio-field" />
                                    <span>Raw FCM token</span>
                                </label>
                            </div>
                        </div>

                        <div class="col-12" v-if="form.target === 'user'">
                            <label for="test_role_id" class="db-field-title">{{ $t("label.role") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                id="test_role_id"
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

                        <div class="col-12" v-if="form.target === 'user'">
                            <label for="test_user_id" class="db-field-title required">{{ $t("label.user") }}</label>
                            <vue-select
                                class="db-field-control f-b-custom-select"
                                id="test_user_id"
                                v-bind:class="errors.user_id ? 'invalid' : ''"
                                v-model="form.user_id"
                                :options="users"
                                label-by="label"
                                value-by="id"
                                :closeOnSelect="true"
                                :searchable="true"
                                :clearOnClose="true"
                                placeholder="--"
                                search-placeholder="--"
                            />
                            <small class="db-field-alert" v-if="errors.user_id">{{ errors.user_id[0] }}</small>
                        </div>

                        <div class="col-12" v-if="form.target === 'token'">
                            <label for="fcm_token" class="db-field-title required">FCM Token</label>
                            <textarea
                                id="fcm_token"
                                v-model="form.fcm_token"
                                v-bind:class="errors.fcm_token ? 'invalid' : ''"
                                class="db-field-control font-mono text-xs"
                                rows="4"
                                placeholder="Paste device FCM token"
                            ></textarea>
                            <small class="db-field-alert" v-if="errors.fcm_token">{{ errors.fcm_token[0] }}</small>
                        </div>

                        <div class="col-12">
                            <label for="test_title" class="db-field-title required">{{ $t("label.title") }}</label>
                            <input
                                id="test_title"
                                v-model="form.title"
                                v-bind:class="errors.title ? 'invalid' : ''"
                                type="text"
                                class="db-field-control"
                            />
                            <small class="db-field-alert" v-if="errors.title">{{ errors.title[0] }}</small>
                        </div>

                        <div class="col-12">
                            <label for="test_description" class="db-field-title required">{{ $t("label.description") }}</label>
                            <textarea
                                id="test_description"
                                v-model="form.description"
                                v-bind:class="errors.description ? 'invalid' : ''"
                                class="db-field-control"
                                rows="3"
                            ></textarea>
                            <small class="db-field-alert" v-if="errors.description">{{ errors.description[0] }}</small>
                        </div>

                        <div class="col-12" v-if="lastResult">
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                                {{ lastResult.message }}
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="flex flex-wrap gap-3 mt-4">
                                <button type="submit" class="db-btn py-2 text-white bg-primary">
                                    <i class="lab lab-line-notification"></i>
                                    <span>{{ $t("button.send_test_push") || "Send Test Push" }}</span>
                                </button>
                                <button type="button" class="modal-btn-outline modal-close" @click="reset">
                                    <i class="lab lab-fill-close-circle"></i>
                                    <span>{{ $t("button.close") }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script>
import LoadingComponent from "../components/LoadingComponent";
import statusEnum from "../../../enums/modules/statusEnum";
import alertService from "../../../services/alertService";
import { useCanvas } from "../../../composables/canvas";

export default {
    name: "PushNotificationTestComponent",
    components: {
        LoadingComponent,
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
            form: {
                target: "me",
                role_id: null,
                user_id: null,
                fcm_token: "",
                title: "Test push",
                description: "This is a manual test push from admin.",
            },
            errors: {},
            lastResult: null,
        };
    },
    computed: {
        roles: function () {
            return this.$store.getters["role/lists"];
        },
        users: function () {
            const list = this.$store.getters["user/lists"] || [];
            return list.map((u) => ({
                ...u,
                label: `${u.name || "User"}${u.email ? " (" + u.email + ")" : ""}${u.phone ? " · " + u.phone : ""}`,
            }));
        },
    },
    mounted() {
        this.$store.dispatch("role/lists", {
            order_column: "id",
            order_type: "asc",
        });
        this.$store.dispatch("user/lists", {
            order_column: "id",
            order_type: "asc",
            status: statusEnum.ACTIVE,
        });
    },
    methods: {
        open: function () {
            this.lastResult = null;
            this.errors = {};
            useCanvas().openCanvas("test-push-sidebar");
        },
        reset: function () {
            useCanvas().closeCanvas("test-push-sidebar");
            this.errors = {};
        },
        onRoleChange: function () {
            this.form.user_id = null;
            this.$store.dispatch("user/lists", {
                order_column: "id",
                order_type: "asc",
                status: statusEnum.ACTIVE,
                role_id: this.form.role_id || undefined,
            });
        },
        send: function () {
            this.loading.isActive = true;
            this.errors = {};
            this.lastResult = null;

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

            this.$store
                .dispatch("pushNotification/test", payload)
                .then((res) => {
                    this.loading.isActive = false;
                    this.lastResult = res.data.data || res.data;
                    alertService.success(res.data.message || this.lastResult.message || "Test push sent");
                })
                .catch((err) => {
                    this.loading.isActive = false;
                    this.errors = err.response?.data?.errors || {};
                    alertService.error(err.response?.data?.message || "Failed to send test push");
                });
        },
    },
};
</script>
