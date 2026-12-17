# Push Notification Production Readiness Report

**Date:** 2026-12-18  
**Basis:** Code-traced second-level audit of the implementation in `PUSH_NOTIFICATION_IMPLEMENTATION_REPORT.md`  
**Method:** Static analysis of current source + local `.env` inspection + unit/feature test history from the prior turn  
**Not claimed:** Live FCM sends, browser/device OS tray tests, or production cPanel queue observation (cPanel terminal required login; not executed this turn)

**Verdict: NOT fully production-ready for reliable near-real-time customer delivery.**  
Architecture is substantially hardened, but hosting/queue defaults and measurement gaps mean delivery can be delayed by up to ~60 seconds (or silently skipped on sync/`afterResponse` FastCGI paths) until production env + cron worker + credential migration are verified on the server.

---

## 1. Critical remaining issues

| ID | Severity | Issue | Exact location | Impact |
|----|----------|-------|----------------|--------|
| PR-001 | CRITICAL | Local/default queue still `QUEUE_CONNECTION=sync`; no `FCM_QUEUE_*` in `.env` | `.env` line 18; `config/fcm.php` 20–22 falls back to `QUEUE_CONNECTION` | Order pushes use nested `afterResponse()` — on FastCGI can be **skipped entirely** (silent miss) |
| PR-002 | CRITICAL | Database-queue worker is **cron every minute**, not a persistent daemon | `bootstrap/app.php` 166–176: `queue:work … --stop-when-empty --max-time=50` → `everyMinute()` | Expected wait **0–60s** before FCM is even contacted; **not real-time** |
| PR-003 | HIGH | Checkout wraps push dispatch in outer `afterResponse` before queue insert | `FrontendOrderService::dispatchOrderNotificationsAfterResponse` 516–535 | Extra delay + FastCGI skip risk before job is durable in `jobs` table |
| PR-004 | HIGH | Production deploy/migrate/credentials may not have run | Prior turn: cPanel login wall | Code on `main` ≠ confirmed live worker/credentials/tables |
| PR-005 | HIGH | Latency timestamps were incomplete before this audit | Added migration `2026_12_18_140000_…` — must be migrated on server | Cannot measure real queue wait until migration applied + traffic observed |
| PR-006 | HIGH | Background SW does not call push-ack (no auth in SW) | `public/firebase-messaging-sw.js` showTray; ack only from `fcmClient.js` foreground | Device display rate undercounts closed-tab deliveries |
| PR-007 | MEDIUM | Empty token arrays still create pending events | `FcmNotificationDispatcher::createEvent` | Noise in audit tables; status may stay `pending` forever |
| PR-008 | MEDIUM | Job retries: backoff `[5,30,120]` but cron worker may not be running when delay fires | `SendFcmNotificationJob::backoff` 28–31 vs minute cron | Retries may wait until next cron drain; effective retry delay >> configured |
| PR-009 | MEDIUM | Historical public SA JSON exposure | `FcmCredentialStore` + prior audit PN-001 | Key rotation still required if ever public |
| PR-010 | LOW | Legacy PWA-bound tokens | Old registrations against `/serviceworker.js` | Background trays miss until re-register |

---

## 2. Queue latency — event → queue → worker → FCM

### 2.1 Complete flow (order / checkout)

```
Order placed / status changed
  → FrontendOrderService::dispatchOrderNotificationsAfterResponse (afterResponse #1)
      → SendOrderPush::dispatch (sync listener)
          → OrderPushNotificationBuilder::send
              → FcmNotificationDispatcher::dispatchAsync
                  → NotificationEvent row (created_at = event_created_at)
                  → queued_at stamped
                  → IF fcm.queue_connection != sync:
                        SendFcmNotificationJob → jobs table
                     ELSE:
                        afterResponse #2 → job handle inline
  → [wait for schedule:run]  ← ONLY when database/redis queue
  → php artisan queue:work --queue=notifications --stop-when-empty --max-time=50
      → worker_started_at
      → FirebaseService::sendNotification (per token, 12s timeout each)
      → fcm_accepted_at / finished_at
  → Browser SW / onMessage (not observable server-side until ack)
      → device_received_at / client_clicked_at (ack API)
```

