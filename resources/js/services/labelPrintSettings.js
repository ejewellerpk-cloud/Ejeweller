import axios from "axios";
import {
    PDFDocument,
    PDFName,
    PDFArray,
    StandardFonts,
    rgb,
    pushGraphicsState,
    popGraphicsState,
    rectangle,
    clip,
    endPath,
    decodePDFRawStream,
} from "pdf-lib";
import { shippingSlipPrintCss } from "./onlineOrderShippingSlip";

/** Keeps left border visible (printers clip ~1–2mm). */
const SAFE_LEFT_MM = 3;
/** Scissors gutter between labels — keep clear of label ink. */
const CUT_MM = 6;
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
 * Slips / PostEx labels per A4 page.
 * 100% → up to 4; 75% → force 4; smaller → more.
 */
export function slipsPerPage(scalePercent) {
    const scale = Math.max(10, Math.min(200, Number(scalePercent) || 100));
    if (scale > 115) return 3;
    if (scale >= 75) return 4; // includes admin 75% → exactly 4/page when forced
    if (scale > 55) return 5;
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
 * Decode a page content stream (Flate) via pdf-lib — works in browser + Node.
 */
function decodePageContentText(doc, page) {
    try {
        const streamRef = page.node.get(PDFName.of("Contents"));
        if (!streamRef) return "";
        const looked = doc.context.lookup(streamRef);
        const streams =
            looked instanceof PDFArray
                ? Array.from({ length: looked.size() }, (_, i) => doc.context.lookup(looked.get(i)))
                : [looked];
        let text = "";
        for (const s of streams) {
            if (!s) continue;
            try {
                const bytes = decodePDFRawStream(s).decode();
                text += new TextDecoder("latin1").decode(bytes) + "\n";
            } catch (_) {
                /* skip undecodable stream */
            }
        }
        return text;
    } catch (_) {
        return "";
    }
}

/**
 * Content Y bounds on a PostEx page (PDF coords, origin bottom-left).
 */
function pageContentYExtent(doc, page) {
    const text = decodePageContentText(doc, page);
    if (!text) return null;
    const ys = [];
    for (const m of text.matchAll(/1 0 0 1 ([0-9.-]+) ([0-9.-]+) Tm/g)) {
        ys.push(Number(m[2]));
    }
    for (const m of text.matchAll(/([0-9.-]+) ([0-9.-]+) ([0-9.-]+) ([0-9.-]+) re/g)) {
        const y = Number(m[2]);
        const h = Number(m[4]);
        ys.push(y, y + h);
    }
    if (!ys.length) return null;
    return { yMin: Math.min(...ys), yMax: Math.max(...ys) };
}

/**
 * Per-page band layout from real content — NOT from trackingCount/pageCount average.
 * Mixed PostEx PDFs often have 3-up pages + 1-up pages in the same file; a global
 * average (e.g. 2) splits labels in half and leaves empty right/bottom space.
 */
function detectPageBands(pageH, extent, trackingFallback = 1) {
    if (!extent) {
        const fb = Math.max(1, Math.min(3, trackingFallback));
        if (fb === 1) {
            return { bands: 1, bandH: Math.min(POSTEX_SINGLE_LABEL_H, pageH) };
        }
        return { bands: fb, bandH: pageH / fb };
    }
    const { yMin } = extent;
    // Only upper portion drawn → one sticker on A4 (tight to content — extra
    // bottom pad made CUT gutters look uneven when mixed with 3-up bands).
    if (yMin > pageH * 0.45) {
        const bandH = Math.min(POSTEX_SINGLE_LABEL_H, Math.max(250, pageH - yMin + 10));
        return { bands: 1, bandH };
    }
    // Content near bottom → multi-up
    if (yMin < 120) {
        return { bands: 3, bandH: pageH / 3 };
    }
    if (yMin < pageH * 0.4) {
        return { bands: 2, bandH: pageH / 2 };
    }
    return {
        bands: 1,
        bandH: Math.min(POSTEX_SINGLE_LABEL_H, Math.max(250, pageH - yMin + 10)),
    };
}

/**
 * Fallback when content decode fails: average trackings / pages.
 */
function guessLabelsPerSourcePage(page, trackingCount, pageCount) {
    if (!isA4LikePage(page)) {
        return 1;
    }
    if (trackingCount > 0 && pageCount > 0) {
        const avg = trackingCount / pageCount;
        if (avg >= 2.4) return 3;
        if (avg >= 1.4) return 2;
        return 1;
    }
    return 3;
}

function drawCutGutter(page, font, yCenter, left, right) {
    const gray = rgb(0.35, 0.35, 0.35);
    const text = "CUT";
    const fontSize = 7;
    const textW = font.widthOfTextAtSize(text, fontSize);
    const mid = (left + right) / 2;
    // Keep mark compact so it stays inside the gutter, clear of labels above/below.
    const gap = 12;
    const textLeft = mid - textW / 2;
    const textRight = mid + textW / 2;

    let x = left;
    const dash = 3;
    const gapDash = 3;
    while (x + dash < textLeft - gap) {
        page.drawLine({
            start: { x, y: yCenter },
            end: { x: x + dash, y: yCenter },
            thickness: 0.5,
            color: gray,
        });
        x += dash + gapDash;
    }
    x = textRight + gap;
    while (x + dash < right) {
        page.drawLine({
            start: { x, y: yCenter },
            end: { x: Math.min(x + dash, right), y: yCenter },
            thickness: 0.5,
            color: gray,
        });
        x += dash + gapDash;
    }

    page.drawText(text, {
        x: textLeft,
        y: yCenter - fontSize * 0.35,
        size: fontSize,
        font,
        color: gray,
    });

    // Compact scissors mark (stays within ~±3pt of the cut line)
    const sx = textLeft - 9;
    page.drawCircle({ x: sx - 1.5, y: yCenter + 1.5, size: 1, borderWidth: 0.4, borderColor: gray });
    page.drawCircle({ x: sx - 1.5, y: yCenter - 1.5, size: 1, borderWidth: 0.4, borderColor: gray });
    page.drawLine({
        start: { x: sx, y: yCenter },
        end: { x: sx + 3.5, y: yCenter },
        thickness: 0.4,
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

    const trackingFallback = guessLabelsPerSourcePage(
        srcPages[0],
        trackingCount,
        srcPages.length
    );

    // Per-page band detection from content (handles mixed 3-up + 1-up PDFs).
    const labels = [];
    for (let p = 0; p < srcPages.length; p++) {
        const { width: pageW, height: pageH } = srcPages[p].getSize();
        const extent = pageContentYExtent(srcDoc, srcPages[p]);
        const { bands, bandH } = detectPageBands(pageH, extent, trackingFallback);
        for (let b = 0; b < bands; b++) {
            labels.push({ pageIndex: p, bandIndex: b, bandH, pageW, pageH });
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

    // 100% → width-fill (large). Below 100% (e.g. admin 75%) → force exact perPage slots.
    const forceExactN = Number(scalePercent) < 100;
    const maxBandH = Math.max(...labels.map((l) => l.bandH));
    const sampleW = labels[0].pageW || A4_W;
    const widthScale = (usableW / sampleW) * userScale;
    let n;
    if (forceExactN) {
        n = Math.max(1, perPage);
    } else {
        const fitAtWidth = Math.max(
            1,
            Math.floor((usableH + cutPt) / (maxBandH * widthScale + cutPt))
        );
        n = Math.max(1, Math.min(perPage, fitAtWidth));
    }

    for (let i = 0; i < labels.length; i += n) {
        const page = outDoc.addPage([A4_W, A4_H]);
        const chunk = labels.slice(i, i + n);
        // Same layout band on this page so every CUT gutter is identical.
        // (Mixed 1-up/3-up bandH was the root cause of the 2nd CUT sitting too low.)
        const layoutBandH = Math.max(...chunk.map((l) => l.bandH));
        const slots = chunk.length;
        const cutsOnPage = Math.max(0, slots - 1) * cutPt;

        let scale;
        let slotH;
        if (forceExactN) {
            // Equal slots → exactly perPage labels (e.g. 75% → 4).
            slotH = (usableH - cutsOnPage) / slots;
            scale = Math.min(usableW / sampleW, slotH / layoutBandH) * userScale;
        } else {
            // 100%: width-fill, uniform slotH so every CUT is centered the same.
            scale = widthScale;
            const needH = slots * (layoutBandH * scale) + cutsOnPage;
            if (needH > usableH) {
                scale *= usableH / needH;
            }
            slotH = layoutBandH * scale;
        }

        for (let s = 0; s < chunk.length; s++) {
            const label = chunk[s];
            const emb = embeddedByPage[label.pageIndex];
            const { pageW, pageH, bandIndex, bandH } = label;

            const drawW = pageW * scale;
            const drawH = pageH * scale;
            // Clip to this label's real band, but advance by uniform slotH.
            const clipH = Math.min(bandH * scale, slotH);
            const slotTop = A4_H - mt - s * (slotH + cutPt);
            const x = ml;
            const y = slotTop - (pageH - bandIndex * bandH) * scale;
            const clipY = slotTop - clipH;

            page.pushOperators(
                pushGraphicsState(),
                rectangle(x, clipY, drawW, clipH),
                clip(),
                endPath()
            );
            page.drawPage(emb, { x, y, width: drawW, height: drawH });
            page.pushOperators(popGraphicsState());

            // CUT at the exact center of the uniform gutter between slots.
            if (s < chunk.length - 1) {
                const cutY = slotTop - slotH - cutPt / 2;
                drawCutGutter(page, font, cutY, ml, A4_W - mr);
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
