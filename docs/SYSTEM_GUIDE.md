# NARA — Complete System Guide

**Accountless payment collection and automatic settlement**

Version 1.0 · November 2026  
Domain: **usenara.ng**

---

## How to use this document

This guide explains what NARA does, how money moves through it, how risk and compliance controls work, and what each user and administrator can do.

It is written for:

- founders and management
- compliance and finance teams
- support staff
- developers and integrators
- auditors and partners

Print this document or present it section by section. Each major section starts with a plain-language summary.

---

## Table of contents

1. Executive summary
2. The problem NARA solves
3. Key concepts
4. System architecture
5. Users and roles
6. Creator journey
7. Payer journey
8. Beneficiary and KYC journey
9. End-to-end payment lifecycle
10. Money flow, fees and limits
11. Risk and compliance engine
12. Settlement and payouts
13. Refunds, disputes and chargebacks
14. Legal, evidence and AML
15. Admin console
16. API and developer platform
17. Notifications
18. Security and privacy
19. Operations and deployment
20. What is live, provider-gated and organisational
21. One-page presentation summary
22. Appendix: statuses, URLs, thresholds and glossary

---

# 1. Executive summary

NARA is an **accountless payment collection and automatic settlement platform**.

A creator can create a payment request without opening a NARA account. NARA issues a temporary receiving account, the payer transfers money into it, NARA verifies the payment with the payment provider, deducts its commission and automatically settles the balance to the beneficiary’s verified bank account.

The system is built for African collection currencies with **NGN settlement today** and other settlement corridors planned.

NARA’s role is to:

- create the payment request
- issue the temporary receiving account
- verify the provider payment
- apply risk and compliance controls
- calculate fees
- hold suspicious or incomplete payments
- settle verified funds
- preserve evidence
- give administrators and auditors a complete operational record

NARA does **not** replace law enforcement, regulators, banks or licensed identity providers. It detects, blocks, preserves evidence, reports and cooperates.

---

# 2. The problem NARA solves

## For creators

Many people and small businesses need to receive money but do not want to:

- open a merchant account
- integrate a payment gateway
- create a wallet
- share their personal bank account with every payer

NARA gives them a payment request and a temporary receiving account.

## For payers

A payer gets a clear payment page, a temporary account, the exact amount, an expiry time and a receipt.

## For beneficiaries

The person or business receiving the money gets settlement to a verified bank account, without creating a NARA account.

## For compliance teams

NARA provides:

- KYC
- sanctions screening workflow
- risk scoring
- transaction monitoring
- holds
- dual approvals
- audit trails
- evidence packs
- SAR/STR filing workflow
- law-enforcement evidence links

---

# 3. Key concepts

| Term | Meaning |
|---|---|
| **Creator** | The person creating the payment request. No NARA account is required. |
| **Payer** | The person paying the request. |
| **Beneficiary** | The person or business receiving settlement. |
| **Payment order** | The payment request record. |
| **Temporary receiving account** | The virtual account issued by the payment provider for one request. |
| **Collection** | A payment received and recorded against an order. |
| **Settlement** | The calculation of commission, provider fee and net payout. |
| **Payout** | The transfer from NARA to the beneficiary bank account. |
| **Commission** | NARA’s fee. |
| **Provider fee** | The payment provider’s fee, where applicable. |
| **Risk hold** | A control that stops settlement until review. |
| **KYC** | Know Your Customer identity verification. |
| **Dual approval** | A second administrator must approve a sensitive financial action. |
| **Reconciliation** | Comparing NARA records with provider records. |
| **Ledger** | The accounting record of money movement. |
| **Evidence pack** | A signed export of order, beneficiary, risk, audit and provider data. |

---

# 4. System architecture

## Plain-language view

```text
Creator / Payer / Beneficiary
            │
            ▼
   NARA website and public pages
            │
            ▼
   Order, payment and KYC services
            │
     ┌──────┴────────┐
     ▼               ▼
Risk & compliance   Payment provider
     │               │
     └──────┬────────┘
            ▼
     Ledger and settlement
            │
            ▼
    Beneficiary bank payout
```

## Main parts

