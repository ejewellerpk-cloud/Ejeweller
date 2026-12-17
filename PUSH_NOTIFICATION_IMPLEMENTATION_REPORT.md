# Push Notification Implementation Report

**Branch:** `fix/push-notification-hardening`  
**Date:** 2026-12-18  
**Baseline audit:** `PUSH_NOTIFICATION_COMPLETE_DEEP_AUDIT.md`

This report documents what was implemented after the deep audit. It does **not** claim 100% delivery reliability. FCM acceptance ≠ confirmed device display.

---

## 1. Issues fixed

| ID | Severity | Fix summary |
|----|----------|-------------|
| PN-001 | CRITICAL | Service-account JSON stored under `storage/app/private/fcm/`; admin API returns status only (no public URL); `fcm:migrate-credentials` artisan command |
| PN-002 | CRITICAL | `AppLibrary::fcmDataBind` is a no-op; static DigiMap SW retained; templates updated as safety net |
| PN-003 | HIGH | Auth watchers on storefront + admin navbars re-init FCM after SPA login |
| PN-004 | HIGH | Transactional ownership transfer; clear other users’ legacy columns; `forceFill` for non-fillable `web_token`/`device_token` |
| PN-005 | HIGH | Messaging SW on Firebase **10.14.1**; FCM removed from PWA `serviceworker.js` |
| PN-006 | HIGH | `SendFcmNotificationJob` + `FcmNotificationDispatcher`; checkout/payment defer push off request |
| PN-007 | HIGH | Circuit breaker on mass UNREGISTERED; SENDER_ID_MISMATCH never mass-deactivates |
| PN-008 | MEDIUM | `loginDataReset` clears local token + best-effort revoke |
| PN-009 | MEDIUM | `order_id` in FCM data; deep links for customer/admin audiences |
| PN-010 | MEDIUM | `notification_events` + `notification_delivery_attempts`; admin delivery summary; client ack API |
| PN-011 | MEDIUM | Skip order status notify when status unchanged; event idempotency keys |
| PN-012 | MEDIUM | Eliminated unsafe SW string concatenation (noop + no rewrite) |
| PN-013 | MEDIUM | Settings save unregisters only messaging SW |
| PN-014 | MEDIUM | Checkout/payment push deferred via `afterResponse` / queue |
| PN-015 | LOW | Banner only succeeds when token present |
| PN-016 | LOW | SKIP_WAITING + install/activate on messaging SW |
| PN-018 | LOW | Shared placeholder interpolator (Urdu/English safe) |
| *(bonus)* | — | Legacy `User::update(web_token)` was a silent no-op due to `$fillable` — fixed with `forceFill` |

## 2. Issues not fully fixed / deferred

| ID | Why |
|----|-----|
| PN-017 | Dead `sendPushNotification` legacy method left in place (unused); safe to delete later |
| PN-019 | Sound URL now relative `/audio/notification.mp3` in payload; absolute APP_URL sound removed |
| PN-020 | Web API keys remain public (Firebase-normal); restrict referrers in GCP Console manually |
| Legacy column removal | Columns kept pending production soak + rollback plan |
| Full browser E2E | Not runtime-tested against live FCM/customers |
| FastCGI `afterResponse` | Still host-dependent; prefer `FCM_QUEUE_CONNECTION=database` + cron worker |
| PWA-bound old tokens | May miss trays until users re-open the app and re-register messaging-scope tokens |

---

## 3. Modified / added file paths (high level)

### Backend (new)
- `config/fcm.php`
- `app/Services/FcmCredentialStore.php`
- `app/Services/FcmNotificationDispatcher.php`
- `app/Services/FcmTokenMask.php`
- `app/Services/NotificationMessageInterpolator.php`
- `app/Jobs/SendFcmNotificationJob.php`
- `app/Models/NotificationEvent.php`
- `app/Models/NotificationDeliveryAttempt.php`
- `app/Http/Controllers/Frontend/PushAckController.php`
- `app/Http/Controllers/Admin/PushDeliveryMonitorController.php`
- `app/Console/Commands/FcmMigrateCredentialsCommand.php`
- `database/migrations/2026_12_18_120000_create_notification_delivery_tables.php`
- `storage/app/private/fcm/.gitignore`
- `storage/app/private/.htaccess`

### Backend (updated)
- `FirebaseService.php`, `UserFcmTokenService.php`, `NotificationService.php`, `PushNotificationService.php`
- `OrderPushNotificationBuilder.php`, `OrderGotPushNotificationBuilder.php`, `OrderTrackingNotificationBuilder.php`
- `OrderService.php`, `FrontendOrderService.php`, `PaymentService.php`
- `NotificationSetting.php`, `NotificationResource.php`, `NotificationRequest.php`
- `AppLibrary.php` (`fcmDataBind` noop)
- `routes/api.php`, `bootstrap/app.php`, `.env.example`

### Frontend
- `resources/js/services/fcmClient.js`
- `FrontendNavBarComponent.vue`, `BackendNavbarComponent.vue`
- `auth.js`, `NotificationPermissionBanner.vue`, `NotificationComponent.vue`
- `PushNotificationListComponent.vue` (delivery metrics)
- `public/firebase-messaging-sw.js`, `public/serviceworker.js`
- `public/firebase-cdn.txt`, `public/firebase-content.txt`
- `resources/js/languages/en.json`
- `public/build/**` (vite build output)

