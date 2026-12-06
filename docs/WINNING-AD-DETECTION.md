# AI Winning Ad Detection

**Pipeline (non-negotiable):** Live Meta Graph Insights (`level=ad`) → upsert `marketing_ad_insight_dailies` → compute `marketing_ad_verdicts` → Hub **Winning Ads** tab.

Never scores from equal-share Product P&L or invents Meta purchases.

## Operator

1. Admin → Campaigns → **Winning Ads**
2. Click **Refresh & Detect** (live pull + classify)
3. Review badges: Testing / Winner / Average / Loser / Fatigued
4. Review **suggestions only** — the system never auto-pauses or auto-scales.
5. Admin clicks **Approve** to apply (pause loser / +20% scale / mark refresh) or **Dismiss**

Columns are dual-labeled: **Meta ROAS** (Ads Manager purchases) vs **Store ROAS** (Hub UTM, when mapped).

**No auto-stop:** cron/`campaigns:winning-ads-sync` only live-fetches + scores. Meta status/budget change only after admin Approve.

## APIs

| Method | Path | Purpose |
|--------|------|---------|
| POST | `/api/admin/campaigns/winning-ads/refresh` | Live fetch → detect → board |
| GET | `/api/admin/campaigns/winning-ads?window=7d` | Last board (`synced_at`, `stale`) |
| POST | `/api/admin/campaigns/sync-ad-insights` | Live insights only (`detect=1` optional) |
| POST | `/api/admin/campaigns/winning-ads/recommendations/{id}/approve` | Apply |
| POST | `/api/admin/campaigns/winning-ads/recommendations/{id}/dismiss` | Dismiss |

## CLI

```bash
php artisan campaigns:winning-ads-sync --window=7d
```

## Thresholds (site settings keys)

- `site_winning_ads_min_days` (default 3)
- `site_winning_ads_min_spend` (default 1500)
- `site_winning_ads_min_impressions` (default 1000)
- `site_winning_ads_soft_purchases` / `strong_purchases`
- `site_winning_ads_roas_floor` / `winner_mult` / `loser_spend`

## UTM

New creatives set `utm_term` = creative short id (`m{mediaId}` / `v{videoId}`) while `utm_content` remains product slug for existing funnel.

## Deploy

```bash
cd public_html && git pull origin main && php artisan migrate --force && php artisan optimize:clear
```
