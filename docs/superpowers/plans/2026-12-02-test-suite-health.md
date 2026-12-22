# Test Suite Health Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace stale and redundant tests with reliable coverage, fix confirmed application/schema defects, and reach a fresh passing Laravel suite before product innovation work begins.

**Architecture:** Keep current production contracts as the test source of truth. Use focused tests to distinguish stale fixtures and obsolete APIs from real defects; preserve each distinct business invariant while consolidating overlapping billing-flow tests. Add forward-compatible migrations for SQLite behavior instead of weakening database constraints or changing business rules for old tests.

**Tech Stack:** PHP 8.4, Laravel 13, PHPUnit 12, SQLite in-memory test database.

**Spec:** `docs/superpowers/specs/2026-12-02-test-suite-health-design.md`

## Global Constraints

- Keep meaningful business-rule coverage; remove only test placeholders and proven duplicate tests.
- Do not redesign billing or authorization behavior to satisfy obsolete tests.
- Do not start the product innovation sequence until a fresh full-suite run is green.
- Preserve unrelated existing dashboard and payment-form worktree changes.
- Keep the existing PHP test stack and SQLite configuration; add no dependencies.

## Review Focus

- SQLite account-level bills must not require the deprecated single `meter_id`; assert generation after fresh migrations.
- Meter-reading tests must use `reading_value`, current validation exceptions, and the current bulk-result shape.
- Billing uniqueness is keyed by account and billing period: a voided bill may coexist with its replacement, but another non-voided bill for that account-period must be rejected.
- Employee authorization retains the existing HTTP matrix: admin GET create/edit returns 200; non-admin GET create/edit returns 403. Expense authorization tests must reach their intended responses with valid fixtures.
- Test deletion must not remove distinct guarantees: retain partial-payment, opening-balance, meter-reading, and write-off coverage in current tests.

---

### Task 1: Remove no-op tests and strengthen charge-calculator coverage

**Files:**
- Add migration: `database/migrations/2026_12_02_121200_add_charge_fields_to_tariffs_table.php`
- Delete: `tests/Feature/ApplyPaymentTest.php`
- Delete: `tests/Feature/CreditNoteTest.php`
- Delete: `tests/Feature/DisputeSuspensionTest.php`
- Delete: `tests/Unit/ExampleTest.php`
- Modify: `tests/Unit/Billing/ChargeCalculatorTest.php` to use the Laravel test base and `RefreshDatabase`.

**Interfaces:**
- Consumes: `App\Services\Billing\ChargeCalculator::calculateCharges(float, Tariff, ?Meter): array`
- Produces: meaningful assertions for consumption charge, fixed charge, tax, total, and tier breakdown.

- [ ] **Step 1: Replace the calculator's `assertTrue(true)` with a database-backed test: 10 units at KES 2, the next 2 units at KES 3, KES 5 fixed charge, and 10% tax. Assert KES 26 consumption charge, KES 3.10 tax, KES 34.10 total, and tier units of 10 and 2.**
- [ ] **Step 2: Run `php artisan test --filter=ChargeCalculatorTest` and inspect the actual breakdown and totals against the expected tier math.**
- [ ] **Step 3: Add a forward migration for the missing persisted `tariffs.fixed_charge` and `tariffs.tax_rate` fields exposed by the regression test; change calculator code only if the test also proves a calculation defect.**
- [ ] **Step 4: Run `php artisan test --filter=ChargeCalculatorTest` and confirm it passes.**
- [ ] **Step 5: Remove the four placeholder tests, each of which only asserts the home page or `true`, and run the complete suite later to ensure no meaningful coverage was removed.**

### Task 2: Repair employee and expense authorization test paths

**Files:**
- Modify: `app/Models/User.php`
- Modify: `database/factories/ExpenseFactory.php`
- Test: `tests/Feature/Authorization/EmployeeAuthorizationTest.php`
- Test: `tests/Feature/Authorization/ExpenseAuthorizationTest.php`

**Interfaces:**
- `User::employee(): HasOne` relates `users.id` to `employees.user_id`.
- The expense factory supplies valid required category, description, amount, and expense date values.

- [ ] **Step 1: Run `php artisan test --filter=EmployeeAuthorizationTest` and confirm the existing authorized create/edit tests fail on the missing `employee` relationship while forbidden cases pass.**
- [ ] **Step 2: Add the typed `HasOne` relationship to `User`.**
- [ ] **Step 3: Run `php artisan test --filter=EmployeeAuthorizationTest` and confirm admin create/edit GETs return 200 and non-admin create/edit GETs return 403, with the other existing authorization cases unchanged.**
- [ ] **Step 4: Give `ExpenseFactory` valid defaults and run `php artisan test --filter=ExpenseAuthorizationTest`; confirm authorized and forbidden cases pass.**

