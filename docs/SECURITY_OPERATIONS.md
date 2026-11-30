# Security and operations

## Data protection

- Beneficiary account numbers and creator contact details use Laravel encrypted casts.
- Public pages never show beneficiary account details.
- Management tokens are stored as SHA-256 hashes. Losing the private link means losing access; NARA cannot recover it.
- Public payment tokens are random, stored encrypted for link regeneration and indexed by hash.
- `APP_KEY` protects encrypted data. Back it up securely; rotating it without re-encryption destroys access to encrypted fields.
- No raw provider secrets are stored in the database. Provider credentials live in environment variables.

## Webhooks

- Signatures are checked against the **raw** request body before parsing or persistence.
- Invalid signatures are rejected and logged.
- Every valid event has a unique idempotency key.
- Webhook handlers only persist and enqueue. They never initiate payouts inline.
- Replay is available only for valid-signature events; financial idempotency still applies.
- Rate limiting is applied per IP.

## Payout safety

- Provider success is required before `settled`.
- Payout records have unique idempotency keys and provider references.
- Timeouts/5xx are `unknown`, not failed.
- Manual retry requires provider verification of a definitive failure.
- Repeated unresolved checks move the payout to manual review and alert logs.

## Administrative security

- Separate `admin` guard and `admin_users` table.
- MFA is strongly recommended and supports either TOTP (authenticator app, QR setup) or email codes. Administrators can enable both, skip setup, or enable email codes later from Security & MFA.
- When MFA is enabled, password login opens a separate authenticator-code challenge. Email codes are 6 digits, expire after 10 minutes and are attempt-limited.
- TOTP setup shows a QR code and manual key, with one-time recovery codes.
- Roles: `super_admin`, `finance`, `compliance`, `support`, `read_only`.
- Settings changes require `super_admin`; financial decisions require `super_admin` or `finance`; sensitive data reveal requires `super_admin`, `finance` or `compliance` and is audited. Support sees masked data only.
- Admin and developer login use rate limiting, session regeneration and active-user checks.
- Developer accounts can also enable TOTP or email MFA from `/developer/security`; the same login challenge applies.
- Skipping MFA is allowed but leaves the account password-only and is flagged in the dashboard.
- Every sensitive action writes to `admin_activity_logs` with IP and user agent.
- Sensitive data cannot be marked paid manually without a fresh provider lookup.

## CAPTCHA / bot protection

NARA supports Cloudflare Turnstile on public write-sensitive forms:

- developer registration and login
- administrator login
- contact form
- final payment-order creation
- live-access KYB/KYC submission

Configure:

```dotenv
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=...
TURNSTILE_SECRET_KEY=...
```

When enabled, the server verifies every token against Cloudflare's siteverify endpoint. Missing/invalid tokens fail closed. If the flag is enabled but keys are missing, submissions fail rather than silently bypassing the check. Keep rate limiting enabled as an additional layer.

Turnstile is disabled in local/testing by default; set it to `true` with test keys to exercise the integration.

## Application hardening

- CSRF protection on all browser forms.
- Output escaped by Blade.
- Eloquent bindings prevent SQL injection.
- Strict validation and currency-specific amounts.
- Decimal-safe financial arithmetic.
- Security headers, HTTPS enforcement and HSTS.
- Session encryption enabled.
- Rate limits on order creation, bank lookup, status polling, contact, webhooks and admin login.
- No registration, wallet, password reset or recipient account is exposed.

## Operational checklist

