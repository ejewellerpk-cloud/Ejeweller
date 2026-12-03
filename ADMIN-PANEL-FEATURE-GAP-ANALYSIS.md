# Admin Panel — Feature Gap Analysis

**Date:** 2026-12-03

Legend: **F** Fully · **P** Partial · **M** Missing · **B** Broken · **I** Improve · **D** Duplicate

| Feature | Status | Location | Issues | Priority | Action |
|---------|--------|----------|--------|----------|--------|
| Product CRUD + variants + SEO | F | `admin/products/*` | Bulk delete weak | Low | Keep |
| Categories / brands / attributes | F | settings + standalone | No SEO on cat/brand | Low | Later |
| Stock list | P | `admin/stock` | No adjust UI | Med | Later |
| Low stock alerts | F | Dashboard | Not linked to PO | Low | Later |
| Online orders + bulk | F | `onlineOrders/*` | No status audit trail | Med | Later |
| Customers CRM | P | `customers/*` | No tags; RFM elsewhere | Med | Later |
| Coupons | P | `coupons/*` | No product scope | Med | Later |
| Returns / refunds | P | two modules | Wallet only, no PSP | Med | Later |
| Sales / product reports | P | reports | No margin/COGS | High | Phase 5 |
| Dashboard | F | `dashboard/*` | — | — | Keep |
| Meta Campaign Hub | F/P | `CampaignHubComponent` | Insights/lookalike/OAuth gaps | High | Extend |
| Meta OAuth | M | — | Manual tokens | High | External app review needed |
| Meta Ads Insights → spend | M→I | spends table | Manual only | **Critical** | **Implement now** |
| Custom audiences sync | P | Hub Audiences | Works | — | Keep |
| Lookalike audiences | M | — | — | **High** | **Implement now** |
| Catalog sync | F | MetaCatalog* | — | — | Keep |
| Pixel + CAPI | F | FbCapi* | Deploy/migrate ops | — | Keep |
| Cart recovery | P | CartRecovery* | Needs enterprise tables | Med | Document |
| Intelligence UI | P | `/admin/intelligence` | No sidebar | **High** | **Restore menu** |
| Intelligence enterprise APIs | P | Analytics APIs | UI incomplete | High | Phase 5 UI |
| AI assistant | P | Backend AI | Not marketing-aware | Med | Phase 6 |
| Meta automation rules | M | — | — | Med | Phase 6 |
| IG actor linking | M | creatives use Page | — | Med | Later |
| Push notif route perms | B | router modules | singular vs plural | Low | Fix |
| Media permission naming | I | media route | mismatch | Low | Fix |
| Separate Analytics app | D | external | Overlaps Intelligence | — | Keep both; link |

## Recommended implementation order

1. Restore Intelligence sidebar + wire discoverability  
2. Meta Insights spend sync → real ROAS  
3. Lookalike creation from synced custom audiences  
4. Profitability report (COGS from purchases × delivered orders)  
5. Stock adjustment + low-stock → purchase draft  
6. Intelligence advanced UI (RFM, alerts, attribution already in API)  
7. Meta OAuth (needs Meta App credentials)  
8. Automation rules + AI campaign suggestions (approval-gated)
