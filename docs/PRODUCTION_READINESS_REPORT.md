# NARA — Production Readiness Report

**Application:** NARA (accountless payment collection and automatic settlement)
**Stack:** Laravel 13, PHP 8.5, MySQL, Blade, Tailwind, Vite, database queues, Laravel Scheduler, REST API
**Report date:** 29 November 2026
**Scope:** Production audit, security and financial-control improvements, staged without rebuilding the application.

---

## 1. Verdict

NARA is **materially stronger but not yet certified production-ready**.

The code base now passes its complete automated suite (277 tests, 1,288 assertions, zero failures) and a clean install from migrations and seeders. The remaining blockers are external: live provider credentials, live identity and sanctions providers, regulatory approval, an independent penetration test and an independent AML/audit review. Those cannot be completed in code alone.

The accountless model, the three-party identity separation (creator, payer, beneficiary), the existing risk engine and the existing settlement workflow were preserved. No duplicate payment workflow was introduced.

---

## 2. Audit method

The audit was performed against the actual code, schema, routes, services, jobs, commands and tests — not against documentation. A separate 47-migration schema was built in an isolated database to prove a fresh install works.

Assessment categories used throughout this report:

| Category | Meaning |
|---|---|
| Implemented and tested | Code exists and automated tests prove the behaviour |
| Implemented, not tested | Code exists but has no direct automated coverage |
| Partially implemented | Core exists, coverage or workflow is incomplete |
| Provider-dependent | Correct adapter exists, but needs live credentials/approval |
| Not implemented | No working implementation |
| Organisational | Requires legal, regulatory, insurance or third-party action |

---

## 3. Existing features inspected

- Public payment request wizard, collection page, payer receipt and problem reporting.
- Creator identity, email OTP, repeat-creator recognition, device and IP intelligence.
- Beneficiary records, bank account verification, bank account fingerprinting, KYC invitations, OTP and document upload.
- Payment orders, virtual accounts, provider webhooks, collection records, collection attempts, provider transactions.
- Commission rules, fee snapshots, FX quotes and conversions.
- Settlement preparation, settlement holds, dual approvals, payout initiation, payout verification and retries.
- Financial ledger, commission recognition, provider fee recognition, refunds and reversal entries.
- Risk engine, payout destination intelligence, identity graph, fraud watchlist and monitoring typologies.
- Chargeback webhooks, disputes, evidence packs, evidence access links, legal requests, legal holds, SAR/STR workflow and AML export.
- Admin roles, server-side role middleware, read-only write blocking, MFA, admin security and audit-chain verification.
- Developer portal, API keys, request signing, signing-secret rotation, idempotency, API request logs and webhook deliveries.
- Queue workers, scheduled commands, health monitoring and alerting.
- Reconciliation reports, notification logs and payer reports.

---

## 4. Features confirmed working

The following were exercised by the existing suite and remain green:

- accountless order creation with email verification, expiry and private/public token separation;
- sandbox collection webhooks with signature verification and duplicate suppression;
- automatic commission and provider-fee calculation with immutable snapshots;
- settlement preparation, holds, approval gating and payout idempotency;
- refunds, disputes, chargebacks and evidence exports;
- KYC review, beneficiary suspension, risk holds, watchlist and screening workflows;
- role-restricted admin navigation and server-side authorisation;
- audit hash-chain verification and daily reconciliation;
- API creation path sharing the same order service as the website;
- provider-gated behaviour returning safe errors instead of fabricated successes.

---

## 5. Problems discovered and fixed in this stage

