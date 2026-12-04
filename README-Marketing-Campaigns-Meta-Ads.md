# Shopperzz / eJeweller — Marketing Campaigns, Ad Sets & Ads (Meta)

**Stack:** Laravel API + Vue 3 Campaign Hub + Meta Marketing API (Graph v21.0)  
**Admin UI:** Campaign Hub (`resources/js/components/admin/campaigns/CampaignHubComponent.vue`)  
**Core service:** `app/Services/MarketingCampaignService.php`  
**Permission:** `campaigns` (Sanctum)  
**Purpose of this doc:** Full current-system explanation of Campaign → Ad Set → Ad for developers and operators. Describes **this project’s real code**.

---

## 1. Big picture

Shopperzz Campaign Hub manages Meta ads in three layers that mirror Ads Manager:

```
Campaign (shell)
  └── Ad Set (budget + targeting + products + creatives plan)
        └── Ad(s) (one creative per selected image/video, or carousel)
```

**Recommended operator flow:**

```
1. Create Hub campaign (name, objective, products, UTMs)
2. Push Campaign → Meta creates PAUSED campaign shell only
3. Plan Ad Sets → local drafts (1 product = 1 ad set by default)
4. Review planner (images, CTA, placements, budget, landing)
5. Push Ads → Meta ad sets + ads created as PAUSED
6. Activate campaign / ad sets / ads from Hub (or Ads Manager)
```

Important rules:

| Rule | Behavior |
|------|----------|
| First Meta push | Creates **campaign shell only** — never auto-pushes ad sets |
| Draft planning | One draft ad set per unassigned campaign product |
| Budgets | Live on **ad sets**, not campaign Advantage budget sharing |
| New creatives | Created **PAUSED**; operator turns them on |
| Ad names on Meta | **Product title** (not campaign/ad set name) |
| Landing URL | **Product page** `/product/{slug}` — homepage `/` is ignored |

---

## 2. Data model

### 2.1 `marketing_campaigns`

| Field | Role |
|-------|------|
| `name` | Hub + Meta campaign name |
| `channel` | `meta` / `facebook` / `instagram` (Meta push only for these) |
| `objective` | Hub objective → mapped to Meta `OUTCOME_*` |
| `status` | `draft`, `paused`, `active`, etc. (Hub) |
| `utm_*` | Tracking params for creatives / analytics |
| `landing_path` | Campaign-level default (ad-set landing overrides for ads) |
| `daily_budget` | Soft cap used when suggesting ad-set budgets |
| `external_campaign_id` | Meta campaign ID after shell push |
| `notes` | Operator / system notes |

**Relations**

- `products()` — `marketing_campaign_product` (campaign catalog selection)
- `adsets()` — planned / pushed ad sets
- `spends()` — optional manual spend logs

**Computed**

- `utm_query` — query string from UTM fields
- `tracking_url` — `app.url + landing_path + ?utm_…`

### 2.2 `marketing_campaign_adsets`

| Field | Role |
|-------|------|
| `name` | Local / Meta **ad set** name (often `Campaign · Product`) |
| `product_id` | Primary product |
| `is_draft` | True until successfully pushed |
| `external_adset_id` | Meta ad set ID |
| `external_ad_id` / `external_creative_id` | First created ad/creative (reference) |
| `status` | Hub status (`PAUSED` / `ACTIVE`) |
| `meta_effective_status` | Last synced Meta effective status |
| `meta_ads` | Cached list of Meta ads under this ad set |
| `daily_budget` | Meta ad-set daily budget (major currency, e.g. PKR) |
| Economics columns | `selling_price`, `discount_percent`, `effective_price`, `buying_price`, `shipping_cost`, `margin`, `max_cpa`, `margin_share_pct`, `budget_reason` |
| `targeting` | JSON planner settings (see §4) |
| `last_error` | Last Meta/planner error |
| `last_synced_at` | Last live sync from Meta |

**Relations**

- `products()` — `marketing_campaign_adset_product` (1..n products per ad set)
- `product()` — primary product
- `campaign()` — parent campaign

Helpers:

- `isPushed()` → `external_adset_id` present
- `isActive()` → status `ACTIVE`

### 2.3 Ads (Meta objects, not a Hub table)

Ads are created on Meta and mirrored in `meta_ads` JSON on the ad set. Hub can pause/activate individual Meta ads by ID.

### 2.4 Supporting tables

