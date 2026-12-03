# Admin Panel — Test Report

**Date:** 2026-12-03

| Test | Method | Result |
|------|--------|--------|
| Codebase audit inventory | Static analysis (agents + grep) | Pass — documented |
| Routes registered (`sync-meta-spend`, `lookalike`) | Source review of `routes/api.php` | Pass |
| Insights upsert note tag | Source review | Pass (logic present; live Graph not called in CI) |
| Lookalike Graph call shape | Source review | Pass — real POST; errors returned to UI |
| Intelligence menu migration | Migration file review | Pass — idempotent insert/update |
| Push notification permissionUrl | Source review | Pass |
| Frontend build | `npm run build` | *(run in deploy step)* |
| Live Meta Insights sync | Requires production token + linked campaigns | **Not executed here** |
| Live Lookalike create | Requires Meta audience permissions | **Not executed here** |
| Intelligence sidebar after migrate | Needs server migrate + re-login | **Pending deploy** |

Honest rule: Meta Graph operations are only verified when run against a live ad account.

## Wave B (2026-12-03)

| Test | Method | Result |
|------|--------|--------|
| Sales overview profit fields | Source + UI wired | Pass (runtime after deploy) |
| Stock adjust API + modal | Source review | Pass |
| Intelligence Vuex registered | `store/index.js` | Pass |
| RFM/attribution/alerts tabs | Source review | Pass — live data depends on analytics tables |
| Frontend build | `npm run build` | Pass |
| PHPUnit for Wave B | Not added | Not executed |