**Admin promotion/test:** `dispatchSync` → inline FCM in the HTTP request (no cron wait). Fast for admins; still sequential per token.

### 2.2 Does notification wait for next cron?

| Config | Waits for cron? |
|--------|-----------------|
| `FCM_QUEUE_CONNECTION=database` (recommended) | **Yes** — up to next `schedule:run` (~1 minute) |
| `FCM_QUEUE_CONNECTION=sync` (current local `.env`) | **No cron** — relies on `afterResponse`; may never run on FastCGI |

### 2.3 Worst-case cron-related delay

| Phase | Worst case (database queue + minute cron) |
|-------|-------------------------------------------|
| Event → queued_at | ~milliseconds (same request / afterResponse) |
| Queue wait (queued_at → worker_started_at) | **~60 seconds** (just missed cron tick) |
| Worker → FCM (N tokens × ≤12s sequential) | N × 12s (e.g. 20 admin tokens → up to 240s inside one worker run; job may be killed at `--max-time=50`) |
| Transient retry | Backoff 5+30+120s **plus** waiting for subsequent cron drains |
| **Practical “user felt” delay to FCM accept** | **~1–60s queue wait + send time**; **not sub-second** |

**Critical conflict:** `--max-time=50` can kill a long multicast mid-flight; remaining tokens may not send until a retry/new event. File: `bootstrap/app.php` 167–172.

### 2.4 Continuous worker vs once per minute

**Once per minute, stop-when-empty.** There is **no** persistent `queue:work` daemon in this design. Between cron runs, jobs sit in `jobs` table.

### 2.5 Retry / timeout / failed_jobs

| Mechanism | Behavior |
|-----------|----------|
| HTTP timeout | 12s per token (`config/fcm.php` `http_timeout`) |
| Job tries | `max_retries+1` (default 4) |
| Backoff | 5s, 30s, 120s |
| Failed jobs | Laravel `failed_jobs` table exists (`0001_01_01_000002_create_jobs_table.php`) |
| Stuck jobs | Possible if worker dies mid-job; `retry_after` default 90s in `config/queue.php` |
| Monitor | Admin summary now exposes `pending_jobs` / `failed_jobs` counts when tables exist |

**Actual failed_jobs / stuck job counts on production: NOT queried this turn** (no production DB shell).

---

## 3. Hosting compatibility (cPanel)

### Observed / inferred

- Deploy path historically: git pull under `public_html` + `php artisan optimize:clear`.
- Cron pattern already documented for `schedule:run`.
- Shared hosting typically **cannot** run forever `queue:work` as a systemd service.
- Local `.env`: `QUEUE_CONNECTION=sync` — if production mirrors this, FCM depends on FastCGI `afterResponse`.

### Exact recommended configuration for this host

```bash
# .env (production)
QUEUE_CONNECTION=database
FCM_USE_QUEUE=true
FCM_QUEUE_CONNECTION=database
FCM_QUEUE=notifications
FCM_HTTP_TIMEOUT=12
FCM_MAX_RETRIES=3

# Cron (existing)
* * * * * php /home/<user>/public_html/artisan schedule:run >> /dev/null 2>&1
```

Ensure migrations applied:

```bash
cd public_html
php artisan migrate --force
php artisan fcm:migrate-credentials
php artisan optimize:clear
```

Optional improvement (still not “real-time”, but safer than 50s hard stop):

```text
# Prefer slightly longer drain window if PostEx cron + FCM share the minute
queue:work database --queue=notifications --stop-when-empty --max-time=45 --sleep=1
```

Or split: dedicated cron every minute **only** for notifications (already scheduled).

**Do not claim real-time delivery** with this hosting model. Market as **near-real-time with typical ≤60s queue wait**.

---

## 4. FCM delivery (code verification)

### OAuth + caching

- `FirebaseService::getAccessToken()` — Cache key `fcm.oauth.access_token`, TTL `fcm.oauth_cache_seconds` (default 3300).
- Credentials via `FcmCredentialStore::resolveReadablePath()` (private path preferred; legacy public media fallback logs warning).

### Project ID / SA match