### Task 3: Modernize meter-reading service and request tests

**Files:**
- Modify: `tests/Feature/MeterReadingServiceTest.php`
- Modify or retire after replacement coverage: `tests/Feature/Billing/BillingDomainIntegrityTest.php`
- Modify: `app/Http/Requests/StoreMeterReadingRequest.php`
- Test: `tests/Feature/MeterReadingWorkflowTest.php`
- Reference: `tests/Feature/AuditServiceMeterReadingTest.php`

**Interfaces:**
- `MeterReadingService::createReading()` accepts `meter_id`, `reading_value`, `reading_date`, and optional current-contract fields.
- `createBulkReadings()` returns `['created' => Collection, 'failed' => array]`.

- [ ] **Step 1: Rewrite focused service tests to use `reading_value`; cover first-reading consumption, monotonic rejection, same-month duplicate rejection, valid consecutive dates, and current bulk success/failure results.**
- [ ] **Step 2: Update billed-reading fixtures to use existing `BillingDetail` columns and a real billing relation; keep update/delete protection tests.**
- [ ] **Step 3: Run `php artisan test --filter=MeterReadingServiceTest` and confirm service tests now exercise the current API and return contracts.**
- [ ] **Step 4: Add HTTP regression tests showing `StoreMeterReadingRequest` rejects `reading_value` 1,000,000 and a value exceeding five times a meter's established average.**
- [ ] **Step 5: Run `php artisan test --filter='MeterReadingWorkflowTest|MeterReadingServiceTest'` and confirm the new request tests fail because custom validation reads the obsolete `reading` field.**
- [ ] **Step 6: Fix the request's field access to match its validated `reading_value` payload, without changing thresholds or messages.**
- [ ] **Step 7: Run focused reading-service, workflow, and audit tests; retain audit assertions in the existing dedicated audit test rather than duplicating them.**
- [ ] **Step 8: Leave `BillingDomainIntegrityTest` intact until Task 4's canonical billing-flow tests cover its distinct billing invariants; retire it only after that replacement coverage passes.**

### Task 4: Restore account-level billing and consolidate billing-flow coverage

**Files:**
- Add migration: `database/migrations/2026_12_02_121000_make_billing_meter_id_nullable.php`
- Modify: `app/Services/Billing/BillingService.php` only if the corrected schema exposes a production defect.
- Modify: `tests/Feature/Billing/MeterReadingToBillingFlowTest.php`
- Modify: `tests/Feature/Billing/GenerateBillJobTest.php`
- Modify: `tests/Feature/Billing/BillingToStatementFlowTest.php` to provide an explicit active tariff fixture.
- Remove after replacement coverage: `tests/Feature/Billing/BillingDomainIntegrityTest.php`
- Remove after replacement coverage: `tests/Feature/Billing/GenerateAccountBillingTest.php`
- Remove after replacement coverage: `tests/Feature/GenerateMonthlyBillTest.php`
- Remove after replacement coverage: `tests/Feature/PreventDuplicateBillingTest.php`

**Interfaces:**
- `BillingService::generateForAccount(Account $account, string $billingPeriod): Billing`
- `GenerateBillJob` takes an `Account` model, not an integer ID.

- [ ] **Step 1: Add/adjust integration assertions for one bill per account-period, multiple meter details, sequential consumption, first reading, and detail-total consistency using current factories and table names.**
- [ ] **Step 2: Run `php artisan test --filter=MeterReadingToBillingFlowTest` and confirm account-level bill creation fails on the legacy SQLite `billings.meter_id` constraint.**
- [ ] **Step 3: Add a forward migration that makes the deprecated `billings.meter_id` nullable on SQLite as well as MySQL, preserving existing foreign-key/data behavior.**
- [ ] **Step 4: Move duplicate-generation coverage into the canonical billing-flow tests and assert the current behavior: the second active bill attempt is rejected and no duplicate row is created.**
- [ ] **Step 5: Update `GenerateBillJobTest` to dispatch the job with the `Account` object required by its constructor.**
- [ ] **Step 6: Remove the four obsolete/overlapping billing test files only after their unique assertions, including `BillingDomainIntegrityTest`'s billing invariants, are covered by the canonical integration test.**
- [ ] **Step 7: Run `php artisan test --filter='MeterReadingToBillingFlowTest|GenerateBillJobTest|BillingToStatementFlowTest'` and confirm these flows pass.**

