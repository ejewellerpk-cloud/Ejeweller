import axios from "axios";
import appService from "../../../services/appService";
import { coalesceInflight, inflateRequestKey } from "../../utils/coalesceInflight";

export const frontendSetting = {
    namespaced: true,
    state: {
        lists: [],
    },
    getters: {
        lists: function (state) {
            return state.lists;
        }
    },
    actions: {
        lists: function (context, payload) {
            // Shell + navbar both request settings — reuse full in-memory result only.
            // Partial __SETTING_BOOT__ (top-bar keys) must NOT skip the XHR (logo/currency/etc).
            const lists = context.state.lists;
            // Require non-boot full payload (boot may include theme_logo early).
            const isFullSettings =
                lists &&
                typeof lists === "object" &&
                !Array.isArray(lists) &&
                !lists._bootPartial &&
                lists.site_default_checkout_country !== undefined;
            if (!payload && isFullSettings) {
                return Promise.resolve({ data: { data: lists } });
            }

            return coalesceInflight(inflateRequestKey('frontendSetting/lists', payload || null), () =>
                new Promise((resolve, reject) => {
                    let url = "frontend/setting";
                    if (payload) {
                        url = url + appService.requestHandler(payload);
                    }
                    axios.get(url).then((res) => {
                        const data = res.data.data || {};
                        // Drop boot-only marker once full payload arrives.
                        if (data && typeof data === "object" && data._bootPartial) {
                            delete data._bootPartial;
                        }
                        context.commit("lists", data);
                        resolve(res);
                    }).catch((err) => {
                        reject(err);
                    });
                })
            );
        }
    },
    mutations: {
        lists: function (state, payload) {
            state.lists = payload;
        }
    },
};
