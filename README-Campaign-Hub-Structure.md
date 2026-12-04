# Campaign Hub — Structure Guide (Campaign → Ad set → Ad)

**UI:** Admin → Campaigns (Campaign Hub)  
**Component:** `resources/js/components/admin/campaigns/CampaignHubComponent.vue`  
**API / Meta logic:** `app/Services/MarketingCampaignService.php`  
**Related deep dive:** [README-Marketing-Campaigns-Meta-Ads.md](./README-Marketing-Campaigns-Meta-Ads.md)

This document describes the **current Hub browsing & editing structure** (Ads Manager style).

---

## 1. Hierarchy (same idea as Meta Ads Manager)

```
Campaigns tab
│
├─ Level 1 · Campaigns
│     open →
├─ Level 2 · Ad sets   (sirf us campaign ke)
│     open →
└─ Level 3 · Ads       (sirf us ad set ke)
```

| Level | Kya dikhta hai | Open / Edit |
|-------|----------------|-------------|
| **Campaign** | Name, status, spend, ad-set/ad counts | Open → Ad sets list |
| **Ad set** | Thumbnails, budget, live/draft, ad counts | Open → Ads list · **Edit** → scoped ad-set editor |
| **Ad** | Thumbnail, status, Meta id | **Edit** → scoped ad view · Enable / Pause |

Breadcrumb: `Campaigns / {Campaign} / {Ad set}` + **Back**.

---

## 2. Level 1 — Campaigns

**Path:** Campaign Hub → **Campaigns** tab (default).

Har campaign card / row par:

| Action | Result |
|--------|--------|
| Open / Ad sets | Level 2 — us campaign ke ad sets |
| Enable all / Pause all | Campaign + nested ad sets + ads On/Off on Meta (linked campaigns) |
| Plan / Push Ads | Full planner for **all** ad sets of this campaign |
| Push Meta | Pehli dafa Meta pe campaign **shell** (PAUSED) |
| Edit | Campaign workspace (name, objective, products, UTMs) |
| Ads Manager | Meta Ads Manager deep link |
| Delete | Hub record (optional Meta delete) |

**Refresh Meta** — live status / ads snapshot sync.

---

## 3. Level 2 — Ad sets

**Path:** Campaign open → Ad sets list.

Har ad set row:

| Action | Result |
|--------|--------|
| Row click / chevron | Level 3 — us ad set ke ads |
| **Edit** | Planner **sirf isi ad set** ke liye (baaki ad sets hide) |
| Enable / Pause | Sirf yeh ad set on Meta |
| Plan / Push Ads (toolbar) | Campaign-wide planner |

Thumbnails = product / creative previews for that ad set.

Empty state → **Plan / Push Ads** se drafts banao.

---

## 4. Level 3 — Ads

**Path:** Ad set open → Ads list.

Toolbar: ad-set status, **Edit ad set** (scoped planner).

Har ad row:

| Action | Result |
|--------|--------|
| **Edit** | Planner focus — **sirf yeh ad** (dusri ads hide) |
| Enable / Pause | Sirf yeh Meta ad |

Thumbnails = Meta creative thumb (fallback: product / selected creative image).

---

## 5. Editors (scoped — “apna apna”)

Jab editor / planner khulta hai, **sirf selected item** dikhta hai (Ads Manager jaisa).

### 5.1 Campaign editor

- Name, objective, channel, products, UTMs, notes  
- Landing / budget detail **ad set** level pe configure hota hai  
- Save → Hub; Meta shell alag **Push Meta** se

### 5.2 Ad set editor (scoped)

Open: Ad sets list → **Edit**, ya Ads toolbar → **Edit ad set**.

Is mode mein:

- Sirf **ek** ad set card  
- Audience, budget, CTA, placements, copy templates  
- Product creatives (images / videos), landing path  
- Meta ads list (Enable / Pause / Open one ad)  
- **Copy / Move** picker  
- **Update creatives on Meta** (full refresh — purani ads pause + nayi)  
- **All ad sets** → poora campaign plan  
- **Back** → browse list

### 5.3 Ad editor (scoped)

Open: Ads list → **Edit**, ya planner ads panel → **Open**.

