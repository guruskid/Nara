# Beneficiary verification and reusable KYC

## Principle

One beneficiary profile, reusable KYC and multiple payment requests. KYC reuse never disables transaction monitoring, sanctions screening or risk rules.

## Payment lifecycle

1. The creator supplies a bank account and contact details.
2. The bank account is verified with the provider.
3. The beneficiary profile is created or reused by verified bank-account ownership.
4. Payment webhooks are verified and the collection is recorded.
5. `ProcessSuccessfulPayment` runs beneficiary verification before settlement.
6. If verification is required, a `settlement_holds` record is created, the order is placed under review and the payout is blocked.
7. A single-use verification token is issued and emailed.
8. The beneficiary confirms control of the email with an OTP, submits identity information and an ID document, and the provider or compliance officer reviews it.
9. Approval releases eligible KYC holds and re-queues settlement.

## Thresholds

Defaults:

- NGN 500,000 (50,000,000 kobo)
- USD 500 (50,000 cents)
- Other currencies use the default threshold

Admins can request changes under **Admin → System settings → Risk**. Sensitive KYC policy changes require a second super administrator and are recorded in the immutable settings history. Thresholds cannot be lowered below the code-defined floor in `config/compliance.php`. `beneficiary_kyc_mandatory` forces KYC for every payment. Thresholds never override legal or provider requirements.

## Reuse and reverification

A verified beneficiary is not asked for documents again for the same approved bank account when:

- the bank account still matches
- the profile is active
- sanctions and risk checks pass
- the reverification interval has not elapsed

Reverification is required when:

- a new bank account is introduced
- identity information changes
- the reverification interval elapses
- sanctions or risk rules require review
- the beneficiary is suspended
- compliance requests it

A new bank account is linked to the same profile UUID only when the verified account name and email match an active verified profile. Email or name alone is never enough to merge unrelated people.

## Secure tokens

- 64-character random token
- only SHA-256 stored
- single-use
- configurable expiry
- older active tokens revoked when a new one is issued
- OTP required before the KYC form is shown
- first valid link load sends the OTP automatically; resend is only needed if it does not arrive
- one active OTP is kept per link, so refreshes do not send duplicates
- the applicant must be at least 18 years old
- rate-limited routes
- tokens never appear in logs or email parameters other than the link path
- all submissions create a compliance audit record

## KYC provider

Provider configuration lives in `config/compliance.php`. No KYC environment variables are required.

- `review` (default) keeps submissions pending for NARA staff review. It never fabricates verification.
- `manual` is an alias for the review workflow.
- `http` posts to the configured endpoint with a bearer token and expects:

```json
{"reference":"provider-ref","status":"verified|pending|rejected","message":"..."}
```

Webhook endpoint:

```http
POST /webhooks/kyc
X-KYC-Signature: <HMAC-SHA256(raw body, configured webhook secret)>
```

```json
{"reference":"provider-ref","status":"verified"}
```

Invalid signatures are rejected. A verified webhook updates the KYC record and beneficiary; a rejected webhook keeps settlement on hold and notifies the beneficiary.

## Settlement holds

`settlement_holds` records every hold with amount, currency, reason, status, creator and releaser.

- KYC holds are released automatically after approval when the admin setting **Allow automatic settlement after checks** is enabled (code default: enabled) and sanctions are not a potential/blocked match.
- A compliance hold created for a KYC-required order is released after KYC approval even when the original reason was the generic “Compliance review required before settlement.” reason.
- The order risk score is cleared for the resolved KYC orders before the settlement job is re-queued, so the re-evaluation does not immediately place the same order on hold again.
- Blocked or fraud-watchlist orders remain blocked even after KYC approval.
- Compliance holds require an authorized administrator.
- Holds at or above the dual-approval threshold require a different administrator to approve release.
- Releasing a hold re-queues settlement; duplicate payouts are prevented by the existing idempotency and settlement guards.

## Automatic review notifications

When a beneficiary submits KYC and the provider has not produced an automatic result, NARA alerts active super administrators, finance and support users. The beneficiary remains on hold until an authorised reviewer approves or rejects the submission.

On approval, NARA:

1. marks the beneficiary KYC as verified
2. releases eligible KYC settlement holds when automatic release is enabled
3. re-queues settlement and payout
4. emails the beneficiary

Compliance and sanctions holds remain separate and must be released by an authorised administrator.

## Identity graph and checks

Beneficiary profiles are linked by device, IP, email, phone, bank account and name similarity. Linked suspended/rejected profiles, shared attributes and new-account velocity increase risk and can trigger a hold.

Admin → Identity links shows the graph. Admin → Beneficiary → Identity checks can run NIN, BVN, liveness, document and business checks. The default provider keeps them pending for compliance review.

## Admin controls

- Order reconciliation page: shows the beneficiary KYC status, submitted identity details, ID document access and a direct link to the KYC review page before a reconciliation decision is made.
- KYC review queue: `/admin/kyc-review` lists pending, verified and rejected submissions with beneficiary, ID type, provider and document access.
- Beneficiary list: KYC status, risk level, account status, order count.
- Beneficiary profile: latest KYC submission details, ID document, bank accounts, KYC records, risk assessments, settlement holds and orders.
- Actions: approve with a review note, reject with a reason, request resubmission with a reason, send verification link, suspend, reactivate, release hold.
- Risk dashboard: verified/pending/rejected KYC, active holds, funds held, high-risk beneficiaries.
- Screening page: manual review of sanctions/PEP records.

Requesting a resubmission rejects the current KYC record, issues a new single-use link, revokes the old link and emails the beneficiary with the reviewer’s note. Approval requires a note so the reviewer records why the identity matched.

Administrators with `compliance`, `finance` or `super_admin` can review KYC details, documents, approve, reject or request resubmission. `support` can view beneficiary status and send verification links but cannot see KYC details or documents. Only `super_admin` can suspend/reactivate.

## Security

- Sensitive beneficiary fields are encrypted casts.
- KYC documents use the private `local` disk.
- Document downloads require sensitive-data permission and are audited.
- Verification uses CSRF-protected web routes and rate limits.
- Provider responses are stored without raw ID numbers or documents.
- No KYC result is considered successful from form submission alone.
- No payout is released by a browser redirect or webhook alone.

## API

API-created orders follow the same engine. Order responses expose:

- `beneficiary_verification_status`
- `verification_required`
- `settlement_status`

Internal risk scores, sanctions intelligence and investigation notes are never exposed to developers.

## Known limitations

- A live KYC provider and approved sanctions/PEP data source require contracts and credentials.
- The integration is provider-independent; vendor adapters must be added for specific providers.
- Automated adverse-media screening and ongoing re-screening jobs require a provider.
- The equal treatment of a “profile UUID” across multiple bank-account rows is a pragmatic grouping; a future schema may normalise profiles and accounts further.
