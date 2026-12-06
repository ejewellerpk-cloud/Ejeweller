import axios from "axios";
import { PDFDocument } from "pdf-lib";
import { shippingSlipPrintCss } from "./onlineOrderShippingSlip";

/** Keeps left border visible (printers clip ~1–2mm). */
const SAFE_LEFT_MM = 3;

const DEFAULT_RESOLVED = {
    apply_shipping_slip: true,
    apply_postex_airway: true,
    scale_percent: 100,
    margin_left_mm: SAFE_LEFT_MM,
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
 * Slips per A4 page. Default 4 (with scissors gutters).
 * Larger size % → fewer; much smaller → more.
 */
export function slipsPerPage(scalePercent) {
    const scale = Math.max(10, Math.min(200, Number(scalePercent) || 100));
    if (scale > 115) return 3;
    if (scale > 85) return 4; // normal / 100% → always 4
    if (scale > 65) return 5;
    return 6;
}

/**
 * Shipping-slip CSS: 4-up with scissors cut gutters + size % inside each slot.
 */
export function buildShippingSlipCss(settings) {
    const s = { ...DEFAULT_RESOLVED, ...(settings || {}) };
    // Always emit CSS so packing + scissors never fall back to old 3-up styles.
    const scale = Math.max(10, Math.min(200, Number(s.scale_percent) || 100));
    const ml = Math.max(SAFE_LEFT_MM, Number(s.margin_left_mm) || 0);
    const mr = Number(s.margin_right_mm) || 0;
    const perPage = slipsPerPage(scale);
    const cutMm = 5;
    // Leave room for scissors gutters; scale content so full border fits.
    const factor = Math.min(1, (scale / 100) * (3 / perPage) * 0.98);

    return `
${shippingSlipPrintCss}
@page { size: A4 portrait; margin: 3mm ${Math.max(2, mr)}mm 0 ${ml}mm; }
.shipping-slip-page {
  height: 294mm;
  justify-content: flex-start;
  gap: 0;
  padding: 0;
}
.shipping-slip-slot {
  flex: 1 1 0;
  min-height: 0;
  max-height: none;
  overflow: hidden;
  display: flex;
}
.shipping-slip-cut {
  flex: 0 0 ${cutMm}mm;
  height: ${cutMm}mm;
  max-height: ${cutMm}mm;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  overflow: visible;
  print-color-adjust: exact;
  -webkit-print-color-adjust: exact;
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
.shipping-slip-slot > * {
  transform: scale(${factor});
  transform-origin: top left;
  width: ${(100 / factor).toFixed(3)}%;
  height: ${(100 / factor).toFixed(3)}%;
}
`;
}

function mmToPt(mm) {
    return (Number(mm) || 0) * (72 / 25.4);
}

/**
 * Scale PDF page content by % from top-left (same idea as shipping slip).
 * Page size stays the same so the native PDF viewer still opens normally.
 */
async function applyScaleToPdfBlob(blob, scalePercent, marginLeftMm = 0) {
    const factor = Math.max(10, Math.min(200, Number(scalePercent) || 100)) / 100;
    const mlPt = mmToPt(marginLeftMm);

    if (Math.abs(factor - 1) < 0.001 && mlPt <= 0) {
        return blob;
    }

    const bytes = await blob.arrayBuffer();
    const pdfDoc = await PDFDocument.load(bytes);
    const pages = pdfDoc.getPages();

    for (const page of pages) {
        const { height } = page.getSize();
        // Calls apply in write order: scale from bottom-left, then shift up so top-left stays fixed.
        page.scaleContent(factor, factor);
        page.translateContent(mlPt, height * (1 - factor));
    }

    const out = await pdfDoc.save();
    return new Blob([out], { type: "application/pdf" });
}

/**
 * Open PostEx PDF in the native browser PDF viewer.
 * When admin size settings apply, content is scaled in the PDF bytes first
 * (top-left anchored), then opened in the same viewer as before.
 */
export async function openPostExPdfWithLabelSettings(blob, filename = "postex-airway-bill.pdf") {
    const settings = await fetchLabelPrintResolved(true);
    let pdfBlob = blob instanceof Blob ? blob : new Blob([blob], { type: "application/pdf" });

    const scale = Math.max(10, Math.min(200, Number(settings.scale_percent) || 100));
    // Always keep a small left inset so the label border isn’t clipped.
    const ml = Math.max(SAFE_LEFT_MM, Number(settings.margin_left_mm) || 0);
    const shouldApply = !!settings.apply_postex_airway;

    if (shouldApply) {
        try {
            pdfBlob = await applyScaleToPdfBlob(pdfBlob, scale, ml);
        } catch (e) {
            console.warn("PostEx label scale failed; opening original PDF.", e);
        }
    }

    const url = window.URL.createObjectURL(pdfBlob);
    const win = window.open(url, "_blank");
    if (!win) {
        window.URL.revokeObjectURL(url);
        throw new Error("Please allow pop-ups to print airway bills.");
    }

    setTimeout(() => window.URL.revokeObjectURL(url), 120000);
    return win;
}