### Before launch

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` and `NARA_DOMAIN` correct.
- [ ] HTTPS certificate active; secure cookies enabled; `NARA_FORCE_HTTPS=true`.
- [ ] `NARA_SANDBOX_ENABLED=false`.
- [ ] Strong `APP_KEY`; encrypted backup stored separately.
- [ ] Provider sandbox tests completed with the exact live payloads.
- [ ] Provider production approval covers third-party collection and onward settlement.
- [ ] Provider webhook URLs registered and signature secrets configured.
- [ ] Bank verification provider tested against real Nigerian account formats.
- [ ] FX provider quote/conversion and payout tested with small controlled amounts.
- [ ] Commission rules reviewed; provider fee estimates match contract.
- [ ] Admin accounts created with MFA; recovery codes stored offline.
- [ ] Terms, privacy and refund policy reviewed by Nigerian counsel.
- [ ] Sanctions/AML provider decision documented.
- [ ] Database backups and restore drill completed.
- [ ] Queue workers supervised; failed-job alerting configured.
- [ ] Scheduler cron active.
- [ ] Log/monitoring/error reporting configured with PII redaction.

### Ongoing

- Reconcile provider settlement reports daily against the NARA ledger.
- Review exception queue and unknown payouts at least daily.
- Rotate provider secrets on schedule and after staff changes.
- Monitor invalid webhook signatures and login failures.
- Test backups, restore and payout rollback procedures.
- Re-evaluate provider capabilities/corridors whenever docs change.

## Incident response

1. **Suspected duplicate payout**: query provider before any action. Do not create a second payout.
2. **Unknown payout**: treat as possible success until provider confirms.
3. **Webhook flood/invalid signatures**: block source, preserve logs, rotate secrets if leakage suspected.
4. **Suspected fraud**: freeze relevant orders in review, preserve evidence, escalate per policy.
5. **Provider outage**: stop new collections only if necessary; existing webhooks can queue safely.

## Monitoring signals

- Failed jobs and queue depth (especially `webhooks`, `settlements`, `payouts`)
- `webhook_events.status = failed`
- `payment_orders.requires_review = true`
- `payouts.status in (unknown, failed)`
- Settlement-to-provider report variance
- Invalid signature rate
- Admin MFA failures


## Operational alerts

Admin alerts are queued to the configured `NARA_ADMIN_ALERT_EMAIL` recipients (default: the support mailbox):

- large NGN collections above the manual-review threshold
- payment mismatches requiring review
- payout/settlement failures
- new live-access requests
- permanently failed developer webhook deliveries
- account deletion requests

Configure the mailer and run the `notifications` queue. Alert failures are logged and never block payment processing.

## Queue monitoring

Admin → Queue monitor shows pending jobs by queue and failed jobs with retry/delete actions. Keep a supervised worker running:

```bash
php artisan queue:work --queue=default,notifications,webhooks --tries=3
```

## Data retention and deletion

```bash
# Report how many old orders would be anonymised
php artisan nara:prune-personal-data --days=365

# Apply after reviewing the count
php artisan nara:prune-personal-data --days=365 --force