| Part | Purpose |
|---|---|
| Public website | Product pages, pricing, tracking, payment pages, KYC pages |
| Order wizard | Creates payment requests and verifies bank accounts |
| Payment webhook engine | Receives provider events, records collections, handles mismatches |
| Risk engine | Scores orders, devices, emails, identities and payout destinations |
| Compliance workflow | KYC, sanctions review, cases, holds, SAR/STR, legal requests |
| Settlement engine | Calculates fees, conversions, net payout and payout status |
| Admin console | Operations, finance, compliance, support and audit screens |
| Developer portal | API keys, webhooks, statements, organisation access |
| API | Programmatic order creation and status |
| Queue workers | Asynchronous webhook, settlement, payout and notification jobs |
| Scheduler | Expiry, reminders, reconciliation, health checks and audit verification |
| Database | Orders, beneficiaries, collections, settlements, payouts, audit, cases |

## Technology

- Laravel 13
- PHP 8.5
- MySQL
- Blade and Tailwind CSS
- Database-backed queues
- PHPUnit test suite
- Vite frontend build

---

# 5. Users and roles

## Public users

| User | Needs an account? | Main actions |
|---|---:|---|
| Creator | No | Create request, manage private link, duplicate, cancel before payment |
| Payer | No | Pay, track, get receipt, report a problem |
| Beneficiary | No | Complete KYC through a secure link |
| Developer | Yes | API keys, webhooks, statements, organisation members |

## Administrator roles

| Role | Purpose |
|---|---|
| **Super administrator** | Full control, including settings, users, providers, API clients and queue |
| **Administrator** | Day-to-day operations, payments, risk, KYC, finance and compliance, excluding system configuration |
| **Finance** | Money movement, refunds, payouts, holds, approvals, ledger and reconciliation |
| **Compliance** | KYC, sanctions, fraud intelligence, blocklists, watchlists, cases and filings |
| **Auditor** | Read-only oversight across payments, risk, finance and compliance |
| **Support** | Customer support, payment tracking, payer reports, disputes, beneficiary status |
| **Read only** | View-only operational payments and beneficiary records |

### Key restrictions

- Support cannot see KYC details, KYC documents or full bank numbers.
- Auditor cannot perform any write action.
- Read-only cannot perform any write action.
- Finance cannot manage settings, users, fraud intelligence or blocklists.
- Compliance cannot move money, release holds, refund or approve dual approvals.
- Only super administrators can manage system settings, admin users, providers, API clients and the queue.

---

# 6. Creator journey

## Step 1 — Start a payment request

The creator visits NARA and chooses:

- collection currency
- amount, or an open amount
- expiry period

Supported expiry options:

- 15 minutes
- 30 minutes
- 1 hour
- 6 hours
- 24 hours

Default: 1 hour.

## Step 2 — Enter beneficiary bank details

The creator enters:

- bank
- account number
- their name
- email
- optional phone
- optional payment note

NARA verifies the bank account with the configured provider before accepting it.

## Step 3 — Confirm email

NARA sends a 6-digit email OTP automatically.

- code expires after 10 minutes
- maximum 5 attempts
- refresh does not send duplicate codes while one is active
- a successful confirmation is remembered for 180 days on the same browser
- disposable and temporary email domains are blocked

## Step 4 — Review

The creator sees:

- amount requested
- commission
- provider fee
- net settlement
- exchange rate where applicable
- beneficiary account
- expiry

## Step 5 — Create the request

NARA creates:

- payment order
- temporary receiving account
- private management link
- public payment link

## Step 6 — Share the payment link

The creator shares the public payment link or the temporary account details with the payer.

The private management link must never be shared.

## Step 7 — Track and manage

The creator can:

- view status
- view receipt after payment
- duplicate the request
- cancel before payment

---

# 7. Payer journey

## Step 1 — Open the payment page

The payer sees:

- amount
- temporary bank account
- expiry countdown
- payment instructions
- status

## Step 2 — Payer protection for large payments

For larger amounts, NARA shows a scam warning and may apply a short cool-off before revealing full payment details.

The payer must acknowledge the warning.

## Step 3 — Transfer

The payer transfers to the temporary account using their bank app.

The payer must send the exact amount and must not deduct fees.

## Step 4 — Provider event

The payment provider sends a signed webhook to NARA.

NARA verifies the signature, stores the event with an idempotency key and records the collection.

## Step 5 — Status and receipt

The payer can:

- track the payment
- see status updates
- request an email receipt
- report a payment problem

## Step 6 — Review states

If the provider event does not match the request, the payer sees “Payment is under review” only **after** NARA has recorded money.

Before money is received, the payer sees normal payment instructions, not a review warning.

---

