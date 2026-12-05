<template>
    <div id="orderAddressEditModal" class="modal" @click.self="close">
        <div class="modal-dialog !max-w-xl overflow-hidden">
            <div class="modal-header !border-0 !pb-0 items-start">
                <div>
                    <h3 class="modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading">
                        Edit shipping address
                    </h3>
                    <p class="mt-1 text-sm text-[#6E7191]">
                        City is required for PostEx airway bill. After saving, cancel &amp; rebook PostEx if already booked.
                    </p>
                </div>
                <button type="button" class="modal-close" @click="close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="save">
                <div class="modal-body space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="db-field-title required">{{ $t("label.full_name") }}</label>
                            <input v-model="form.full_name" type="text" class="db-field-control" :class="errors.full_name ? 'invalid' : ''" />
                            <small class="db-field-alert" v-if="errors.full_name">{{ errors.full_name[0] }}</small>
                        </div>
                        <div>
                            <label class="db-field-title required">{{ $t("label.phone") }}</label>
                            <input
                                v-model="form.phone"
                                type="text"
                                class="db-field-control"
                                :class="errors.phone ? 'invalid' : ''"
                                dir="ltr"
                                inputmode="numeric"
                                maxlength="10"
                                placeholder="3XXXXXXXXX"
                                @keypress="phoneNumber($event)"
                                @input="onPhoneInput"
                            />
                            <small class="db-field-alert" v-if="errors.phone">{{ errors.phone[0] }}</small>
                        </div>
                        <div>
                            <label class="db-field-title">{{ $t("label.email") }}</label>
                            <input v-model="form.email" type="email" class="db-field-control" :class="errors.email ? 'invalid' : ''" />
                            <small class="db-field-alert" v-if="errors.email">{{ errors.email[0] }}</small>
                        </div>
                        <div>
                            <label class="db-field-title">Country code</label>
                            <input v-model="form.country_code" type="text" class="db-field-control" placeholder="+92" dir="ltr" />
                        </div>
                    </div>

                    <div>
                        <label class="db-field-title required">{{ $t("label.address") }}</label>
                        <textarea v-model="form.address" rows="2" class="db-field-control" :class="errors.address ? 'invalid' : ''"></textarea>
                        <small class="db-field-alert" v-if="errors.address">{{ errors.address[0] }}</small>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="db-field-title required">{{ $t("label.city") }}</label>
                            <input v-model="form.city" type="text" class="db-field-control" :class="errors.city ? 'invalid' : ''" placeholder="e.g. Karachi" />
                            <small class="db-field-alert" v-if="errors.city">{{ errors.city[0] }}</small>
                        </div>
                        <div>
                            <label class="db-field-title">{{ $t("label.state") }}</label>
                            <input v-model="form.state" type="text" class="db-field-control" />
                        </div>
                        <div>
                            <label class="db-field-title">{{ $t("label.country") }}</label>
                            <input v-model="form.country" type="text" class="db-field-control" />
                        </div>
                        <div>
                            <label class="db-field-title">{{ $t("label.zip_code") }}</label>
                            <input v-model="form.zip_code" type="text" class="db-field-control" />
                        </div>
                    </div>

                    <label class="flex items-start gap-2 text-sm text-[#4E4B66] cursor-pointer">
                        <input v-model="form.sync_billing" type="checkbox" class="mt-1" />
                        <span>Also update billing address to match</span>
                    </label>
                </div>

                <div class="modal-footer !border-[#EFF0F6]">
                    <div class="modal-btns">
                        <button type="button" class="modal-btn-outline" @click="close">{{ $t("button.close") }}</button>
                        <button type="submit" class="modal-btn-fill" :disabled="saving">
                            {{ saving ? "Saving…" : ($t("button.save") || "Save") }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import addressTypeEnum from "../../../enums/modules/addressTypeEnum";
import alertService from "../../../services/alertService";
import appService from "../../../services/appService";

export default {
    name: "OnlineOrderAddressEditModal",
    emits: ["loading", "saved"],
    data() {
        return {
            saving: false,
            orderId: null,
            errors: {},
            form: {
                address_type: addressTypeEnum.SHIPPING,
                full_name: "",
                email: "",
                country_code: "",
                phone: "",
                address: "",
                city: "",
                state: "",
                country: "",
                zip_code: "",
                sync_billing: true,
            },
        };
    },
    methods: {
        open(orderId, address = {}) {
            this.orderId = orderId;
            this.errors = {};
            const dial = address.country_code || "+92";
            this.form = {
                address_type: addressTypeEnum.SHIPPING,
                full_name: address.full_name || "",
                email: address.email || "",
                country_code: dial,
                phone: appService.sanitizeNationalPhone(address.phone || "", dial),
                address: address.address || "",
                city: address.city || "",
                state: address.state || "",
                country: address.country || "",
                zip_code: address.zip_code || "",
                sync_billing: true,
            };
            appService.modalShow("#orderAddressEditModal");
        },
        phoneNumber(e) {
            return appService.phoneNumber(e);
        },
        onPhoneInput(e) {
            this.form.phone = appService.sanitizeNationalPhone(
                e?.target?.value ?? this.form.phone,
                this.form.country_code || "+92"
            );
        },
        close() {
            appService.modalHide("#orderAddressEditModal");
            this.saving = false;
        },
        save() {
            this.form.phone = appService.sanitizeNationalPhone(
                this.form.phone,
                this.form.country_code || "+92"
            );
            if (!this.orderId) {
                return;
            }
            if (!String(this.form.city || "").trim()) {
                this.errors = { city: ["City is required."] };
                alertService.error("City is required for airway bill / PostEx.");
                return;
            }

            this.saving = true;
            this.$emit("loading", true);
            this.$store
                .dispatch("onlineOrder/updateAddress", {
                    id: this.orderId,
                    form: this.form,
                })
                .then(() => {
                    this.saving = false;
                    this.$emit("loading", false);
                    alertService.success("Address updated.");
                    this.close();
                    this.$emit("saved");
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