| # | Problem | Impact | Fix |
|---|---|---|---|
| 1 | Emergency routes referenced `EmergencyController` without importing it | 500 error on the emergency panel; untestable kill switch | Correct controller import in `routes/web.php` |
| 2 | `LedgerIntegrityService` cast a `Currency` enum to string | Fatal error when verifying the ledger | Use `Currency->value` with a safe fallback |
| 3 | `LedgerService::totalsByCurrency()` had the same enum cast defect | Fatal error in ledger totals | Same correction |
| 4 | No explicit order/settlement transition guard | Arbitrary model updates could skip financial states | Central state machine plus model-level guard and exception |
| 5 | Unmatched provider collections created recovery records but no accounting entry | Money received was invisible to the ledger | Post unmatched funds to `suspense_unmatched_collections` inside a transaction |
| 6 | Resolving a recovery did not release suspense | Suspense account would grow permanently | Ledger release entry on `resolved` / `refunded` |
| 7 | Provider HTTP calls had timeouts and retries but no health state | A failing provider would keep receiving traffic | Per-provider circuit breaker with alerting and admin reset |
| 8 | Dashboard omitted holds, recoveries, refunds, reconciliation exceptions and provider health | Operators could miss money-affecting queues | Operations metrics and provider-health panel added |
| 9 | Compliance could call the recovery update route (UI hid it, route allowed it) | Compliance could trigger a financial release | Route restricted to super admin, admin and finance |
| 10 | Test fixtures moved orders straight from `awaiting_payment` to `settled` | Fixtures no longer represented real transitions | Reusable lifecycle helper in `CreatesNaraOrders` |
| 11 | Stray shell text inside `admin/risk/network.blade.php` | Leaked output buffer, risky test, malformed page | Removed; page now closes its section correctly |
| 12 | Finance fixture missing in tests (seeder creates only super admin) | Emergency negative test errored | Test creates a finance administrator when absent |

---

## 6. Changes implemented

### 6.1 Financial ledger

- Ledger verification service checks every entry and every currency total.
- `php artisan nara:verify-ledger` returns a non-zero exit code on imbalance and is scheduled daily at 02:30.
- Ledger writes reject zero/negative amounts and identical debit/credit accounts.
- Unmatched provider collections are posted to a suspense account in the same database transaction as the recovery record.
- Recovery resolution releases suspense to client funds payable, unclaimed funds payable, or provider clearing for refunds.
- Posted entries remain immutable; corrections continue to use adjustment/reversal entries.

### 6.2 Payment lifecycle

- `OrderStatus` and `SettlementStatus` now declare their legal transitions.
- The guard runs on every model update, including fixtures and future code paths.
- Illegal examples now fail before the database write:
  - `awaiting_payment → settled`;
  - `cancelled → processing`;
  - `settled → processing`;
  - `paid` settlement → `payout_processing`.
- Legitimate manual reconciliation paths remain available (`requires_review → paid`, `cancelled → paid` only through a recorded verified collection, `failed settlement → ready` only after provider confirmation).

### 6.3 Payment recovery

- Unmatched collections create a `payment_recoveries` record with provider transaction ID, amount, currency, receiving account, status, notes and assignment.
- Operators can investigate, assign, link to an order, resolve, refund or ignore.
- Unmatched funds are never auto-settled.
- Recovery updates are audited.
- Recovery records have SLA deadlines, stale-recovery alerts and CSV export without private bank data.

### 6.4 Emergency controls

- Super-admin-only panel with reason capture and audit logging.
- Controls: pause new payment requests, pause automatic settlements, pause provider payouts.
- Currency-specific pause controls are available for NGN, USD, GHS, KES, ZAR, XOF and XAF.
- Enforcement is fail-safe:
  - new orders raise a validation error;
  - settlement preparation records an event and stops;
  - payouts place a settlement hold and raise a risk hold exception.
- The dashboard shows an active-control banner.

### 6.5 Provider operations

- Per-provider failure tracking with configurable threshold, window and cooldown.
- Circuit opens after repeated timeouts/server errors, blocks outbound calls and alerts super admins/finance.
- Client errors (4xx) do not trip the breaker.
- Inbound webhooks are never blocked, so confirmed money is still recorded.
- Providers page shows health state and allows an authorised reset.

### 6.6 Admin operations view

The dashboard now includes active holds, held settlements, recovery queue, refunds, reconciliation exceptions, provider health and emergency-control state, in addition to existing collections, commissions, settled totals, FX volume, webhook failures and exceptions.

---

## 7. Database changes

Two additive migrations were added; no existing financial records were modified or deleted.

| Migration | Table | Purpose |
|---|---|---|
| `2026_01_01_004400_create_payment_recoveries.php` | `payment_recoveries` | Unmatched/duplicate/late collections requiring investigation |
| `2026_01_01_004500_create_emergency_controls.php` | `emergency_controls` | Persisted kill-switch state with reason and administrator |

Both tables were verified in an isolated fresh install. Total migrations after a clean build: **47**.

