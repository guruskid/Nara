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
- Roles: `super_admin`, `finance`, `support`, `read_only`.
- Settings changes require `super_admin`; financial decisions require `super_admin` or `finance`; sensitive data reveal requires role and is audited.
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