| Table | Purpose |
|-------|---------|
| `marketing_campaign_product` | Products linked to a campaign |
| `marketing_campaign_adset_product` | Products linked to an ad set |
| `marketing_campaign_spends` | Manual spend / impressions / clicks rows |

---

## 3. Campaign Hub UI (tabs)

Admin route / menu: **Campaigns** (`url: campaigns`).

| Tab | What it does |
|-----|----------------|
| **Campaigns** | CRUD campaigns, Meta connection badge, push shell, open planner, activate/pause, sync live |
| **Plan / Push Ads** (workspace) | Per-campaign ad-set planner: creatives, budget, targeting, push |
| **Performance** | Spend vs orders / attributed metrics for Hub campaigns |
| **Funnel** | Session → product → cart → purchase for Hub UTM campaigns |
| **Recovery** | Catalog / sync recovery tools |
| **Audiences** | Export / sync customer segments to Meta custom audiences |
| **Catalog** | Meta product catalog sync status & bulk actions |

---

## 4. Ad set `targeting` JSON (planner)

Stored on `marketing_campaign_adsets.targeting`. Important keys:

| Key | Meaning |
|-----|---------|
| `landing_path` | Preferred path for **single-product** ad sets (`/product/{slug}`). Homepage `/` is treated as empty and replaced with product URL on push/save. |
| `geo_locations` | e.g. `{ "countries": ["PK"] }` |
| `age_min` / `age_max` / `preferred_age_max` | Age controls; Advantage+ audience forces Meta `age_max` 65 |
| `targeting_automation.advantage_audience` | Advantage+ audience flag |
| `genders` | Optional Meta gender list |
| `placements` | Hub keys (`facebook_feed`, `instagram_reels`, …) or `automatic` |
| `placements_manual` | Operator locked placements vs auto-from-media |
| `call_to_action` | Meta CTA type (default `ORDER_NOW`) |
| `creative_format` | `one` \| `multi` \| `carousel` |
| `copy_template_id` | Built-in copy pack: `cod_order` (default), `sale_urgency`, `social_proof`, `quality_style`, `short_clean`, `custom` |
| `primary_text` | Meta primary text (supports `{{name}}` `{{price}}` `{{old_price}}` `{{discount}}` `{{cta}}`) |
| `headline` | Meta headline under creative |
| `link_description` | Meta grey description under headline |
| `creative_media_ids` | `{ "productId": [mediaId, …] }` selected gallery images |
| `creative_video_ids` | `{ "productId": [videoId, …] }` uploaded product videos |

### Creative formats

| Format | Push behavior |
|--------|----------------|
| `one` | First selected image **or** first selected video → one ad |
| `multi` | Each selected image/video → its own ad |
| `carousel` | Cards from selected images across products; needs **≥ 2** cards; max 10 cards per ad (extras split). Soft-falls back to `multi` if fewer than 2 images |

### Default placements

- Image products → Facebook Feed + Instagram Feed  
- Video present → Feed + Reels (FB/IG)  
- `automatic` → omit Meta placement fields (Advantage+ placements)

---

## 5. End-to-end lifecycle

### 5.1 Create campaign (Hub only)

`POST /api/admin/campaigns`

Required: `name`, optional objective/channel/UTMs/`product_ids`.

- Default channel: `meta`
- Default objective: `sales` (legacy `conversions` / `catalog` normalized to `sales`)
- `utm_campaign` auto-slugified from name if empty (unique)

Campaign is a **shell** until Meta push. Budgets and landing for ads are finalized per ad set.

### 5.2 Plan ad sets

`POST /api/admin/campaigns/{campaign}/plan-adsets`  
Body: `{ "reset": false }` (optional)

Logic (`planAdsets`):

1. Require at least one campaign product  
2. Optionally delete unpushed drafts if `reset`  
3. For each campaign product **not already assigned** to an ad set → create draft  
4. Default: **1 product → 1 ad set**

Draft creation (`createDraftAdset`):

- Name: `{Campaign} · {Product}`  
- Status: `PAUSED`, `is_draft = true`  
- Economics: margin-safe daily budget (§6)  
- Targeting: auto gender/geo heuristics + product landing path for single-product sets  
- Sync products onto pivot table  

### 5.3 Edit ad set (planner)

`PUT|PATCH|POST /api/admin/campaigns/{campaign}/adsets/{adset}`

Editable while draft: name, daily budget, targeting, product membership.

**After Meta push** (has `external_adset_id`):

