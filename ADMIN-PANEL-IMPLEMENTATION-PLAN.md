# Admin Panel — Implementation Plan

## Principles

- Extend existing Hub / Analytics / Settings — no duplicate modules  
- Migrations only when needed; preserve production data  
- Meta calls must use live Graph API (no fake success)  
- Build locally → `npm run build` → git push → cPanel `git pull`

## Wave A (this sprint) — discoverability + Meta measurement

| # | Work | Files |
|---|------|--------|
| A1 | Restore Customer Intelligence sidebar menu | new migration |
| A2 | Sync Meta Ads Insights spend into `marketing_campaign_spends` | `MarketingCampaignService`, Controller, routes, Hub UI |
| A3 | Create Lookalike Audience from segment custom audience | same + Hub Audiences |
| A4 | Fix push-notification `permissionUrl` singular mismatch | `pushNotificationRoutes.js` |

## Wave B — commerce intelligence

| # | Work |
|---|------|
| B1 | Profit / margin report (purchase cost vs delivered order revenue) |
| B2 | Manual stock adjustment with audit note |
| B3 | Surface enterprise Intelligence tabs (RFM, alerts, attribution) in existing dashboard |

## Wave C — Meta depth (credential-dependent)

| # | Work | External dependency |
|---|------|---------------------|
| C1 | Meta OAuth + token refresh | Meta App ID/Secret, redirect URI |
| C2 | Instagram actor / linked IG | Page–IG business link |
| C3 | Meta automation rules | Ads Rules API / custom scheduler |

## Wave D — AI & automation

| # | Work |
|---|------|
| D1 | AI chat tools for ROAS/spend/orders (read-only by default) |
| D2 | Approval gate for budget/status mutations |
| D3 | Configurable alert rules (CPA, token expiry, CAPI failures) |

## Success criteria (Wave A)

- [ ] Intelligence appears in admin sidebar for users with `intelligence` permission  
- [ ] “Sync Meta spend” pulls Graph Insights and upserts daily spend rows  
- [ ] Lookalike create returns real Meta audience id or real Graph error  
- [ ] Push notification routes respect `push-notifications` permission  
- [ ] Docs + tests updated; build pushed
