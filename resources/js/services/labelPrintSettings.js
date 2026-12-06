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
 * How many slips fit on one A4 page at the given size %.
 * 100% → 3 (original). ~80% or smaller → 4+ (bottom margin removed so 4 fit).
 */
export function slipsPerPage(scalePercent) {
    const scale = Math.max(10, Math.min(200, Number(scalePercent) || 100));
    // Slightly generous so 4 fit once size is under ~80% (no bottom margin).
    return Math.min(6, Math.max(1, Math.floor((3 * 100) / scale + 0.15)));
}

/**
 * Shipping-slip CSS: left-safe margins + N slips/page from size %.
 * Slots fill the page (no center gap) so if 4 fit, 4 print.
 */
export function buildShippingSlipCss(settings) {
    const s = { ...DEFAULT_RESOLVED, ...(settings || {}) };
    if (!s.apply_shipping_slip) {
        return null;
    }

    const scale = Math.max(10, Math.min(200, Number(s.scale_percent) || 100));
    const ml = Math.max(SAFE_LEFT_MM, Number(s.margin_left_mm) || 0);
    const mr = Number(s.margin_right_mm) || 0;
    const perPage = slipsPerPage(scale);
    const slotPct = (100 / perPage).toFixed(3);
    const factor = scale / 100;

    return `
${shippingSlipPrintCss}
@page { size: A4 portrait; margin: 4mm ${Math.max(2, mr)}mm 0 ${ml}mm; }
.shipping-slip-page {
  height: 293mm;
  justify-content: flex-start;
  gap: 0;
}
.shipping-slip-slot {
  flex: 0 0 ${slotPct}%;
  min-height: ${slotPct}%;
  max-height: ${slotPct}%;
  overflow: hidden;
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