### Tests
- `tests/Unit/FcmTokenMaskTest.php`
- `tests/Unit/NotificationMessageInterpolatorTest.php`
- `tests/Unit/FirebaseServiceClassifyTest.php`
- `tests/Unit/AppLibraryFcmDataBindTest.php`
- `tests/Feature/UserFcmTokenOwnershipTest.php`
- `tests/Feature/FcmCredentialPrivacyTest.php`
- `tests/Feature/FcmDispatchIdempotencyTest.php`

---

## 4. Database migrations

```bash
php artisan migrate --force
# creates notification_events + notification_delivery_attempts

php artisan migrate:rollback --step=1   # rollback of delivery tables only
```

Credential migration (non-destructive copy):

```bash
php artisan fcm:migrate-credentials
# After verify + rotate key in Google Cloud:
php artisan fcm:migrate-credentials --purge-public
```

---

## 5. New environment variables

See `.env.example`:

- `FCM_CREDENTIALS_PATH` (default `private/fcm/service-account.json`)
- `FCM_USE_QUEUE`, `FCM_QUEUE_CONNECTION`, `FCM_QUEUE`
- `FCM_HTTP_TIMEOUT`, `FCM_MAX_RETRIES`, `FCM_OAUTH_CACHE_SECONDS`
- `FCM_DEACTIVATE_CIRCUIT_PCT`, `FCM_DEACTIVATE_CIRCUIT_MIN`

Recommended production (cPanel):

```
QUEUE_CONNECTION=database
FCM_USE_QUEUE=true
FCM_QUEUE_CONNECTION=database
FCM_QUEUE=notifications
```

Ensure `jobs` table exists (Laravel default migration).

---

## 6. Queue worker configuration (cPanel)

1. Set env as above and run `php artisan migrate --force`.
2. Keep existing cron: `* * * * * php …/artisan schedule:run`
3. Scheduler runs `queue:work … --queue=notifications --stop-when-empty --max-time=50` every minute when queue ≠ sync.
4. If `FCM_QUEUE_CONNECTION=sync`, jobs use `afterResponse()` (may be skipped on some FastCGI setups) — **prefer database queue**.

---

## 7. Tests executed (actual results)

```
php artisan test --filter="UserFcmTokenOwnershipTest|FcmCredentialPrivacyTest|FcmDispatchIdempotencyTest|FcmTokenMaskTest|NotificationMessageInterpolatorTest|FirebaseServiceClassifyTest|AppLibraryFcmDataBindTest"

Tests:    12 passed (32 assertions)
```

```
npm run build  →  ✓ built in ~16.6s
php -l on core services → No syntax errors
```

**Not executed:** live FCM sends to real users; full MySQL RefreshDatabase suite (blocked by MySQL-only analytics migrations under sqlite).

---

## 8. Remaining risks

- Public SA JSON may already have been exposed historically → **rotate key** after private migrate.
- Old tokens bound to root PWA SW need client revisit to re-mint.
- `afterResponse` on sync queue is best-effort on FastCGI.
- Ack rate will be low until clients receive `event_uuid` and remain logged in.
- Admin promotion still waits synchronously for FCM stats (intentional UX).

---

## 9. Deployment instructions

1. Deploy code (git pull).
2. `php artisan migrate --force`
3. `php artisan fcm:migrate-credentials`
4. Re-upload service account via Admin → Settings → Notification **or** confirm private file exists.
5. Set `FCM_QUEUE_CONNECTION=database` (and `QUEUE_CONNECTION=database` if appropriate).
6. `php artisan optimize:clear`
7. Verify cron `schedule:run` is active.
8. Admin → Push Notifications → Test Push to **your** device only.
9. After success: rotate Google Cloud key; `php artisan fcm:migrate-credentials --purge-public`

---

## 10. Rollback instructions

1. `git revert` / redeploy previous release.
2. `php artisan migrate:rollback --step=1` (drops delivery audit tables).
3. Restore previous `FirebaseService` / navbar behavior from prior commit.
4. If private credentials missing, re-upload JSON (do not restore public media URLs).

---

## 11. Manual production verification checklist

- [ ] Private path `storage/app/private/fcm/service-account.json` exists and is **not** HTTP-reachable
- [ ] `GET /storage/.../service-account-file.json` returns 404
- [ ] Admin Notification settings save does **not** rewrite DigiMap SW content to legacy `payload.notification` only
- [ ] Storefront: login via SPA (no reload) → Network shows `device-token/web` or soft banner
- [ ] Logout → revoke-current attempted; foreground trays stop
- [ ] Account switch on same browser → previous user’s legacy token cleared
- [ ] Order status change once → one push; repeat same status → no second event
- [ ] Notification click opens `/account/order-details/{id}` (customer) or admin order show
- [ ] Admin Push Center shows FCM accepted / failed / ack rate widgets
- [ ] Queue: with database driver, `jobs` rows appear then clear via schedule
- [ ] Test push only to admin/self — **never blast customers for verification**

---

*End of implementation report.*
