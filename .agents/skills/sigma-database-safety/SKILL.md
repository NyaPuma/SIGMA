---
name: SIGMA Database Safety
description: Use when changing migrations, Eloquent models or relationships, indexes, constraints, query performance, database portability, or rollback behaviour.
---

# SIGMA database change safety

The development and test environment commonly uses SQLite. Production documentation
also targets MySQL and PostgreSQL. Passing an SQLite test does not prove that a schema
change or query is portable.

## Before changing the schema

1. Read the model, migration history, related foreign keys/indexes, factories, seeders,
   and tests for the affected data.
2. Search every use of a column or relationship before renaming or removing it.
3. Check how nullability, unique constraints, JSON types, booleans, date/time values,
   and identifier quoting behave on supported database engines.
4. Add indexes for foreign keys and common filter/join paths when supported by query
   evidence; avoid speculative indexes without a measured or clear access pattern.

## Migration rules

- Make migrations safe for existing production data, not only an empty database.
- Treat destructive changes as explicit data migrations: preserve or transform data,
  define an operational rollout, and explain any irreversible step.
- Make `down()` restore the previous schema where safe. If a rollback would lose data,
  fail clearly instead of silently discarding rows.
- Avoid driver-specific raw SQL unless it is guarded by the connection driver and has
  equivalent behaviour on the other supported engines.
- Do not assume SQLite's handling of quoted identifiers, foreign keys, or ALTER TABLE
  matches MySQL/PostgreSQL.
- Never run `migrate:fresh`, destructive seeders, or data-cleanup commands against a
  database unless it has been confirmed disposable.

## Verification

- Add migration/schema tests under `tests/Database` and/or the affected feature suite.
- Use a disposable SQLite database for local migration-cycle checks.
- Where available, run the affected migrations and queries on the target production
  driver. State explicitly when MySQL/PostgreSQL verification was not possible.
- Review indexes with the actual queries and an execution plan when performance is the
  reason for the change.
