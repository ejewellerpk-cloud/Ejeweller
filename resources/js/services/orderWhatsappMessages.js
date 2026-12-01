import orderStatusEnum from "../enums/modules/orderStatusEnum";
import orderTypeEnum from "../enums/modules/orderTypeEnum";
import addressTypeEnum from "../enums/modules/addressTypeEnum";

function cleanPhone(countryCode = "", phone = "") {
    const digits = `${countryCode || ""}${phone || ""}`.replace(/\D+/g, "");
    if (!digits) {
        return "";
    }
    if (digits.startsWith("0") && digits.length >= 11) {
        return `92${digits.slice(1)}`;
    }
    return digits;
}

function customerName(order) {
    return (
        order?.user?.name ||
        order?.order_address?.[0]?.full_name ||
        "Customer"
    ).trim();
}

function customerPhone(order) {
    const list = order?.order_address || [];
    const shipping =
        list.find((a) => Number(a.address_type) === Number(addressTypeEnum.SHIPPING)) ||
        list[0] ||
        null;
    if (shipping?.phone) {
        return cleanPhone(shipping.country_code, shipping.phone);
    }
    if (order?.user?.phone) {
        return cleanPhone(order.user.country_code, order.user.phone);
    }
    return "";
}

function brandName(company = {}, setting = {}) {
    return company.company_name || setting.site_name || "our store";
}

function orderRef(order) {
    return `#${order?.order_serial_no || order?.id || ""}`;
}

function money(order) {
    return order?.total_currency_price || order?.total_amount_price || "";
}

function trackingLine(order) {
    if (!order?.postex_tracking_number) {
        return "";
    }
    return `\nTracking: ${order.postex_tracking_number}`;
}

function productsLine(order) {
    const products = order?.order_products || order?.products || [];
    if (!products.length) {
        return "";
    }
    const lines = products
        .slice(0, 6)
        .map((p) => `• ${p.quantity} x ${p.product_name}${p.variation_names ? ` (${p.variation_names})` : ""}`)
        .join("\n");
    return `\nItems:\n${lines}${products.length > 6 ? "\n• …" : ""}`;
}

function completedStatusSet(order) {
    const timeline = Array.isArray(order?.order_timeline) ? order.order_timeline : [];
    const set = new Set(timeline.map((row) => Number(row.status)));
    const status = Number(order?.status || 0);

    // Always treat current status as completed/reached.
    if (status) {
        set.add(status);
    }

    // If timeline missing, fall back to linear progress (not for cancel/reject).
    if (timeline.length === 0) {
        if (status === orderStatusEnum.CANCELED || status === orderStatusEnum.REJECTED) {
            set.add(orderStatusEnum.PENDING);
            set.add(status);
        } else {
            [
                orderStatusEnum.PENDING,
                orderStatusEnum.CONFIRMED,
                orderStatusEnum.ON_THE_WAY,
                orderStatusEnum.DELIVERED,
            ].forEach((step) => {
                if (step <= status) {
                    set.add(step);
                }
            });
        }
    }

    return set;
}

/**
 * All stages shown; only completed/reached stages are enabled.
 */
export function buildOrderWhatsappStages(order, { company = {}, setting = {} } = {}) {
    const status = Number(order?.status || 0);
    const isPickup = Number(order?.order_type) === orderTypeEnum.PICK_UP;
    const name = customerName(order);
    const brand = brandName(company, setting);
    const ref = orderRef(order);
    const amount = money(order);
    const phone = customerPhone(order);
    const items = productsLine(order);
    const tracking = trackingLine(order);
    const completed = completedStatusSet(order);

    const stages = [
        {
            key: "pending",
            status: orderStatusEnum.PENDING,
            title: "Order received",
            description: "Thank you / we received your order",
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `We have received your order ${ref} at ${brand}.\n` +
                (amount ? `Amount: ${amount}\n` : "") +
                `${items}\n\n` +
                `We will confirm it shortly. Thank you!`,
        },
        {
            key: "confirmed",
            status: orderStatusEnum.CONFIRMED,
            title: "Order confirmed",
            description: "Confirm order to the customer",
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `Your order ${ref} has been *confirmed* ✅\n` +
                (amount ? `Amount: ${amount}\n` : "") +
                `${items}\n\n` +
                (isPickup
                    ? `You can collect it from our store when ready.\n`
                    : `We are preparing it for delivery.\n`) +
                `Thank you for shopping at ${brand}!`,
        },
    ];

    if (!isPickup) {
        stages.push({
            key: "on_the_way",
            status: orderStatusEnum.ON_THE_WAY,
            title: "Out for delivery",
            description: "Order is on the way",
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `Good news! Your order ${ref} is *out for delivery* 🚚\n` +
                (amount ? `Please keep ${amount} ready (if COD).\n` : "") +
                `${tracking}\n\n` +
                `Our rider will contact you soon. — ${brand}`,
        });
    }

    stages.push({
        key: "delivered",
        status: orderStatusEnum.DELIVERED,
        title: isPickup ? "Ready / completed" : "Delivered",
        description: isPickup ? "Order completed / handed over" : "Order delivered successfully",
        message: isPickup
            ? `Assalam o Alaikum ${name},\n\nYour order ${ref} is ready/completed.\nThank you for choosing ${brand}! 💎`
            : `Assalam o Alaikum ${name},\n\nYour order ${ref} has been *delivered* successfully ✅\nWe hope you love it!\n\nThank you for shopping at ${brand}.`,
    });

    if (order?.postex_tracking_number) {
        stages.push({
            key: "tracking",
            status: null,
            title: "Tracking update",
            description: "Share courier tracking number",
            forceEnabled: true,
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `Your order ${ref} tracking update:\n` +
                `Tracking No: *${order.postex_tracking_number}*\n` +
                (order.postex_status ? `Status: ${order.postex_status}\n` : "") +
                `\n— ${brand}`,
        });
    }

    stages.push(
        {
            key: "canceled",
            status: orderStatusEnum.CANCELED,
            title: "Order canceled",
            description: "Inform customer about cancellation",
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `Your order ${ref} has been *canceled*.\n` +
                (order?.reason ? `Reason: ${order.reason}\n` : "") +
                `\nIf you have any questions, reply on WhatsApp. — ${brand}`,
        },
        {
            key: "rejected",
            status: orderStatusEnum.REJECTED,
            title: "Order rejected",
            description: "Inform customer order was rejected",
            message:
                `Assalam o Alaikum ${name},\n\n` +
                `Unfortunately we could not process order ${ref}.\n` +
                (order?.reason ? `Reason: ${order.reason}\n` : "") +
                `\nPlease contact us for help. — ${brand}`,
        }
    );

    return stages.map((stage) => {
        const enabled = Boolean(stage.forceEnabled) || (stage.status != null && completed.has(Number(stage.status)));
        return {
            ...stage,
            enabled,
            phone,
            waUrl: phone
                ? `https://wa.me/${phone}?text=${encodeURIComponent(stage.message)}`
                : "",
        };
    });
}

export function getOrderWhatsappPhone(order) {
    return customerPhone(order);
}
