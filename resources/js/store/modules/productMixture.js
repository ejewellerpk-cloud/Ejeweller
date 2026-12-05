import axios from "axios";
import appService from "../../services/appService";

export const productMixture = {
    namespaced: true,
    state: {
        lists: [],
        page: {},
        pagination: [],
        show: {},
        temp: {
            temp_id: null,
            isEditing: false,
        },
    },
    getters: {
        lists: (state) => state.lists,
        pagination: (state) => state.pagination,
        page: (state) => state.page,
        show: (state) => state.show,
        temp: (state) => state.temp,
    },
    actions: {
        lists(context, payload) {
            return new Promise((resolve, reject) => {
                let url = "admin/product-mixture";
                if (payload) {
                    url = url + appService.requestHandler(payload);
                }
                axios
                    .get(url)
                    .then((res) => {
                        context.commit("lists", res.data.data);
                        context.commit("page", res.data.meta);
                        context.commit("pagination", res.data);
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        save(context, payload) {
            return new Promise((resolve, reject) => {
                let url = "/admin/product-mixture";
                if (context.state.temp.isEditing) {
                    url = `/admin/product-mixture/${context.state.temp.temp_id}`;
                }
                axios
                    .post(url, payload.form)
                    .then((res) => {
                        context.dispatch("lists", payload.search).catch(() => {});
                        context.commit("reset");
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        edit(context, payload) {
            context.commit("temp", payload);
        },
        show(context, payload) {
            return new Promise((resolve, reject) => {
                axios
                    .get(`admin/product-mixture/show/${payload}`)
                    .then((res) => {
                        context.commit("show", res.data.data);
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        destroy(context, payload) {
            return new Promise((resolve, reject) => {
                axios
                    .delete(`admin/product-mixture/${payload.id}`)
                    .then((res) => {
                        context.dispatch("lists", payload.search).catch(() => {});
                        resolve(res);
                    })
                    .catch(reject);
            });
        },
        reset(context) {
            context.commit("reset");
        },
    },
    mutations: {
        lists(state, payload) {
            state.lists = payload;
        },
        pagination(state, payload) {
            state.pagination = payload;
        },
        page(state, payload) {
            state.page = payload;
        },
        show(state, payload) {
            state.show = payload;
        },
        temp(state, payload) {
            state.temp.temp_id = payload;
            state.temp.isEditing = true;
        },
        reset(state) {
            state.temp.temp_id = null;
            state.temp.isEditing = false;
        },
    },
};

export const frontendProductMixture = {
    namespaced: true,
    state: {
        lists: [],
    },
    getters: {
        lists: (state) => state.lists,
    },
    actions: {
        lists(context) {
            return new Promise((resolve, reject) => {
                axios
                    .get("frontend/product-mixture")
                    .then((res) => {
                        context.commit("lists", res.data.data || []);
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
    },
};