### Task 5: Fix write-off schema compatibility and make rebilling testable

**Files:**
- Add migration: `database/migrations/2026_12_02_121100_support_writeoff_values_on_sqlite.php`
- Add migration: `database/migrations/2026_12_02_121101_replace_account_period_unique_billing_index.php`
- Modify: `app/Services/Billing/BillingService.php`
- Modify: `app/Services/Billing/RebillingService.php`
- Modify: `app/Services/Billing/BillingOrchestrator.php`
- Modify: `app/Services/Billing/BulkMeterService.php` to preserve account-period uniqueness after dropping the database index.
- Test: `tests/Feature/Billing/BulkMeterBillingUniquenessTest.php`
- Modify: `tests/Feature/Billing/CreditNoteWorkflowTest.php`
- Modify: `tests/Feature/RebillingAdjustmentTest.php`

**Interfaces:**
- Keep `CreditNoteController`'s current `bad_debt_writeoff` type and `written_off` billing status.
- Rebilling creates a replacement linked through `replaced_billing_id`; only one non-voided bill may exist for an account-period.

- [ ] **Step 1: Complete the rebilling test fixture and turn `test_rebilling_with_adjustments_voids_the_original_bill_and_creates_a_replacement` from incomplete into assertions for original status, replacement status/link, and adjusted amount (KES 150 for 75 units at KES 2).**
- [ ] **Step 2: Run `php artisan test --filter=RebillingAdjustmentTest` and reproduce the account-period unique-index conflict.**
- [ ] **Step 3: Add focused regression tests proving the account-period key permits a voided original plus one linked replacement, rejects another non-voided bill for that same account-period, and `BillingOrchestrator::voidAndRegenerate` creates the linked replacement.**
- [ ] **Step 4: In every runtime billing writer (`BillingService`, `RebillingService`, `BillingOrchestrator::voidAndRegenerate`, and `BulkMeterService`), lock affected account rows inside the billing transaction before checking for another non-voided bill and before writing; then add a forward migration that drops `billings_account_period_unique`, allowing a voided bill to have a replacement without permitting two active bills through these services.**
- [ ] **Step 5: Add a forward migration so SQLite supports the existing `written_off` billing status and `bad_debt_writeoff` credit-note type already used by the application; preserve the MySQL migration behavior.**
- [ ] **Step 6: Ensure direct payment fixtures in `CreditNoteWorkflowTest` include required transaction IDs.**
- [ ] **Step 7: Run `php artisan test --filter='RebillingAdjustmentTest|CreditNoteWorkflowTest'` and confirm both workflows pass on SQLite.**

### Task 6: Remove obsolete payment/balance tests while preserving current guarantees

**Files:**
- Remove after coverage check: `tests/Feature/PartialPaymentTest.php`
- Remove after coverage check: `tests/Feature/CarryForwardBalanceTest.php`
- Modify if needed: `tests/Feature/Billing/ReconcilePaymentsCommandTest.php`
- Reference: `tests/Feature/Billing/AccountStatementGeneratorTest.php`
- Modify: `tests/Feature/MeterReadingWorkflowTest.php`

- [ ] **Step 1: Confirm partial-payment behavior is asserted in `ReconcilePaymentsCommandTest` and opening-balance behavior in `AccountStatementGeneratorTest`; add only any missing distinct assertions there.**
- [ ] **Step 2: Remove the two obsolete tests that target non-existent `bills` tables, removed services, and undefined fixture helpers.**
- [ ] **Step 3: Replace the tariff-dependent skip in `MeterReadingWorkflowTest` with explicit valid tariff/rate setup; assert bill generation instead of conditionally skipping on a session error.**
- [ ] **Step 4: Run `php artisan test --filter='ReconcilePaymentsCommandTest|AccountStatementGeneratorTest|MeterReadingWorkflowTest'` and confirm all tests run without skips.**

### Task 7: Final complete-suite verification

**Files:**
- No new implementation files; review all changed tests and migrations from Tasks 1–6.

- [ ] **Step 1: Run `php artisan test` from a fresh process.**
- [ ] **Step 2: Confirm the output has zero failures, errors, incomplete tests, or skips; investigate any new failure before proceeding.**
- [ ] **Step 3: Review `git diff --check` and the complete diff; verify earlier dashboard/payment changes remain intact.**
- [ ] **Step 4: Only after the suite is green, create a separate plan for the previously agreed product innovation sequence.**
