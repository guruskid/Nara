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

Keys are shown once and stored only as SHA-256 hashes. Revoke a key immediately in Admin → API clients. Each key is scoped to its own orders and has its own per-minute rate limit.

Keys can be restricted in Admin → API clients:

- **Scopes** — `read`, `orders.write`, `sandbox.write`, `refunds.write`. A key without the required scope returns `403` with `required_scope`.
- **Allowed IPs** — exact IPv4/IPv6 addresses or CIDR ranges. Empty allows any IP.
- **Expiry** — expired keys return `401`.
- **Active** — revoked or inactive keys return `401`.

Every response includes:

```http
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 42
X-RateLimit-Reset: 1780000000
```

A `429` response also includes `Retry-After` and a JSON `retry_after` value in seconds.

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
- `beneficiary_verification_status`, `verification_required` and `settlement_status`

The management URL is not stored in raw form and cannot be recovered. Keep it in the integrating system.

#### Idempotency

Send an `Idempotency-Key` header (1–100 chars: letters, numbers, `.`, `_`, `:`, `-`) to make retries safe:

```http
Idempotency-Key: order-1042-create
```

- The first request creates the order and stores the encrypted response for replay.
- Repeating the same key and body returns the same order with `Idempotent-Replay: true`.
- Reusing the key with a different body returns `409`.
- Keys are scoped to the API client and pruned after 48 hours.

Validation errors return `422` with an `errors` object. Provider failures return `502` and never fake a successful order.

Beneficiary KYC and settlement holds apply equally to public-site and API-created orders. See [BENEFICIARY_VERIFICATION.md](BENEFICIARY_VERIFICATION.md).

### `GET /api/v1/payment-orders`

Returns paginated orders created by the authenticated API client.

Query parameters:

| Parameter | Notes |
|---|---|
| `page` | Page number, default `1` |
| `per_page` | `1`–`100`, default `25` |
| `status` | One order status, e.g. `awaiting_payment`, `paid`, `settled` |
| `reference` | Prefix match on the NARA reference |
| `from` / `to` | `Y-m-d` created-at range |

Response includes `data`, `meta` (`current_page`, `per_page`, `total`, `last_page`, `has_more`) and `links` (`next`, `previous`).

### `GET /api/v1/payment-orders/{reference}`

Returns status/tracking and virtual account information for an order owned by the client. Orders created by another API client return `404`.

### `POST /api/v1/payment-orders/{reference}/refunds`

Requests a refund for a confirmed collection. Requires the `refunds.write` scope.

```json
{
  "amount": "250.00",
  "reason": "Customer requested a partial refund"
}
```

- `amount` is optional; when omitted the full collected amount is requested.
- Creates a `requested` refund for admin review and processing.
- The provider must support refunds, otherwise `422` is returned.
- `Idempotency-Key` is supported; repeating it returns the existing refund.
- Admins receive an operational alert and process the refund through the order console.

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

API clients belong to an organisation. Owners and admins can invite existing developer accounts in **Developer → Team**; all members see the organisation's clients, orders, webhooks and statements, while only owners/admins can manage keys and webhooks.

For local development, set `NARA_DEV_API_KEY` in `.env`; the seeder ensures a matching sandbox client.




## Developer webhooks

Configure endpoints in **Developer → Webhooks**. Each endpoint belongs to one API client and has its own signing secret.

Events:

- `order.created`
- `order.paid`
- `order.requires_review`
- `order.processing`
- `order.settled`
- `order.failed`
- `order.expired`

Each delivery is a JSON POST with:

```http
X-NARA-Event: order.paid
X-NARA-Delivery: evt_...
X-NARA-Timestamp: 1780000000
X-NARA-Signature: sha256=<hex>
```

Verify with:

```text
hash_hmac('sha256', timestamp . '.' . rawBody, endpointSecret)
```

Compare in constant time, reject stale timestamps and never trust the body without a valid signature.

Delivery behaviour:

- Non-2xx responses and connection failures retry with backoff (1m, 5m, 15m, 30m, 60m).
- Up to six attempts are made.
- Every attempt is recorded with response code, body excerpt and error.
- Developers can replay a delivery from the portal.
- Endpoints must be public HTTPS URLs; private, loopback and link-local addresses are rejected.

Queue workers must be running on the `webhooks` queue:

```bash
php artisan queue:work --queue=default,notifications,webhooks
```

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

No API key required. Returns `200` when the database, cache and storage checks pass, otherwise `503`.

```json
{
  "status": "ok",
  "service": "nara",
  "api_version": "v1",
  "time": "2026-11-26T11:00:00+00:00",
  "checks": {"database": true, "cache": true, "storage": true},
  "queue": {"failed_jobs": 0}
}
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

## Signed API requests

Live or high-value API clients can require HMAC request signing. Enable it from **Admin → API clients → Edit → Require signed requests** and copy the signing secret shown once.

Required headers:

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
raw request body
```

Signature:

```text
hex(hmac_sha256(secret, canonical_string))
```

Rules:

- timestamp must be within 300 seconds
- nonce must be 8–100 characters and is single-use for 10 minutes
- replayed nonce is rejected
- missing or invalid signature returns `401`
