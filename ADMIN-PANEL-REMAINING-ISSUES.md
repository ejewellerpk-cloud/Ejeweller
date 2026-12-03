# Admin Panel — Remaining Issues

## Blocked on external setup

| Issue | Need |
|-------|------|
| Meta OAuth | Meta App ID/Secret, redirect URI, business verification |
| Live Insights / Lookalike verification | Valid Marketing token with `ads_read` / `ads_management` + linked campaigns / audiences |
| Instagram actor ID | Page linked to IG professional account |

## Product backlog (not started)

1. Profitability / COGS report  
2. Manual stock adjustment + movement history  
3. Intelligence enterprise UI (RFM, alert rules, attribution already in API)  
4. Coupon product/category scope  
5. PSP refund/void from admin  
6. Meta Ads automation rules  
7. AI assistant: campaign ROAS tools + approval gates  
8. Media / permission naming cleanup  
9. Order status audit trail  
10. Customer tags in CRM module  

## Known limitations of Wave A

- Insights sync only updates Hub campaigns that have `external_campaign_id`  
- Lookalike always re-syncs a new Custom Audience first (safe but can create many audiences)  
- Intelligence menu visible only to administrators who already hold `intelligence` permission  
- Separate Analytics web app remains; this restores **in-admin** Intelligence only
