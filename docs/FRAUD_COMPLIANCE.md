# Fraud and AML controls

NARA uses layered, risk-based controls. No control is a guarantee; sanctions/PEP screening requires an approved data provider.

## Risk assessment

Orders are assessed before a collection account is issued:

- amount above review/hold thresholds
- first paid order above the review threshold
- high order velocity for the same creator email
- beneficiary changed within the configured cooling-off window
- email, phone, IP, device token or bank-account blocklist match

Collection and payout assessment adds:

- many distinct payers to one beneficiary in 24 hours (mule pattern)
- refund ratio above the configured threshold
- shared devices, IPs, bank accounts and emails across beneficiary profiles
- payout hold until compliance clears the order

## Cumulative beneficiary threshold

The KYC threshold is cumulative per beneficiary profile, not only per payment.
If several payments arrive that individually sit below the threshold but together
reach it, NARA holds the current payment and every other outstanding unpaid
order for that beneficiary until verification is complete.

Already settled orders are never reversed by this check.

## Device and network intelligence

Configured in `config/network.php`; no environment variables are required.

- local device assessment checks blocklists and shared-device/shared-IP signals
- an optional HTTP provider can return a score and reasons
- shared bank accounts and shared emails raise network risk
- network risk is merged into the normal risk score and can trigger review/hold

Admin → Risk & compliance → **Network graph** shows shared devices, IPs,
bank accounts and emails with account/order counts.

Thresholds are configured in `config/fraud.php` and can be overridden with environment variables.

## Payout holds

An order with `risk_status` of `review` or `blocked` cannot pay out. A `hold` blocks payout until `risk_hold_until` expires or compliance clears it. Clearing a held order re-queues the payout when the settlement is `on_hold`.

## Blocklist

Admin → Risk & compliance → Blocklist supports:

- email address
- phone number
- IP address
- device token hash
- bank account number

Values are hashed before storage; device values are stored as the supplied hash.

A device token is set as the `nara_did` cookie and hashed into `payment_orders.device_hash`.

## Screening

Screening is configured in `config/fraud.php`. No screening environment variables are required. No external provider is enabled by default; records remain unscreened until manually reviewed.

When an approved provider adapter is added, the endpoint must return:

```json
{"status":"clear|potential_match|blocked","matches":[{"name":"..."}]}
```

If no endpoint is configured, records are stored as `unscreened` and must be reviewed manually. Unscreened is never treated as clear.

Screening is recorded for live-access requests and high-value orders. Admin → Screening lets compliance mark a record clear, potential match or blocked. A confirmed block also blocks the related order.

## Compliance cases

Admin → Compliance cases supports fraud, SAR, STR, sanctions and dispute cases. A case can be:

- opened
- investigated
- closed
- marked filed with an NFIU/filing reference

NARA does not submit to an external regulator automatically. Filing references are recorded for audit.

## Dual approvals

Refunds and payout retries at or above `NARA_DUAL_APPROVAL_THRESHOLD_MINOR` create a pending approval. A different administrator must approve or reject it in Admin → Approvals. The requester cannot approve their own action.

## Alerts

Risk alerts have a type, severity, score, reasons and status. Compliance can:

- clear the order
- hold the payout for a number of hours
- block the order and open a compliance case

All decisions are written to the admin audit log.

## Limits and remaining work

Not yet automated:

- phone/email OTP verification for accountless creators
- chargeback ingestion and evidence workflow
- law-enforcement evidence portal
- live sanctions/PEP provider (requires credentials and contract)
- ongoing re-screening job
- network analysis of related accounts

These must be completed before claiming full AML/CFT coverage. Engage Nigerian AML/CFT counsel and a licensed screening provider.


## Creator email OTP

Public payment requests now require the creator to confirm the email address before the review page:

1. The creator completes bank verification.
2. NARA sends a 6-digit code to the creator email.
3. The creator enters the code.
4. Only then can the review page and payment request creation proceed.
5. The verified timestamp is stored on the payment order.