# 8. Beneficiary and KYC journey

## When KYC is required

KYC is required when:

- a payment is at or above the KYC threshold
- cumulative payments reach the threshold
- the beneficiary is not verified
- the bank account is not verified
- the beneficiary is suspended
- a risk rule or compliance review requires it
- the reverification interval has elapsed
- sanctions screening requires review

Default KYC threshold: **NGN 50,000**.

## KYC link

NARA issues a single-use verification link and emails it to the beneficiary.

- link expires after 72 hours by default
- older active links are revoked when a new one is issued
- opening the link sends an email OTP automatically
- refreshing does not send duplicate OTPs
- OTP expires after 10 minutes
- maximum 5 attempts

## KYC form

The beneficiary provides:

- full legal name
- date of birth (18+ enforced)
- phone
- residential address
- ID type
- ID number
- government-issued ID document
- consent

ID types:

- NIN
- BVN
- passport
- driver’s licence

## Review

The submission appears in:

```text
Admin → KYC review
```

Compliance, finance or an administrator can:

- see the submitted details
- view the ID document
- compare the name, date of birth, address and ID
- approve with a note
- reject with a reason
- request resubmission with a reason

## Approval

Approval:

- marks KYC verified
- releases eligible KYC and compliance holds
- clears the resolved risk score
- re-queues settlement
- emails the beneficiary

## Rejection or resubmission

Rejection keeps the hold.

Requesting resubmission:

- rejects the current KYC record
- revokes the old link
- issues a new link
- emails the beneficiary with the reviewer note

## Reuse

KYC is reusable for the same approved bank account for 365 days, subject to sanctions and risk checks.

A new bank account, identity change, suspension or elapsed reverification interval requires KYC again.

---

# 9. End-to-end payment lifecycle

## Normal flow

```text
1. Creator creates request
2. Temporary account issued
3. Payer transfers
4. Provider webhook verified
5. Collection recorded
6. Risk and KYC checks
7. Settlement calculated
8. Commission deducted
9. Payout sent to beneficiary
10. Provider confirms payout
11. Order marked settled
```

## Order statuses

| Status | Meaning |
|---|---|
| `awaiting_payment` | Account issued and waiting for the payer |
| `paid` | Money recorded |
| `processing` | Conversion or payout in progress |
| `settled` | Payout confirmed |
| `expired` | Payment window closed |
| `cancelled` | Request cancelled before payment |
| `requires_review` | Manual review required |
| `failed` | Request could not complete |

## Collection statuses

| Status | Meaning |
|---|---|
| `pending` | Awaiting confirmation |
| `received` | Money recorded |
| `confirmed` | Verified |
| `mismatch` | Amount, currency or provider event did not match |
| `late` | Payment arrived after expiry |
| `failed` | Collection failed |
| `refunded` | Refunded |

## Settlement statuses

| Status | Meaning |
|---|---|
| `pending` | Not calculated |
| `on_hold` | Blocked by review |
| `awaiting_conversion` | FX required |
| `converting` | FX in progress |
| `ready` | Ready for payout |
| `payout_queued` | Payout queued |
| `payout_processing` | Provider processing |
| `paid` | Payout confirmed |
| `failed` | Payout failed |
| `cancelled` | Settlement cancelled |

## Payout statuses

| Status | Meaning |
|---|---|
| `pending` | Created |
| `initiated` | Sent to provider |
| `processing` | Provider processing |
| `successful` | Provider confirmed |
| `failed` | Provider rejected or failed |
| `reversed` | Provider reversed |
| `unknown` | Outcome unknown; manual verification required |

## Special cases

### Late payment

If money arrives after expiry:

- NARA records it
- the order goes under review
- no automatic payout starts
- compliance/finance reconciles with the provider

### Amount or currency mismatch

If the provider event does not match:

- NARA records a mismatch collection
- the order goes under review
- no automatic payout starts
- admin can accept, refund or keep on hold after a fresh provider lookup

### Duplicate webhook

NARA uses unique provider transaction IDs and idempotency keys.

A duplicate event is ignored or marked duplicate. It does not create a second collection or payout.

### Closed order payment

If money arrives for a cancelled or failed order:

- NARA records it
- the order goes under review
- manual reconciliation is required

---

# 10. Money flow, fees and limits

## Commission

Default commission:

| Currency | Commission |
|---|---:|
| NGN | 200 basis points (2%), capped at ₦5,000 |
| USD | 150 basis points (1.5%) |

