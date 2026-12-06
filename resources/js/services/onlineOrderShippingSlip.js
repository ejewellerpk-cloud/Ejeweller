import addressTypeEnum from "../enums/modules/addressTypeEnum";
import orderTypeEnum from "../enums/modules/orderTypeEnum";

function formatPhone(address) {
    if (!address) {
        return "";
    }
    const clean = (value) => {
        if (value === null || value === undefined) return "";
        const text = String(value).trim();
        if (!text || text.toLowerCase() === "null" || text.toLowerCase() === "undefined") {
            return "";
        }
        return text;
    };
    const code = clean(address.country_code);
    let phone = clean(address.phone);
    if (!phone) return "";
    if (String(code).replace(/\D/g, "") === "92") {
        phone = phone.replace(/^0+/, "");
    }
    if (!phone) return "";
    if (!code) return phone;
    if (phone.startsWith(code) || phone.startsWith(String(code).replace(/^\+/, ""))) {
        return phone;
    }
    return `${code}${phone}`;
}

function formatAddress(address) {
    if (!address) {
        return "";
    }
    return [address.address, address.city, address.state, address.country, address.zip_code]
        .filter(Boolean)
        .join(", ");
}

function destinationCode(city) {
    if (!city) {
        return "";
    }
    const cleaned = city.replace(/[^a-zA-Z]/g, "");
    return cleaned.slice(0, 3).toUpperCase();
}

function trackingNumber(order) {
    const base = String(order.id || order.order_serial_no || "").replace(/\D/g, "");
    return base.padStart(14, "0").slice(-14);
}

function orderDetailsLine(products) {
    if (!products || !products.length) {
        return "";
    }
    return products
        .map((p) => `[ ${p.quantity} x ${p.product_name}${p.variation_names ? ` (${p.variation_names})` : ""} - ]`)
        .join(" ");
}

function piecesCount(products) {
    if (!products || !products.length) {
        return 1;
    }
    return products.reduce((sum, p) => sum + (Number(p.quantity) || 0), 0) || 1;
}

/** Simple visual barcode as inline SVG (print-friendly, no external deps). */
export function barcodeSvg(text, height = 34) {
    const value = String(text || "0");
    let x = 0;
    let rects = "";
    const unit = 2;

    for (let i = 0; i < value.length; i++) {
        const code = value.charCodeAt(i);
        const bits = [(code >> 2) & 1, (code >> 1) & 1, code & 1];
        bits.forEach((bit) => {
            if (bit) {
                const w = unit + (code % 2);
                rects += `<rect x="${x}" y="0" width="${w}" height="${height}" fill="#000"/>`;
                x += w;
            }
            x += unit;
        });
        x += unit;
    }

    const width = Math.max(x, 80);
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}">${rects}</svg>`;
}

export function qrCodeUrl(text) {
    const data = encodeURIComponent(String(text || ""));
    return `https://api.qrserver.com/v1/create-qr-code/?size=88x88&margin=0&data=${data}`;
}

export function buildShippingSlip(order, company = {}) {
    const addresses = order.order_address || [];
    const shipping = addresses.find((a) => a.address_type === addressTypeEnum.SHIPPING) || addresses[0] || null;
    const products = order.order_products || order.products || [];
    const tracking = trackingNumber(order);
    const originCity = company.company_city || "";
    const shipperAddress = company.company_address || "";
    const consigneeName = shipping?.full_name || order.user?.name || "";
    const consigneePhone = shipping ? formatPhone(shipping) : (order.user?.phone || "");
    const destinationCity = (shipping?.city || "").toUpperCase();

    return {
        brandName: company.company_name || "Courier",
        destinationCode: destinationCode(shipping?.city),
        orderRef: `#${order.order_serial_no}`,
        orderRefRaw: String(order.order_serial_no),
        trackingNo: tracking,
        consigneeName,
        consigneePhone,
        deliveryAddress: formatAddress(shipping),
        shipperName: company.company_name || "",
        shipperPhone: `${company.company_calling_code || ""}${company.company_phone || ""}`.trim(),
        pickupAddress: shipperAddress,
        returnAddress: shipperAddress,
        pieces: piecesCount(products),
        origin: originCity || "—",
        destination: destinationCity || "—",
        returnCity: originCity || "—",
        remarks: (order.note || "CALL BEFORE DELIVERY").toUpperCase(),
        amount: order.total_amount_price || order.total_currency_price || "",
        date: order.order_date || order.order_datetime || "",
        orderTypeLabel: order.order_type === orderTypeEnum.PICK_UP ? "Pick Up" : "Normal",
        orderDetails: orderDetailsLine(products),
        orderRefBarcodeSvg: barcodeSvg(String(order.order_serial_no)),
        trackingBarcodeSvg: barcodeSvg(tracking),
        qrCodeUrl: qrCodeUrl(`ORDER:${order.order_serial_no}|${tracking}`),
    };
}

export function chunkSlips(slips, perPage = 4) {
    const pages = [];
    for (let i = 0; i < slips.length; i += perPage) {
        const chunk = slips.slice(i, i + perPage);
        while (chunk.length < perPage) {
            chunk.push(null);
        }
        pages.push(chunk);
    }
    return pages;
}

