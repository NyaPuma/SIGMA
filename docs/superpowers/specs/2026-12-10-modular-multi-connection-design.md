# Modular multi-connection database split

Date: 2026-12-10
Status: proposed (awaiting approval)

## Intent

Separate the single database behind the SGM monolith into module-owned databases
(connections), so each module can be deployed, backed up, scaled and restored on its
own, without turning the application into distributed microservices.

## Goals

- One named connection per module: `core`, `assets`, `maintenance`, `inventory`,
  `platform`, `infrastructure`.
- Every Eloquent model is bound to exactly one module connection.
- Each module owns its migrations and seeders.
- The default deployment can still use one physical database (all connections point to
  it), so local development and current servers keep working; splitting is a
  configuration change, not a code change.
- Referential integrity across modules is checked by an artisan command and covered by
  tests.
- All existing suites keep passing, both in single-database mode and in split mode.

## Non-goals

- Separate deployables, HTTP APIs between modules, message brokers or service
  discovery. This is a modular monolith, not microservices.
- Sharding or per-tenant databases.
- Field-level encryption (a separate request; not part of this design).

## Anti-goals (what would make this a failure)

- Losing cross-module referential integrity silently.
- Breaking atomicity of existing write transactions without documenting it.
- Tests that only pass in single-database mode.
- A "split" that is only cosmetic (separate config entries that still require one DB).

## Constraints found in the codebase

- 32 tables, 22 models, 36 migrations, one default connection.
- Cross-module foreign keys exist today: `tickets → users/equipments/rooms`,
  `maintenance_plans → equipments/users/parts`, `stock_movements → parts/users`,
  `notifications → users`, `audits → users`, `ticket_comments/attachments → users`.
- 65 `DB::transaction` call sites; a transaction only covers its own connection.
- Only 3 explicit cross-table joins (`TopEntitiesQuery`: tickets ↔ equipments/rooms/users).
- `whereHas` is used intra-cluster today (`User::whereHas('profile')`,
  `Equipment::whereHas('category')`), which stays safe if those tables share a connection.
- Tests run on SQLite `:memory:`; each connection is a separate in-memory database, so
  test transactions must be declared per connection.

## Module map

| Connection | Tables | Models |
|---|---|---|
| `core` | users, user_profiles, user_preferences, password_reset_tokens | User, UserProfile, UserPreference |
| `assets` | equipments, equipment_categories, rooms | Equipment, EquipmentCategory, Room |
| `maintenance` | tickets, ticket_types, ticket_statuses, ticket_comments, ticket_attachments, ticket_workflow_history, maintenance_plans, maintenance_plan_part | Ticket, TicketStatus, TicketType, TicketComment, TicketAttachment, TicketWorkflowHistory, MaintenancePlan |
| `inventory` | parts, part_categories, suppliers, part_supplier, stock_movements, tax_rates | Part, PartCategory, Supplier, StockMovement, TaxRate |
| `platform` | notifications, audits, currency_rates, system_settings, theme_settings | Notification, Audit, ExchangeRate, SystemSetting |
| `infrastructure` | sessions, cache, cache_locks, jobs, job_batches, failed_jobs, migrations | — (framework tables) |

## Mechanics

1. **Configuration** (`config/database.php`): module connections are env-driven and
   fall back to the default database:
   `DB_CORE_DATABASE`, `DB_ASSETS_DATABASE`, … default to `DB_DATABASE` and reuse the
   default host/credentials unless `DB_<MODULE>_HOST` etc. are set. One physical
   database by default; a split deployment sets the module variables.
2. **Models**: a `Modules\HasModuleConnection` trait or a `$connection` property per
   model (`protected $connection = 'maintenance';`). Explicit beats magic; one line per
   model.
3. **Migrations**: each migration uses `Schema::connection('<module>')` and lives in
   `database/migrations/<module>/`. The migrations table stays on the default
   connection, so ordering is global and unchanged.
4. **Seeders**: each module seeder uses the module connection (models already carry it).
5. **Tests**: a `SplitsConnections` trait declares `connectionsToTransact()` for every
   module connection; phpunit keeps SQLite `:memory:` per connection. A dedicated
   `DatabaseSplitTest` asserts that each model reports the expected connection and that
   an integrity check passes across modules.
6. **Infrastructure**: `SESSION_CONNECTION`, `DB_CACHE_CONNECTION` and
   `DB_QUEUE_CONNECTION` point at `infrastructure`.

## Cross-module integrity

Foreign keys cannot span connections. Strategy:

- Keep the FK columns and their indexes in each module.
- Drop the cross-module FK constraints (a migration per module).
- Add `php artisan db:check-integrity`: for every documented cross-module reference
  (table.column → table.id), report orphan rows. Deterministic, CI-friendly, returns
  non-zero on orphans.
- Application-level validation already prevents bad ids on write paths; tests cover the
  checker with deliberately orphaned rows.

Intra-module foreign keys stay enforced by the database.

## Transactions and consistency

- Transactions remain within one connection.
- Writes to another module that must follow a commit (audits, notifications) move to
  `DB::connection($x)->afterCommit(...)` so a rollback never leaves a stray audit or
  notification.
- Any transaction that writes two modules is either split (read + write in the owning
  module, follow-up write after commit) or documented in this file with its owner.
  Acceptance requires a per-transaction inventory in the pull request.

## Phases and acceptance criteria

- **Phase 1 – scaffolding**: connections in config, models bound, migrations moved per
  module, single-DB deployment unchanged.
  *Accept:* all 8 suites pass; `php artisan migrate:fresh` on one DB works; audit of
  `$connection` per model passes.
- **Phase 2 – transactions and joins**: remove the 3 cross-connection joins, move
  post-commit writes, inventory all 65 transactions.
  *Accept:* no cross-connection join; each cross-module write documented; suites pass.
- **Phase 3 – split mode**: per-module databases in a test profile; integrity command.
  *Accept:* suites pass with separate SQLite databases per module; integrity check
  returns 0; a deliberately broken reference is detected.
- **Phase 4 – deployment**: docs (`docs/database-split.md`), `.env.example` variables,
  docker-compose profile with separate MySQL services, backup/restore notes.

## Approaches considered

- **Full microservices** (separate deployables, APIs): rejected - months of rewrite,
  distributed transactions, no product benefit here.
- **Schema-per-domain on one server without connections**: rejected - doesn't give
  independent DB deployments and keeps one failure domain.
- **Modular connections (chosen)**: real DB separation at deploy time, minimal rewrite,
  reversible because the default can stay one database.

## Risk register

- Cross-module FK loss → covered by the integrity command and tests.
- Transactional inconsistency → after-commit writes and a documented inventory.
- Slow tests → in-memory SQLite per connection keeps the existing speed profile.
- Hidden cross-connection query (joins, `whereHas`, raw subqueries) → a static check plus
  code review; the 3 known joins are removed in Phase 2.
