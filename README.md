# NARA

**Request. Receive. Done.**

NARA is an accountless payment collection and automatic settlement platform. A recipient creates a payment request, verifies a Nigerian bank account, shares a temporary collection account with a payer, and receives the net settlement after NARA commission and provider fees.

Built with Laravel 13, PHP 8.5, MySQL/PostgreSQL, Blade, Tailwind CSS 4 and Alpine.js.

## What is implemented

- Accountless order creation wizard (currency → amount → beneficiary verification → review → order).
- Fixed **or open** collection amounts. With an open amount the payer chooses what to send; commission and payout are recalculated from the verified amount received.
- NGN collections and collection currencies for **all African monetary zones**, with settlement in NGN for now. USD is supported behind an explicit provider-approval flag.
- Provider-independent payment architecture with contracts, capability checks, DTOs and adapters for:
  - **Monnify** (NGN reserved accounts, bank verification, payouts)
  - **Flutterwave v3** (NGN virtual accounts, bank verification, transfers, refunds)
  - **Fincra** (bank resolution, NGN payouts, executable FX quotes/conversions)
  - **NARA Sandbox** (local/testing only, explicitly labelled, disabled in production)
- Secure management links and separate public payment links. Public URLs use random 48-character tokens; management tokens are stored only as SHA-256 hashes.
- Bank account verification through the configured provider. Unverified accounts cannot be used for settlement.
- Commission engine with percentage, fixed, percentage + fixed, min/max, currency and provider-fee configuration. Rules are snapshotted into each order.
- Decimal-safe money arithmetic in integer minor units. No floating-point financial calculations.
- Signed webhook handling, replay/idempotency protection, raw event logs and explicit invalid-signature records.
- Automatic settlement pipeline with queued jobs:
  `ProcessWebhookEvent → ProcessSuccessfulPayment → CalculateTransactionFees → ExecuteCurrencyConversion → InitiateBeneficiaryPayout → VerifyPayoutStatus`.
- No payout is marked settled until the provider confirms success. Unknown payout states are queried before any manual retry; blind retries are blocked.
- Exception workflows for underpayment, overpayment, late payment and unmatched transfers.
- Immutable double-entry financial ledger with application-level update/delete guards.
- Expiry engine (`nara:expire-orders`) and payout reconciliation scheduler.
- Admin console with MFA (authenticator app or email codes), role-based access, audited sensitive actions, order/beneficiary inspection, provider configuration, webhook logs, commission rules, reconciliation, reports and CSV exports.
- Developer accounts with optional authenticator-app or email-code MFA, self-service sandbox API keys, KYB/KYC live-access applications with private company/representative document uploads and approved live-key creation.
- Transactional creator emails at request creation, payment received, payout initiated, settlement complete/failed, mismatch and expiry.
- Versioned developer API with API-key clients, order creation, status tracking, supported currency/bank metadata and sandbox payment simulation. Public developer guide at `/developers`.
- Normal developer registration/login at `/login` and `/register` with a self-service developer dashboard at `/developer`. Sandbox API keys are self-service; live keys are administrator-issued.
- Developers sign in normally at `/login`; administrators sign in separately at `/admin/login` with MFA.
- Public transaction lookup at `/track` for NARA references, provider references, bank transaction IDs and creator email (safe status only; no beneficiary or account data).
- Responsive public site with a live pricing calculator (provider-backed quotes), payment page, order management page, receipts and branded emails.
- Admin transaction table with search by creator email, NARA reference, provider reference and bank transaction ID.
- PHPUnit test suite using mocked provider responses. Real customer funds are never used in tests.

## Quick start

Requirements: PHP 8.3+, Composer, Node.js 20+, MySQL 8+ or PostgreSQL.

```bash
composer install
cp .env.example .env
php artisan key:generate

# Configure DB_* first, then:
php artisan migrate --seed
npm install
npm run build
```

Set `NARA_ADMIN_PASSWORD` before seeding (or use the local default printed by the seeder and change it immediately).

Run the app and workers:

```bash
php artisan serve
php artisan queue:work --queue=default,webhooks,settlements,payouts,notifications
php artisan schedule:work
```

