# Payment providers

NARA never hardcodes provider credentials or exchange rates. Secrets are environment variables only. The provider layer is capability-based; unsupported operations fail explicitly.

## Capability matrix (seeded defaults)

| Capability | Sandbox | Monnify | Flutterwave v3 | Fincra |
|---|---|---|---|---|
| NGN virtual account | Yes | Yes | Yes | No |
| USD virtual account | Sandbox only | No | No | No |
| Non-NGN African collection | Sandbox only | No | No | No |
| Bank verification | Yes | Yes | Yes | Yes |
| Payout | Yes | Yes | Yes | Yes (NGN) |
| FX quote / conversion | Yes | No | No | Yes |
| Refund | Yes | No | Yes | No |
| Provider-side account expiry | Yes | No | No | No |
| Exact amount enforcement | Yes | No | Yes | N/A |
| Open amount | Yes | Yes | No | N/A |

Admins can edit capabilities and supported currencies in **Admin → Providers**. Capabilities are enforced at runtime, not just displayed.

## Routing

Use **Admin → Settings → Providers** to route operations independently:

- `collection_provider` — default NGN collection
- `collection_provider_<ISO>` — per-currency collection
- `payout_provider` — payout provider
- `verification_provider` — bank verification
- `conversion_provider` — executable FX

A common production topology is:

```
Monnify / Flutterwave → NGN virtual accounts + webhooks
Fincra                → FX quote/conversion + NGN payouts
```

Only enable a provider after confirming that its contract permits collecting funds on behalf of third parties and forwarding settlement to their bank accounts.

## Monnify

Base URL (sandbox): `https://sandbox.monnify.com`

Endpoints used:

- `POST /api/v1/auth/login` — Basic auth with API key/secret, returns `responseBody.accessToken`
- `POST /api/v1/bank-transfer/reserved-accounts` — invoice reserved account (no BVN/NIN requirement)
- `GET /api/v1/disbursements/account/validate?accountNumber=&bankCode=`
- `GET /api/v2/bank-transfer/reserved-accounts/transactions`
- `POST /api/v2/disbursements/single`
- `GET /api/v2/disbursements/single/summary?reference=`

Webhook: `monnify-signature` header, HMAC-SHA512 of the raw body using the secret key. Duplicate events are keyed by transaction/reference.

Notes:

- Reserved accounts do not enforce NARA's order expiry at the provider. NARA closes the order itself and flags late transfers.
- Payouts require `MONNIFY_SOURCE_ACCOUNT_NUMBER`.
- NGN only in this adapter.

## Flutterwave v3

Base URL: `https://api.flutterwave.com`

Endpoints used:

- `POST /v3/virtual-account-numbers`
- `GET /v3/virtual-account-numbers/{order_ref}`
- `POST /v3/accounts/resolve`
- `POST /v3/transfers`
- `GET /v3/transfers/{id}`
- `POST /v3/refunds`

Webhook: `verif-hash` header must equal `FLUTTERWAVE_WEBHOOK_SECRET_HASH`.

Notes:

- Amount is passed to the virtual account request for fixed-amount orders.
- Open-amount requests are rejected by this adapter because its documented account-level amount behaviour is not assumed.
- NGN only in this seeded adapter.
- Refunds require the provider transaction ID.

## Fincra

Base URL (sandbox): `https://sandboxapi.fincra.com`

Endpoints used, based on Fincra's official SDK documentation:

- `GET /resolve` — Nigerian bank account resolution
- `POST /disbursements/payouts`
- `GET /core/transactions/disbursements/by-customer-reference`
- `POST /quotes/generate`
- `POST /conversions/initiate`

Authentication: `api-key` header.

Webhook:

- Implemented as `x-fincra-signature` = HMAC-SHA512(raw body, `FINCRA_WEBHOOK_SECRET`).
- **Confirm the current header name and signing algorithm against Fincra's official documentation before enabling live webhooks.** Events without a configured secret and valid signature are rejected. NARA deliberately fails closed.

Notes:

- Fincra virtual accounts are merchant/sub-account onboarding products, not per-order temporary collection accounts. NARA does **not** use them as fake NGN/USD collection accounts.
- The adapter is used for bank resolution, NGN payouts and executable FX.
- USD and other Fincra corridors require explicit commercial approval and a verified adapter before enabling.

## NARA Sandbox

Local/testing only. Hard-disabled in production. It:

- generates clearly-labelled test account numbers in reserved prefixes,
- signs sandbox webhook payloads,
- supports all configured African currencies plus USD with test-only reference rates,
- returns a processing payout that is later verified as successful.

It must never be used to claim that a live payment occurred.

## Multi-currency and USD status

- All African currency codes are available in the currency picker **only when an enabled provider lists that currency**.
- Settlement is currently NGN for every collection currency.
- Live non-NGN African collections require a provider that supports the specific currency, virtual account type, FX and NGN payout. The architecture and sandbox flow are ready; the provider commercial programme is the gating factor.
- USD is additionally gated by `NARA_USD_COLLECTIONS_ENABLED` / Admin setting and provider approval.
- USD collection is not simulated in live adapters. No US account numbers are invented.

## Adding a provider

1. Implement `App\Services\Payments\Contracts\PaymentProviderInterface`.
2. Extend `AbstractProvider` for HTTP timeout/retry/logging.
3. Add the driver to `config/payments.php`.
4. Seed/sync with `php artisan nara:sync-providers`.
5. Set default capabilities and supported collection currencies.
6. Add mocked tests for every request/response mapping and webhook signature.
7. Test in the provider sandbox with no real customer funds.
