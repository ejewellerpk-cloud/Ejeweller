import orderTypeEnum from "../../../enums/modules/orderTypeEnum";
import shippingMethodEnum from "../../../enums/modules/shippingMethodEnum";
import ShippingTypeEnum from "../../../enums/modules/shippingTypeEnum";
import AskEnum from "../../../enums/modules/askEnum";
import targetService from "../../../services/targetService";
import alertService from "../../../services/alertService";
import i18n from "../../../i18n";
import { pixelService } from "../../../services/pixelService";
import { trackAddToCart, trackRemoveFromCart } from "../../../services/analyticsEcommerceBridge";
import { parseAmount } from "../../../utils/productOffer";
import axios from "axios";

function cartLineKey(productId, variationId) {
    return `${productId}:${variationId ?? ''}`;
}

function normalizeCartLine(line) {
    const price = parseAmount(line.price);
    const oldPrice = parseAmount(line.old_price);
    line.price = price;
    line.old_price = oldPrice > price ? oldPrice : price;
    // Product/variant offers are in unit price; legacy carts stored offer % here.
    const legacyDiscount = parseFloat(line.discount) || 0;
    if (legacyDiscount > 0 && legacyDiscount <= 100) {
        line.discount = 0;
    }
    line.total_price = price * (parseInt(line.quantity, 10) || 1);
    return line;
}

function getSessionId() {
    let sessionId = localStorage.getItem('cart_session_id');
    if (!sessionId) {
        sessionId = Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15);
        localStorage.setItem('cart_session_id', sessionId);
    }
    return sessionId;
}

function applySocialProofToCartItem(context, productId, variationId, stats) {
    if (!stats || productId == null) {
        return;
    }
    const index = context.state.lists.findIndex(
        (item) => item.product_id === productId && (item.variation_id || null) === (variationId || null)
    );
    if (index >= 0) {
        context.state.lists[index].in_baskets = parseInt(stats.in_baskets, 10) || 0;
        context.state.lists[index].bought_last_24_hours = parseInt(stats.bought_last_24_hours, 10) || 0;
        context.state.lists = [...context.state.lists];
    }
}