---

## 8. New services and components

| Component | Purpose |
|---|---|
| `app/Models/PaymentRecovery.php` | Recovery record and relationships |
| `app/Http/Controllers/Admin/RecoveryController.php` | Recovery queue and resolution |
| `resources/views/admin/recoveries/index.blade.php` | Recovery queue UI |
| `app/Services/Settlements/LedgerIntegrityService.php` | Entry and currency balance verification |
| `app/Console/Commands/VerifyLedger.php` | `nara:verify-ledger` |
| `app/Services/Admin/EmergencyControlService.php` | Kill-switch reads/writes and audit |
| `app/Http/Controllers/Admin/EmergencyController.php` | Emergency panel |
| `resources/views/admin/emergency/index.blade.php` | Emergency UI |
| `app/Models/EmergencyControl.php` | Persisted control state |
| `app/Services/Payments/ProviderHealthService.php` | Circuit breaker, failure tracking, status |
| `app/Exceptions/InvalidStatusTransitionException.php` | Explicit transition failure |
| `OrderStatus::allowedTransitions()` / `canTransitionTo()` | Order state machine |
| `SettlementStatus::allowedTransitions()` / `canTransitionTo()` | Settlement state machine |

---

## 9. Existing services modified

- `CollectionService` — transactional recovery creation and suspense posting.
- `LedgerService` — unmatched and recovery release entries, enum-safe totals.
- `OrderService` — emergency pause on new requests.
- `ProcessSuccessfulPayment` — emergency pause before settlement preparation.
- `PayoutService` — emergency pause with hold creation.
- `AbstractProvider` — circuit-breaker assertion and outcome recording.
- `ProviderController` — health display and reset action.
- `DashboardController` — operations metrics and provider health.
- `PaymentOrder` / `Settlement` models — transition guard.
- Routes, admin layout, payment config and tests updated accordingly.

---

## 10. Security improvements

- Compliance can view the recovery queue but cannot move money.
- Provider health reset is limited to super admin, admin and finance.
- Emergency controls are super-admin-only and every change is audited with reason.
- Illegal status changes fail closed at the model layer, independent of controller code.
- Circuit-breaker state cannot suppress inbound webhook verification.
- Existing protections remain: encrypted sensitive fields, hashed tokens, role middleware, read-only write blocking, MFA, audit hash chain, API signing and idempotency.
- No complete bank numbers, API secrets or private tokens were added to logs; provider request logs continue to redact sensitive keys.

---

## 11. Test results

Final full run:

```text
Tests:    277 passed
Assertions: 1,288
Failures: 0
Errors:   0
Risky:    0
Duration: ~91 seconds
```

New coverage added in this stage (17 tests):

| Test file | Tests | Focus |
|---|---|---|
| `StatusTransitionGuardTest` | 5 | Illegal order/settlement transitions and an allowed transition |
| `LedgerIntegrityTest` | 2 | Balanced ledger passes; unbalanced entry is detected |
| `PaymentRecoveryTest` | 3 | Unmatched webhook recovery, suspense posting, resolution release, compliance read-only |
| `EmergencyControlTest` | 3 | Super admin pause, payout hold, finance forbidden |
| `ProviderHealthTest` | 4 | Circuit opening, recovery, 4xx behaviour, admin reset |

Additional verification performed:

- `php artisan migrate:fresh --seed` in an isolated database — passed, 47 migrations.
- `npm run build` — passed.
- HTTP smoke test: `/`, `/create`, `/developers` return 200; `/admin` routes redirect to login; `/webhooks/sandbox` rejects GET with 405.
- Route and schedule inspection: recovery, emergency and provider-health routes resolve; ledger verification is scheduled.

---

## 12. Provider integrations requiring credentials

These adapters exist and are capability-checked, but no live result is claimed:

- Monnify — collections, virtual accounts, bank verification, payouts.
- Flutterwave — collections, virtual accounts.
- Fincra — bank verification, payouts, optional USD collection.
- Live sanctions/PEP/adverse-media screening.
- NIN/BVN/liveness/document verification.
- Live chargeback/reversal provider.
- FX conversion provider for executable conversions.

The sandbox provider remains the only provider that can complete a flow without external credentials, and it never moves real money.

---

## 13. Features requiring external or organisational approval