- Full restructure blocked unless force  
- Allowed local patches: creatives, format, CTA, placements, `landing_path`  
- Then use **Update creatives on Meta** (`refresh-creatives`) to recreate ads  

Other planner actions:

| Action | Endpoint |
|--------|----------|
| Copy ad set | `POST .../adsets/{adset}/copy` (`target_campaign_id` optional) |
| Move ad set | `POST .../adsets/{adset}/move` (`target_campaign_id`, optional `pause_source`) |
| Move product | `POST .../adsets/move-product` |
| Add product | `POST .../adsets/{adset}/products` |
| Remove product | `DELETE .../adsets/{adset}/products/{product}` |
| Delete ad set | `DELETE .../adsets/{adset}` (`delete_from_meta` optional) |

### 5.4 Push campaign shell to Meta

`POST /api/admin/campaigns/{campaign}/push-meta`

Creates Meta campaign only:

- Status: **PAUSED**  
- `is_adset_budget_sharing_enabled = false`  
- Objective mapping:

| Hub objective | Meta objective |
|---------------|----------------|
| `sales` / `catalog` / `conversions` | `OUTCOME_SALES` |
| `traffic` | `OUTCOME_TRAFFIC` (forced to **SALES** if products exist) |
| `awareness` | `OUTCOME_AWARENESS` |
| `engagement` | `OUTCOME_ENGAGEMENT` |
| `leads` | `OUTCOME_LEADS` |
| `app_promotion` | `OUTCOME_APP_PROMOTION` |

Then runs `planAdsets` locally. Ad sets are **not** pushed yet.

If `external_campaign_id` already set → returns `already_exists` and tells operator to use Push Ads.

### 5.5 Push ads (ad sets + creatives)

`POST /api/admin/campaigns/{campaign}/attach-meta-ads`  
Optional body: `{ "adset_ids": [1,2] }` to push a subset.

Requires:

- Meta Marketing API token + Ad Account ID (Facebook CAPI settings)  
- Meta Page ID  
- Campaign already has `external_campaign_id`  
- Billing / payment method healthy (Hub checks Meta billing status)

For each draft ad set:

1. Create Meta ad set (daily budget in minor units, e.g. PKR × 100)  
2. Sales ad sets default **Customer lifecycle strategy** → `ad_set_goal.type = 0` (**Get conversions from all audiences** / BROAD). Falls back if the ad account does not support the field.  
3. Apply targeting / placements  
3. Create ads via `createAdsForDraftInMetaAdset`  
4. Mark draft pushed; store external IDs + `meta_ads` snapshot  

**Ad naming (Meta ad + creative):** product title only  
Examples: `Gold Ring`, `Gold Ring · img 2`, `Gold Ring · video`

**Landing URL:** `https://{store}/product/{slug}?utm_…`  
- Ad-set `landing_path` may override for **single-product** sets  
- `/` or site root is **ignored** (product page used)  
- Multi-product sets: each creative uses its own product URL  
- Carousel parent “see more” link uses first product card link (not homepage)

**UTM / tracking:**

- Link query from campaign UTMs  
- `utm_content` = product slug  
- Also set Meta creative `url_tags` for Ads Manager Tracking  

Creatives:

- Images uploaded to Meta as JPEG (`image_hash`) — WebP alone is unreliable  
- Uploaded product videos resolved/uploaded for video ads  
- CTA defaults to `ORDER_NOW` with fallbacks (`SHOP_NOW`, `LEARN_MORE`) if Meta rejects  
- Ad copy defaults to **COD · Order Now** template; planner can switch packs or write custom primary/headline/description. Tokens (`{{name}}` `{{price}}` …) fill per product at push time.

All new ads: **PAUSED**.

### 5.6 Refresh creatives on Meta (edit from site → push)

`POST /api/admin/campaigns/{campaign}/adsets/{adset}/refresh-creatives`  
Body: `{ "activate": false }` (default) or `{ "activate": true }` for **Save & Push Live**

1. Pause existing Meta ads in the ad set  
2. Recreate creatives from current planner selection (copy template, images, CTA, format)  
3. If `activate: true` → new ads created **ACTIVE** and ad set enabled  
4. Update Hub references  

Hub planner buttons: **Update on Meta (Paused)** and **Save & Push Live**.

### 5.6b Copy / Move ad sets across campaigns

