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
 * Bottom margin is 0, so 100% packs 4/page (not 3). Smaller % packs more.
 */
export function slipsPerPage(scalePercent) {
    const scale = Math.max(10, Math.min(200, Number(scalePercent) || 100));
    // 100% → 4, ~75% → 5, ~50% → 6, 120% → 3
    return Math.min(6, Math.max(1, Math.floor(400 / scale)));
}

/**
 * Shipping-slip CSS: left-safe margins + N slips/page from size %.
 * Content is capped so each slip’s full border fits inside its slot.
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
    // Cap so 4-up at 100% actually fits (≈75% of old 3-up height) — no clipped bottom border.
    const fitCap = 3 / perPage;
    const factor = Math.min(scale / 100, fitCap);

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
  flex: 0 0 ${slotPct}%;
  min-height: ${slotPct}%;
  max-height: ${slotPct}%;
  overflow: hidden;
  display: flex;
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
