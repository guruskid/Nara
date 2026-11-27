# API and webhooks

All public endpoints are rate limited. Financial status is derived only from verified server-side provider events.

## Developer API (versioned)

Base path: `/api/v1`.

Authenticate with an API client key.

Developers can create sandbox keys in the **developer dashboard** at `/developer` after normal registration/login at `/register` or `/login`. Live keys are issued by an administrator in **Admin → API clients** and can be assigned to a developer account. See [GO_LIVE.md](GO_LIVE.md). Administrators can also use:

```bash
php artisan nara:create-api-client "My integration" --sandbox --rate=60
```

Send the key as:

```http
X-API-Key: nara_sandbox_...
```

or:

```http
Authorization: Bearer nara_sandbox_...
```

Keys are shown once and stored only as SHA-256 hashes. Revoke a key immediately in Admin → API clients. Each key is scoped to its own orders and has its own per-minute rate limit (HTTP 429 when exceeded).

### `GET /api/v1/currencies`

Returns enabled currencies that the current provider stack can actually collect, including limits, precision, settlement currency, open-amount support and sandbox flag.

### `GET /api/v1/banks`

Returns active Nigerian settlement banks (`name`, `code`, `country`, `currency`).

### `POST /api/v1/payment-orders`

Creates an accountless payment order.

```json
{
  "collection_currency": "GHS",
  "amount": null,
  "expiry_minutes": 60,
  "creator_name": "Kofi Mensah",
  "creator_email": "kofi@example.com",
  "creator_phone": "+233...",
  "bank_code": "058",
  "account_number": "0123456789",
  "customer_note": "Invoice 1042",
  "terms_accepted": true
}
```

Omit `amount` (or send `null`) for an open amount. Fixed amounts must respect `/currencies` limits and currency precision.

Response `201` includes:

- order reference and status
- tracking state, headline, message and steps
- requested/collected amount and settlement currency
- commission and payout estimate
- temporary virtual account details and instructions
- public `payment_url`
- one-time `management_url` (contains the private management token; store it securely)
- expiry, paid and settled timestamps

The management URL is not stored in raw form and cannot be recovered. Keep it in the integrating system.

Validation errors return `422` with an `errors` object. Provider failures return `502` and never fake a successful order.

### `GET /api/v1/payment-orders`

Returns the latest 50 orders created by the authenticated API client.

### `GET /api/v1/payment-orders/{reference}`

Returns status/tracking and virtual account information for an order owned by the client. Orders created by another API client return `404`.

### `POST /api/v1/sandbox/payment-orders/{reference}/pay`

Local/testing only. Simulates a signed sandbox payment for an order owned by the client.

```json
{"amount": "250.00"}
```

For fixed orders the amount must match; open-amount orders require a positive amount. The event is queued exactly like a real webhook. If queue workers run synchronously, the response reflects the updated state; otherwise poll the order endpoint.

### Sandbox rates

`GET /api/v1/sandbox/rates` returns test-only reference rates. Never treat them as production FX quotes.

### API key management

Admin → API clients:

- create sandbox/live clients
- set a per-client rate limit
- copy the one-time key
- revoke keys immediately
- audit every creation/revocation

For local development, set `NARA_DEV_API_KEY` in `.env`; the seeder ensures a matching sandbox client.


## Public status API

### `GET /api/v1/payments/{publicToken}/status`

Returns the current server-side order status. The token is the public token from the payment URL.

```json
{
  "reference": "NARA-ABC123XYZ",
  "status": "awaiting_payment",
  "status_label": "Awaiting payment",
  "paid": false,
  "settled": false,
  "requires_review": false,
  "tracking_state": "awaiting_payment",
  "tracking_headline": "Waiting for your payer",
  "tracking_message": "Send exactly the requested amount to the temporary account before the expiry time.",
  "expires_at": "2026-11-26T12:00:00+00:00",
  "expired": false,
  "server_time": "2026-11-26T11:00:00+00:00"
}
```

No beneficiary details, bank account numbers or internal IDs are returned.

### `POST /pricing/estimate`

Public website pricing calculator. Accepts `currency` and `amount`, returns commission, provider fee, rate (for cross-border), gross and estimated net settlement. It uses a live provider quote and does not persist a quote or create an order.

```json
{"currency":"GHS","amount":"250"}
```

Rate-limited. The result is an estimate; settlement uses an executable quote at the time of conversion.

### `GET /api/v1/health`

```json
{"status":"ok","service":"nara","time":"2026-11-26T11:00:00+00:00"}
```

## Provider webhooks

### `POST /webhooks/{provider}`

`provider` is a configured slug: `monnify`, `flutterwave`, `fincra` (sandbox is local-only). CSRF is excluded for this path; signatures are mandatory.

Responses:

- `200 {"status":"accepted"}` — stored and queued (or duplicate)
- `400 {"status":"rejected"}` — invalid/missing signature or unknown provider

The endpoint never performs a payout inline. It stores the event and dispatches a queue job.

### Signature summary

| Provider | Mechanism |
|---|---|
| Monnify | `monnify-signature`, HMAC-SHA512(raw body, secret key) |
| Flutterwave | `verif-hash` equals configured secret hash |
| Fincra | `x-fincra-signature`, HMAC-SHA512(raw body, webhook secret) — confirm against current official docs |
| Sandbox | `X-Nara-Sandbox-Signature`, HMAC-SHA256(raw body, sandbox secret) |

### Idempotency

- Every event has a unique `idempotency_key`.
- Repeat deliveries are ignored and logged as duplicates.
- A provider transaction can create at most one collection.
- A settlement can create at most one payout unless a verified admin retry is approved.

## Internal administrative endpoints

These require an authenticated admin session with MFA and a role. They are not a public API:

- `POST /admin/orders/{order}/verify-provider` — query provider status
- `POST /admin/orders/{order}/resolve` — accept/refund/hold after provider verification
- `POST /admin/orders/{order}/retry-payout` — verify prior failure, then retry
- `POST /admin/payouts/{payout}/check` — query provider status
- `GET /admin/beneficiaries/{beneficiary}/reveal` — audited sensitive data access
- `POST /admin/webhooks/{webhook}/replay` — replay a valid event (idempotency preserved)
- `PUT /admin/settings` — super-admin only
- `PUT /admin/providers/{provider}` — capabilities and supported currencies
- `GET /admin/reports/export?type=...&from=...&to=...` — CSV exports

## Webhook payload handling expectations

NARA expects providers to send their standard event shapes. Adapters defensively map documented fields and never trust client redirects/screenshots. Unknown event types are stored and marked ignored for review.

If a provider changes field names, add a mocked test and adjust the adapter; do not weaken signature checking.
