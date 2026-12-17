import axios from 'axios'
import ENV from "../../config/env";
import alertService from "../../services/alertService";
import { identifyAnalyticsUser } from "../../services/analyticsEcommerceBridge";
import { invalidateAddressListsCache } from "../../services/checkoutAddressBootstrap";

const FCM_TOKEN_STORAGE_KEY = 'fcm_web_token';

function onAuthLogin(commit, data) {
    commit('authLogin', data);
    identifyAnalyticsUser(data?.user?.id);
}

function takeStoredFcmToken() {
    try {
        const token = localStorage.getItem(FCM_TOKEN_STORAGE_KEY);
        localStorage.removeItem(FCM_TOKEN_STORAGE_KEY);
        return token;
    } catch (e) {
        return null;
    }
}

/**
 * Fire-and-forget revoke on forced auth reset (usually after a 401).
 * Uses a bare axios instance: the shared interceptors read the already-cleared vuex token
 * (→ guaranteed 401) and dispatch loginDataReset again on 401.
 */
function revokeFcmTokenQuietly(authToken) {
    const fcmToken = takeStoredFcmToken();
    if (!fcmToken || !authToken) {
        return;
    }
    axios.create({ baseURL: axios.defaults.baseURL, timeout: 8000 })
        .post('auth/fcm-tokens/revoke-current', { token: fcmToken }, {
            headers: {
                'x-api-key': ENV.API_KEY,
                Authorization: `Bearer ${authToken}`,
            },
        })
        .catch(() => null);
}

export const auth = {
    state: {
        authStatus: false,
        authToken: null,
        authInfo: {},
        authMenu: [],
        resetInfo: {
            email: null,
        },
        authPermission: {},
        authDefaultPermission: {},
        phone: {},
        email: {},
        authDefaultMenu: {},
    },
    getters: {
        authStatus: function (state) {
            return state.authStatus;
        },
        authToken: function (state) {
            return state.authToken;
        },
        authInfo: function (state) {
            return state.authInfo;
        },
        authMenu: function (state) {
            return state.authMenu;
        },
        authPermission: function (state) {
            return state.authPermission;
        },
        authDefaultPermission: function (state) {
            return state.authDefaultPermission;
        },
        resetInfo: function (state) {
            return state.resetInfo;
        },
        phone: function (state) {
            return state.phone;
        },
        email: function (state) {
            return state.phone;
        },
        authDefaultMenu: function (state) {
            return state.authDefaultMenu;
        },
    },
    actions: {
        profile: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.get('/profile', payload).then(res => {
                    context.commit('authInfo', res.data.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        login: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/login', payload).then((res) => {
                    onAuthLogin(context.commit, res.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        otpLoginSend: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/login/otp-send', payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        otpLoginVerify: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/login/otp-verify', payload).then((res) => {
                    onAuthLogin(context.commit, res.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        socialLogin: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/login/" + payload;
                axios.get(url).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        verifySocialLogin: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios
                    .post("auth/login/" + payload.provider, payload.code)
                    .then((res) => {
                        onAuthLogin(context.commit, res.data);
                        resolve(res);
                    })
                    .catch((err) => {
                        reject(err);
                    });
            });
        },
        authcheck: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/authcheck', payload).then((res) => {
                    if (res.data.status === false){
                        context.commit('authLogout');
                    };
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        logout: function (context) {
            return new Promise((resolve, reject) => {
                const fcmToken = localStorage.getItem(FCM_TOKEN_STORAGE_KEY);
                const revokeFcm = fcmToken
                    ? axios.post('auth/fcm-tokens/revoke-current', { token: fcmToken }).catch(() => null)
                    : Promise.resolve();

                revokeFcm.then(() => {
                    // Navbars detach the foreground listener via their authStatus watcher.
                    localStorage.removeItem(FCM_TOKEN_STORAGE_KEY);
                    axios.post('auth/logout').then((res) => {
                        context.commit('authLogout');
                        invalidateAddressListsCache();
                        context.commit('frontendAddress/lists', [], { root: true });
                        alertService.success("Logged out successfully!");
                        resolve(res);
                    }).catch((err) => {
                        reject(err);
                    });
                });
            });
        },
        forgotPassword: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/forgot-password', payload).then((res) => {
                    context.commit('email', payload);
                    context.commit('phone', payload);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        forgotPasswordVerifyPhone: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/forgot-password/verify-phone";
                axios.post(url,payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        forgotPasswordVerifyEmail: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/forgot-password/verify-email";
                axios.post(url,payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        otpPhone: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/forgot-password/otp-phone";
                axios.post(url,payload).then((res) => {
                    context.commit("phone", payload);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        otpEmail: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/forgot-password/otp-email";
                axios.post(url,payload).then((res) => {
                    context.commit("email", payload);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        resetPassword: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/forgot-password/reset-password', payload).then((res) => {
                    onAuthLogin(context.commit, res.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        updateAuthInfo: function (context, payload) {
            return new Promise((resolve, reject) => {
                if (context.state.authInfo.id === payload.id) {
                    context.commit('authInfo', payload);
                    resolve(payload);
                } else {
                    reject('user data not match');
                }
            });
        },
        verifyPhone: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/signup/verify-phone";
                axios.post(url,payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        verifyEmail: function (context, payload) {
            return new Promise((resolve, reject) => {
                let url = "auth/signup/verify-email";
                axios.post(url,payload).then((res) => {
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        signupLoginVerify: function (context, payload) {
            return new Promise((resolve, reject) => {
                axios.post('auth/signup/login-verify', payload).then((res) => {
                    onAuthLogin(context.commit, res.data);
                    resolve(res);
                }).catch((err) => {
                    reject(err);
                });
            });
        },
        loginDataReset: function (context) {
            revokeFcmTokenQuietly(context.state.authToken);
            context.commit('authLogout');
            invalidateAddressListsCache();
            context.commit('frontendAddress/lists', [], { root: true });
        },
        reset: function (context) {
            context.commit('reset');
        },
    },
    mutations: {
        authLogin: function (state, payload) {
            state.authStatus = true;
            state.authToken = payload.token;
            state.authInfo = payload.user;
            state.authMenu = payload.menu;
            state.authPermission = payload.permission;
            state.authDefaultPermission = payload.defaultPermission;
            state.authDefaultMenu = payload.defaultMenu;
        },
        authLogout: function (state) {
            state.authStatus = false;
            state.authToken = null;
            state.authInfo = {};
            state.authMenu = [];
            state.authPermission = {};
            state.authDefaultPermission = {};
            state.authDefaultMenu = {};
        },
        forgotPassword: function (state, payload) {
            state.resetInfo = {
                email: payload.email
            }
        },
        resetPassword: function (state) {
            state.resetInfo = {
                email: null
            }
        },
        authInfo: function (state, payload) {
            state.authInfo = payload;
        },
        phone: function (state, payload) {
            state.phone.otp = payload;
        },
        email: function (state, payload) {
            state.email.otp = payload;
        },
        reset: function(state) {
            state.phone = {};
            state.email = {};
        }
    },
}