The OTP is rate-limited, expires after 10 minutes and allows five attempts per code. Changing the email resets verification.

Configuration is in `config/compliance.php`; no environment variables are required.

API-created orders are authenticated by the developer API key and do not use the public wizard OTP. Beneficiary verification, sanctions screening, risk rules and settlement holds still apply.

## Chargebacks and disputes

Admin → Disputes records provider chargebacks and payer disputes.

- order, provider reference, amount, reason, description and response deadline
- settlement is held automatically while funds are still unsettled
- private evidence uploads and audited downloads
- statuses: open, under review, won, lost, accepted, rejected
- a win/rejection releases the dispute hold
- a loss/acceptance keeps the hold and requires manual financial handling
- every action is audited

Provider-side chargeback webhooks are not enabled by default. They require a provider adapter and credentials; until then the workflow is manual and documented.

## Payer scam warning and cooling-off

High-value payment pages require the payer to:

1. read a scam warning
2. confirm they have independently verified the recipient
3. wait for a short cooling-off period before payment details appear

Low-value pages show a warning banner but keep payment details visible.

The protection threshold and cooling-off minutes are code defaults in `config/compliance.php` (`payer_protection`). Acknowledgement is logged as a payment-order event with IP and user agent.

## Identity graph

New `identity_links` records link beneficiary profiles through:

- device hash
- IP hash
- email hash
- phone hash
- bank-account hash
- normalised name similarity

Risk assessment adds:

- shared attributes across beneficiary accounts
- links to suspended or rejected beneficiaries
- multiple new linked accounts in 24 hours
- similar names on other active profiles

Admin → Identity links supports searching by email, phone, device hash, IP, bank account or name, and shows the largest shared clusters.

The graph is code-configured in `config/network.php`; no environment variables are required.

## Identity verification checks

`identity_verifications` stores checks for:

- NIN
- BVN
- liveness
- document
- business

The default provider is **review**, which leaves every check pending for compliance. An optional HTTP provider can be configured in `config/compliance.php`. No provider is faked.

Compliance can run checks from the beneficiary profile page. The checks are evidence only; they do not automatically approve KYC.

## Provider chargeback webhooks

`config/chargebacks.php` defines chargeback provider adapters. No live provider is enabled by default.

Webhook endpoint:

```http
POST /webhooks/chargebacks/{provider}
X-Chargeback-Signature: <HMAC-SHA256(raw body, configured secret)>
```

The generic adapter understands:

```json
{
  "event_id": "cb_evt_1",
  "event": "chargeback.opened",
  "order_reference": "NARA-...",
  "provider_reference": "CB-REF-1",
  "amount_minor": 10000000,
  "currency": "NGN",
  "reason": "Customer dispute",
  "due_at": "2026-12-01T00:00:00Z"
}
```

Events:

- `chargeback.opened` → open dispute and place a settlement hold when unsettled
- `chargeback.evidence_required` / `chargeback.evidence_due` → under review
- `chargeback.evidence_submitted` → under review
- `chargeback.won` / `chargeback.reversed` → won, release the dispute hold
- `chargeback.lost` / `chargeback.accepted` → lost, keep the hold
- `chargeback.rejected` → rejected

Every event is stored in `chargeback_events` with a unique idempotency key. Duplicate deliveries return `duplicate`. Invalid signatures are rejected. Provider secrets are configured in code, not in the database.

## Payout destination intelligence

Before any provider payout, NARA scores the destination account using `config/payout_intelligence.php`.

Signals:

- destination account age (`new_account_hours`)
- first successful payout to the beneficiary
- bank account shared by multiple beneficiary profiles
- payout velocity in 24 hours
- high-risk destination banks (empty until a documented risk review adds bank codes)
- account-name similarity to the verified profile name
- payout destination created after the collection

