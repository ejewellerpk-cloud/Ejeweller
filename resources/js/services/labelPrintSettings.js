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
 * Open PostEx PDF. 100% = original PDF tab. Otherwise scale via PDF.js print view.
 */
export async function openPostExPdfWithLabelSettings(blob, filename = "postex-airway-bill.pdf") {
    const settings = await fetchLabelPrintResolved(true);
    const pdfBlob = blob instanceof Blob ? blob : new Blob([blob], { type: "application/pdf" });
    const url = window.URL.createObjectURL(pdfBlob);

    const scale = Math.max(10, Math.min(200, Number(settings.scale_percent) || 100));
    const ml = Number(settings.margin_left_mm) || 0;
    const mr = Number(settings.margin_right_mm) || 0;
    const useOriginal =
        !settings.apply_postex_airway || (scale === 100 && ml <= 0 && mr <= 0);

    if (useOriginal) {
        const win = window.open(url, "_blank");
        if (!win) {
            window.URL.revokeObjectURL(url);
            throw new Error("Please allow pop-ups to print airway bills.");
        }
        setTimeout(() => window.URL.revokeObjectURL(url), 120000);
        return win;
    }

    const printWindow = window.open("", "_blank");
    if (!printWindow) {
        window.URL.revokeObjectURL(url);
        throw new Error("Please allow pop-ups to print airway bills.");
    }

    const factor = scale / 100;

    printWindow.document.open();
    printWindow.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${filename}</title>
<style>
@page { size: A4 portrait; margin: 4mm ${mr}mm 4mm ${ml}mm; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; background: #fff; }
.page {
  page-break-after: always;
  width: 100%;
  min-height: 270mm;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow: hidden;
}
.page:last-child { page-break-after: auto; }
.page canvas {
  display: block;
  transform: scale(${factor});
  transform-origin: top center;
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
    for (let i = 1; i <= pdf.numPages; i++) {
      const page = await pdf.getPage(i);
      const viewport = page.getViewport({ scale: 1.5 * (window.devicePixelRatio || 1) });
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
    status.textContent = 'Could not apply scale. Opening original PDF…';
    window.location.href = ${JSON.stringify(url)};
  }
})();
<\/script></body></html>`);
    printWindow.document.close();

    setTimeout(() => window.URL.revokeObjectURL(url), 120000);
    return printWindow;
}
