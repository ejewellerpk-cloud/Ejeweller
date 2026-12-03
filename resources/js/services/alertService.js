/*
 * Position
 * --------------
 * top-right
 * top-center
 * top-left
 * bottom-right
 * bottom-center
 * bottom-left
 * */

function withToast(run) {
    const invoke = () => {
        import("vue-toastification")
            .then(({ useToast }) => {
                try {
                    run(useToast());
                } catch (e) {
                    // Toast plugin not registered yet — drop quietly.
                }
            })
            .catch(() => {});
    };

    if (typeof window !== "undefined" && window.__SHOP_UI_PLUGINS_READY__) {
        invoke();
        return;
    }

    if (typeof document !== "undefined") {
        document.addEventListener("shop-ui-plugins-ready", invoke, { once: true });
    }
    setTimeout(invoke, 4000);
}

export default {
    default: function (message = "Default", position = "top-right") {
        withToast((toast) => {
            toast(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    success: function (message = "Success", position = "top-right") {
        withToast((toast) => {
            toast.success(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    info: function (message = "Info", position = "top-right") {
        withToast((toast) => {
            toast.info(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    warning: function (message = "Warning", position = "top-right") {
        withToast((toast) => {
            toast.warning(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    error: function (message = "Error", position = "top-right") {
        withToast((toast) => {
            toast.error(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    successFlip: function (status = null, message = "", position = "top-right") {
        withToast((toast) => {
            if (status != null) {
                if (status) {
                    message = message + " Updated Successfully.";
                } else {
                    message = message + " Created Successfully.";
                }
            } else {
                message = message + " Deleted Successfully.";
            }

            toast.success(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },

    successInfo: function (status = null, message = "", position = "top-right") {
        withToast((toast) => {
            toast.success(message, {
                position: position,
                onClick: () => {
                    navigator.clipboard.writeText(message);
                },
            });
        });
    },
};