The score is stored in `payout_destination_assessments`. A score at or above `hold_score` blocks the payout with `RiskHoldException`, creates an active `SettlementHold`, sets the settlement to `on_hold`, marks the order for review and raises a risk alert.

Compliance reviews destination holds at:

```text
/admin/risk/payout-destinations
```

Approving a destination records the reviewer, note and timestamp. The active destination hold is released and the settlement is re-queued. An approval is valid for `approval_valid_days` for the same beneficiary and bank account. Rejecting keeps the hold in place.

When the collection amount is at or above the dual-approval threshold, approval creates a pending dual approval instead of releasing the hold directly. A different administrator must approve it.

Every assessment, approval and rejection is written to the compliance audit log and the order event stream.

## Behavioural and device intelligence

Behavioural signals are computed on the server from data NARA already receives. No client-side biometrics, liveness data or impossible-travel claims are fabricated.

Signals:

- first-seen device within `new_device_minutes`
- orders from one device in 24 hours
- distinct beneficiaries using one device in 24 hours
- devices sharing one hashed IP address
- API-key order volume in 24 hours
- blocklisted device or IP

Thresholds live in `config/network.php` under `behavioural.thresholds`. The default driver is `local`. An approved HTTP provider can be enabled by setting the driver, endpoint and key in code; no environment variables are required. Provider failures do not fake a result and do not block the order by themselves.

Records:

- `device_profiles` stores hashed device, IP and user-agent identifiers with first/last seen, request and order counts
- `behavioural_assessments` stores the score, level, triggered rules and assessment time for each order

A behavioural score at or above 70 escalates the order to `hold`; 50 or above escalates it to `review`. The assessment is also written to the risk engine reasons and alert trail.

Compliance reviews the signals at:

```text
/admin/risk/device-intelligence
```

The page lists known and new devices, shared-IP clusters, single devices creating orders for multiple beneficiaries, and recent assessments.

## Email and domain intelligence

`config/email_intelligence.php` defines local, code-only heuristics. No external reputation provider is enabled by default.

Signals:

- disposable email domains
- role-style accounts (`admin@`, `support@`, `billing@`)
- free email providers
- email local part that does not resemble the creator name
- domain first seen on NARA recently
- one domain used by multiple beneficiary profiles
- blocklisted email address or email domain

Scores are stored in `email_domain_assessments`. Domain first/last seen and shared-domain counts are stored in `email_domain_profiles` and `email_domain_addresses`. A score at or above 70 escalates the order to `hold`; 50 or above escalates it to `review`. A blocklisted email or domain blocks order creation.

Temporary or disposable email addresses are rejected at the web wizard, the API request validation layer, and again inside `OrderService`. Direct service calls cannot bypass the check. Existing orders created before the rule are still assessed and flagged by the email intelligence service.

Compliance reviews the signals at:

```text
/admin/risk/email-intelligence
```

Manual blocklist entries now support the `email_domain` type.

## Confirmed-fraud watchlist

Confirming a beneficiary as fraud creates a `fraud_watchlist_entries` record and propagates every linked identity into `fraud_watchlist_identities` and `blocked_identities`.

Propagated identity types:

- email
- phone
- bank account
- device hash
- public IP address
- name (watchlist match only, not an automatic block)

Private and reserved IP addresses are not propagated to avoid blocking unrelated users behind a shared local network.

Confirmation also:

- suspends the beneficiary
- places holds on outstanding unpaid settlements
- records a compliance audit entry
- blocks future orders that match a confirmed email, phone, bank account, device or public IP

A name-only match escalates the order to `review` instead of blocking it.

Compliance manages the registry at:

```text
/admin/risk/watchlist
```

A beneficiary can also be confirmed directly from the admin beneficiary profile.

Clearing a watchlist entry marks it cleared and records the reason. Existing blocklist entries remain active so a cleared entry cannot silently unblock a confirmed identity; compliance must deactivate those separately.

## Email verification reuse

