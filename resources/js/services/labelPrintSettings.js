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

/** Small pad around detected ink so borders/QR are not clipped. */
const INK_PAD_PT = 3;

/**
 * Tight ink bounding box of drawn PostEx content (not full A4 whitespace).
 * Ignores origin placeholders so L/R/T/B page margins are excluded.
 */
function pageInkBounds(doc, page) {
    const text = decodePageContentText(doc, page);
    if (!text) return null;
    const { width: pageW, height: pageH } = page.getSize();
    const xs = [];
    const ys = [];

    for (const m of text.matchAll(/1 0 0 1 ([0-9.-]+) ([0-9.-]+) Tm/g)) {
        const x = Number(m[1]);
        const y = Number(m[2]);
        if (x >= 10 && y >= 10 && x <= pageW - 2 && y <= pageH - 2) {
            xs.push(x);
            ys.push(y);
        }
    }
    for (const m of text.matchAll(/([0-9.-]+) ([0-9.-]+) ([0-9.-]+) ([0-9.-]+) re/g)) {
        const x = Number(m[1]);
        const y = Number(m[2]);
        const w = Number(m[3]);
        const h = Number(m[4]);
        if (Math.abs(w) < 3 && Math.abs(h) < 3) continue;
        const x2 = x + w;
        const y2 = y + h;
        if (Math.max(x, x2) < 5 || Math.max(y, y2) < 5) continue;
        xs.push(x, x2);
        ys.push(y, y2);
    }
    for (const m of text.matchAll(/([0-9.-]+) 0 0 ([0-9.-]+) ([0-9.-]+) ([0-9.-]+) cm/g)) {
        const a = Number(m[1]);
        const d = Number(m[2]);
        const e = Number(m[3]);
        const f = Number(m[4]);
        if (Math.abs(a) < 5 && Math.abs(d) < 5) continue;
        if (Math.abs(a - 1) < 0.01 && Math.abs(d - 1) < 0.01 && Math.abs(e) < 1 && Math.abs(f) < 1) {
            continue;
        }
        xs.push(e, e + Math.abs(a));
        ys.push(f, f + Math.abs(d));
    }
    if (!xs.length) return null;
    return {
        xMin: Math.min(...xs),
        xMax: Math.max(...xs),
        yMin: Math.min(...ys),
        yMax: Math.max(...ys),
    };
}

/**
 * Build crop rects for labels on one source page — **data area only**
 * (strips PostEx A4 L/R/T/B whitespace). Multi-up splits the ink Y-range.
 */
function extractLabelCrops(pageW, pageH, ink, trackingFallback = 1) {
    const pad = INK_PAD_PT;
    if (!ink) {
        const fb = Math.max(1, Math.min(3, trackingFallback));
        if (fb === 1) {
            const h = Math.min(POSTEX_SINGLE_LABEL_H, pageH);
            return [{ srcX: 0, srcY: pageH - h, srcW: pageW, srcH: h }];
        }
        const bandH = pageH / fb;
        return Array.from({ length: fb }, (_, i) => ({
            srcX: 0,
            srcY: pageH - (i + 1) * bandH,
            srcW: pageW,
            srcH: bandH,
        }));
    }

    const xMin = Math.max(0, ink.xMin - pad);
    const xMax = Math.min(pageW, ink.xMax + pad);
    const yMin = Math.max(0, ink.yMin - pad);
    const yMax = Math.min(pageH, ink.yMax + pad);
    const srcW = Math.max(1, xMax - xMin);
    const inkH = Math.max(1, yMax - yMin);

    // Single sticker on A4 (content only in upper portion)
    if (ink.yMin > pageH * 0.45) {
        return [{ srcX: xMin, srcY: yMin, srcW, srcH: inkH }];
    }

    let bands = 1;
    if (ink.yMin < 120) bands = 3;
    else if (ink.yMin < pageH * 0.4) bands = 2;

    if (bands === 1) {
        return [{ srcX: xMin, srcY: yMin, srcW, srcH: inkH }];
    }

    // Split ink block into equal vertical bands (top → bottom)
    const bandH = inkH / bands;
    return Array.from({ length: bands }, (_, i) => ({
        srcX: xMin,
        srcY: yMax - (i + 1) * bandH,
        srcW,
        srcH: bandH,
    }));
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
 * Rebuild PostEx PDF: crop **ink/data only** (not full A4 margins), pack with CUT gutters.
 *
 * Crop root cause: scaling/clipping full page width+top band kept empty L/R/T margins
 * inside each label. We measure ink bounds and clip that rectangle only.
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

    // Each label = tight crop rect { srcX, srcY, srcW, srcH } on a source page.
    const labels = [];
    for (let p = 0; p < srcPages.length; p++) {
        const { width: pageW, height: pageH } = srcPages[p].getSize();
        const ink = pageInkBounds(srcDoc, srcPages[p]);
        const crops = extractLabelCrops(pageW, pageH, ink, trackingFallback);
        for (const crop of crops) {
            labels.push({ pageIndex: p, pageW, pageH, ...crop });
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
    const maxSrcH = Math.max(...labels.map((l) => l.srcH));
    const sampleW = Math.max(...labels.map((l) => l.srcW));
    const widthScale = (usableW / sampleW) * userScale;
    let n;
    if (forceExactN) {
        n = Math.max(1, perPage);
    } else {
        const fitAtWidth = Math.max(
            1,
            Math.floor((usableH + cutPt) / (maxSrcH * widthScale + cutPt))
        );
        n = Math.max(1, Math.min(perPage, fitAtWidth));
    }

    for (let i = 0; i < labels.length; i += n) {
        const page = outDoc.addPage([A4_W, A4_H]);
        const chunk = labels.slice(i, i + n);
        const layoutH = Math.max(...chunk.map((l) => l.srcH));
        const layoutW = Math.max(...chunk.map((l) => l.srcW));
        const slots = chunk.length;
        const cutsOnPage = Math.max(0, slots - 1) * cutPt;

        // Scale so N labels + CUT gutters fit; do NOT stretch slots to fill the page.
        let scale;
        if (forceExactN) {
            const maxByH = (usableH - cutsOnPage) / (slots * layoutH);
            const maxByW = usableW / layoutW;
            scale = Math.min(maxByW, maxByH) * userScale;
        } else {
            scale = (usableW / layoutW) * userScale;
            const needH = slots * (layoutH * scale) + cutsOnPage;
            if (needH > usableH) {
                scale *= usableH / needH;
            }
        }

        // Pack from top: label → CUT → label → … leftover blank stays at page bottom.
        let cursorTop = A4_H - mt;
        for (let s = 0; s < chunk.length; s++) {
            const label = chunk[s];
            const emb = embeddedByPage[label.pageIndex];
            const { pageW, pageH, srcX, srcY, srcW, srcH } = label;

            const destW = srcW * scale;
            const destH = srcH * scale;
            const destX = ml;
            const destY = cursorTop - destH;

            const pageDrawX = destX - srcX * scale;
            const pageDrawY = destY - srcY * scale;

            page.pushOperators(
                pushGraphicsState(),
                rectangle(destX, destY, destW, destH),
                clip(),
                endPath()
            );
            page.drawPage(emb, {
                x: pageDrawX,
                y: pageDrawY,
                width: pageW * scale,
                height: pageH * scale,
            });
            page.pushOperators(popGraphicsState());

            cursorTop = destY;
            if (s < chunk.length - 1) {
                const cutY = cursorTop - cutPt / 2;
                drawCutGutter(page, font, cutY, ml, A4_W - mr);
                cursorTop -= cutPt;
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
