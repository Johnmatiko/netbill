# NetBill analysis — original vs improved

## Verdict on the original
A good *shape* (multi-tenant, ledger, M-Pesa, RADIUS, RouterOS) but the core loop **pay → get online was not wired**, and it could not be installed.

### Blockers (nothing worked end-to-end)
| # | Finding | Fix |
|---|---|---|
| 1 | `database/schema.sql` was **empty**; ~35 files (README, cron jobs, most admin/provider pages, `portal/packages.php`, …) were 0 bytes | Full schema + seed written; empty stubs replaced by working pages |
| 2 | `api/mpesa.php` and `api/radius.php` required `config/config.php`, which doesn't exist → fatal error on every callback | Single bootstrap `config/app.php` |
| 3 | M-Pesa callback looked payments up by the wrong reference, used fixed positions in `CallbackMetadata`, ignored failures (payments stuck PENDING forever) and had **no authentication** | Match on `CheckoutRequestID`, read items by name, handle cancel/fail, secret in callback URL, optional STK-Query verification |
| 4 | Payment success never created any internet access; vouchers were never marked used (unlimited reuse) | Every paid package/voucher becomes an `access_accounts` row with lifecycle READY → ACTIVE → EXPIRED/DEPLETED/REVOKED |
| 5 | `api/radius.php` returned `Auth-Type Accept` without checking anything, had no API key, and `Mikrotik-Rate-Limit` was **download/upload reversed** (MikroTik expects rx/tx = upload/download) | Key + IP allow-list, returns `Cleartext-Password`, correct rate limit, `Session-Timeout`, data limits, accounting endpoint |
| 6 | Portal JS polled `check-payment.php` / `success.php`, which did not exist | `api/payment-status.php`, auto-login after payment, recover-by-receipt |

### Money / correctness
* Late callbacks after our timeout were dropped although the customer had paid → now completed (`EXPIRED` can still complete).
* No idempotency: duplicate callbacks could double-credit. Now row-locked, unique receipt, ledger reference checked.
* No amount check; mismatches go to `REVIEW` for admin approval.
* Phone normaliser mishandled `+254…` and `01xx` numbers. Token fetched on every STK push and `json_decode(...)->access_token` crashed on errors; no cURL timeouts. Till vs Paybill transaction type was hard-coded.
* Ledger: balanced postings enforced, per-provider payable accounts, payout flow, admin trial-balance view. PHP and MySQL timezones are now synchronised (otherwise expiry drifts).
* Cron suspended a provider if *any* old subscription row was EXPIRED even when a newer one was ACTIVE.

### Security
* **`config/.env` (with M-Pesa credentials) was inside the zip and `.gitignore` was empty.** If those keys are real, rotate them now.
* `Deny from all` only works on Apache 2.2 → replaced by `Require all denied` with fallback; config/storage/includes/cron blocked.
* No CSRF anywhere; no login/registration rate limits; inactive users and suspended providers could still log in; session cookie flags were defined but never applied; absolute `/login.php` redirects broke in sub-folders.
* IDORs / tenant leaks: sessions list had no tenant filter; voucher generation accepted another tenant's `package_id`; payment status pages used sequential IDs (now unguessable tokens).
* Encryption was AES-CBC with no authentication and a default-key fallback → AES-256-GCM, app refuses to start in production without `APP_KEY`.
* Router form posted to a handler that did not exist and the RouterOS API client used wrong length encoding → rewritten (test, disconnect user).
* Portal only auto-submits credentials to hotspot hosts the provider registered (prevents credential leakage through crafted `link-login` URLs).
* Roles: Staff can no longer reach owner pages (packages, routers, staff, payouts).

### Product gaps closed for real-world WiFi billing
Printable/CSV voucher batches, live sessions with disconnect, data caps, one-device-per-code, customer code recovery, payout requests, plan limits (routers/locations/staff), free trial, reports (30-day revenue, by package, busiest hours), admin approval/suspension/commission override, payment re-check against Safaricom.

## Honest limitations
* **Not executed.** This environment had no PHP/MySQL, so the code was checked statically (bracket/reference checks) but never run. Expect to fix small typos on first run; test with Daraja sandbox + one router before going live.
* Payout *sending* is manual (admin records the M-Pesa reference). Automating via Daraja B2C is the natural next step.
* SMS (`Notifications::sendSMS`) only logs; plug in Africa's Talking.
* Provider subscription fees are set by the admin (no self-service billing of providers yet).
* Add 2FA for admin, backups (`storage/backups` is reserved), and automated tests before scaling.