A successful email OTP creates a `verified_email_tokens` record and sets an encrypted, HttpOnly `nara_verified_email` cookie.

The token:

- is valid for `compliance.verified_email.remember_days` days, default 180
- is stored only as a SHA-256 hash
- matches only the same email address
- expires automatically
- is checked by both the creator order wizard and the beneficiary KYC link

If the cookie and token are valid, the OTP step is skipped and the session is marked verified. Changing the email, using another browser, clearing cookies or using an expired token requires a new OTP.

Temporary and disposable email addresses are rejected by the wizard, the API validation layer, `OrderService` directly, and the optional payer receipt email field, so they cannot obtain a remembered verification token or a receipt address. The code list lives in `config/email_intelligence.php`, and administrators can add or disable domains at `/admin/risk/disposable-emails` without a deployment.

## Review message visibility

Customer-facing review banners are shown only after NARA has recorded money for the order: a confirmed payment, a late payment, or a mismatch collection. Pre-payment risk holds still create an internal review flag, but the payer and creator pages continue to show the payment instructions and normal request status. This prevents a payer from cancelling a valid transfer because of a review notice that was raised before any funds arrived.

When a paid order is under compliance review, the creator page shows the actual recorded `risk_reason`. The generic provider-mismatch text is used only when no specific review reason exists.

The admin console continues to show the pre-payment risk flag for staff.

Admin alert emails are sent to `NARA_ADMIN_ALERT_EMAIL` (comma-separated) or the support mailbox. This avoids sending alerts to an admin login address that has no mailbox on the mail server. Administrators can still sign in with their existing login email.

## Cumulative transaction limits

`config/transaction_limits.php` adds value-based limits in addition to per-order and velocity rules:

- creator daily and 30-day limits
- beneficiary daily and 30-day limits
- device daily limit
- IP daily limit
- trusted-beneficiary multiplier after successful payouts
- review at 80% of a limit; hold above the limit

Limits are enforced when the order is created, when the collection is evaluated and again before payout. NGN settlement limits are used; non-NGN collection limits are not mixed into the NGN totals.

## Transaction monitoring typologies

`App\Services\Risk\TransactionMonitoringService` adds named review rules:

- multiple orders just below the review threshold (structuring)
- multiple round-value orders in 24 hours
- one creator email linked to multiple beneficiaries in 24 hours

Thresholds live under `config/fraud.php` → `monitoring`.

## Bank-account change and payout cooling-off

A payout destination created **after** the collection is always held, regardless of score. An optional `bank_change_cooloff_hours` and `payout_cooloff_hours` can be enabled under `config/payout_intelligence.php`. Both produce a settlement hold that requires review.

## Hash-chained audit trail

`audit_chain_entries` stores a hash chain over compliance audit logs and admin activity logs.

- each entry stores sequence, source, payload hash, previous hash and chain hash
- `php artisan nara:verify-audit-chain` verifies the chain
- the command is scheduled daily
- tampering with an entry is detected at its sequence

Off-server WORM storage and SIEM shipping still require infrastructure approval.

## Case management

Compliance cases now track:

- owner administrator
- SLA due time based on severity
- referral status to law enforcement
- recovery amount
- victim contact timestamp
- post-incident review notes

SLA defaults:

- critical: 24 hours
- high: 72 hours
- medium: 7 days
- low: 14 days

## AML export

```bash
php artisan nara:export-aml --days=30
```

Exports compliance cases and SAR/STR filings to a CSV under `storage/app/aml/`. The command is scheduled weekly. This is a local export, not an NFIU/goAML submission adapter.

## Fraud assurance

Admin → Risk & compliance → Fraud assurance shows:

- open and resolved alerts
- average alert resolution time
- active and released holds
- pending and verified KYC
- open and filed cases
- draft and submitted SAR/STR filings
- screening and payout-destination items
- audit-chain integrity

Independent audit, penetration testing, bug bounty, fraud insurance, red-team exercises and regulator readiness remain organisational tasks.