- Project ID from Settings `notification_fcm_project_id`.
- SA JSON must be for the **same** GCP project. Mismatch → `SENDER_ID_MISMATCH` classified as **config**, **not** mass-deactivate (circuit / PN-007).

### Error classification (`FirebaseService::classifyTokenError`)

| Class | Codes / patterns | Token action |
|-------|------------------|--------------|
| unregistered | UNREGISTERED, REGISTRATION-TOKEN-NOT-REGISTERED, NOT_FOUND+TOKEN | Soft deactivate (circuit-breaker protected) |
| sender_mismatch | SENDER_ID_MISMATCH | **No** deactivate |
| config | bare NOT_FOUND | **No** deactivate |
| transient | UNAVAILABLE, INTERNAL, QUOTA_EXCEEDED, TIMEOUT, CONNECTION | Retry via job throw |
| permanent | else (e.g. INVALID_ARGUMENT) | Fail attempt; keep token |

### Multi-device

- Audience resolves all active `user_fcm_tokens` (+ legacy merge with ownership checks).
- Send loop is **sequential unique tokens** — multi-device works; latency grows linearly.

### Acceptance vs display

`FirebaseService` result explicitly documents: **accepted ≠ tray displayed**. Client ack is optional and foreground-biased.

---

## 5. Browser / device scenarios (code expectation vs OS limits)

**Runtime browser tests: NOT executed this turn.** Table is code-expected behavior only.

| Scenario | Expected from code | Browser/OS limitation |
|----------|--------------------|------------------------|
| Tab open + focused | `onMessage` → `showPushTray` + toast | OS Focus Assist / Do Not Disturb may suppress |
| Tab open, background | Messaging SW `onBackgroundMessage` | OK on Chromium if permission granted |
| Browser minimized | Same as background | OK if browser process alive |
| Browser completely closed | SW can still show (Chromium) | **Safari/iOS heavily restricted**; Windows may kill background |
| User logged out | Token revoke best-effort; listener detached | Push may still arrive until FCM token revoked/deactivated |
| SPA login no reload | Auth watcher → `initFirebaseMessaging` | Requires permission already granted or soft banner |
| Account switch shared browser | Ownership transfer + legacy clear | Must complete register POST for new user |
| Multiple devices one account | Multiple active token rows | Each device needs own permission + getToken |

Unsupported / unreliable platforms (not project bugs): iOS Safari non-PWA, private browsing, denied permission, battery savers killing SW.

---

## 6. Delivery measurement

### Timestamps now modeled

| Field | Table | Set where |
|-------|-------|-----------|
| `event_created_at` | `notification_events.created_at` | Event insert (`FcmNotificationDispatcher::createEvent`) |
| `queued_at` | `notification_events` | `dispatchAsync` / `dispatchSync` |
| `worker_started_at` | `notification_events` | `SendFcmNotificationJob::handle` |
| `fcm_accepted_at` | events + attempts | After successful FCM HTTP accept |
| `device_received_at` | attempts | Push-ack `displayed` / `clicked` |
| `notification_clicked_at` | attempts.`client_clicked_at` | Push-ack `clicked` |

Migration: `database/migrations/2026_12_18_140000_add_notification_delivery_latency_timestamps.php`

Admin API (`PushDeliveryMonitorController::summary` / `events`) exposes:

- event_to_queue_avg  
- queue_wait_avg  
- queue_to_fcm_avg  
- event_to_fcm_avg  
- device_ack_avg  
- pending_jobs / failed_jobs  

### Formulas

```
event_to_queue   = queued_at − created_at
queue_wait       = worker_started_at − queued_at
queue_to_fcm     = fcm_accepted_at − worker_started_at
device_ack       = device_received_at − fcm_accepted_at
fcm_accept_rate  = accepted_attempts / total_attempts
display_ack_rate = displayed_attempts / accepted_attempts   # NOT delivery proof for background-only
```

### Actual measured latencies from production traffic

**None available this turn.** No production DB query; no live send. After deploy + migrate + self-test only, read Admin → Push Center delivery summary.

---

## 7. Actual test results (honest)