| Action | Behavior |
|--------|----------|
| Copy (same campaign) | New local draft with same products / targeting / budget |
| Copy → other campaign | Draft on target + products linked to that campaign catalog |
| Move draft → other campaign | Reassigns Hub row to target campaign |
| Move pushed → other campaign | Meta cannot move ad sets between campaigns — Hub copies a draft to target and can pause the source on Meta |

Use after changing images/format/CTA/copy on a pushed ad set.

### 5.7 Status controls

| Scope | Endpoint | Behavior |
|-------|----------|----------|
| Campaign | `POST .../{campaign}/status` `{ status: ACTIVE\|PAUSED }` | Updates Meta campaign and cascades to pushed ad sets + ads |
| Ad set | `POST .../adsets/{adset}/status` | Updates Meta ad set (+ related ads as implemented) |
| Single ad | `POST .../adsets/{adset}/ads/{metaAdId}/status` | Pause/activate one Meta ad |

### 5.8 Sync from Meta

| Endpoint | Purpose |
|----------|---------|
| `POST /api/admin/campaigns/sync-meta-live` | Refresh live statuses across Hub campaigns |
| `POST /api/admin/campaigns/{campaign}/sync-adsets` | Sync that campaign’s ad sets / ads from Meta |
| `GET /api/admin/campaigns/{campaign}/verify-meta` | Verify remote campaign exists / matches |

---

## 6. Margin-safe budget engine

`computeProductAdEconomics()` protects against burning margin:

```
effective_price = offer price after discount window
margin = effective_price − buying_price − shipping_cost
max_cpa = 35% of margin
daily_budget ≈ capped suggestion from max_cpa / margin / campaign cap
```

Guards:

- Selling / effective price required  
- Margin must be **≥ PKR 50**  
- Max CPA must be **≥ PKR 20**  
- Daily budget never below Meta PKR minimum (~250) enforced in service  
- Missing buying price → assume **50% of effective** (flagged in reason)  
- Multi-product ad set → **lowest / safest** budget among products  

`budget_reason` stores a human-readable explanation shown in the planner.

---

## 7. Meta credentials & prerequisites

Configured under **Admin → Settings → Facebook CAPI** (used by Campaign Hub):

| Setting | Use |
|---------|-----|
| Marketing API access token | Graph calls |
| Ad Account ID | `act_…` for campaigns/adsets/ads/images |
| Page ID | Required for link/video creatives |
| Pixel ID | Used in some optimization attempts for Sales |

Hub endpoints:

- `GET /api/admin/campaigns/meta/status` — token, account, billing health  
- `GET /api/admin/campaigns/meta/pages`  
- `GET /api/admin/campaigns/meta/campaigns`  

Push Ads is blocked when Meta billing / payment method is missing.

---

## 8. API map (admin)

Base: `/api/admin/campaigns` (auth + `campaigns` permission).

### Campaign CRUD & Meta shell

| Method | Path | Action |
|--------|------|--------|
| GET | `/` | List / paginate |
| POST | `/` | Create |
| GET | `/{campaign}` | Show (with products + adsets) |
| PUT/PATCH/POST | `/{campaign}` | Update |
| DELETE | `/{campaign}` | Delete (`delete_from_meta` optional) |
| POST | `/{campaign}/push-meta` | Create Meta campaign shell |
| POST | `/{campaign}/attach-meta-ads` | Push draft ad sets + ads |
| POST | `/{campaign}/status` | ACTIVE / PAUSED cascade |
| GET | `/{campaign}/verify-meta` | Verify remote campaign |
| POST | `/{campaign}/sync-adsets` | Sync ad sets from Meta |

### Ad sets & ads

| Method | Path | Action |
|--------|------|--------|
| POST | `/{campaign}/plan-adsets` | Build / refresh drafts |
| PUT/PATCH/POST | `/{campaign}/adsets/{adset}` | Update planner fields |
| POST | `/{campaign}/adsets/{adset}/copy` | Duplicate as draft |
| POST | `/{campaign}/adsets/{adset}/refresh-creatives` | Recreate Meta ads |
| POST | `/{campaign}/adsets/{adset}/status` | Ad set status |
| POST | `/{campaign}/adsets/{adset}/ads/{metaAdId}/status` | Single ad status |
| POST | `/{campaign}/adsets/move-product` | Move product between ad sets |
| POST | `/{campaign}/adsets/{adset}/products` | Add product |
| DELETE | `/{campaign}/adsets/{adset}/products/{product}` | Remove product |
| DELETE | `/{campaign}/adsets/{adset}` | Delete ad set |