- Payment provider onboarding, live API keys and webhook allow-listing.
- Regulatory licensing and permitted corridors.
- Independent penetration test and security certification.
- Independent AML/CFT audit and sanctions-list licensing.
- Insurance and chargeback liability arrangements.
- Bank partner approval for settlement accounts.
- Data retention and privacy review for the operating jurisdiction.
- Production incident response, on-call and disaster-recovery exercises.

---

## 14. Readiness matrix

| Area | Status |
|---|---|
| Accountless order creation and payment | Implemented and tested |
| Beneficiary KYC and bank verification workflow | Implemented and tested; live provider-dependent |
| Risk engine and holds | Implemented and tested |
| Settlement, dual approval and payout safety | Implemented and tested |
| Financial ledger and suspense accounting | Implemented and tested |
| Status transition enforcement | Implemented and tested |
| Payment recovery queue | Implemented and tested |
| Emergency kill switches and currency pauses | Implemented and tested |
| Provider circuit breaker | Implemented and tested |
| Operations dashboard | Implemented and tested |
| Refunds, disputes and chargebacks | Implemented and tested (chargeback rail provider-dependent) |
| Legal requests, SAR/STR and AML export | Implemented and tested |
| Developer API and webhooks | Implemented and tested |
| Live provider collections and payouts | Provider-dependent |
| Live KYC, NIN/BVN and sanctions | Provider-dependent |
| Additional African corridors | Not implemented / provider-gated |
| USD, mobile money and FX execution | Partially implemented / provider-gated |
| Consolidated control for currency disable in the emergency panel | Implemented for NGN, USD, GHS, KES, ZAR, XOF and XAF |
| Provider suspension | Implemented through the existing provider enable switch |
| Developer integration suspension | Implemented through developer deactivation and API key revocation |
| Beneficiary suspension | Implemented in the existing compliance workflow |
| Maintenance mode | Implemented in system settings |
| Production penetration test | Organisational |
| Regulatory and AML certification | Organisational |

---

## 15. Remaining production risks

1. **No live provider evidence.** All live adapters are untested against real credentials. First live traffic must run under a controlled pilot with daily reconciliation.
2. **Single active corridor.** Settlement is NGN today. Multi-currency and multi-corridor behaviour is not proven in production.
3. **Reconciliation depends on provider data quality.** The logic exists, but real delayed, missing and out-of-order provider events must be exercised with the chosen provider.
4. **Database queue.** Queue workers are required for webhooks, settlement, payouts and notifications. A worker outage delays money movement; monitoring exists but capacity has not been load-tested.
5. **No load or soak test.** Throughput, lock contention and payout concurrency at scale are unproven.
6. **Emergency controls are intentionally narrow.** Per-currency controls exist for the currently prioritised corridors; additional currencies require an explicit operational policy.
7. **Fraud decisions need human review.** The engine produces explainable alerts and holds, but thresholds require calibration against real traffic.
8. **External compliance dependencies remain.** Sanctions, identity, chargeback and bank partners must be contracted and tested.
9. **Independent assurance is missing.** No external penetration test, AML audit, bug bounty or insurance is in place.
10. **Operational runbooks.** Incident response, key rotation drills, provider failover and disaster recovery need rehearsal with real operators.

---

## 16. Recommended next steps

1. Select a primary provider and complete sandbox certification with signed webhooks and real reconciliation files.
2. Run a closed pilot with low limits, daily ledger verification and manual payout approval.
3. Commission an independent penetration test and remediate findings before public launch.
4. Calibrate fraud thresholds and KYC triggers against pilot data.
5. Add per-corridor and per-currency controls to the emergency panel if the product expands beyond NGN.
6. Load-test webhook ingestion, settlement and payout queues.
7. Formalise incident response, on-call rotation and provider failover runbooks.
8. Obtain the required regulatory approvals before advertising live settlement.

---

## 17. Honest conclusion

The application is no longer missing basic financial controls. It now has enforceable state transitions, auditable kill switches, a balanced-ledger check, suspense accounting for unmatched money, a recovery queue and provider circuit breakers — all covered by automated tests.

It is still **not** accurate to call NARA production-ready until live provider integrations, independent security testing and regulatory approval are complete. The correct next state is a controlled pilot, not an unrestricted public launch.
