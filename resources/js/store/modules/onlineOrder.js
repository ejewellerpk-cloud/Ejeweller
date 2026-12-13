import axios from 'axios'
import appService from "../../services/appService";


export const onlineOrder = {
    namespaced: true,
    state: {
        lists: [],
        page: {},
        pagination: [],
        show: {},
        orderProducts: {},
        orderUser: {},
        orderAddress: {},
        outletAddress: {},
        pendingCount: 0,
        pendingOldestMinutes: null,
        pendingRecent: [],
        pendingFetchedAt: null,
        temp: {
            temp_id: null,
            isEditing: false,
        },
    },
    getters: {
        lists: function (state) {
            return state.lists;
        },
        pagination: function (state) {
            return state.pagination
        },
        page: function(state) {
            return state.page;
        },
        show: function (state) {
            return state.show;
        },
        orderProducts: function (state) {
            return state.orderProducts;
        },
        orderUser: function (state) {
            return state.orderUser;
        },
        orderAddress: function (state) {
            return state.orderAddress;
        },
        outletAddress: function (state) {
            return state.outletAddress;
        },
        pendingCount: function (state) {
            return state.pendingCount;
        },
        pendingOldestMinutes: function (state) {
            return state.pendingOldestMinutes;
        },
        pendingRecent: function (state) {
            return state.pendingRecent;
        },
        temp: function (state) {
            return state.temp;
        }
    },
    actions: {
        pendingSummary: function (context) {
            return new Promise((resolve, reject) => {
                axios.get('admin/online-order/pending-summary').then((res) => {
                    const data = res.data?.data || {};
                    context.commit('pendingSummary', data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        lists: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = 'admin/online-order';
                if (payload) {
                    url = url + appService.requestHandler(payload);
                }
                axios.get(url).then((res) => {
                    if(typeof payload.vuex === "undefined" || payload.vuex === true) {
                        context.commit('lists', res.data.data);
                        context.commit('page', res.data.meta);
                        context.commit('pagination', res.data);
                    }

                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        save: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post("admin/online-order", payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        show: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.get(`admin/online-order/show/${payload}`).then((res) => {
                    context.commit('show', res.data.data);
                    context.commit("orderProducts", res.data.data.order_products);
                    context.commit("orderUser", res.data.data.user);
                    context.commit("orderAddress", res.data.data.order_address);
                    context.commit("outletAddress", res.data.data.outlet_address);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        changeStatus: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post(`admin/online-order/change-status/${payload.id}`,payload).then((res) => {
                    context.commit('show', res.data.data);
                    context.dispatch('pendingSummary').catch(() => {});
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        changePaymentStatus: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post(`admin/online-order/change-payment-status/${payload.id}`,payload).then((res) => {
                    context.commit('show', res.data.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        applyLineDiscount: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post(
                    `admin/online-order/${payload.orderId}/products/${payload.stockId}/discount`,
                    {
                        discount_type: payload.discount_type,
                        discount_value: payload.discount_value,
                    }
                ).then((res) => {
                    context.commit('show', res.data.data);
                    context.commit("orderProducts", res.data.data.order_products);
                    context.commit("orderUser", res.data.data.user);
                    context.commit("orderAddress", res.data.data.order_address);
                    context.commit("outletAddress", res.data.data.outlet_address);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        updateAddress: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.put(`admin/online-order/${payload.id}/address`, payload.form).then((res) => {
                    context.commit('show', res.data.data);
                    context.commit("orderProducts", res.data.data.order_products);
                    context.commit("orderUser", res.data.data.user);
                    context.commit("orderAddress", res.data.data.order_address);
                    context.commit("outletAddress", res.data.data.outlet_address);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        destroy: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.delete(`admin/online-order/${payload.id}`).then((res) => {
                    context.commit('destroy', payload.id);
                    context.dispatch('pendingSummary').catch(() => {});
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        reset: function (context) {
            context.commit('reset');
        },
        export: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = 'admin/online-order/export';
                if (payload) {
                    url = url + appService.requestHandler(payload);
                }
                axios.get(url, {responseType: 'blob'}).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
    },
    mutations: {
        lists: function (state, payload) {
            state.lists = payload
        },
        pagination: function (state, payload) {
            state.pagination = payload;
        },
        page: function (state, payload) {
            if(typeof payload !== "undefined" && payload !== null) {
                state.page = {
                    from: payload.from,
                    to: payload.to,
                    total: payload.total
                }
            }
        },
        show: function (state, payload) {
            state.show = payload;
        },
        destroy: function (state, payload) {
            state.lists = state.lists.filter(list => list.id !== payload);
        },
        orderProducts: function (state, payload) {
            state.orderProducts = payload;
        },
        orderUser: function (state, payload) {
            state.orderUser = payload;
        },
        orderAddress: function (state, payload) {
            state.orderAddress = payload;
        },
        outletAddress: function (state, payload) {
            state.outletAddress = payload;
        },
        reset: function(state) {
            state.temp.temp_id = null;
            state.temp.isEditing = false;
        },
        pendingSummary: function (state, payload) {
            state.pendingCount = Number(payload?.count || 0);
            state.pendingOldestMinutes = payload?.oldest_minutes != null
                ? Number(payload.oldest_minutes)
                : null;
            state.pendingRecent = Array.isArray(payload?.recent) ? payload.recent : [];
            state.pendingFetchedAt = Date.now();
        },
    },
}