| Test | Result |
|------|--------|
| Prior unit/feature suite (12 tests) | Passed in previous implementation turn |
| Live FCM HTTP to Google | **Not executed** |
| Admin test push to self | **Not executed** |
| Browser open/background/closed | **Not executed** |
| Production `jobs` / `failed_jobs` counts | **Not executed** |
| cPanel `git pull` + migrate | **Blocked** — cPanel login required |

---

## 8. Queue worker configuration (summary)

```
Mode:        Cron-driven drain (NOT persistent)
Command:     queue:work {FCM_QUEUE_CONNECTION} --queue=notifications --stop-when-empty --max-time=50 --sleep=1
Schedule:    everyMinute(), withoutOverlapping(2)
Condition:   fcm.use_queue && fcm.queue_connection !== 'sync'
File:        bootstrap/app.php
Job:         App\Jobs\SendFcmNotificationJob
Dispatcher:  App\Services\FcmNotificationDispatcher
```

---

## 9. Expected notification delay (what to tell stakeholders)

| Path | Typical | Worst case |
|------|---------|------------|
| Admin Test / Promotion (`dispatchSync`) | Sub-second to few seconds (token count) | N × 12s |
| Order push with **database** queue + healthy cron | **~0–60s** + send time | ~60s wait + long multicast; retries longer |
| Order push with **sync** + working FastCGI afterResponse | Seconds after HTTP ends | **Never** if afterResponse skipped |

**Do not advertise “instant push” on this host.**

---

## 10. Production deployment checklist

- [ ] `git pull origin main` on server
- [ ] `php artisan migrate --force` (includes latency timestamp migration)
- [ ] `php artisan fcm:migrate-credentials`
- [ ] Confirm `storage/app/private/fcm/service-account.json` exists; public media URL 404
- [ ] Set `FCM_QUEUE_CONNECTION=database` and `QUEUE_CONNECTION=database`
- [ ] Confirm cron `schedule:run` every minute
- [ ] `php artisan optimize:clear`
- [ ] Rotate Google SA key if historical public exposure
- [ ] Admin **Test Push → Me only** (not customers)
- [ ] Confirm `notification_events.queued_at` / `worker_started_at` / `fcm_accepted_at` populate
- [ ] Confirm `jobs` drains within ~1 minute
- [ ] Check `failed_jobs` empty for `notifications` queue
- [ ] SPA login without reload registers token
- [ ] Background tab shows tray (Chromium)
- [ ] Accept ≤60s typical delay as hosting reality

---

## 11. Is the system ready for production?

| Criterion | Status |
|-----------|--------|
| Security hardening (private SA, no SW rewrite) | Ready **after** server migrate + rotate |
| Correctness (ownership, deep links, idempotency) | Code-ready |
| Observability timestamps | Code-ready **after** new migration |
| Near-real-time delivery on cPanel | **No** — minute cron; document SLA |
| Sync default / FastCGI risk | **Blocker** until production env uses database queue |
| Confirmed device delivery | **Not proven** — no live browser FCM tests this turn |
| Customer blast safety | Do not enable broad promos until self-test passes |

### Final answer

**Conditionally ready for limited production use (admin self-test + gradual order pushes) only after:**

1. Production env switches to **database** FCM queue,  
2. Migrations + private credentials confirmed on server,  
3. One successful admin self-test with timestamps showing queue_wait ≤ ~60s and FCM accepted,  

**Not ready** to claim reliable real-time push or verified tray display for all customers.

---

## 12. Files / functions responsible (quick index)

| Concern | File / function |
|---------|-----------------|
| Async dispatch | `FcmNotificationDispatcher::dispatchAsync` |
| Sync admin send | `FcmNotificationDispatcher::dispatchSync` |
| Worker | `SendFcmNotificationJob::handle` |
| FCM HTTP | `FirebaseService::sendNotification` / `getAccessToken` / `classifyTokenError` |
| Cron worker | `bootstrap/app.php` schedule |
| Checkout deferral | `FrontendOrderService::dispatchOrderNotificationsAfterResponse` |
| Latency columns | migration `2026_12_18_140000_…` |
| Metrics API | `PushDeliveryMonitorController` |
| Client ack | `PushAckController`, `fcmClient.acknowledgePushClientEvent` |
| Background display | `public/firebase-messaging-sw.js` |

---

*End of production readiness report. No customer test notifications were sent. No production data was modified.*
