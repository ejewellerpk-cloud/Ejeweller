<template>
    <LoadingComponent :props="loading" />
    <div class="db-card">
        <div class="db-card-header">
            <h3 class="db-card-title">Facebook Pixel & CAPI Settings</h3>
        </div>
        <div class="db-card-body">
            <p class="text-sm text-slate-600 mb-4">
                Use <strong>one</strong> Pixel ID here for storefront tracking.
                Avoid pasting a second Meta Pixel snippet into Analytics HEAD/BODY/FOOTER
                or Events Manager / Ads Data Advisor may show duplicates or “no events”.
                Purchase is sent by the server (CAPI outbox); enable CAPI Status + token for reliable conversions.
            </p>
            <form @submit.prevent="save">
                <div class="row">
                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_facebook_pixel_id">
                            Facebook Pixel ID
                        </label>
                        <input v-model="form.site_facebook_pixel_id" type="text" id="site_facebook_pixel_id"
                            class="db-field-control" />
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_facebook_capi_token">
                            Facebook CAPI Token
                        </label>
                        <input v-model="form.site_facebook_capi_token" type="password" id="site_facebook_capi_token"
                            class="db-field-control" autocomplete="new-password"
                            :placeholder="capiTokenSet ? 'Saved — leave blank to keep' : 'Paste access token'" />
                        <small v-if="capiTokenSet" class="text-emerald-700">A CAPI token is saved on the server. Enter a new value only to replace it.</small>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="facebook_capi_status_enable">Facebook CAPI Status</label>
                        <div class="db-field-radio-group">
                            <div class="db-field-radio">
                                <div class="custom-radio">
                                    <input :value="enums.activityEnum.ENABLE" v-model="form.site_facebook_capi_status"
                                        id="facebook_capi_status_enable" type="radio" class="custom-radio-field" />
                                    <span class="custom-radio-span"></span>
                                </div>
                                <label for="facebook_capi_status_enable" class="db-field-label">
                                    {{ $t("label.enable") }}
                                </label>
                            </div>
                            <div class="db-field-radio">
                                <div class="custom-radio">
                                    <input :value="enums.activityEnum.DISABLE" v-model="form.site_facebook_capi_status"
                                        type="radio" id="facebook_capi_status_disable" class="custom-radio-field" />
                                    <span class="custom-radio-span"></span>
                                </div>
                                <label for="facebook_capi_status_disable" class="db-field-label">
                                    {{ $t("label.disable") }}
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_meta_ad_account_id">
                            Meta Ad Account ID (optional)
                        </label>
                        <input v-model="form.site_meta_ad_account_id" type="text" id="site_meta_ad_account_id"
                            class="db-field-control" placeholder="act_123456789" />
                        <small class="text-gray-500">For Custom Audience sync from Campaigns → Audiences</small>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_meta_page_id">
                            Meta Page ID
                        </label>
                        <input v-model="form.site_meta_page_id" type="text" id="site_meta_page_id"
                            class="db-field-control" placeholder="123456789012345" />
                        <small class="text-gray-500">Must be a Page your Marketing token can Advertise on. Error 1487202 = Page ads permission missing.</small>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button type="button" class="db-btn border text-sm" @click="loadMetaPages">
                                Load Pages from token
                            </button>
                        </div>
                        <ul v-if="metaPages.length" class="mt-2 space-y-1 text-sm">
                            <li
                                v-for="p in metaPages"
                                :key="p.id"
                                class="flex flex-wrap items-center gap-2 rounded border px-2 py-1"
                                :class="p.can_advertise ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50'"
                            >
                                <button type="button" class="text-primary underline" @click="selectMetaPage(p)">
                                    Use
                                </button>
                                <strong>{{ p.name }}</strong>
                                <code>{{ p.id }}</code>
                                <span>{{ p.can_advertise ? 'Can advertise' : 'No Advertise task' }}</span>
                            </li>
                        </ul>
                        <p v-if="metaPagesHint" class="mt-2 text-xs text-gray-600">{{ metaPagesHint }}</p>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_meta_catalog_id">
                            Meta Product Catalog ID
                        </label>
                        <input v-model="form.site_meta_catalog_id" type="text" id="site_meta_catalog_id"
                            class="db-field-control" placeholder="123456789012345" />
                        <small class="text-gray-500">Commerce Manager → Catalog → Settings. Required for automatic product sync.</small>
                    </div>

                    <div class="form-col-12 sm:form-col-6">
                        <label class="db-field-title" for="site_meta_marketing_token">
                            Meta Marketing API Token (optional)
                        </label>
                        <input v-model="form.site_meta_marketing_token" type="password" id="site_meta_marketing_token"
                            class="db-field-control" autocomplete="new-password"
                            :placeholder="marketingTokenSet ? 'Saved — leave blank to keep' : 'Paste Marketing API token'" />
                        <small class="text-gray-500">Needs ads_management + catalog_management. CSV export works without this.</small>
                        <small v-if="marketingTokenSet" class="block text-emerald-700">A Marketing token is saved on the server. Enter a new value only to replace it.</small>
                    </div>

                    <div class="form-col-12" v-if="metaStatusMessage">
                        <div class="rounded-lg border px-3 py-2 text-sm"
                            :class="metaStatusOk ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-700'">
                            {{ metaStatusMessage }}
                        </div>
                    </div>

                    <div class="form-col-12" v-if="metaTokenInfo">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-800 space-y-1">
                            <p class="font-semibold mb-1">Connected Meta token identity</p>
                            <p>User: {{ metaTokenInfo.name || '—' }}</p>
                            <p>User ID: {{ metaTokenInfo.id || '—' }}</p>
                            <p>Token source: {{ metaTokenSource || '—' }}</p>
                            <p>Granted: {{ (metaTokenInfo.permissions || []).join(', ') || 'none / unavailable' }}</p>
                            <p v-if="(metaTokenInfo.missing_recommended || []).length" class="text-amber-700">
                                Missing for ads: {{ metaTokenInfo.missing_recommended.join(', ') }}
                            </p>
                            <p class="text-slate-500 text-xs mt-1">
                                Compare User ID with Business Settings → System users
                                (Conversions API System User = 61596780191305, Zubair Majid = 61596923225161).
                            </p>
                        </div>
                    </div>

                    <div class="form-col-12 flex flex-wrap items-center gap-3">
                        <button type="submit" class="text-white db-btn bg-primary">
                            <i class="lab lab-fill-save"></i>
                            <span>{{ $t("button.save") }}</span>
                        </button>
                        <button type="button" class="db-btn border" @click="testMetaConnection">
                            Test Meta connection
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import axios from "axios";
import activityEnum from "../../../../enums/modules/activityEnum";
import LoadingComponent from "../../components/LoadingComponent";
import alertService from "../../../../services/alertService";