Commission can also have a fixed component, minimum and maximum. These are configurable.

## Example

For a ₦100,000 NGN collection at 2% commission:

```text
Collection:        ₦100,000
Commission:        ₦2,000
Provider fee:      ₦0 (default)
Net settlement:    ₦98,000
```

## Settlement

Settlement calculation is snapshotted at order creation. Later commission-rule changes do not alter accepted orders.

## FX

For cross-currency collection:

- NARA obtains an executable quote
- the payer collects in their currency
- NARA converts
- settlement is in NGN
- the quoted rate and final executed rate are stored

## Limits

Default NGN limits:

| Limit | Value |
|---|---:|
| Minimum order | ₦100 |
| Maximum order | ₦50,000,000 |
| Review flag | ₦2,000,000 |
| Compliance hold | ₦10,000,000 |
| Dual approval | ₦5,000,000 |
| KYC threshold | ₦50,000 |
| Creator daily limit | ₦20,000,000 |
| Creator 30-day limit | ₦100,000,000 |
| Beneficiary daily limit | ₦20,000,000 |
| Beneficiary 30-day limit | ₦100,000,000 |
| Device daily limit | ₦20,000,000 |
| IP daily limit | ₦40,000,000 |

Trusted beneficiaries with at least 5 successful payouts get a 2× beneficiary limit multiplier.

Limits can be adjusted in configuration or admin settings where supported. Sensitive settings require dual approval.

---

# 11. Risk and compliance engine

## Layers of control

```text
1. Blocklists and confirmed-fraud watchlist
2. Order risk
3. Device, IP, email and behavioural intelligence
4. Cumulative amount limits
5. Transaction monitoring typologies
6. Beneficiary KYC and risk
7. Sanctions screening
8. Payout destination intelligence
9. Manual review and holds
10. Dual approval
```

## Order risk

NARA scores:

- amount
- first paid order for the creator
- order velocity
- beneficiary changes
- shared devices
- shared IPs
- shared bank accounts
- shared emails
- behavioural signals
- cumulative limits
- structuring and round-value patterns

Outcomes:

- **clear** — proceed
- **review** — manual review flag
- **hold** — settlement blocked
- **blocked** — order cancelled

## Device and behavioural intelligence

Signals:

- new device
- orders per device in 24 hours
- beneficiaries per device
- devices sharing an IP
- API-key order volume
- blocklisted device or IP

Scores:

- 70+ → hold
- 50+ → review

## Email and domain intelligence

Signals:

- disposable email domains
- role accounts like `admin@`
- free email providers
- email/name mismatch
- new domain
- shared domain
- blocklisted email or domain

Temporary and disposable email addresses are blocked at:

- the wizard
- the API
- the central order service
- the payer receipt email field

## Confirmed-fraud watchlist

When a beneficiary is confirmed as fraud, NARA propagates linked identities:

- email
- phone
- bank account
- device
- public IP
- name (watchlist match only)

Effects:

- beneficiary suspended
- outstanding settlements held
- future matching orders blocked
- name-only match escalated to review

## Sanctions and screening

NARA supports a screening workflow. The default provider is **review**, which means records remain unscreened or pending manual review.

No live sanctions provider result is fabricated.

## Payout destination intelligence

Before payout, NARA scores:

- destination account age
- first payout
- shared bank account
- payout velocity
- high-risk banks
- account-name mismatch
- destination added after collection
- optional bank-change cooling-off

A destination added after collection always triggers a hold.

## Holds

A hold can be created by:

- KYC requirement
- compliance review
- payout destination review
- legal preservation
- chargeback
- cooling-off
- cumulative limit
- transaction monitoring

A hold blocks payout.

## Dual approval

Sensitive financial actions require a second administrator:

- hold release
- refunds
- payout retry
- payout destination approval

The same administrator cannot approve their own request.

Default dual-approval threshold: **₦5,000,000**.

## Review message visibility

Customer-facing review banners are shown only after NARA records money.

- pre-payment risk flags stay internal
- paid compliance review shows the actual reason
- provider mismatch shows a specific review message
- no money received means normal payment instructions

---

# 12. Settlement and payouts

## Settlement pipeline

```text
Collection verified
      │
      ▼
Beneficiary verification and risk checks
      │
      ▼
Hold? ── yes ──► settlement on hold
      │ no
      ▼
Calculate commission, provider fee and net
      │
      ▼
Convert currency if required
      │
      ▼
Create payout
      │
      ▼
Provider payout
      │
      ▼
Provider confirmation
      │
      ▼
Order settled
```