export const frontendCart = {
    namespaced: true,
    state: {
        lists: [],
        subtotal: 0,
        total: 0,
        coupon: {},
        discount: 0,
        orderType: null,
        shippingAddress: {},
        billingAddress: {},
        outletAddress: {},
        paymentMethod: {},
        totalTax: 0,
        shippingCharge: 0,
        isList: false,
    },
    getters: {
        lists: function (state) {
            return state.lists;
        },
        subtotal: function (state) {
            return state.subtotal;
        },
        coupon: function (state) {
            return state.coupon;
        },
        discount: function (state) {
            return state.discount;
        },
        total: function (state) {
            return state.total;
        },
        orderType: function (state) {
            return state.orderType;
        },
        shippingAddress: function (state) {
            return state.shippingAddress;
        },
        billingAddress: function (state) {
            return state.billingAddress;
        },
        outletAddress: function (state) {
            return state.outletAddress;
        },
        paymentMethod: function (state) {
            return state.paymentMethod;
        },
        totalTax: function (state) {
            return state.totalTax;
        },
        shippingCharge: function (state) {
            return state.shippingCharge;
        },
        isList: function (state) {
            return state.isList;
        },
        totalSavings: function (state) {
            let savings = 0;
            if (state.lists.length > 0) {
                state.lists.forEach((list) => {
                    const price = parseAmount(list.price);
                    const oldPrice = parseAmount(list.old_price);
                    if (oldPrice > price) {
                        savings += (oldPrice - price) * (parseInt(list.quantity) || 1);
                    }
                });
            }
            return savings;
        },
        mixtureSavings: function (state) {
            let savings = 0;
            state.lists.forEach((list) => {
                if (!list.is_mixture) return;
                const price = parseAmount(list.price);
                const oldPrice = parseAmount(list.old_price);
                if (oldPrice > price) {
                    savings += (oldPrice - price) * (parseInt(list.quantity, 10) || 1);
                }
            });
            return savings;
        },
        checkoutProducts: function (state) {
            const out = [];
            state.lists.forEach((line) => {
                if (line.is_mixture && Array.isArray(line.mixture_items) && line.mixture_items.length) {
                    const dealQty = parseInt(line.quantity, 10) || 1;
                    line.mixture_items.forEach((item) => {
                        out.push({
                            product_id: item.product_id,
                            variation_id: 0,
                            quantity: Math.max(1, (parseInt(item.quantity, 10) || 1) * dealQty),
                            mixture_id: line.mixture_id,
                            name: item.name,
                            sku: item.sku || null,
                        });
                    });
                    return;
                }
                out.push(line);
            });
            return out;
        },
    },
    actions: {
        listChecker: function (context) {
            return new Promise((resolve, reject) => {
                if (context.state.lists.length > 0) {
                    context.commit('isList', true);
                    resolve({ status: true });
                } else {
                    context.commit('isList', false);
                    resolve({ status: false });
                }
                reject({
                    message: "no data found",
                    status: false
                });
            });
        },
        addMixture: function (context, mixture) {
            return new Promise((resolve, reject) => {
                if (!mixture || !mixture.id || !Array.isArray(mixture.items) || mixture.items.length < 2) {
                    reject({ message: "invalid_mixture", status: false });
                    return;
                }

                const itemsSum = parseAmount(mixture.items_sum);
                const fixedPrice = parseAmount(mixture.fixed_price);
                if (!(fixedPrice > 0) || !(itemsSum > 0)) {
                    reject({ message: "invalid_mixture", status: false });
                    return;
                }

                let dealStock = Infinity;
                mixture.items.forEach((item) => {
                    const unitQty = Math.max(1, parseInt(item.quantity, 10) || 1);
                    const stock = parseInt(item.stock, 10) || 0;
                    dealStock = Math.min(dealStock, Math.floor(stock / unitQty));
                });
                if (!Number.isFinite(dealStock) || dealStock < 1) {
                    reject({ message: "stockOut", status: false });
                    return;
                }

                const existingIndex = context.state.lists.findIndex(
                    (line) => line.is_mixture && line.mixture_id === mixture.id
                );
                if (existingIndex >= 0) {
                    const existing = context.state.lists[existingIndex];
                    const nextQty = (parseInt(existing.quantity, 10) || 1) + 1;
                    if (nextQty > (parseInt(existing.stock, 10) || 0)) {
                        reject({ message: "stockOut", status: false });
                        return;
                    }
                    context.commit("quantity", { id: existingIndex, status: nextQty });
                } else {
                    const first = mixture.items[0];
                    let shippingCost = 0;
                    mixture.items.forEach((item) => {
                        shippingCost += parseFloat(item.shipping?.shipping_cost) || 0;
                    });
                    const line = normalizeCartLine({
                        is_mixture: true,
                        mixture_id: mixture.id,
                        mixture_name: mixture.name,
                        mixture_items: mixture.items.map((item) => ({
                            product_id: item.product_id,
                            quantity: Math.max(1, parseInt(item.quantity, 10) || 1),
                            name: item.name,
                            sku: item.sku || null,
                            selling_price: parseAmount(item.selling_price),
                            cover: item.cover,
                        })),
                        name: mixture.name,
                        product_id: first.product_id,
                        image: first.cover || mixture.items.find((i) => i.cover)?.cover || "",
                        variation_names: `${mixture.items_count || mixture.items.length} products combo`,
                        variation_id: null,
                        sku: mixture.sku || `MIX-${mixture.id}`,
                        stock: dealStock,
                        taxes: [],
                        shipping: {
                            shipping_type: first.shipping?.shipping_type || 0,
                            shipping_cost: shippingCost,
                            is_product_quantity_multiply: AskEnum.YES,
                        },
                        quantity: 1,
                        discount: 0,
                        offer_percent: mixture.savings_percent || 0,
                        price: fixedPrice,
                        old_price: itemsSum,
                        total_tax: 0,
                        subtotal: 0,
                        total: 0,
                        total_price: fixedPrice,
                        maximum_purchase_quantity: dealStock,
                        in_baskets: 0,
                        bought_last_24_hours: 0,
                        actual_sales: 0,
                    });
                    context.state.lists.push(line);
                }

                context.commit("taxCalculation");
                context.commit("shippingCharge", {
                    setting: context.rootState.frontendSetting.lists,
                    area: context.rootState.frontendOrderArea.lists,
                });
                context.commit("subtotal");
                context.dispatch("listChecker").then().catch();
                targetService.showTarget("cart-canvas", "canvas-active");
                resolve({ data: context.state.lists, status: true });
            });
        },
        lists: function (context, payload) {
            return new Promise((resolve, reject) => {
                if (Object.keys(payload).length > 0) {
                    let isNew = false;
                    let productMatch = false;
                    let errorOccurred = false;

                    if (context.state.lists.length === 0) {
                        isNew = true;
                    } else {
                        const payloadKey = cartLineKey(payload.product_id, payload.variation_id);
                        for (let i = 0; i < context.state.lists.length; i++) {
                            const list = context.state.lists[i];
                            if (list.is_mixture) {
                                continue;
                            }
                            if (cartLineKey(list.product_id, list.variation_id) === payloadKey) {
                                productMatch = true;
                                if ((payload.quantity + list.quantity) <= list.stock) {
                                    const maxQty = (parseInt(list.maximum_purchase_quantity) > 0) ? parseInt(list.maximum_purchase_quantity) : Infinity;
                                    if ((payload.quantity + list.quantity) <= maxQty) {
                                        context.state.lists[i].quantity += payload.quantity;
                                        context.state.lists[i].price = parseAmount(payload.price);
                                        context.state.lists[i].old_price = parseAmount(payload.old_price);
                                        context.state.lists[i].discount = 0;
                                        if (payload.offer_percent != null) {
                                            context.state.lists[i].offer_percent = payload.offer_percent;
                                        }
                                        normalizeCartLine(context.state.lists[i]);
                                        if (payload.in_baskets != null) {
                                            context.state.lists[i].in_baskets = payload.in_baskets;
                                        }
                                        if (payload.bought_last_24_hours != null) {
                                            context.state.lists[i].bought_last_24_hours = payload.bought_last_24_hours;
                                        }
                                        if (payload.actual_sales != null) {
                                            context.state.lists[i].actual_sales = payload.actual_sales;
                                        }
                                    } else {
                                        errorOccurred = true;
                                        reject({
                                            message: "maximum_quantity",
                                            status: false
                                        });
                                        break;
                                    }
                                } else {
                                    errorOccurred = true;
                                    reject({
                                        message: "stockOut",
                                        status: false
                                    });
                                    break;
                                }
                            }
                        }

                        if (!productMatch && !errorOccurred) {
                            isNew = true;
                        }
                    }

                    if (errorOccurred) {
                        return;
                    }

                    if (isNew) {
                        if (payload.quantity <= payload.stock) {
                            const maxQty = (parseInt(payload.maximum_purchase_quantity) > 0) ? parseInt(payload.maximum_purchase_quantity) : Infinity;
                            if (payload.quantity <= maxQty) {
                                const line = normalizeCartLine({
                                    name: payload.name,
                                    product_id: payload.product_id,
                                    image: payload.image,
                                    variation_names: payload.variation_names,
                                    variation_id: payload.variation_id ?? null,
                                    sku: payload.sku,
                                    stock: payload.stock,
                                    taxes: payload.taxes,
                                    shipping: payload.shipping,
                                    quantity: payload.quantity,
                                    discount: 0,
                                    offer_percent: payload.offer_percent || 0,
                                    price: payload.price,
                                    old_price: payload.old_price,
                                    total_tax: 0,
                                    subtotal: 0,
                                    total: 0,
                                    total_price: payload.total_price,
                                    maximum_purchase_quantity: payload.maximum_purchase_quantity,
                                    in_baskets: payload.in_baskets || 0,
                                    bought_last_24_hours: payload.bought_last_24_hours || 0,
                                    actual_sales: payload.actual_sales || 0,
                                });
                                context.state.lists.push(line);
                            } else {
                                reject({
                                    message: "maximum_quantity",
                                    status: false
                                });
                                return;
                            }
                        } else {
                            reject({
                                message: "stockOut",
                                status: false
                            });
                            return;
                        }
                    }
                }

                context.commit("taxCalculation");
                context.commit("shippingCharge", {
                    setting: context.rootState.frontendSetting.lists,
                    area: context.rootState.frontendOrderArea.lists
                });
                context.commit("subtotal");
                context.dispatch('listChecker').then().catch();
                
                if (!payload.skipCartDrawer) {
                    targetService.showTarget('cart-canvas', 'canvas-active');
                    alertService.success(i18n.global.t('message.add_to_cart'));
                }
                
                pixelService.trackAddToCart(payload, payload.quantity);
                trackAddToCart(
                    {
                        id: payload.product_id,
                        product_id: payload.product_id,
                        sku: payload.sku,
                    },
                    parseInt(payload.quantity, 10) || 1
                );
                axios.post('frontend/cart-track/add', {
                    product_id: payload.product_id,
                    session_id: getSessionId()
                }).then((res) => {
                    if (res.data) {
                        applySocialProofToCartItem(
                            context,
                            payload.product_id,
                            payload.variation_id,
                            res.data
                        );
                    }
                }).catch(() => {});
                context.dispatch('refreshSocialProof').then().catch();
                resolve({ data: context.state.lists, status: true });
            });
        },
        quantity: function (context, payload) {
            return new Promise((resolve, reject) => {
                const item = context.state.lists[payload.id];
                if (!item) { reject({ message: "not_found" }); return; }

                const stock  = (parseInt(item.stock) > 0) ? parseInt(item.stock) : Infinity;
                const maxVal = parseInt(item.maximum_purchase_quantity);
                const max    = (maxVal > 0) ? maxVal : Infinity; // 0 = no limit (DB convention)
                const ceiling = Math.min(stock, max);

                const currentQty = parseInt(item.quantity) || 1;

                if (payload.status === "increment") {
                    if (currentQty >= ceiling) {
                        if (currentQty >= stock) {
                            reject({ message: "stockOut" });
                        } else {
                            reject({ message: "maximum_quantity" });
                        }
                        return;
                    }
                    trackAddToCart(
                        {
                            id: item.product_id,
                            product_id: item.product_id,
                            sku: item.sku,
                        },
                        1
                    );
                }

                if (payload.status === "decrement") {
                    trackRemoveFromCart(
                        {
                            id: item.product_id,
                            product_id: item.product_id,
                            sku: item.sku,
                        },
                        1
                    );
                }

                context.commit("quantity", payload);
                context.commit("taxCalculation");
                context.commit("shippingCharge", {
                    setting: context.rootState.frontendSetting.lists,
                    area: context.rootState.frontendOrderArea.lists
                });
                context.commit("subtotal");
                resolve({ status: true });
            });
        },
        remove: function (context, payload) {
            const item = context.state.lists[payload.id];
            const productId = item?.product_id;
            const variationId = item?.variation_id;
            if (item) {
                trackRemoveFromCart(
                    {
                        id: item.product_id,
                        product_id: item.product_id,
                        sku: item.sku,
                    },
                    parseInt(item.quantity, 10) || 1
                );
                axios.post('frontend/cart-track/remove', {
                    product_id: item.product_id,
                    session_id: getSessionId()
                }).then((res) => {
                    if (res.data && productId) {
                        applySocialProofToCartItem(context, productId, variationId, res.data);
                    }
                }).catch(() => {});
            }
            context.commit("remove", payload);
            context.commit("taxCalculation");
            context.commit("shippingCharge", {
                setting: context.rootState.frontendSetting.lists,
                area: context.rootState.frontendOrderArea.lists
            });
            context.commit("subtotal");
            context.dispatch('listChecker').then().catch();
        },
        coupon: function (context, payload) {
            context.commit("coupon", payload);
            context.commit("subtotal");
        },
        destroyCoupon: function (context) {
            context.commit('coupon', {});
            context.commit("subtotal");
        },
        initOrderType: function (context, payload) {
            context.commit('orderTypeInit', payload);
            context.commit("shippingCharge", {
                setting: context.rootState.frontendSetting.lists,
                area: context.rootState.frontendOrderArea.lists
            });
            context.commit("subtotal");
        },
        updateOrderType: function (context, payload) {
            context.commit('updateOrderType', payload);
            context.commit("shippingCharge", {
                setting: context.rootState.frontendSetting.lists,
                area: context.rootState.frontendOrderArea.lists
            });
            context.commit("subtotal");
        },
        shippingAddress: function (context, payload) {
            context.commit('shippingAddress', payload);
            context.commit("shippingCharge", {
                setting: context.rootState.frontendSetting.lists,
                area: context.rootState.frontendOrderArea.lists
            });
            context.commit("subtotal");
        },
        billingAddress: function (context, payload) {
            context.commit('billingAddress', payload);
            context.commit("subtotal");
        },
        outletAddress: function (context, payload) {
            context.commit('outletAddress', payload);
            context.commit("subtotal");
        },
        paymentMethod: function (context, payload) {
            context.commit('paymentMethod', payload);
        },
        recalculateTotals: function (context) {
            context.commit("taxCalculation");
            context.commit("shippingCharge", {
                setting: context.rootState.frontendSetting.lists,
                area: context.rootState.frontendOrderArea.lists,
            });
            context.commit("subtotal");
            return Promise.resolve();
        },
        resetCart: function (context) {
            axios.post('frontend/cart-track/clear', {
                session_id: getSessionId()
            }).catch(() => {});
            context.commit('resetCart');
        },
        refreshSocialProof: function (context) {
            const lists = context.state.lists;
            if (!lists.length) {
                return Promise.resolve();
            }
            const sessionId = getSessionId();
            const productIds = [...new Set(lists.map((item) => item.product_id).filter(Boolean))];
            const syncTrackers = Promise.all(
                productIds.map((productId) =>
                    axios.post('frontend/cart-track/add', {
                        product_id: productId,
                        session_id: sessionId,
                    })
                )
            );
            return syncTrackers.then(() => {
                return axios.post('frontend/cart-track/stats', { product_ids: productIds });
            }).then((res) => {
                const data = res.data?.data || {};
                context.state.lists.forEach((item, index) => {
                    const stats = data[String(item.product_id)] || data[item.product_id];
                    if (stats) {
                        context.state.lists[index].in_baskets = parseInt(stats.in_baskets, 10) || 0;
                        context.state.lists[index].bought_last_24_hours = parseInt(stats.bought_last_24_hours, 10) || 0;
                    }
                });
                context.state.lists = [...context.state.lists];
            }).catch(() => {});
        },
    },
    mutations: {
        subtotal: function (state) {
            state.total = 0;
            if (state.lists.length > 0) {
                let subtotal = 0;
                let total = 0;
                state.lists.forEach((list, listKey) => {
                    normalizeCartLine(state.lists[listKey]);
                    const price = state.lists[listKey].price;
                    const quantity = parseInt(state.lists[listKey].quantity, 10) || 1;
                    const totalTax = parseFloat(state.lists[listKey].total_tax) || 0;

                    state.lists[listKey].subtotal = price * quantity;
                    state.lists[listKey].total = (price * quantity) + totalTax;
                    subtotal += state.lists[listKey].subtotal;
                    total += state.lists[listKey].total;
                });
                state.subtotal = subtotal;
                state.total = total;
            } else {
                state.subtotal = 0;
                state.total = 0;
            }

            if (state.shippingCharge > 0) {
                state.total += state.shippingCharge;
            }

            if (Object.keys(state.coupon).length > 0) {
                state.total -= state.coupon.convert_discount;
            }
        },
        quantity: function (state, payload) {
            const item = state.lists[payload.id];
            if (!item) return;

            const stock = (item.stock > 0) ? parseInt(item.stock) : Infinity;
            const maxVal = parseInt(item.maximum_purchase_quantity);
            const max = (maxVal > 0) ? maxVal : Infinity; // 0 = no limit (DB convention)
            const ceiling = Math.min(stock, max); // effective upper limit

            let qty = parseInt(item.quantity) || 1;
            if (payload.status === "increment") {
                if (qty < ceiling) {
                    qty++;
                }
            } else if (payload.status === "decrement") {
                if (qty > 1) {
                    qty--;
                }
            } else {
                qty = parseInt(payload.status) || 1;
                qty = Math.max(1, Math.min(qty, ceiling)); // clamp between 1 and ceiling
            }

            item.quantity = qty;
            normalizeCartLine(item);
            item.total_price = item.price * qty;
            state.lists = [...state.lists]; // Force deep reactivity and sync persisted state
        },
        remove: function (state, payload) {
            state.lists.splice(payload.id, 1);
        },
        coupon: function (state, payload) {
            state.coupon = payload;
            if (Object.keys(payload).length > 0) {
                state.discount = payload.convert_discount;
            } else {
                state.discount = 0;
            }
        },
        orderTypeInit: function (state, payload) {
            if (state.orderType === null) {
                state.orderType = payload.order_type;
            }
        },
        updateOrderType: function (state, payload) {
            if (orderTypeEnum.DELIVERY === payload || orderTypeEnum.PICK_UP === payload) {
                state.orderType = payload;
            } else {
                state.orderType = null;
            }
        },
        shippingAddress: function (state, payload) {
            state.shippingAddress = payload;
        },
        billingAddress: function (state, payload) {
            state.billingAddress = payload;
        },
        outletAddress: function (state, payload) {
            state.outletAddress = payload;
        },
        paymentMethod: function (state, payload) {
            state.paymentMethod = payload;
        },
        taxCalculation: function (state) {
            let stateTotalTax = 0;
            state.lists.forEach((list, listKey) => {
                if (list.taxes && list.taxes.length > 0) {
                    let taxes = [];
                    let total_tax = 0;
                    list.taxes.forEach((tax) => {
                        if (tax.tax_rate > 0) {
                            let taxPercentagePrice = ((list.price / 100) * parseFloat(tax.tax_rate));
                            total_tax += taxPercentagePrice;
                            taxes.push({
                                id: tax.id,
                                name: tax.name,
                                code: tax.code,
                                tax_rate: parseFloat(tax.tax_rate),
                                tax_amount: parseFloat(taxPercentagePrice)
                            })
                        }
                    });
                    state.lists[listKey].taxes = taxes;
                    state.lists[listKey].total_tax = (total_tax * state.lists[listKey].quantity);
                }
                stateTotalTax += state.lists[listKey].total_tax;
            });
            state.totalTax = stateTotalTax;
        },
        shippingCharge: function (state, payload) {
            if (state.orderType === orderTypeEnum.DELIVERY) {
                const method = parseInt(payload.setting?.shipping_setup_method, 10);
                if (method === shippingMethodEnum.FLAT_RATE_WISE) {
                    state.shippingCharge = parseFloat(payload.setting.shipping_setup_flat_rate_wise_cost) || 0;
                } else if (method === shippingMethodEnum.PRODUCT_WISE) {
                    let totalShippingCost = 0;
                    state.lists.forEach((list) => {
                        if (parseInt(list.shipping?.shipping_type, 10) === ShippingTypeEnum.FLAT_RATE) {
                            if (parseInt(list.shipping.is_product_quantity_multiply, 10) === AskEnum.YES) {
                                totalShippingCost += (parseFloat(list.shipping.shipping_cost) * list.quantity);
                            } else {
                                totalShippingCost += (parseFloat(list.shipping.shipping_cost));
                            }
                        }
                    });
                    state.shippingCharge = totalShippingCost;
                } else if (method === shippingMethodEnum.AREA_WISE) {
                    if (Object.keys(state.shippingAddress).length > 0) {
                        let status = false;
                        (payload.area || []).forEach((list) => {
                            if (list.country === state.shippingAddress.country && list.state === state.shippingAddress.state && list.city === state.shippingAddress.city) {
                                status = true;
                                state.shippingCharge = parseFloat(list.shipping_cost) || 0;
                            }
                        });

                        if (!status) {
                            state.shippingCharge = parseFloat(payload.setting.shipping_setup_area_wise_default_cost) || 0;
                        }
                    }
                }
            } else {
                state.shippingCharge = 0;
            }
        },
        isList: function (state, payload) {
            state.isList = payload;
        },
        resetCart: function (state) {
            state.lists = [];
            state.subtotal = 0;
            state.total = 0;
            state.coupon = {};
            state.discount = 0;
            state.shippingAddress = {};
            state.billingAddress = {};
            state.outletAddress = {};
            state.paymentMethod = {};
            state.totalTax = 0;
            state.shippingCharge = 0;
        }
    },
};
