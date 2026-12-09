---
name: SIGMA PHPUnit Quality
description: Use when creating or debugging tests, analysing regressions, checking code quality, running static analysis, or validating the SIGMA CI pipeline.
---

# SIGMA test and quality workflow

The project uses PHPUnit 13, eight test suites, Larastan/PHPStan at maximum level,
Laravel Pint, and a CI coverage gate of at least 80% with PCOV.

## Test workflow

1. Read the nearest existing tests and shared test helpers before writing new tests.
2. Follow the existing PHPUnit style and suite boundaries:
   - `tests/Unit`
   - `tests/Feature`
   - `tests/Performance`
   - `tests/Security`
   - `tests/Integration`
   - `tests/Authentication`
   - `tests/Authorization`
   - `tests/Database`
3. Prefer a focused regression test that fails before the fix and passes after it.
4. Cover normal behaviour, validation, authorization, empty/null values, boundary
   conditions, and relevant database state transitions.
5. Keep tests deterministic. Avoid relying on real external APIs, current time, network
   access, or shared mutable state unless the test is explicitly an integration test.

## Useful commands

```bash
php artisan test --filter=TestName
vendor/bin/phpunit tests/Unit
vendor/bin/phpunit tests/Feature
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run build
composer audit --locked
npm audit --audit-level=high
```

Run only the commands relevant to the files changed, then the affected full suite. For
large or cross-cutting changes, run the full test suite when the local environment allows.

## CI gates to preserve

The quality workflow also verifies scheduler registration, a database queue worker,
migrations and cached routes/configuration, generated OpenAPI JSON, all eight PHPUnit
suites, and at least 80% line coverage. Do not skip suites, add broad exclusions, lower
coverage thresholds, or change assertions to conceal regressions.

SQLite in-memory tests are fast but are not proof of MySQL/PostgreSQL compatibility.
Call out driver-specific behaviour that has not been tested. In the final report, list
the exact commands and results; never claim checks passed when they were not run.