export default {
    name: "FacebookCapiComponent",
    components: { LoadingComponent },
    data() {
        return {
            loading: {
                isActive: false
            },
            form: {
                site_date_format: null,
                site_time_format: null,
                site_default_timezone: null,
                site_default_currency: null,
                site_default_ai_agent: null,
                site_default_currency_symbol: null,
                site_default_language: null,
                site_language_switch: null,
                site_app_debug: null,
                site_currency_position: null,
                site_email_verification: null,
                site_phone_verification: null,
                site_digit_after_decimal_point: null,
                site_cash_on_delivery: null,
                site_android_app_link: null,
                site_ios_app_link: null,
                site_copyright: null,
                site_online_payment_gateway: null,
                site_default_sms_gateway: null,
                site_is_return_product_price_add_to_credit: null,
                site_whatsapp_status: null,
                site_facebook_pixel_id: null,
                site_facebook_capi_token: null,
                site_facebook_capi_status: null,
                site_meta_ad_account_id: null,
                site_meta_page_id: null,
                site_meta_catalog_id: null,
                site_meta_marketing_token: null,
                site_guest_checkout: null,
            },
            enums: {
                activityEnum: activityEnum,
            },
            metaStatusOk: false,
            metaStatusMessage: "",
            metaTokenInfo: null,
            metaTokenSource: "",
            metaPages: [],
            metaPagesHint: "",
            capiTokenSet: false,
            marketingTokenSet: false,
        }
    },
    mounted() {
        this.list();
    },
    methods: {
        list: function () {
            this.loading.isActive = true;
            this.$store.dispatch('site/lists').then(res => {
                const d = res.data.data;
                this.capiTokenSet = !!d.site_facebook_capi_token_set;
                this.marketingTokenSet = !!d.site_meta_marketing_token_set;
                this.form = {
                    site_date_format: d.site_date_format,
                    site_time_format: d.site_time_format,
                    site_default_timezone: d.site_default_timezone,
                    site_default_currency: d.site_default_currency ? Number(d.site_default_currency) : null,
                    site_default_ai_agent: d.site_default_ai_agent === 0 || !d.site_default_ai_agent ? null : Number(d.site_default_ai_agent),
                    site_default_currency_symbol: d.site_default_currency_symbol,
                    site_default_language: d.site_default_language ? Number(d.site_default_language) : null,
                    site_language_switch: d.site_language_switch,
                    site_app_debug: d.site_app_debug,
                    site_currency_position: d.site_currency_position,
                    site_email_verification: d.site_email_verification,
                    site_phone_verification: d.site_phone_verification,
                    site_digit_after_decimal_point: d.site_digit_after_decimal_point,
                    site_cash_on_delivery: d.site_cash_on_delivery,
                    site_android_app_link: d.site_android_app_link,
                    site_ios_app_link: d.site_ios_app_link,
                    site_copyright: d.site_copyright,
                    site_online_payment_gateway: d.site_online_payment_gateway,
                    site_default_sms_gateway: d.site_default_sms_gateway === 0 || !d.site_default_sms_gateway ? null : Number(d.site_default_sms_gateway),
                    site_is_return_product_price_add_to_credit: d.site_is_return_product_price_add_to_credit,
                    site_whatsapp_status: d.site_whatsapp_status,
                    site_facebook_pixel_id: d.site_facebook_pixel_id,
                    site_facebook_capi_token: '',
                    site_facebook_capi_status: d.site_facebook_capi_status !== null ? Number(d.site_facebook_capi_status) : null,
                    site_meta_ad_account_id: d.site_meta_ad_account_id,
                    site_meta_page_id: d.site_meta_page_id,
                    site_meta_catalog_id: d.site_meta_catalog_id,
                    site_meta_marketing_token: '',
                    site_guest_checkout: d.site_guest_checkout,
                }
                this.loading.isActive = false;
            }).catch((err) => {
                this.loading.isActive = false;
            });
        },
        save: function () {
            try {
                this.loading.isActive = true;
                this.$store.dispatch("site/save", this.form).then((res) => {
                    this.loading.isActive = false;
                    alertService.successFlip(1, "Facebook CAPI Settings");
                    this.list();
                    this.$store.dispatch('frontendSetting/lists').then().catch();
                }).catch((err) => {
                    this.loading.isActive = false;
                    alertService.error(err.response?.data?.message || "An error occurred");
                });
            } catch (err) {
                this.loading.isActive = false;
                alertService.error(err);
            }
        },
        async testMetaConnection() {
            try {
                this.loading.isActive = true;
                const res = await axios.get("admin/campaigns/meta/status");
                const data = res.data?.data || {};
                this.metaStatusOk = !!data.ok;
                this.metaTokenInfo = data.token || null;
                this.metaTokenSource = data.token_source || '';
                const who = data.token?.name
                    ? `${data.token.name} (${data.token.id || 'no-id'})`
                    : (data.token?.id || '');
                const scopes = (data.token?.permissions || []).join(', ') || 'n/a';
                this.metaStatusMessage = data.ok
                    ? `Connected: ${data.name || data.ad_account_id} (${data.currency || 'n/a'}) · Token: ${who || 'unknown'} · Scopes: ${scopes}`
                    : (data.message || res.data?.message || "Connection failed");
                if (data.ok) {
                    alertService.success(this.metaStatusMessage);
                } else {
                    alertService.error(this.metaStatusMessage);
                }
            } catch (err) {
                this.metaStatusOk = false;
                this.metaTokenInfo = err.response?.data?.data?.token || null;
                this.metaTokenSource = err.response?.data?.data?.token_source || '';
                this.metaStatusMessage = err.response?.data?.data?.message
                    || err.response?.data?.message
                    || err.message
                    || "Connection failed";
                alertService.error(this.metaStatusMessage);
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadMetaPages() {
            try {
                this.loading.isActive = true;
                const res = await axios.get("admin/campaigns/meta/pages");
                const data = res.data?.data || {};
                this.metaPages = data.pages || [];
                this.metaPagesHint = data.hint || data.message || "";
                if (data.ok) {
                    alertService.success(data.message || "Pages loaded");
                } else {
                    alertService.error(data.message || "Could not load Pages");
                }
            } catch (err) {
                this.metaPages = [];
                this.metaPagesHint = err.response?.data?.data?.hint
                    || err.response?.data?.data?.message
                    || err.response?.data?.message
                    || err.message;
                alertService.error(this.metaPagesHint);
            } finally {
                this.loading.isActive = false;
            }
        },
        selectMetaPage(page) {
            if (!page?.id) return;
            this.form.site_meta_page_id = page.id;
            alertService.success(`Selected Page: ${page.name} (${page.id}). Save settings, then Push Ads again.`);
        },
    }
}
</script>
