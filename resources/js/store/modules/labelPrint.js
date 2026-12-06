import axios from "axios";
import { clearLabelPrintCache } from "../../services/labelPrintSettings";

export const labelPrint = {
    namespaced: true,
    state: {
        lists: {},
        resolved: null,
    },
    getters: {
        lists: (state) => state.lists,
        resolved: (state) => state.resolved,
    },
    actions: {
        lists(context) {
            return new Promise((resolve, reject) => {
                axios
                    .get("admin/setting/label-print")
                    .then((res) => {
                        context.commit("lists", res.data.data || {});
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        resolved(context, force = false) {
            return new Promise((resolve, reject) => {
                axios
                    .get("admin/setting/label-print/resolved")
                    .then((res) => {
                        context.commit("resolved", res.data.data || {});
                        if (force) clearLabelPrintCache();
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        save(context, payload) {
            return new Promise((resolve, reject) => {
                axios
                    .put("admin/setting/label-print", payload)
                    .then((res) => {
                        context.commit("lists", res.data.data || {});
                        clearLabelPrintCache();
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
    },
    mutations: {
        lists(state, payload) {
            state.lists = payload;
        },
        resolved(state, payload) {
            state.resolved = payload;
        },
    },
};
