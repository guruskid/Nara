# Architecture

NARA is a modular Laravel monolith. Controllers validate and delegate; business rules live in services; provider HTTP details live in adapters.

## Request flow

```text
Blade / Alpine
   │
   ├── Public controllers (wizard, order, payment, API status)
   ├── Admin controllers (RBAC + MFA + audit)
   └── Webhook controller (signature verification only)
          │
          ▼
     Service layer
     ├── Orders / Beneficiaries / Pricing
     ├── Collections / Settlement / Payouts / Reconciliation
     ├── Conversions / Commission / Ledger
     ├── Webhooks / Notifications
     └── PaymentProviderManager → provider adapter
          │
          ▼
     MySQL/PostgreSQL + queues
```

## Key modules

| Module | Responsibility |
|---|---|
| `Services/Orders` | Accountless wizard, secure tokens, order creation, cancellation, expiry |
| `Services/Beneficiaries` | Provider bank-name verification and encrypted beneficiary storage |
| `Services/Payments` | Contract, provider manager, capabilities, virtual account issuance |
| `Services/Collections` | Verified provider events, exact/open amount reconciliation, exceptions |
| `Services/Conversions` | Executable quotes, final conversions, pricing estimates |
| `Services/Settlements` | Commission, settlement, idempotent payouts, ledger, reconciliation |
| `Services/Webhooks` | Signature checks, event log, uniqueness and fan-out |
| `Services/Notifications` | Email, SMS/WhatsApp hooks, notification logs |
| `Services/Admin` | Audit trail |
| `Jobs` | Queue pipeline, retries, payout status checks |
| `Enums` | Order, collection, settlement, payout, currency and ledger states |

## Provider abstraction

`PaymentProviderInterface` defines virtual accounts, bank verification, collection lookup, payout initiation/status, quotes, conversions, refunds and webhooks. Every capability is explicit.

- `PaymentProviderManager` selects providers by capability **and** currency, with configurable routing.
- Unsupported operations throw `UnsupportedCapabilityException`; the UI shows a real error instead of pretending success.
- Provider credentials come from environment configuration. The database stores only non-secret routing/capability settings.
- `provider_transactions` records request/response references with unique idempotency keys.

## Order and money model

Money is stored as integer minor units plus an ISO currency. `App\Support\Money` uses BCMath for percentages, rates and conversions, rounding half-up at the target currency precision.

Order pricing is snapshotted in `commission_snapshot` at creation. Later commission-rule edits do not alter accepted orders. Cross-currency orders store the quoted rate, provider fee, final executed rate and conversion reference.

`collection_currency` is the payer's currency. For now `settlement_currency` is always **NGN**. The database and services already support adding other settlement currencies later.

The visitor country is resolved from Cloudflare `CF-IPCountry` or equivalent proxy headers. `config/settlement.php` controls which settlement countries are advertised as enabled. Only Nigeria is enabled today; Ghana and other countries see a notice that local settlement is not enabled yet. Do not enable a country until its payout corridor, bank data, verification and currency support are approved and tested.

Open-amount orders store `is_open_amount=true` and a null requested amount. The verified collection updates the order amount and commission is calculated from what was actually received.

## Settlement pipeline

1. Webhook signature is verified against the raw body.
2. Event is stored with a unique idempotency key; duplicates are ignored.
3. `ProcessWebhookEvent` parses the event and records a collection attempt.
4. Exact amount, currency and account are checked. Mismatches and late payments go to review.
5. A confirmed collection is written once (unique provider transaction ID).
6. `ProcessSuccessfulPayment` queues fee calculation.
7. `CalculateTransactionFees` creates the settlement, or queues FX conversion.
8. Conversion uses an executable quote and records final rate/fees.
9. `InitiateBeneficiaryPayout` creates a unique payout, then calls the provider.
10. `VerifyPayoutStatus` confirms success before the order becomes `settled`.
11. Ledger entries are written once with idempotency keys.

## Payout safety

- One payout record per settlement unless an administrator explicitly creates a **verified** retry.
- A retry first queries the provider and requires a definitive failed/reversed result.
- Timeouts and 5xx responses leave the payout `unknown`, never failed-by-assumption.
- Repeat status checks use exponential backoff; unresolved payouts move to manual review.

## Database highlights

- Encrypted beneficiary account numbers + deterministic hash for deduplication.
- `secure_token_hash` / `public_token_hash` indexes; public token stored encrypted for regeneratable payment links.
- Foreign keys, unique provider transaction IDs, unique payout idempotency keys.
- `financial_ledger` blocks updates/deletes at the model layer.
- `webhook_events` retains raw payloads and signature outcomes.
- `admin_activity_logs` retains administrator actions.

## Extending currencies or providers

1. Add the currency enum and precision.
2. Configure provider support (`collection_currencies`, capabilities) in Admin → Providers.
3. Confirm provider-approved corridors and FX capability.
4. Add an adapter implementing `PaymentProviderInterface`.
5. Add mocked integration tests for every endpoint used.
6. Never create simulated live account numbers.

## Organisations and teams

Developer accounts belong to organisations. Every developer gets a personal organisation, and owners/admins can invite existing developer accounts to share API clients, orders, webhooks and settlement statements.

- `organisations` — owner and display name
- `organisation_members` — user membership and role (`owner`, `admin`, `developer`)
- `api_clients.organisation_id` — the owning organisation

Access is resolved through organisation membership, with a legacy fallback for clients that have no organisation. Only owners/admins manage keys, webhooks and members; all members can view shared resources.

## Session versioning

`users.session_version` and `admin_users.session_version` invalidate stale sessions when a user chooses “sign out other sessions”. The current session is updated to the new version so it stays active.