- Sirf **woh ek ad**  
- Enable / Pause  
- Ad-set context available; baaki ads hidden  
- Back → ad-set focus (saari ads), phir list

### 5.4 Full campaign planner

Open: Campaign → **Plan / Push Ads**.

- Saari ad sets ek jagah  
- Drafts push (Meta pe **PAUSED**)  
- Edit dabane par focus usi ad set par chala jata hai  
- Reset 1:1, Sync from Meta, Refresh

---

## 6. Copy / Move structure

Planner ad set → **Copy / Move** → 2-step picker:

```
1) Campaigns     →  current + baaki Meta campaigns
2) Destination
      ├─ New ad set in this campaign   → naya draft copy
      └─ Existing ad set               → products merge into that ad set
```

| Destination | Behavior |
|-------------|----------|
| **New ad set** | Poora ad set draft copy (products, targeting, budget, creatives plan) |
| **Draft ad set** | Products (+ missing creative picks) merge |
| **On-Meta ad set** | Merge allowed. **Naye ads Meta pe PAUSED add**; **purani ads pause/edit nahi**; ad-set targeting rewrite nahi |
| **Move → other campaign** | Draft reassign; pushed = copy draft + source pause (Meta cross-campaign move nahi) |
| **Move → existing ad set** | Merge, phir source draft delete / source pause |

---

## 7. Status controls (kahan kya)

| Control | Scope |
|---------|--------|
| Campaign Enable all / Pause all | Campaign + all ad sets + all ads (Meta) |
| Ad set Enable / Pause | Us ad set (Meta) |
| Ad Enable / Pause | Sirf woh ad (Meta) |

Naye creatives default **PAUSED** — operator Enable se live karta hai.

---

## 8. Visual map (operator)

```
┌─────────────────────────────────────────────────────────┐
│  Campaigns                                              │
│  ┌─────────────┐  ┌─────────────┐                       │
│  │ Campaign A  │  │ Campaign B  │  …                    │
│  │ [Ad sets]   │  │ [Ad sets]   │                       │
│  └──────┬──────┘  └─────────────┘                       │
└─────────┼───────────────────────────────────────────────┘
          ▼
┌─────────────────────────────────────────────────────────┐
│  Ad sets · Campaign A                                   │
│  ┌──────────────────────────────────────────────────┐   │
│  │ 🖼 Ad set 1  [Edit] [Enable] →                    │   │
│  │ 🖼 Ad set 2  [Edit] [Pause]  →                    │   │
│  └──────────────────────────────────────────────────┘   │
└─────────┬───────────────────────────────────────────────┘
          ▼
┌─────────────────────────────────────────────────────────┐
│  Ads · Ad set 1                                         │
│  ┌──────────────────────────────────────────────────┐   │
│  │ 🖼 Ad A  [Edit] [Enable]                          │   │
│  │ 🖼 Ad B  [Edit] [Pause]                           │   │
│  └──────────────────────────────────────────────────┘   │
│  Toolbar: [Edit ad set] [Enable/Pause ad set]           │
└─────────────────────────────────────────────────────────┘
          ▼ Edit
┌─────────────────────────────────────────────────────────┐
│  Scoped editor                                          │
│  · Ad set editor → targeting, creatives, Copy/Move      │
│  · Ad editor     → status only for that ad              │
└─────────────────────────────────────────────────────────┘
```

---

## 9. Quick rules

1. Browse hamesha **ek level** — campaign → ad sets → ads.  
2. Edit hamesha **scoped** — jo open kiya, sirf wahi.  
3. **Plan / Push Ads** = multi ad-set planning / first Meta push of drafts.  
4. Copy into on-Meta ad set = **append PAUSED ads**; existing ads untouched.  
5. “Update creatives on Meta” (full) = purani ads pause + nayi creatives (alag action).  
6. Pixel / CAPI / payments is structure se alag rehte hain — touch mat karo jab tak zaroorat na ho.

---

## 10. Deploy (Shopperzz)

After Hub UI/API changes:

```bash
cd public_html && git pull origin main && php artisan optimize:clear
```

Frontend build locally: `npm run build` (includes `public/build`).