### Insights / catalog / audiences

| Method | Path | Action |
|--------|------|--------|
| GET | `/performance` | Performance rollup |
| GET | `/attribution` | Attribution report |
| GET | `/funnel` | Funnel for Hub campaigns |
| GET | `/catalog` | Catalog feed helpers |
| GET | `/audiences` | Audience segments |
| GET | `/audiences/export` | CSV export |
| POST | `/audiences/sync` | Sync segment to Meta |
| GET/POST | `/products…`, `/catalog/…`, `/recovery/…` | Product prepare/validate/sync & recovery |

### Spends

| Method | Path | Action |
|--------|------|--------|
| POST | `/{campaign}/spends` | Add spend row |
| DELETE | `/spends/{spend}` | Delete spend row |

---

## 9. Key source files

| Path | Responsibility |
|------|----------------|
| `app/Services/MarketingCampaignService.php` | All Hub ↔ Meta business logic |
| `app/Http/Controllers/Admin/MarketingCampaignController.php` | HTTP API |
| `app/Http/Requests/MarketingCampaignRequest.php` | Campaign validation |
| `app/Http/Resources/MarketingCampaignResource.php` | API shape for Hub |
| `app/Models/MarketingCampaign.php` | Campaign model + UTMs |
| `app/Models/MarketingCampaignAdset.php` | Ad set model |
| `app/Models/MarketingCampaignSpend.php` | Spend rows |
| `resources/js/components/admin/campaigns/CampaignHubComponent.vue` | Full admin UX |
| `routes/api.php` (`admin/campaigns` group) | Route registration |

---

## 10. Operator checklist

1. **Settings:** Meta token, Ad Account, Page ID, Pixel (for Sales), payment method on Meta.  
2. **Products:** Correct slug, images (and optional uploaded videos), selling/buying/shipping for margin math.  
3. **Create campaign** → attach products → Save.  
4. **Push Campaign** → confirm PAUSED shell in Ads Manager.  
5. **Plan / Push Ads** → review each draft (images, CTA, placements, budget, landing).  
6. Confirm landing preview is `/product/...`, not homepage.  
7. **Push Ads** → wait for progress; ads appear PAUSED under each ad set.  
8. Confirm Meta **ad names** are product titles.  
9. Activate campaign / ad sets / ads when ready.  
10. Use **Sync** / **Update creatives** when changing media after push.

---

## 11. Troubleshooting

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Push Campaign OK but no ads on Meta | Shell-only by design | Use Plan / Push Ads |
| “billing required” | No Meta payment method | Fix billing in Business Manager, refresh Hub Meta status |
| Creative failed / image errors | WebP/local upload issue | Ensure readable product media; service converts to JPEG |
| Carousel won’t push | &lt; 2 selected images | Add images or switch to Multi |
| Ads land on homepage | Old `landing_path: /` | Re-save planner / re-push; homepage overrides are ignored in current code |
| Ad named like campaign | Old push code | Re-push / Update creatives (current code uses product title) |
| Traffic objective rejected | Product traffic shells unstable | Hub forces Sales when products exist |
| Budget too low Meta error | Below account minimum | Service retries with higher budget; check currency mins |
| Already pushed | `external_campaign_id` set | Don’t re-push shell; push ads or sync |

---

## 12. Design principles (current product intent)

1. **Plan locally, push deliberately** — never surprise-spend.  
2. **Campaign = shell; Ad set = money + audience; Ad = creative.**  
3. **Margin-first budgets** — protect contribution margin before scale.  
4. **Product-centric creatives** — name and land on the product, not the brand homepage.  
5. **PAUSED by default** — human activation is required.  
6. **Hub is source of planning; Meta is source of live delivery status** — sync when in doubt.

---

*Last aligned with Campaign Hub + `MarketingCampaignService` behavior including product-title Meta ad naming and product-page landing enforcement.*

---

## 13. Measurement add-ons (Wave A)

| Action | Endpoint / UI |
|--------|----------------|
| Pull Meta Ads Insights into Hub spend | `POST /api/admin/campaigns/sync-meta-spend` — Performance tab → **Sync Meta spend** |
| Lookalike from customer segment | `POST /api/admin/campaigns/audiences/lookalike` — Audiences → **Create lookalike** (1% / PK default) |

Spend rows from Insights use `notes = meta-insights-sync` and upsert by campaign + date. ROAS still pairs that spend with **UTM-attributed** store orders (not Meta-reported purchases).
