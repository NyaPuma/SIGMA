# ADR-0003: Database Deployment Topology

## Status

Proposed (documents the current six-connection implementation; does not revert it)

## Context

SGM runs as one Laravel application whose persistence was split into six module-owned
connections: `core`, `assets`, `maintenance`, `inventory`, `platform` and
`infrastructure` (see `docs/database-split.md`). The application code is identical in
all topologies below; only environment variables differ.

Three deployment shapes are possible with the same code:

- **A. One relational database, modular application.** Every module connection points
  at the same database (`DB_<MODULE>_DATABASE` all equal `DB_DATABASE`, one host).
- **B. Six logical module databases on one database server.** Six schemas on a single
  MySQL server, one host for every module.
- **C. Six physically independent MySQL instances.** Six servers/containers, one per
  module, as configured in `compose.yaml` for local parity.

The system is a single-organization maintenance management platform (tickets,
equipment, stock, budgets, audits, notifications) currently run on-premises by a small
operations team. There is no multi-tenant SaaS requirement today, no measured database
bottleneck, and SQLite remains the CI/test driver with MySQL 8.4 for production.

## Comparison

| Criterion | A. One DB | B. Six schemas, one server | C. Six MySQL instances |
|---|---|---|---|
| Operational complexity | Lowest: one service, one backup target | Low: one server, six schemas, one dump per schema | Highest: six containers, six credentials, six health checks |
| Memory / CPU | 1× | ~1× (one server) | ~6× (six `mysqld` processes) |
| Scaling flexibility | Vertical only | Per-schema tuning, still one server | Independent scaling and placement per module |
| Database integrity | Native FKs everywhere | FKs per schema; cross-schema FKs possible on MySQL/PostgreSQL but not relied on | No cross-module FKs; `db:check-integrity` is the only cross-check |
| Transaction consistency | One transaction spans everything | Module transactions only (same as C) | Module transactions only |
| Backup / recovery | One artifact | Per-schema artifacts, one host | Per-module artifacts, restore modules independently |
| Deployment complexity | Lowest | Low | Highest |
| Development experience | Simple | Same as today (all module vars can share one DB) | Requires six containers or six local servers |
| CI complexity | SQLite in-memory per connection | SQLite in-memory per connection | SQLite in-memory per connection; a MySQL job uses one server with six schemas |
| Future multi-tenancy | Tenant column or DB-per-tenant | Per-tenant schemas needs dynamic connection reconfiguration | Per-tenant instances expensive |

## Decision

- Keep the modular application split (the connection names and model bindings are the
  real architectural gain and are independent of topology).
- **Recommend B as the default production topology** for the current deployment:
  one MySQL 8.4 server hosting the six schemas. It keeps one failure domain and one
  server to back up but preserves module ownership, independent dumps and the option
  to move a schema to its own server later without code changes.
- **Keep C supported** (and as the local `compose.yaml` parity topology) for
  deployments that need fault isolation, independent scaling or separate maintenance
  windows per module. It is a configuration change, not a rewrite.
- **A remains valid** for small installations and is the automatic fallback when no
  `DB_<MODULE>_*` variables are set.

## Consequences

- The application must keep working in all three modes; CI covers SQLite (split
  in-memory) and MySQL (six schemas on one server).
- Cross-module foreign keys are not available in B or C; `php artisan db:check-integrity`
  and module-level indexes are mandatory.
- Backups are per module in B and C (one artifact per connection, see `db:backup`).
- Choosing C for production costs roughly six times the database memory for isolation
  the current workload does not require.

## Plain-English summary

The app was split so each part of the system (people, equipment, tickets, stock,
notifications/settings, background infrastructure) owns its own database. Running all
six on one database server is cheaper and simpler; running each on its own server
adds isolation at a real hardware cost. The recommended default is one server with
six databases, while keeping the six-server setup available for anyone who needs it.