## Payout safety

- one payout per settlement unless a verified retry is approved
- idempotency keys
- provider references stored
- unknown outcome requires manual verification
- already successful payouts cannot be retried
- processing/unknown payouts cannot be retried blindly
- payout amount must match provider confirmation

## Reconciliation

NARA compares:

- provider webhooks
- collections
- settlements
- payouts
- provider status queries
- ledger entries

Exceptions create review items.

## First payout and bank changes

- a payout destination created after collection is held
- optional cooling-off periods can be enabled
- first payout to a new destination is scored higher
- shared bank accounts and name mismatches are scored higher

## Status transition guard

Order and settlement statuses are not free text. Each status declares the statuses it may move to, and the guard runs on every model save.

- `awaiting_payment` cannot jump directly to `settled`
- a `cancelled` order cannot be paid unless operations record a verified provider collection
- a `paid` settlement cannot be reopened
- `requires_review` can return to `paid`, `processing` or `settled` only through the normal services
- illegal transitions raise `InvalidStatusTransitionException` and are blocked before the database write

Every legitimate transition still records a payment order event through the existing services.

## Ledger integrity and suspense

- every posted ledger entry must have equal debit and credit minor units
- posted entries are immutable; corrections use reversing/adjustment entries
- `php artisan nara:verify-ledger` checks each entry and each currency total
- the scheduler runs the check daily at 02:30
- unmatched provider collections are posted to `suspense_unmatched_collections`
- resolving a recovery releases suspense to `client_funds_payable`, `unclaimed_funds_payable` or back to provider clearing for refunds
- unmatched funds are never auto-settled

## Provider health and circuit breakers

Outbound provider calls track failures per provider in the cache.

- five failures inside ten minutes open the circuit for two minutes by default
- an open circuit blocks new outbound calls with a clear error and alerts super admins and finance
- inbound webhooks are never blocked by the circuit, so confirmed money is still recorded
- administrators can clear the health state from the provider page
- thresholds are configured in `config/payments.php` under `health`

---

# 13. Refunds, disputes and chargebacks

## Refunds

Refund requests:

- cannot exceed the recorded collection
- may require dual approval above the threshold
- update the collection and ledger
- are recorded as events

## Disputes

Disputes record:

- provider
- provider reference
- amount and currency
- reason
- evidence
- due date
- status
- resolution notes

## Chargeback webhooks

Endpoint:

```http
POST /webhooks/chargebacks/{provider}
X-Chargeback-Signature: <HMAC-SHA256(raw body, secret)>
```

No live chargeback provider is enabled by default. The endpoint returns `503` until configured.

Events:

- opened
- evidence required
- evidence submitted
- won
- reversed
- lost
- accepted
- rejected

Every event is stored with an idempotency key.

## Payer reports

Payers can report:

- payment not received
- wrong amount
- suspected scam
- other issues

Reports are visible to support, finance and compliance.

---

# 14. Legal, evidence and AML

## Legal requests

NARA records:

- agency
- agency case number
- requester
- request type
- legal basis
- received and due dates
- status
- notes
- preservation holds

## Evidence packs

Evidence packs include:

- legal request
- payment order
- beneficiary data
- cases
- audit logs
- provider transaction and payout data
- SHA-256 integrity hash

## Law-enforcement evidence links

Compliance/admin users can create a time-limited evidence link for a named recipient and agency.

- expires from 1 to 720 hours
- can be revoked
- every access creates a new export
- access count, last access time and IP are recorded
- raw token shown once

Public endpoint:

```http
GET /law-enforcement/evidence/{token}
```

## Preservation holds

Legal holds prevent deletion or release until reviewed.

## SAR/STR filings

NARA supports:

- draft
- ready
- submitted
- accepted
- rejected

Filing records include narrative, subject snapshot, amount, currency, due date and reference.

## AML export

```bash
php artisan nara:export-aml --days=30
```

Exports cases and SAR/STR filings to CSV for review.

This is not a live NFIU/goAML submission adapter.

## Audit chain

Compliance and admin audit entries are hash-chained.

```bash
php artisan nara:verify-audit-chain
```

The command runs daily. A broken sequence or hash is treated as tampering.

---

# 15. Admin console

## Main sections

