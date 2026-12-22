# Test Suite Health Design

## Intent

Stabilize the application's existing automated tests before starting the previously recommended product innovations. The user chose to modernize meaningful tests rather than remove whole failing legacy suites.

## Goals

- Review the Laravel test inventory and establish a reproducible full-suite baseline.
- Classify failures as stale tests, redundant/no-op coverage, test-fixture or schema problems, or application defects.
- Keep each distinct business rule covered; remove only test placeholders or proven duplicate assertions.
- Update stale tests to current service and request contracts, and fix production code or migrations only when evidence shows the application is wrong.
- Finish with a fresh full-suite run before beginning product innovation work.

## Non-goals

- Do not redesign billing or authorization behavior to satisfy obsolete tests.
- Do not delete failing suites merely to make the test count green.
- Do not begin the innovation sequence during test-suite repair.
- Do not change unrelated worktree edits from earlier dashboard and payment-form tasks.

## Constraints

- Preserve the current Laravel/PHPUnit test stack and SQLite in-memory test configuration unless a reproduced failure proves the configuration itself is incorrect.
- Keep changes surgical; use focused tests to reproduce each defect before changing application code.
- The current worktree already contains dashboard and payment-creation changes; retain and test them.

## Approaches

1. **Modernize tests (chosen):** update obsolete tests and fixtures to current contracts, remove only no-op or truly duplicate coverage, and fix verified application/schema defects. This preserves the most regression protection.
2. **Remove failing legacy suites:** faster to green but risks dropping still-relevant billing and reading guarantees.
3. **Restore legacy interfaces in production code:** preserves old test calls but adds obsolete APIs and can conflict with current application behavior.

## Current evidence

The fresh `php artisan test` baseline reports 48 failures, 155 passes, 1 incomplete, and 1 skipped. Reported clusters include stale meter-reading contracts and missing test helpers, a missing `User::employee()` relationship used by the employee form, incomplete expense factory data, and SQLite billing-schema incompatibility. No frontend or mobile test script is defined in the package manifests.

## Review focus

- Billing creation when SQLite enforces legacy `billings.meter_id` non-nullability — verify account-level bill generation on a fresh migration.
- Meter-reading payload names, monotonic/duplicate validation, and bulk-result shape — exercise current service contracts rather than old model methods.
- Idempotent billing and rebilling after a void — assert the intended unique-bill behavior without masking a schema conflict.
- Authorization form paths and model relationships — assert authorized and unauthorized users see the intended responses.
- Placeholder/overlapping tests — preserve distinct business rules while removing only coverage that asserts no behavior or exactly repeats another test.