export function preloadImages(urls) {
    const unique = [...new Set(urls.filter(Boolean))];
    return Promise.all(
        unique.map(
            (url) =>
                new Promise((resolve) => {
                    const img = new Image();
                    img.onload = () => resolve();
                    img.onerror = () => resolve();
                    img.src = url;
                })
        )
    );
}

/** Full CSS injected into the print popup (vue3-print-nb iframe missed scoped/off-screen styles). */
export const shippingSlipPrintCss = `
@page { size: A4 portrait; margin: 3mm 3mm 0 3mm; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
.shipping-slip-page {
  width: 100%;
  height: 294mm;
  page-break-after: always;
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  gap: 0;
  padding: 0;
}
.shipping-slip-page:last-child { page-break-after: auto; }
.shipping-slip-slot {
  flex: 1 1 0;
  min-height: 0;
  overflow: hidden;
  display: flex;
}
.shipping-slip-slot--empty { visibility: hidden; pointer-events: none; }
.shipping-slip-cut {
  flex: 0 0 5mm;
  height: 5mm;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
}
.shipping-slip-cut__line {
  flex: 1 1 auto;
  height: 0;
  border-top: 1px dashed #444;
}
.shipping-slip-cut__icon {
  flex: 0 0 auto;
  font-size: 11px;
  line-height: 1;
  color: #333;
  padding: 0 4px;
}
.courier-slip {
  width: 100%;
  height: 100%;
  border: 1px solid #000;
  font-size: 10px;
  line-height: 1.32;
  background: #fff;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.courier-slip__header {
  display: grid;
  grid-template-columns: 1fr 1.1fr 1.4fr auto;
  align-items: center;
  gap: 3px;
  padding: 3px 5px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__brand { font-size: 19px; font-weight: 700; line-height: 1.1; }
.courier-slip__barcode-block { text-align: center; }
.courier-slip__barcode { display: flex; justify-content: center; min-height: 30px; }
.courier-slip__barcode svg { max-width: 100%; height: 30px; }
.courier-slip__barcode-label { font-size: 9px; font-weight: 700; margin-top: 1px; line-height: 1.2; }
.courier-slip__dest-code { font-size: 17px; font-weight: 700; padding: 0 3px; text-align: center; line-height: 1; }
.courier-slip__body {
  display: grid;
  grid-template-columns: 1.35fr 0.95fr 0.85fr;
  flex: 1 1 auto;
  min-height: 0;
}
.courier-slip__col {
  border-right: 1px solid #000;
  display: flex;
  flex-direction: column;
  min-height: 0;
}
.courier-slip__col:last-child { border-right: none; }
.courier-slip__col--left {
  display: grid;
  grid-template-rows: minmax(0, 1.05fr) minmax(0, 0.95fr);
}
.courier-slip__section {
  border-bottom: 1px solid #000;
  display: flex;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
}
.courier-slip__section--full {
  flex: 1 1 auto;
  display: flex;
  flex-direction: column;
  border-bottom: none;
  min-height: 0;
}
.courier-slip__section-title {
  margin: 0;
  padding: 3px 5px;
  background: #d3d3d3;
  font-size: 10px;
  font-weight: 700;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
  line-height: 1.2;
}
.courier-slip__kv {
  width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
  flex: 1 1 auto;
}
.courier-slip__kv th, .courier-slip__kv td {
  border-bottom: 1px solid #000;
  padding: 3px 5px;
  vertical-align: top;
  text-align: left;
  line-height: 1.28;
}
.courier-slip__kv th { font-weight: 400; width: 36%; white-space: nowrap; font-size: 9.5px; }
.courier-slip__kv td { font-weight: 700; font-size: 10px; word-break: break-word; }
.courier-slip__kv--shipment th { width: 40%; }
.courier-slip__kv tr:last-child th, .courier-slip__kv tr:last-child td { border-bottom: none; }
.courier-slip__remarks { text-transform: uppercase; font-size: 9.5px; line-height: 1.25; }
.courier-slip__qr-wrap {
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 2px 4px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__qr { width: 64px; height: 64px; object-fit: contain; display: block; }
.courier-slip__footer {
  border-top: 1px solid #000;
  padding: 4px 6px;
  font-size: 9.5px;
  line-height: 1.35;
  flex: 0 0 auto;
}
.courier-slip__footer strong { margin-right: 4px; }
`;

export function openPrintWindow(html, title = "Print", customCss = null) {
    const printWindow = window.open("", "_blank");
    if (!printWindow) {
        return null;
    }

    const css = customCss || shippingSlipPrintCss;

    printWindow.document.open();
    printWindow.document.write(
        `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${title}</title>` +
            `<style>${css}</style></head><body>${html}</body></html>`
    );
    printWindow.document.close();

    const triggerPrint = () => {
        printWindow.focus();
        printWindow.print();
        printWindow.close();
    };

    const images = printWindow.document.images;
    if (!images.length) {
        setTimeout(triggerPrint, 200);
        return printWindow;
    }

    let loaded = 0;
    const onImageDone = () => {
        loaded += 1;
        if (loaded >= images.length) {
            triggerPrint();
        }
    };

    Array.from(images).forEach((img) => {
        if (img.complete) {
            onImageDone();
        } else {
            img.onload = onImageDone;
            img.onerror = onImageDone;
        }
    });

    setTimeout(triggerPrint, 2500);
    return printWindow;
}