| Section | Purpose |
|---|---|
| Dashboard | Operational overview |
| Transactions | Payment activity |
| Payment orders | Order details, reconciliation, KYC, holds |
| Collections | Provider payments |
| Settlements | Fee and payout calculations |
| Payouts | Provider payout status |
| Refunds | Refund records |
| Recovery queue | Unmatched and late provider collections held in suspense |
| Payer reports | Payer complaints |
| Disputes | Evidence and resolution |
| Conversions | FX records |
| Risk overview | Alerts, holds, KYC, cases |
| Risk alerts | Investigate and resolve |
| KYC review | Review submissions |
| Fraud watchlist | Confirmed-fraud registry |
| Compliance cases | Investigations, SLA, referrals and recovery |
| Screening | Sanctions/PEP workflow |
| Network and identity | Linked devices, IPs, accounts and names |
| Email and device intelligence | Fraud signals |
| Payout destinations | Destination scoring |
| Approvals | Dual approvals |
| Fraud assurance | Metrics and audit-chain status |
| Legal requests | Evidence and preservation |
| SAR/STR filings | Reporting workflow |
| Finance | Commissions, ledger, reconciliation, reports |
| Accounts | Beneficiaries, live access, developers |
| System | Providers, webhooks, activity, settings, users, queue |

## Emergency controls

Super administrators have a dedicated emergency page under System.

Available controls:

- pause new payment requests
- pause automatic settlements
- pause provider payouts

Each change requires a reason and is written to the audit log with the administrator, timestamp and affected component. The dashboard shows a red banner while any control is active.

The controls are fail-safe:

- pausing new requests blocks order creation only; existing paid orders continue through review
- pausing settlements records an event on the order and leaves existing payouts untouched
- pausing payouts places a settlement hold and raises a risk hold exception; no payout is initiated

## Role-based menus

The sidebar is filtered by role.

Restricted routes return `403`, not just hidden links.

---

# 16. API and developer platform

## API keys

- sandbox and live environments
- scopes:
  - `read`
  - `orders.write`
  - `sandbox.write`
  - `refunds.write`
- rate limit per minute
- optional IP allowlist
- optional expiry
- optional HMAC request signing

## Endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/currencies` | Supported currencies |
| GET | `/api/v1/banks` | Active settlement banks |
| GET | `/api/v1/payment-orders` | List orders |
| POST | `/api/v1/payment-orders` | Create order |
| GET | `/api/v1/payment-orders/{reference}` | Order status |
| POST | `/api/v1/payment-orders/{reference}/refunds` | Request refund |
| POST | `/api/v1/sandbox/payment-orders/{reference}/pay` | Simulate sandbox payment |
| GET | `/api/v1/health` | Health check |

## Idempotency

Order creation supports `Idempotency-Key`.

A repeated request with the same key does not create a duplicate order.

## Request signing

Headers:

```http
X-API-Key: nara_live_...
X-NARA-Timestamp: 1795978362
X-NARA-Nonce: request-nonce
X-NARA-Signature: <hex HMAC-SHA256>
```

Canonical string:

```text
timestamp
nonce
METHOD
/path?query
raw body
```

Rules:

- timestamp within 300 seconds
- nonce single-use for 10 minutes
- replay rejected
- invalid signature returns `401`

## Webhooks

Developer webhooks are signed and can be replayed from the developer portal.

Order review events include:

- `order.requires_review`

## Developer portal

- API keys
- organisations and invitations
- statements
- profile and password
- MFA
- live access requests
- webhook endpoints and deliveries

---

# 17. Notifications

NARA supports:

- email
- SMS, provider-gated
- WhatsApp, provider-gated

Email notifications include:

- creator email OTP
- beneficiary OTP
- beneficiary KYC required
- KYC approved or rejected
- payment received
- payment mismatch
- settlement initiated
- settlement completed
- settlement failed
- payer receipt
- admin alerts

Admin alerts go to the configured alert mailbox, defaulting to the support mailbox.

---

# 18. Security and privacy

## Accountless security

- no creator account required
- private management tokens are random and hashed at rest
- public payment tokens are separate from management tokens
- tokens are never logged

## Data protection

- bank account numbers encrypted at rest
- creator email and phone encrypted
- KYC date of birth, address, phone and ID number encrypted
- passwords hashed
- API keys stored as hashes
- signing secrets encrypted
- sensitive data access is role-restricted and audited

## Web security

