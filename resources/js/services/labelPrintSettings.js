import axios from "axios";
import {
    PDFDocument,
    StandardFonts,
    rgb,
    pushGraphicsState,
    popGraphicsState,
    rectangle,
    clip,
    endPath,
} from "pdf-lib";
import { shippingSlipPrintCss } from "./onlineOrderShippingSlip";

/** Keeps left border visible (printers clip ~1–2mm). */
const SAFE_LEFT_MM = 3;
const CUT_MM = 5;
const A4_W = 595.28;
const A4_H = 841.89;
/** PostEx single-label-on-A4: content sits in the top ~280–300pt (rest is blank). */
const POSTEX_SINGLE_LABEL_H = 300;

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
 * Slips / PostEx labels per A4 page. Default 4 (with scissors gutters).
 */
export function slipsPerPage(scalePercent) {
    const scale = Math.max(10, Math.min(200, Number(scalePercent) || 100));
    if (scale > 115) return 3;
    if (scale > 85) return 4;
    if (scale > 65) return 5;
    return 6;
}

/**
 * Shipping-slip CSS: 4-up with scissors cut gutters + size % inside each slot.
 */
export function buildShippingSlipCss(settings) {
    const s = { ...DEFAULT_RESOLVED, ...(settings || {}) };
    const scale = Math.max(10, Math.min(200, Number(s.scale_percent) || 100));
    const ml = Math.max(SAFE_LEFT_MM, Number(s.margin_left_mm) || 0);
    const mr = Number(s.margin_right_mm) || 0;
    const perPage = slipsPerPage(scale);
    const cutMm = CUT_MM;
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

function isA4LikePage(page) {
    const { width, height } = page.getSize();
    return height > width && height >= 750;
}

/**
 * PostEx get-invoice: often 3 labels / A4, or 1 label sitting on a full A4 sheet.
 */
function guessLabelsPerSourcePage(page, trackingCount, pageCount) {
    if (!isA4LikePage(page)) {
        return 1;
    }
    if (trackingCount > 0 && pageCount > 0) {
        const avg = trackingCount / pageCount;
        if (avg >= 2.4) return 3;
        if (avg >= 1.4) return 2;
        return 1; // one tracking per page (still crop top band — label is not full A4)
    }
    // Unknown count: PostEx bulk default is 3-up
    return 3;
}

function drawCutGutter(page, font, yCenter, left, right) {
    const gray = rgb(0.35, 0.35, 0.35);
    const text = "CUT";
    const fontSize = 7;
    const textW = font.widthOfTextAtSize(text, fontSize);
    const mid = (left + right) / 2;
    const gap = 10;
    const textLeft = mid - textW / 2;
    const textRight = mid + textW / 2;

    // Dashed line left of text
    let x = left;
    const dash = 4;
    const gapDash = 3;
    while (x + dash < textLeft - gap) {
        page.drawLine({
            start: { x, y: yCenter },
            end: { x: x + dash, y: yCenter },
            thickness: 0.6,
            color: gray,
        });
        x += dash + gapDash;
    }
    // Dashed line right of text
    x = textRight + gap;
    while (x + dash < right) {
        page.drawLine({
            start: { x, y: yCenter },
            end: { x: Math.min(x + dash, right), y: yCenter },
            thickness: 0.6,
            color: gray,
        });
        x += dash + gapDash;
    }

    page.drawText(text, {
        x: textLeft,
        y: yCenter - fontSize / 3,
        size: fontSize,
        font,
        color: gray,
    });

    // Tiny scissors-like mark left of CUT
    const sx = textLeft - 8;
    page.drawCircle({ x: sx - 2, y: yCenter + 2, size: 1.2, borderWidth: 0.5, borderColor: gray });
    page.drawCircle({ x: sx - 2, y: yCenter - 2, size: 1.2, borderWidth: 0.5, borderColor: gray });
    page.drawLine({
        start: { x: sx, y: yCenter },
        end: { x: sx + 4, y: yCenter },
        thickness: 0.5,
        color: gray,
    });
}

/**
 * Rebuild PostEx PDF: N labels per A4, top-left, CUT gutters.
 *
 * Root cause of tiny labels: CropBox / translateContent page surgery still left
 * embedPdf/drawPage scaling the FULL A4 into each slot (label = top ~1/3 → tiny).
 * Fix: embed the original page once, clip each slot to the label band, position
 * so that band maps 1:1 into the slot at width-filling scale.
 */
async function repackPostExPdf(blob, {
    perPage = 4,
    scalePercent = 100,
    marginLeftMm = SAFE_LEFT_MM,
    trackingCount = 0,
} = {}) {
    const srcBytes = await blob.arrayBuffer();
    const srcDoc = await PDFDocument.load(srcBytes);
    const srcPages = srcDoc.getPages();
    if (!srcPages.length) {
        return blob;
    }

    const bandsPerPage = guessLabelsPerSourcePage(srcPages[0], trackingCount, srcPages.length);

    // Flatten to label descriptors: { pageIndex, bandIndex, bandH, pageW, pageH }
    const labels = [];
    for (let p = 0; p < srcPages.length; p++) {
        const { width: pageW, height: pageH } = srcPages[p].getSize();
        const bands = bandsPerPage;
        if (bands === 1 && isA4LikePage(srcPages[p])) {
            // Single sticker on A4 — only the top label band has content.
            labels.push({
                pageIndex: p,
                bandIndex: 0,
                bandH: Math.min(POSTEX_SINGLE_LABEL_H, pageH),
                pageW,
                pageH,
            });
        } else {
            const bandH = pageH / bands;
            for (let b = 0; b < bands; b++) {
                labels.push({ pageIndex: p, bandIndex: b, bandH, pageW, pageH });
            }
        }
    }

    if (trackingCount > 0 && labels.length > trackingCount) {
        labels.length = trackingCount;
    }
    if (!labels.length) {
        return blob;
    }

    const outDoc = await PDFDocument.create();
    const font = await outDoc.embedFont(StandardFonts.Helvetica);
    // Embed each source page once.
    const embeddedByPage = {};
    for (let p = 0; p < srcPages.length; p++) {
        const [emb] = await outDoc.embedPdf(srcBytes, [p]);
        embeddedByPage[p] = emb;
    }

    const ml = mmToPt(marginLeftMm);
    const mr = mmToPt(2);
    const mt = mmToPt(3);
    const mb = mmToPt(2);
    const cutPt = mmToPt(CUT_MM);
    const usableW = A4_W - ml - mr;
    const usableH = A4_H - mt - mb;
    const userScale = Math.max(0.1, Math.min(2, (Number(scalePercent) || 100) / 100));

    // Width-fill first; pack as many as fit (capped by perPage). Forcing equal
    // 4-up slots on tall PostEx bands was shrinking labels and leaving a blank right column.
    const sample = labels[0];
    const widthScale = (usableW / sample.pageW) * userScale;
    const labelDrawH = sample.bandH * widthScale;
    const fitAtWidth = Math.max(1, Math.floor((usableH + cutPt) / (labelDrawH + cutPt)));
    const n = Math.max(1, Math.min(perPage, fitAtWidth));

    for (let i = 0; i < labels.length; i += n) {
        const page = outDoc.addPage([A4_W, A4_H]);
        const chunk = labels.slice(i, i + n);
        const cutsOnPage = Math.max(0, chunk.length - 1) * cutPt;
        // Prefer width-fill; only shrink if this page's labels still won't fit.
        let scale = widthScale;
        const needH = chunk.length * (sample.bandH * scale) + cutsOnPage;
        if (needH > usableH) {
            scale *= usableH / needH;
        }

        let cursorY = A4_H - mt;
        for (let s = 0; s < chunk.length; s++) {
            const label = chunk[s];
            const emb = embeddedByPage[label.pageIndex];
            const { pageW, pageH, bandIndex, bandH } = label;

            const drawW = pageW * scale;
            const drawH = pageH * scale;
            const clipH = bandH * scale;
            const x = ml;
            // Map source top-of-band to cursorY.
            const y = cursorY - (pageH - bandIndex * bandH) * scale;
            const clipY = cursorY - clipH;

            page.pushOperators(
                pushGraphicsState(),
                rectangle(x, clipY, drawW, clipH),
                clip(),
                endPath()
            );
            page.drawPage(emb, { x, y, width: drawW, height: drawH });
            page.pushOperators(popGraphicsState());

            cursorY -= clipH;
            if (s < chunk.length - 1) {
                const cutY = cursorY - cutPt / 2;
                drawCutGutter(page, font, cutY, ml, A4_W - mr);
                cursorY -= cutPt;
            }
        }
    }

    const out = await outDoc.save();
    return new Blob([out], { type: "application/pdf" });
}

/**
 * Open PostEx PDF in the native viewer.
 * When settings apply: repack to 4-up (or scale %) with cut gutters — same idea as shipping slips.
 */
export async function openPostExPdfWithLabelSettings(blob, filename = "postex-airway-bill.pdf", options = {}) {
    const settings = await fetchLabelPrintResolved(true);
    let pdfBlob = blob instanceof Blob ? blob : new Blob([blob], { type: "application/pdf" });

    const scale = Math.max(10, Math.min(200, Number(settings.scale_percent) || 100));
    const ml = Math.max(SAFE_LEFT_MM, Number(settings.margin_left_mm) || 0);
    const perPage = slipsPerPage(scale);
    const trackingCount = Math.max(0, Number(options.trackingCount) || 0);

    if (settings.apply_postex_airway) {
        try {
            pdfBlob = await repackPostExPdf(pdfBlob, {
                perPage,
                scalePercent: scale,
                marginLeftMm: ml,
                trackingCount,
            });
        } catch (e) {
            console.warn("PostEx 4-up repack failed; opening original PDF.", e);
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
