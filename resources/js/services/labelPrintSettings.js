import axios from "axios";
import { shippingSlipPrintCss } from "./onlineOrderShippingSlip";

const DEFAULT_RESOLVED = {
    apply_shipping_slip: true,
    apply_postex_airway: true,
    scale_percent: 100,
    margin_left_mm: 0,
    margin_right_mm: 0,
    is_original: true,
};

let cachedResolved = null;
let cacheAt = 0;

export function clearLabelPrintCache() {
    cachedResolved = null;
    cacheAt = 0;
}

export async function fetchLabelPrintResolved(force = false) {
    const now = Date.now();
    if (!force && cachedResolved && now - cacheAt < 5000) {
        return cachedResolved;
    }
    try {
        const res = await axios.get("admin/setting/label-print/resolved");
        cachedResolved = { ...DEFAULT_RESOLVED, ...(res.data?.data || {}) };
        cacheAt = now;
        return cachedResolved;
    } catch (_) {
        return { ...DEFAULT_RESOLVED };
    }
}

/**
 * Original shipping-slip CSS + optional scale % and L/R margins.
 * 100% + 0 margins → null (caller uses stock CSS).
 */
export function buildShippingSlipCss(settings) {
    const s = { ...DEFAULT_RESOLVED, ...(settings || {}) };
    if (!s.apply_shipping_slip) {
        return null;
    }

    const scale = Math.max(10, Math.min(200, Number(s.scale_percent) || 100));
    const ml = Number(s.margin_left_mm) || 0;
    const mr = Number(s.margin_right_mm) || 0;

    if (scale === 100 && ml <= 0 && mr <= 0) {
        return null; // original
    }

    const factor = scale / 100;
    return `
${shippingSlipPrintCss}
@page { size: A4 portrait; margin: 4mm ${mr}mm 4mm ${ml}mm; }
.shipping-slip-page {
  transform: scale(${factor});
  transform-origin: top center;
}
`;
}

/**
 * Always open PostEx PDF in the browser's native PDF viewer (same as before).
 * Percentage/margins apply to shipping slips only — rewriting PostEx via PDF.js
 * was shrinking the label onto a blank A4 page.
 */
export async function openPostExPdfWithLabelSettings(blob, filename = "postex-airway-bill.pdf") {
    const pdfBlob = blob instanceof Blob ? blob : new Blob([blob], { type: "application/pdf" });
    const url = window.URL.createObjectURL(pdfBlob);

    const win = window.open(url, "_blank");
    if (!win) {
        window.URL.revokeObjectURL(url);
        throw new Error("Please allow pop-ups to print airway bills.");
    }

    // Keep blob alive while the viewer is open
    setTimeout(() => window.URL.revokeObjectURL(url), 120000);
    return win;
}