Open `/admin`, sign in, and complete the MFA setup. In local environments the sandbox provider is enabled by default.

## Sandbox demo

1. Create a payment request at `/create`.
2. Choose a currency (for example GHS, KES, NGN) and either enter an amount or tick **Payer chooses amount**.
3. Verify a test Nigerian account such as `0123456789` with bank code `058`.
4. Open the payment page, then use **Open sandbox simulator** from the private management page.
5. Post the sandbox payment. The queue processes collection → conversion (for non-NGN) → payout.
6. The order is marked **Settled** only after the sandbox payout status is verified.

Sandbox account numbers are test-only, prefixed and clearly labelled. They are not real bank accounts and are never generated in production.


## Expiry and late payments

NARA expiry is enforced at the order layer. Some providers cannot close a virtual account at a custom time; in that case the account may still technically accept a transfer after the NARA window.

What happens if a payer pays after expiry:

1. The order is `expired` and the payment page shows that it closed.
2. If a provider webhook arrives later, NARA records the transfer as a **Late** collection, marks the order `requires_review`, and sends the recipient an update.
3. No payout is started automatically for a late payment. An administrator must query the provider, verify the amount/currency/account, and then either accept it (which resumes the normal settlement pipeline) or request a refund.
4. If the provider itself rejected or closed the account and no funds were received, there is no verified collection to settle. The payer’s bank will normally reject/reverse the transfer.

This prevents both silent loss and unsafe automatic settlement of an unexpected late payment.

## Creating an administrator

```bash
php artisan nara:create-admin you@example.com --name="Your Name" --role=super_admin
```

You will be prompted for a password if `--password` is omitted. Roles: `super_admin`, `finance`, `support`, `read_only`. On first login at `/admin/login`, the administrator must set up MFA.

Alternatively, set `NARA_ADMIN_EMAIL` and `NARA_ADMIN_PASSWORD` before seeding; the seeder creates a super administrator.

## Email updates to the order creator

NARA emails the creator:

- when the payment request is created (amount, account details, expiry and payment link),
- when payment is verified,
- when the payout is sent/initiated,
- when settlement is confirmed,
- when a payout fails, a payment mismatches, or an order expires.

SMS and WhatsApp are optional channels and remain disabled until configured.

## Launch lockdown

Enable or disable the coming-soon lockdown from the CLI:

```bash
php artisan nara:launch on
php artisan nara:launch off
php artisan nara:launch status
```

This is the same setting as **Admin → Settings → Launch lockdown**. Public pages and payment links render the coming-soon page in place; APIs return 503. Admin, webhooks and health checks remain available.

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Payment providers](docs/PAYMENT_PROVIDERS.md)
- [API and webhooks](docs/API.md)
- [Security and operations](docs/SECURITY_OPERATIONS.md)
- [SEO and metadata](docs/SEO.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Making a developer go live](docs/GO_LIVE.md)

## Testing

```bash
php artisan test
```

Tests use a separate MySQL database (`nara_test` by default, configured in `phpunit.xml`). Provider HTTP calls are faked. The suite covers order creation, verification failures, exact/under/over payments, duplicate webhooks, invalid signatures, late payments, expiry, open amounts, multi-currency conversion, commission calculations, idempotent payouts, provider rejection/timeouts, refunds, MFA and role restrictions.

## Important production notes

- **USD collections and non-NGN African collections are provider-gated.** NARA does not fabricate virtual accounts. A live provider must explicitly support the currency, corridor, account type and onward settlement arrangement. The sandbox demonstrates the full flow; production adapters only enable what the provider supports.
- Fincra's current adapter is used for bank resolution, NGN payouts and executable FX, not per-order virtual accounts.
- Confirm the current Fincra webhook signature header/algorithm against Fincra's official documentation before enabling live Fincra webhooks. The adapter is written defensively and rejects unsigned events.
- NARA is a technology platform, not a bank. Terms and privacy templates must be reviewed by qualified Nigerian counsel before launch.
- Set `APP_DEBUG=false`, `APP_ENV=production`, `NARA_SANDBOX_ENABLED=false`, HTTPS and secure cookies in production.
