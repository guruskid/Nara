# Making a developer go live

A developer can integrate entirely in sandbox without administrator involvement. Going live is a controlled approval process because real customer funds, provider onboarding and compliance are involved.

## 1. Developer sandbox work

The developer should:

1. Register at `/register` and sign in at `/login`.
2. Create a sandbox API key at `/developer`.
3. Complete the integration using `/developers`:
   - create fixed and open-amount orders,
   - verify bank accounts,
   - simulate sandbox payments,
   - poll status/tracking,
   - test duplicate and late-payment handling.
4. Submit a **Request live access** KYB/KYC application from the developer dashboard, including business registration, representative details, expected volume, corridors and verification documents:
   - company registration certificate (CAC or local equivalent),
   - CAC status report / company extract,
   - representative government ID,
   - optional proof of business address,
   - optional authorization letter.

A sandbox key cannot create live orders. NARA enforces this at the API layer.

## 2. NARA review and provider approval

Before a live key is issued:

- Verify the developer’s business, ownership, website/use case and expected volume.
- Confirm the provider permits **third-party collection and onward settlement** for that business.
- Complete provider onboarding/KYC for Monnify, Flutterwave and/or Fincra.
- Approve only the currencies, countries and mobile-money corridors the provider has approved.
- Record the approval decision and any limits.

The provider’s approval is the real gate. Code configuration cannot bypass it.

## 3. Approve the application

In **Admin → Live access requests**:

- review the KYB/KYC information and downloaded documents;
- confirm provider approval, allowed corridors and limits;
- approve or reject with a reason.

Approval enables the developer to create a live key from their own dashboard. Rejection sends the developer the reason and allows them to update and reapply. The decision, reviewer and every document download are audited. Documents are stored on the private disk and are not publicly accessible.

## 4. Production platform configuration

Set the production environment:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://getnara.com
NARA_FORCE_HTTPS=true
SESSION_SECURE_COOKIE=true
NARA_SANDBOX_ENABLED=false
NARA_PAYMENT_PROVIDER=monnify
```

Then:

- Add live provider credentials and webhook secrets.
- Enable the live provider in **Admin → Providers** and set mode to `live`.
- Route collection, verification, conversion and payout to approved providers.
- Enable only approved currencies and corridors.
- Register production webhook URLs.
- Run queue workers and the scheduler.
- Confirm HTTPS, backups, monitoring and failed-job alerts.

## 5. Issue the live key

After approval the developer can open `/developer`, choose **Live** in the key form and create one active live key. They can revoke it and create a replacement later.

Administrators may still issue live keys directly in **Admin → API clients**:

1. Create a client.
2. Select **Live**.
3. Assign it to the developer account (optional but recommended).
4. Copy the one-time raw key and send it through a secure channel.

Or from the server:

```bash
php artisan nara:create-api-client "Developer name" \
  --live \
  --rate=120 \
  --user=developer@example.com
```

Assigned keys appear in that developer’s `/developer` dashboard. Admin-issued keys without an owner do not appear in a developer dashboard.

## 6. Developer cutover

The developer:

- replaces the sandbox key with the live key,
- keeps the base URL `/api/v1`,
- stops using `/api/v1/sandbox/...`,
- runs a small controlled live transaction,
- verifies webhook/status tracking and settlement.

## 7. Controlled go-live checks

- [ ] Provider production approval covers third-party collection and settlement.
- [ ] Live provider credentials and webhook secrets are valid.
- [ ] `NARA_SANDBOX_ENABLED=false` and sandbox keys cannot create orders.
- [ ] Only approved currencies/corridors are enabled.
- [ ] Live access was approved through the KYB/KYC workflow and a live key exists.
- [ ] Small live collection and payout verified.
- [ ] Duplicate webhook produces no duplicate payout.
- [ ] Unknown/failed payouts alert administrators.
- [ ] Reconciliation and support escalation paths are active.

## Revoking access

Revoke a live key immediately in **Admin → API clients**. Revocation is effective on the next request. Revoke all keys for a developer when their contract or approval ends.
