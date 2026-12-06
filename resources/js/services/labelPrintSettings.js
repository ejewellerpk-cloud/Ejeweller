import axios from "axios";

const DEFAULT_RESOLVED = {
    apply_shipping_slip: true,
    apply_postex_airway: true,
    size_mode: "preset",
    width_in: 2.75,
    height_in: 5.5,
    scale_percent: 100,
    margin_left_mm: 0,
    margin_right_mm: 0,
    margin_top_mm: 0,
    margin_bottom_mm: 0,
    page_mode: "label",
    labels_per_page: 1,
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

export function buildShippingSlipCss(settings) {
    const s = { ...DEFAULT_RESOLVED, ...(settings || {}) };
    if (!s.apply_shipping_slip) {
        return null; // caller uses default CSS
    }

    const w = Number(s.width_in) || 2.75;
    const h = Number(s.height_in) || 5.5;
    const ml = Number(s.margin_left_mm) || 0;
    const mr = Number(s.margin_right_mm) || 0;
    const mt = Number(s.margin_top_mm) || 0;
    const mb = Number(s.margin_bottom_mm) || 0;
    const perPage = Math.max(1, Math.min(6, Number(s.labels_per_page) || 1));
    const pageMode = s.page_mode === "a4" ? "a4" : "label";

    if (pageMode === "label") {
        const slotPct = Math.floor(100 / perPage);
        return `
@page { size: ${w}in ${h}in; margin: ${mt}mm ${mr}mm ${mb}mm ${ml}mm; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
.shipping-slip-page {
  width: 100%;
  height: calc(100% - 0.1mm);
  page-break-after: always;
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  gap: 1mm;
  padding: 0;
}
.shipping-slip-page:last-child { page-break-after: auto; }
.shipping-slip-slot {
  flex: 0 0 ${perPage === 1 ? "100%" : slotPct + "%"};
  min-height: ${perPage === 1 ? "100%" : slotPct + "%"};
  max-height: ${perPage === 1 ? "100%" : slotPct + "%"};
  overflow: hidden;
  display: flex;
}
.shipping-slip-slot--empty { visibility: hidden; pointer-events: none; }
.courier-slip {
  width: 100%;
  height: 100%;
  border: 1px solid #000;
  font-size: 9px;
  line-height: 1.28;
  background: #fff;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.courier-slip__header {
  display: grid;
  grid-template-columns: 1fr 1.1fr 1.4fr auto;
  align-items: center;
  gap: 2px;
  padding: 2px 4px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__brand { font-size: 15px; font-weight: 700; line-height: 1.1; }
.courier-slip__barcode-block { text-align: center; }
.courier-slip__barcode { display: flex; justify-content: center; min-height: 24px; }
.courier-slip__barcode svg { max-width: 100%; height: 24px; }
.courier-slip__barcode-label { font-size: 8px; font-weight: 700; margin-top: 1px; line-height: 1.2; }
.courier-slip__dest-code { font-size: 14px; font-weight: 700; padding: 0 2px; text-align: center; line-height: 1; }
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
  padding: 2px 4px;
  background: #d3d3d3;
  font-size: 9px;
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
  padding: 2px 4px;
  vertical-align: top;
  text-align: left;
  line-height: 1.25;
}
.courier-slip__kv th { font-weight: 400; width: 36%; white-space: nowrap; font-size: 8.5px; }
.courier-slip__kv td { font-weight: 700; font-size: 9px; word-break: break-word; }
.courier-slip__kv--shipment th { width: 40%; }
.courier-slip__kv tr:last-child th, .courier-slip__kv tr:last-child td { border-bottom: none; }
.courier-slip__remarks { text-transform: uppercase; font-size: 8.5px; line-height: 1.25; }
.courier-slip__qr-wrap {
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 2px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__qr { width: 52px; height: 52px; object-fit: contain; display: block; }
.courier-slip__footer {
  border-top: 1px solid #000;
  padding: 3px 4px;
  font-size: 8.5px;
  line-height: 1.3;
  flex: 0 0 auto;
}
.courier-slip__footer strong { margin-right: 3px; }
`;
    }

    // A4 sheet packing
    const slotPct = Math.floor(92 / perPage);
    return `
@page { size: A4 portrait; margin: ${mt}mm ${mr}mm ${mb}mm ${ml}mm; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
.shipping-slip-page {
  width: 100%;
  height: 287mm;
  page-break-after: always;
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  gap: 1.5mm;
  align-items: center;
}
.shipping-slip-page:last-child { page-break-after: auto; }
.shipping-slip-slot {
  flex: 0 0 ${slotPct}%;
  width: ${w}in;
  max-width: 100%;
  height: ${h}in;
  max-height: ${slotPct}%;
  overflow: hidden;
  display: flex;
}
.shipping-slip-slot--empty { visibility: hidden; pointer-events: none; }
.courier-slip {
  width: 100%;
  height: 100%;
  border: 1px solid #000;
  font-size: 9px;
  line-height: 1.28;
  background: #fff;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.courier-slip__header {
  display: grid;
  grid-template-columns: 1fr 1.1fr 1.4fr auto;
  align-items: center;
  gap: 2px;
  padding: 2px 4px;
  border-bottom: 1px solid #000;
}
.courier-slip__brand { font-size: 15px; font-weight: 700; }
.courier-slip__barcode svg { max-width: 100%; height: 24px; }
.courier-slip__dest-code { font-size: 14px; font-weight: 700; }
.courier-slip__body { display: grid; grid-template-columns: 1.35fr 0.95fr 0.85fr; flex: 1; min-height: 0; }
.courier-slip__col { border-right: 1px solid #000; }
.courier-slip__col:last-child { border-right: none; }
.courier-slip__section-title { margin: 0; padding: 2px 4px; background: #d3d3d3; font-size: 9px; font-weight: 700; border-bottom: 1px solid #000; }
.courier-slip__kv { width: 100%; border-collapse: collapse; }
.courier-slip__kv th, .courier-slip__kv td { border-bottom: 1px solid #000; padding: 2px 4px; vertical-align: top; font-size: 8.5px; }
.courier-slip__kv th { font-weight: 400; width: 36%; }
.courier-slip__kv td { font-weight: 700; }
.courier-slip__qr { width: 52px; height: 52px; }
.courier-slip__footer { border-top: 1px solid #000; padding: 3px 4px; font-size: 8.5px; }
`;
}

/**
 * Open PostEx PDF with admin label print geometry (PDF.js canvas print).
 * Falls back to raw PDF tab when settings disabled or PDF.js fails.
 */
export async function openPostExPdfWithLabelSettings(blob, filename = "postex-airway-bill.pdf") {
    const settings = await fetchLabelPrintResolved(true);
    const pdfBlob = blob instanceof Blob ? blob : new Blob([blob], { type: "application/pdf" });
    const url = window.URL.createObjectURL(pdfBlob);

    if (!settings.apply_postex_airway) {
        const win = window.open(url, "_blank");
        if (!win) {
            window.URL.revokeObjectURL(url);
            throw new Error("Please allow pop-ups to print airway bills.");
        }
        return win;
    }

    const w = Number(settings.width_in) || 2.75;
    const h = Number(settings.height_in) || 5.5;
    const ml = Number(settings.margin_left_mm) || 0;
    const mr = Number(settings.margin_right_mm) || 0;
    const mt = Number(settings.margin_top_mm) || 0;
    const mb = Number(settings.margin_bottom_mm) || 0;
    const scalePct = Math.max(10, Math.min(200, Number(settings.scale_percent) || 100));
    const pageMode = settings.page_mode === "a4" ? "a4" : "label";

    const printWindow = window.open("", "_blank");
    if (!printWindow) {
        window.URL.revokeObjectURL(url);
        throw new Error("Please allow pop-ups to print airway bills.");
    }

    const pageCss =
        pageMode === "label"
            ? `@page { size: ${w}in ${h}in; margin: ${mt}mm ${mr}mm ${mb}mm ${ml}mm; }`
            : `@page { size: A4 portrait; margin: ${mt}mm ${mr}mm ${mb}mm ${ml}mm; }`;

    printWindow.document.open();
    printWindow.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${filename}</title>
<style>
${pageCss}
* { box-sizing: border-box; }
body { margin: 0; padding: 0; background: #fff; }
.page {
  page-break-after: always;
  display: flex;
  align-items: flex-start;
  justify-content: flex-start;
  overflow: hidden;
  ${pageMode === "label" ? `width: ${w}in; height: ${h}in;` : "width: 100%; min-height: 270mm;"}
}
.page:last-child { page-break-after: auto; }
.page canvas {
  display: block;
  max-width: 100%;
  max-height: 100%;
  transform: scale(${scalePct / 100});
  transform-origin: top left;
}
.status { padding: 16px; font-family: Arial, sans-serif; font-size: 14px; }
</style></head><body><div class="status" id="status">Preparing airway bill…</div><div id="pages"></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"><\/script>
<script>
(async function () {
  const status = document.getElementById('status');
  const pagesEl = document.getElementById('pages');
  try {
    if (!window.pdfjsLib) throw new Error('PDF engine failed to load');
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    const pdf = await pdfjsLib.getDocument(${JSON.stringify(url)}).promise;
    const targetW = ${w} * 96;
    const targetH = ${h} * 96;
    for (let i = 1; i <= pdf.numPages; i++) {
      const page = await pdf.getPage(i);
      const unscaled = page.getViewport({ scale: 1 });
      const fit = Math.min(targetW / unscaled.width, targetH / unscaled.height);
      const viewport = page.getViewport({ scale: fit * (window.devicePixelRatio || 1) });
      const canvas = document.createElement('canvas');
      canvas.width = viewport.width;
      canvas.height = viewport.height;
      canvas.style.width = (viewport.width / (window.devicePixelRatio || 1)) + 'px';
      canvas.style.height = (viewport.height / (window.devicePixelRatio || 1)) + 'px';
      await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
      const wrap = document.createElement('div');
      wrap.className = 'page';
      wrap.appendChild(canvas);
      pagesEl.appendChild(wrap);
    }
    status.remove();
    setTimeout(function () { window.focus(); window.print(); }, 400);
  } catch (e) {
    status.textContent = 'Could not apply label size. Opening original PDF…';
    window.location.href = ${JSON.stringify(url)};
  }
})();
<\/script></body></html>`);
    printWindow.document.close();

    // Revoke later; print window still needs the blob URL briefly.
    setTimeout(() => window.URL.revokeObjectURL(url), 120000);
    return printWindow;
}