- CSRF protection
- rate limiting on sensitive routes
- security headers
- request IDs
- Cloudflare Turnstile on public write forms
- trusted proxies
- HTTPS enforcement in production
- MFA for administrators and developers
- admin IP allowlist support
- session version checks

## Audit

- admin activity log
- compliance audit log
- order event trail
- risk alerts
- evidence exports
- hash-chained audit entries
- daily audit-chain verification

## Retention

Commands exist to:

- anonymise old terminal order data
- prune API logs
- prune KYC documents
- prune personal data
- prune failed queue jobs

Legal holds prevent deletion.

---

# 19. Operations and deployment

## Deployment

```bash
git pull
composer install
php artisan migrate
php artisan optimize:clear
php artisan queue:restart
```

## Queue worker

```bash
php artisan queue:work --queue=default,webhooks,settlements,payouts,notifications
```

## Financial integrity checks

```bash
php artisan nara:verify-ledger
php artisan nara:verify-audit-chain
```

Both run daily through the scheduler and return a non-zero exit code when they find a problem, so they can be wired into monitoring.

The queue worker must be running for:

- webhook processing
- settlement
- payout
- notifications
- OTP delivery

## Scheduler

```bash
php artisan schedule:work
```

or cron:

```cron
* * * * * cd /path/to/nara && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks:

- expire orders
- expiry reminders
- payout checks
- daily reconciliation
- API log pruning
- failed-job alerts
- queue heartbeat
- health monitoring
- settings integrity
- audit-chain verification
- AML export

## Health

```http
GET /api/v1/health
```

Checks:

- database
- cache
- storage
- failed jobs
- queue heartbeat

## Backups

- database backup
- storage backup for KYC documents
- restore runbook
- off-server retention

## Monitoring

- application logs
- queue failures
- failed jobs alert
- settlement and payout exceptions
- provider webhook signature failures
- audit-chain failures

## Smoke test

```bash
BASE_URL=https://usenara.ng ./scripts/smoke.sh
```

---

# 20. What is live, provider-gated and organisational

## Live in the application

- accountless order creation
- bank-account verification through the configured provider
- temporary virtual accounts through the configured provider
- provider webhooks
- collections and reconciliation
- NGN settlement
- commission and ledger
- payout through the configured provider
- KYC review workflow
- risk scoring
- device, email and behavioural intelligence
- blocklists and confirmed-fraud watchlist
- holds and dual approvals
- transaction limits and monitoring
- disputes, refunds and chargebacks
- legal requests and evidence packs
- evidence access links
- SAR/STR workflow
- AML CSV export
- audit chain
- admin roles
- API and developer portal
- email OTP and notifications

## Provider-gated

These require contracts, credentials and approved adapters:

- live sanctions, PEP and adverse-media screening
- NIN, BVN, liveness and document verification
- CAC, director and UBO verification
- live chargeback provider
- Ghana and other settlement corridors
- mobile money
- USD collections and payouts
- real FX corridors

The system keeps these as interfaces or review workflows. It does not fabricate provider results.

## Organisational

- independent AML/CFT audit
- penetration test
- red-team fraud exercises
- bug bounty
- fraud insurance and reserves
- regulatory licensing
- NFIU/FinCEN/OFAC readiness review
- law-enforcement relationships
- legal review of terms and privacy

---

# 21. One-page presentation summary

## What NARA is

NARA lets anyone create a payment request without an account, gives the payer a temporary bank account, verifies the payment and settles the money to a verified beneficiary.

## Why it matters

- no merchant account
- no wallet
- no app
- automatic settlement
- strong fraud and compliance controls
- complete audit trail

## How it works

1. Creator creates request.
2. NARA issues temporary account.
3. Payer transfers.
4. Provider confirms payment.
5. NARA checks risk and KYC.
6. NARA deducts commission.
7. NARA pays beneficiary.
8. Provider confirms payout.
9. Order settled.

## Controls

- KYC
- sanctions screening workflow
- confirmed-fraud watchlist
- device, email and behavioural intelligence
- cumulative limits
- transaction monitoring
- payout destination scoring
- holds
- dual approvals
- audit chain
- legal evidence packs

## Roles

- Super admin
- Administrator
- Finance
- Compliance
- Auditor
- Support
- Read only

## Current scope

- NGN settlement today
- sandbox and configured live providers
- other corridors provider-gated
- live sanctions and identity providers require approved contracts

## What NARA does not do

- it does not replace banks, regulators or law enforcement
- it does not fake sanctions or identity results
- it does not guarantee prosecution

It detects, blocks, preserves evidence, reports and cooperates.

---

# 22. Appendix

## A. Status reference

### Order

`awaiting_payment`, `paid`, `processing`, `settled`, `expired`, `cancelled`, `requires_review`, `failed`

### Collection

`pending`, `received`, `confirmed`, `mismatch`, `late`, `failed`, `refunded`

### Settlement

`pending`, `on_hold`, `awaiting_conversion`, `converting`, `ready`, `payout_queued`, `payout_processing`, `paid`, `failed`, `cancelled`

### Payout

`pending`, `initiated`, `processing`, `successful`, `failed`, `reversed`, `unknown`

## B. URL map

### Public

| URL | Purpose |
|---|---|
| `/` | Home |
| `/create` | Create payment request |
| `/order/{token}` | Private management page |
| `/pay/{token}` | Public payment page |
| `/track` | Track a payment |
| `/verify-beneficiary/{token}` | Beneficiary KYC |
| `/law-enforcement/evidence/{token}` | Time-limited evidence link |
| `/developers` | Developer information |
| `/status` | Service status |

### Admin

| URL | Purpose |
|---|---|
| `/admin` | Dashboard |
| `/admin/orders` | Payment orders |
| `/admin/kyc-review` | KYC review |
| `/admin/risk` | Risk overview |
| `/admin/risk/approvals` | Dual approvals |
| `/admin/risk/watchlist` | Fraud watchlist |
| `/admin/risk/assurance` | Fraud assurance |
| `/admin/legal-requests` | Legal requests |
| `/admin/filings` | SAR/STR filings |
| `/admin/settings` | System settings |
| `/admin/users` | Admin users |

### API

| URL | Purpose |
|---|---|
| `/api/v1/currencies` | Currencies |
| `/api/v1/banks` | Banks |
| `/api/v1/payment-orders` | Orders |
| `/api/v1/health` | Health |

## C. Default thresholds

| Control | Default |
|---|---:|
| NGN minimum order | ₦100 |
| NGN maximum order | ₦50,000,000 |
| Review flag | ₦2,000,000 |
| Compliance hold | ₦10,000,000 |
| Dual approval | ₦5,000,000 |
| KYC threshold | ₦50,000 |
| KYC reverification | 365 days |
| Creator daily limit | ₦20,000,000 |
| Creator 30-day limit | ₦100,000,000 |
| Beneficiary daily limit | ₦20,000,000 |
| Beneficiary 30-day limit | ₦100,000,000 |
| Device daily limit | ₦20,000,000 |
| IP daily limit | ₦40,000,000 |
| Trusted multiplier | 2× after 5 successful payouts |
| Limit review ratio | 80% |
| Order velocity | 20 per 24 hours |
| Mule payers | 10 distinct payers per beneficiary per 24 hours |
| Beneficiary change review | 48 hours |
| Refund ratio review | 30% |
| Payout destination hold score | 70 |
| New payout account | 24 hours |
| Payout velocity | 3 per 24 hours |
| Behavioural hold score | 70 |
| Behavioural review score | 50 |
| OTP expiry | 10 minutes |
| OTP attempts | 5 |
| KYC link expiry | 72 hours |
| Remembered email | 180 days |
| API signature timestamp | 300 seconds |
| API nonce reuse window | 10 minutes |

## D. Glossary

| Term | Meaning |
|---|---|
| **Accountless** | The creator does not create a NARA account. |
| **Beneficiary** | The person or business receiving settlement. |
| **Chargeback** | A provider reversal of a payment. |
| **Collection** | Money received against an order. |
| **Commission** | NARA’s fee. |
| **Dual approval** | A second administrator approves a sensitive action. |
| **Evidence pack** | A signed export of records for legal use. |
| **Hold** | A block on settlement. |
| **KYC** | Identity verification. |
| **Ledger** | Accounting record of money movement. |
| **Mismatch** | Provider event does not match the request. |
| **Payout** | Transfer to the beneficiary bank. |
| **Payer** | The person paying the request. |
| **Reconciliation** | Comparing NARA and provider records. |
| **Settlement** | Fee calculation and payout preparation. |
| **Temporary account** | Virtual account issued for one request. |
| **WORM** | Write once, read many immutable storage. |

---

**End of document**
