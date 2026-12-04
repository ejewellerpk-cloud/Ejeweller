import axios from "axios";

export const frontendProductVariation = {
    namespaced: true,
    state: {
        initialVariation: [],
        childrenVariation: [],
        allVariation: [],
        allVariationSlug: null,
        allVariationInflight: null,
        ancestorsToString: "",
    },
    getters: {
        initialVariation: function (state) {
            return state.initialVariation;
        },
        childrenVariation: function (state) {
            return state.childrenVariation;
        },
        allVariation: function (state) {
            return state.allVariation;
        },
        allVariationSlug: function (state) {
            return state.allVariationSlug;
        },
        ancestorsToString: function (state) {
            return state.ancestorsToString;
        }
    },
    actions: {
        initialVariation: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = `frontend/product/initial-variation/${payload}`;
                axios.get(url).then((res) => {
                    context.commit("initialVariation", res.data.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        childrenVariation: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = `frontend/product/children-variation/${payload}`;
                axios.get(url).then((res) => {
                    context.commit("childrenVariation", res.data.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        ancestorsToString: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = `frontend/product/variation/ancestors-and-self/${payload}`;
                axios.get(url).then((res) => {
                    context.commit("ancestorsToString", res.data.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        allVariation: function (context, slug) {
            return new Promise((resolve, reject) => {
                if (!slug) {
                    resolve({ data: { data: [] } });
                    return;
                }

                // Reuse in-memory tree for the same PDP slug (back/forward / remount).
                if (
                    context.state.allVariationSlug === slug &&
                    Array.isArray(context.state.allVariation)
                ) {
                    resolve({ data: { data: context.state.allVariation } });
                    return;
                }

                // Deduplicate parallel callers (PDP show + remount race).
                if (
                    context.state.allVariationInflight &&
                    context.state.allVariationInflight.slug === slug
                ) {
                    context.state.allVariationInflight.promise.then(resolve).catch(reject);
                    return;
                }

                const url = `frontend/product/all-variation/${slug}`;
                const promise = axios
                    .get(url)
                    .then((res) => {
                        context.commit("allVariation", {
                            slug,
                            items: res.data.data || [],
                        });
                        return res;
                    })
                    .finally(() => {
                        if (
                            context.state.allVariationInflight &&
                            context.state.allVariationInflight.slug === slug
                        ) {
                            context.state.allVariationInflight = null;
                        }
                    });

                context.state.allVariationInflight = { slug, promise };
                promise.then(resolve).catch(reject);
            });
        },
    },
    mutations: {
        initialVariation: function (state, payload) {
            state.initialVariation = payload;
        },
        childrenVariation: function (state, payload) {
            state.childrenVariation = payload;
        },
        allVariation: function (state, payload) {
            if (payload && typeof payload === "object" && !Array.isArray(payload) && "items" in payload) {
                state.allVariation = payload.items || [];
                state.allVariationSlug = payload.slug || null;
                return;
            }
            state.allVariation = payload || [];
            if (!payload || (Array.isArray(payload) && payload.length === 0)) {
                state.allVariationSlug = null;
            }
        },
        ancestorsToString: function (state, payload) {
            state.ancestorsToString = payload;
        }
    },
};