# Prune API request logs and old idempotency/delivery records
php artisan nara:prune-api-logs --days=30
```

The personal-data command clears creator/payer email and phone fields, hashes and order metadata on terminal orders older than the cutoff. Financial ledger, collection, settlement and payout records are never deleted by this command.

Developers can download a JSON data export and submit an account deletion request from **Developer → Profile**. A super administrator must approve deletion. Approval revokes API keys, deactivates the account and anonymises the profile while retaining financial records.

## Log pruning

`nara:prune-api-logs` runs daily at midnight and removes:

- API request logs older than 30 days
- idempotency keys older than 48 hours
- webhook delivery records older than 90 days


## Administrator recovery

- Admin sign-in supports a separate password reset at `/admin/forgot-password`.
- Reset links are stored in `admin_password_reset_tokens` and expire after 60 minutes.
- A reset never bypasses MFA; the administrator must complete the MFA challenge after signing in.
- **Admin → Security → Active sessions** can sign out every other admin session. The current session stays active.
- Session revocation uses the per-admin `session_version`; every admin route rejects stale sessions.

## API key restrictions

Administrators can restrict each API client by:

- scope (`read`, `orders.write`, `sandbox.write`)
- exact IP or CIDR allowlist
- expiry timestamp
- active/revoked state

Expired keys return `401`; disallowed IPs and missing scopes return `403`.

## Content Security Policy

HTML responses include a CSP that restricts scripts, frames, connections and forms. It allows:

- self-hosted Vite assets
- inline styles and Alpine expressions
- Cloudflare Turnstile (`challenges.cloudflare.com`)
- Cloudflare Web Analytics script origins

Review the policy in `app/Http/Middleware/SecurityHeaders.php` before adding third-party scripts. Do not add broad wildcards.

## Failed queue alerts

`nara:alert-failed-jobs` runs every 15 minutes. It alerts active super administrators and finance users about new failed jobs and records the last alerted job ID in cache to avoid duplicates. Open **Admin → Queue monitor** to retry or delete jobs.

## Health checks

`GET /api/v1/health` checks the database, cache and storage. Use it for uptime monitoring. A `503` means at least one critical check failed.


## Developer sessions

Developers can sign out other sessions from **Developer → Security**. This increments `users.session_version`; stale sessions are redirected to sign-in. The current session stays active.

## Request IDs and error tracking

Every response carries `X-Request-ID`. The ID is attached to Laravel logs and Sentry events.

Set `SENTRY_LARAVEL_DSN` to enable Sentry. Leave it empty in local/testing. Never send passwords, account numbers, API keys or webhook secrets to Sentry.

## Queue worker monitoring

- `nara:queue-heartbeat` updates a cache heartbeat every minute.
- `nara:monitor-health` checks database, cache, storage and the heartbeat every five minutes.
- Alerts are deduplicated until the failing check set changes.
- `nara:alert-failed-jobs` alerts new failed jobs every fifteen minutes.

A missing heartbeat means the queue worker or scheduler is not running.


## Admin IP allowlist

Set `NARA_ADMIN_IP_ALLOWLIST` to a comma-separated list of IPv4/IPv6 addresses or CIDR ranges:

```env
NARA_ADMIN_IP_ALLOWLIST=203.0.113.10,198.51.100.0/24
```

When non-empty, every `/admin/*` request from another address returns `403`. Leave it empty to allow all IPs. Test the value before enabling it in production to avoid locking out administrators.

## KYC document retention

```bash
php artisan nara:prune-kyc-documents --days=365
php artisan nara:prune-kyc-documents --days=365 --force
```

Only documents attached to approved or rejected live-access requests older than the cutoff are deleted. Pending applications are retained.

## Audit log export

Admins can export the filtered audit log as CSV from **Admin → Activity logs**. The export is limited to 10,000 rows per download.

## Organisation invitations

Invitations expire after seven days. The accepting user must sign in with the invited email address. Owners/admins can invite any email; existing accounts are added immediately.

## Payment page branding

Organisations can set a brand name and accent colour. Branding is displayed only on payment pages created through that organisation's API clients. NARA branding remains visible.


## Beneficiary KYC and reusable verification

See [BENEFICIARY_VERIFICATION.md](BENEFICIARY_VERIFICATION.md) for the full workflow. Key rules:

- first-time beneficiaries above the configurable currency threshold are held for KYC
- verified profiles are reused for the same approved bank account
- a new bank account requires reverification
- no KYC result is accepted from a form submission alone
- settlement holds are released only by authorized review or a verified provider result
- high-value hold releases require dual approval


## Sensitive settings and dual control

KYC and risk settings are protected against silent changes:

- A super administrator can submit a change, but it is not applied immediately.
- A different super administrator must approve it.
- The requester cannot approve their own change.
- Thresholds cannot be lowered below a code-defined floor without a code deployment.
- Every applied change is written to the append-only `setting_change_logs` table.
- Every request, approval and rejection raises an admin alert.

Sensitive keys include:

- `beneficiary_kyc_threshold_*`
- `beneficiary_kyc_mandatory`
- `beneficiary_kyc_token_expiry_hours`
- `beneficiary_kyc_max_attempts`
- `beneficiary_kyc_reverification_days`
- `settlement_auto_release_enabled`
- `manual_review_threshold_minor`

Admin → Settings → **Approvals & history** shows pending requests and the immutable change log.

`nara:verify-settings` runs hourly and alerts if a sensitive setting differs from its last approved value or code default. This detects direct database edits that bypass the admin workflow.

The KYC threshold floor is configured in `config/compliance.php`:

- NGN 100,000
- USD 100
- other currencies 100,000 minor units

Lowering below the floor requires a code deployment and review.


## Creator email OTP

Public payment requests require the creator to confirm their email with a 6-digit code before review. Codes expire after 10 minutes, are rate-limited and are not logged. Changing the email resets verification.

## Disputes

Admin → Disputes records chargebacks and payer disputes, holds unsettled funds, stores private evidence and tracks resolution. Evidence downloads are audited and permission-gated.

## Legal requests and law-enforcement evidence

Admin → Legal requests records verified agency requests and places a preservation hold.

- request reference, agency, case number, requester, legal basis, type and deadline
- preservation hold on the payment order or beneficiary
- active holds block personal-data pruning
- evidence pack export contains order, beneficiary, KYC metadata, bank accounts, collections, settlements, payouts, events, risk alerts, refunds, reports, disputes and compliance audit logs
- exported JSON is hashed with SHA-256 and the hash is recorded in `evidence_exports`
- every export and hold release is audited

Do not release a legal hold until the request is closed or legal counsel confirms.

## SAR/STR filings

Admin → SAR / STR filings supports:

- draft, ready, submitted, accepted and rejected states
- linked compliance case, order and beneficiary
- suspicion narrative and subject snapshot
- filing reference and submission timestamp
- rejection reason
- preservation hold while a filing is active
- audit and admin alert on submission

NARA does not submit directly to NFIU automatically. A compliance officer submits through the approved channel and records the reference.

## Audit-chain verification

`php artisan nara:verify-audit-chain` checks the hash chain over compliance audit logs and admin activity logs. It runs daily at 01:30 and returns a non-zero exit code when a sequence, previous hash or chain hash is broken.

The chain is tamper-evident inside MySQL. True WORM storage and off-server SIEM shipping still require infrastructure approval.

## Law-enforcement evidence links

From a legal request, compliance/admin users can create a time-limited evidence link for a named recipient and agency.

- link expires after the selected number of hours
- link can be revoked at any time
- every access creates a new evidence export
- access count, last access time and IP are recorded
- the raw token is shown only once when created

Public endpoint:

```http
GET /law-enforcement/evidence/{token}
```

Expired, revoked or unknown tokens return `404`.
