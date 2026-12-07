# Label Print — Shipping Slip + PostEx Airway Bill

Admin **Size %** se shipping slip print aur PostEx AWB PDF dono control hote hain: kitna chhota/bara, page pe kitne labels, left/right margin, scissors **CUT** gutters.

---

## 1. Admin UI

**Path:** Admin → Settings → **Label / Slip Print Size**

| Setting | Key | Default | Meaning |
|---------|-----|---------|---------|
| Apply to shipping slip | `label_print_apply_shipping_slip` | Enable | Print Slip pe % + 4-up CSS |
| Apply to PostEx airway | `label_print_apply_postex_airway` | Enable | PostEx PDF browser mein repack |
| **Size %** | `label_print_scale_percent` | `100` | Content scale (10–200) |
| Left margin (mm) | `label_print_margin_left_mm` | `3` | Printer edge safe inset |
| Right margin (mm) | `label_print_margin_right_mm` | `0` | Right inset |
| Reset to original | — | — | Sets % = 100, left = 3, right = 0 |

**Resolved API:** `GET admin/setting/label-print/resolved`  
→ `{ apply_shipping_slip, apply_postex_airway, scale_percent, margin_left_mm, margin_right_mm, is_original }`

Backend: `app/Services/LabelPrintSettingsService.php`  
Frontend service: `resources/js/services/labelPrintSettings.js`  
Settings UI: `resources/js/components/admin/settings/LabelPrint/LabelPrintComponent.vue`

---

## 2. Size % → labels per page

Shared helper: `slipsPerPage(scalePercent)`

| Size % | Target / page |
|--------|----------------|
| > 115 | 3 |
| **75 – 115** | **4** |
| 56 – 74 | 5 |
| ≤ 55 | 6 |

- **100%** = full-width labels (PostEx naturally ~2–3/page because label height ~300pt).
- **75%** = force **exactly 4** labels per A4 (equal slots + shrink to fit).
- Smaller % = more labels / page.

---

## 3. Shipping slip (HTML print)

**When:** Online order → Print shipping slip (if `apply_shipping_slip`).

**Flow:**
1. `fetchLabelPrintResolved()` → settings
2. `buildShippingSlipCss(settings)` → print CSS
3. Slips chunked with `slipsPerPage`; between slips: scissors + dashed **CUT** row (`CUT_MM` = 6mm)

**Scale inside each slot:**
```text
factor = min(1, (scale_percent / 100) * (3 / perPage) * 0.98)
```
CSS `transform: scale(factor)` + `transform-origin: top left` so content top-left aligned (not centered).

**Key files:**
- `labelPrintSettings.js` → `buildShippingSlipCss`, `slipsPerPage`
- `OnlineOrderShippingSlipPrintComponent.vue`
- `onlineOrderShippingSlip.js` (base slip CSS)

---

## 4. PostEx airway bill (PDF repack)

**When:** Order show / bulk → open PostEx AWB (if `apply_postex_airway`).

**Entry:** `openPostExPdfWithLabelSettings(blob, filename, { trackingCount })`

```
PostEx API PDF (blob)
        │
        ▼
repackPostExPdf(...)     ← pdf-lib, client-side
        │
        ▼
Native browser PDF viewer (blob URL)
```

Server PDF ko change nahi karti — browser download ke baad **repack** hota hai.

### 4.1 Why we cannot “just scale the A4 page”

PostEx often returns **full A4** with the real label only in the **top ~1/3** (rest blank), ya **3 labels stacked** on one A4.

Agar poora A4 chhote slot mein scale ho: label (sirf top band) **bahut chhota** dikhta hai.

**Fix:** har source page se **ink/data bounding box** measure karo, sirf woh rectangle crop/clip karo (L/R/T/B page margins hatao), phir slot mein draw.

### 4.2 Ink crop (data area only)

Content stream decode (`decodePDFRawStream`) → tight ink box (`xMin/xMax/yMin/yMax`).

Typical single-label PostEx page:

| | Full A4 | Ink / data (approx) |
|--|---------|---------------------|
| Width | 595 pt | ~552 pt (L≈24, R≈19 empty) |
| Height | 842 pt | ~248 pt (top sticker only) |

| Content pattern | Crops |
|-----------------|-------|
| Ink only upper half | **1** crop = padded ink rect |
| Ink near bottom | **3** equal bands inside ink Y-range (same ink X) |
| Mid span | **2** bands inside ink Y-range |

`trackingCount` se trailing empty bands truncate.

### 4.3 Packing rules

Constants: A4 `595.28 × 841.89` pt, `CUT_MM = 6`, safe left ≥ 3mm.

| Admin % | Mode | Behavior |
|---------|------|----------|
| **100** | Width-fill | Scale ≈ page width; pack jitne fit hon (cap `perPage`); uniform `slotH` |
| **&lt; 100** (e.g. **75**) | Force exact N | Equal slots = `perPage` (75% → **4**); scale = fit slot × userScale |

**Uniform slot stride (CUT fix):**  
Same page pe `layoutH = max(srcH)`, `layoutW = max(srcW)`.  
CUT har gutter ke **exact center** pe: `cutY = slotTop - slotH - cutPt/2`.

**Draw:** embed full source page → clip to **data rect** → `drawPage` positioned so `(srcX,srcY,srcW,srcH)` maps into the slot (top-left).  
Is se empty A4 margins label ke saath scale nahi hote.

### 4.4 Call sites

| UI | Tracking hint |
|----|----------------|
| `OnlineOrderShowComponent` → open AWB | `trackingCount: 1` |
| `OnlineOrderListComponent` → bulk AWB | `trackingCount: ids.length` |

---

## 5. End-to-end diagram

```
┌─────────────────────┐
│ Admin Size % / mm   │  Settings → label_print_*
└──────────┬──────────┘
           │ resolved API
           ▼
┌─────────────────────┐
│ labelPrintSettings  │
│  slipsPerPage()     │
│  buildShippingSlipCss│──► Shipping slip HTML print (CSS scale + CUT)
│  openPostExPdf…     │──► PostEx PDF repack (pdf-lib clip + CUT)
└─────────────────────┘
```

---

## 6. Practical tips

| Goal | Setting |
|------|---------|
| Largest readable PostEx labels | **100%** (~2–3 / page) |
| Exactly 4 PostEx labels / page | **75%** |
| More than 4 / page | **55–70%** |
| Original PostEx look (no repack) | Disable “PostEx airway bill” apply |
| Left border cut off on printer | Keep left margin ≥ **3mm** |

---

## 7. Key source files

| File | Role |
|------|------|
| `resources/js/services/labelPrintSettings.js` | % logic, slip CSS, PostEx `repackPostExPdf` |
| `resources/js/components/admin/settings/LabelPrint/LabelPrintComponent.vue` | Admin form |
| `app/Services/LabelPrintSettingsService.php` | Persist + `resolved()` |
| `app/Http/Requests/LabelPrintRequest.php` | Validation |
| `OnlineOrderShippingSlipPrintComponent.vue` | Slip print |
| `OnlineOrderShowComponent.vue` / `OnlineOrderListComponent.vue` | Open PostEx AWB |

---

## 8. Known constraints

1. **CropBox-only crop unreliable** with pdf-lib `drawPage` — is liye clip + full-page embed use hota hai.
2. PostEx label height ~⅓ A4 → **100% pe physically 4 full-width labels fit nahi** hote; 4 ke liye % kam (75%) lazmi.
3. Repack **client-side** hai; popup blocker allow hona chahiye.
4. Agar `apply_postex_airway` off → original PostEx PDF as-is open hoti hai.
