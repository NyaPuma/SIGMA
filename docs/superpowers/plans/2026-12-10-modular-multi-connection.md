# Modular Multi-Connection Database Split Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give every domain module its own database connection so SGM runs on six separate physical databases instead of one.

**Architecture:** The app stays a modular monolith. Six named connections (`core`, `assets`, `maintenance`, `inventory`, `platform`, `infrastructure`) are declared in `config/database.php`, each model declares its connection, and every migration/query targets its module connection explicitly. Cross-module foreign keys are replaced by indexed columns plus an integrity-check command. Tests run each connection as its own SQLite in-memory database.

**Tech Stack:** PHP 8.5, Laravel 13, Eloquent, PHPUnit 13, SQLite (tests), MySQL 8.4 (dev/prod in compose), Larastan/PHPStan max, Pint.

**Spec:** `docs/superpowers/specs/2026-12-10-modular-multi-connection-design.md`

## Global Constraints

- Module names and connection names are exactly: `core`, `assets`, `maintenance`, `inventory`, `platform`, `infrastructure`.
- Physical DBs are the default: `.env.example` and `compose.yaml` configure six separate databases.
- No cross-connection joins, `whereHas`, or raw subqueries. Cross-module ids are read with separate queries or eager loading.
- A transaction never writes two modules. Writes that must follow a commit use `afterCommit`.
- All existing test suites must pass; do not skip or weaken tests.
- `vendor/bin/pint --test`, `vendor/bin/phpstan analyse --memory-limit=1G` and `npm run build` must pass.
- Supported DB drivers for migrations: SQLite (tests/dev), MySQL (compose/prod), PostgreSQL (best effort, documented).

## Review Focus

- A model without `$connection` silently falls back to the default DB: every model must be asserted.
- A migration that forgets `Schema::connection()` creates a table in the wrong DB: verified by a per-connection table inventory test.
- A cross-module FK left in a migration makes split-mode migration fail: verified by running migrations with split SQLite connections.
- A transaction that writes two modules leaves partial data on rollback: documented inventory plus `afterCommit` writes.
- Session/cache/queue tables must follow `infrastructure`, or the app boots against the wrong DB in split mode.

---

## Migration ownership table

Every migration file and the connection each `Schema::create`/`Schema::table`/data statement must target:

| Migration | Tables / statements → connection |
|---|---|
| `0001_01_01_000000_create_users_table.php` | user_profiles, users, password_reset_tokens → `core`; sessions → `infrastructure` |
| `0001_01_01_000001_create_cache_table.php` | cache, cache_locks → `infrastructure` |
| `0001_01_01_000002_create_jobs_table.php` | jobs, job_batches, failed_jobs → `infrastructure` |
| `0001_01_01_000003_create_rooms_table.php` | rooms → `assets` |
| `0001_01_01_000004_create_equipments_table.php` | equipment_categories, equipments → `assets` |
| `0001_01_01_000005_create_tickets_table.php` | ticket_types, ticket_statuses, tickets, ticket_workflow_history → `maintenance` |
| `0001_01_01_000006_create_audits_table.php` | audits → `platform` |
| `0001_01_01_000008_create_ticket_attachments_table.php` | ticket_attachments → `maintenance` |
| `0001_01_01_000009_create_ticket_comments_table.php` | ticket_comments → `maintenance` |
| `2026_07_09_100000_create_notifications_table.php` | notifications → `platform` |
| `2026_07_24_152504_create_audits_append_only_trigger.php` | trigger/data → `platform` |
| `2026_07_31_000001_convert_ticket_tables_to_utf8mb4.php` | data → `maintenance` |
| `2026_08_03_000001_add_ai_recommendation_columns_to_tickets_table.php` | tickets → `maintenance` |
| `2026_08_05_000001_create_theme_settings_table.php` | theme_settings → `platform` |
| `2026_08_05_000002_create_system_settings_table.php` | system_settings → `platform` |
| `2026_08_07_000001_add_reporter_fields_to_tickets_table.php` | tickets → `maintenance` |
| `2026_08_08_000001_create_stock_catalog_tables.php` | part_categories, tax_rates, suppliers, parts, part_supplier → `inventory` |
| `2026_08_08_000002_create_stock_movements_table.php` | stock_movements → `inventory` |
| `2026_08_08_000003_create_maintenance_plans_table.php` | maintenance_plans, maintenance_plan_part → `maintenance` |
| `2026_08_08_000004_add_low_stock_notification_type.php` | notifications → `platform` |
| `2026_08_10_000001_add_locale_to_users_table.php` | users → `core` |
| `2026_08_12_000001_create_user_preferences_table.php` | user_preferences → `core` |
| `2026_08_12_000002_populate_user_preferences.php` | data → `core` |
| `2026_08_12_000003_add_number_format_to_user_preferences.php` | user_preferences → `core` |
| `2026_08_12_000004_add_time_format_to_user_preferences.php` | user_preferences → `core` |
| `2026_08_28_000001_add_indexes_to_tickets_and_user_profiles_table.php` | tickets → `maintenance`; user_profiles → `core` |
| `2026_08_29_000001_add_theme_to_users_table.php` | users → `core` |
| `2026_08_30_000001_create_currency_rates_table.php` | currency_rates → `platform` |
| `2026_09_02_000001_resize_number_format_in_user_preferences_table.php` | user_preferences → `core` |
| `2026_09_02_000003_add_performance_indexes_table.php` | stock_movements → `inventory`; tickets, ticket_workflow_history → `maintenance`; notifications → `platform` |
| `2026_11_04_000001_index_ticket_dates_without_status_prefix.php` | tickets → `maintenance` |
| `2026_11_05_000001_constrain_recommended_technician_to_users.php` | tickets → `maintenance` (drop the users FK: cross-module) |
| `2026_11_05_000002_drop_lockout_columns_from_users_table.php` | users → `core` |
| `2026_11_05_000003_index_remaining_foreign_keys.php` | mixed: resolve each table's module via the table map |
| `2026_12_09_000001_change_users_locale_default_to_en_us.php` | users → `core` |
| `2026_12_10_000001_english_enum_values.php` | each `DB::table()` on its module connection |

---

### Task 1: Module connections in configuration

**Files:**
- Modify: `config/database.php`
- Modify: `.env.example`
- Test: `tests/Unit/Config/ModuleConnectionsTest.php`

**Interfaces:**
- Produces: connections named `core`, `assets`, `maintenance`, `inventory`, `platform`, `infrastructure` in `config('database.connections')`, each an array with `driver`, `database`, and the rest inherited from the default connection. Env overrides: `DB_<MODULE>_DATABASE`, `DB_<MODULE>_HOST`, `DB_<MODULE>_PORT`, `DB_<MODULE>_USERNAME`, `DB_<MODULE>_PASSWORD` (module uppercased).

- [ ] **Step 1: Write the failing test**

```php
// tests/Unit/Config/ModuleConnectionsTest.php
public function test_each_module_has_its_own_connection(): void
{
    foreach (['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'] as $module) {
        $this->assertNotNull(config("database.connections.{$module}"), "missing connection {$module}");
        $this->assertSame(config('database.connections.'.config('database.default'))['driver'], config("database.connections.{$module}.driver"));
    }
}

public function test_module_connections_are_distinct_in_split_configuration(): void
{
    $names = ['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'];
    $databases = array_map(fn (string $name): mixed => config("database.connections.{$name}.database"), $names);

    // In tests each connection is its own SQLite in-memory database.
    $this->assertSame(count($names), count(array_unique($names)));
    $this->assertCount(count($names), array_unique(array_map(fn ($db, $name) => $name.'|'.$db, $databases, $names)));
}
```

- [ ] **Step 2: Run it and see it fail**

Run: `php artisan test --filter=ModuleConnectionsTest`
Expected: FAIL — `missing connection core`.

- [ ] **Step 3: Implement the connections**

In `config/database.php`, after the `$connections` array definition (rename the existing literal array to `$connections`), add:

```php
$defaultName = env('DB_CONNECTION', 'mysql');
$default = $connections[$defaultName] ?? $connections['mysql'];

foreach (['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'] as $module) {
    $prefix = 'DB_'.strtoupper(str_replace('-', '_', $module));
    $connections[$module] = array_merge($default, array_filter([
        'database' => env($prefix.'_DATABASE'),
        'host' => env($prefix.'_HOST'),
        'port' => env($prefix.'_PORT'),
        'username' => env($prefix.'_USERNAME'),
        'password' => env($prefix.'_PASSWORD'),
    ], static fn ($value) => $value !== null));
}

return [
    'default' => $defaultName,
    'connections' => $connections,
    // ...existing keys unchanged
];
```

- [ ] **Step 4: Update `.env.example`**

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sgm_core
DB_USERNAME=root
DB_PASSWORD=

# Six physical databases (one per module). Each defaults to the values above.
DB_CORE_DATABASE=sgm_core
DB_ASSETS_DATABASE=sgm_assets
DB_MAINTENANCE_DATABASE=sgm_maintenance
DB_INVENTORY_DATABASE=sgm_inventory
DB_PLATFORM_DATABASE=sgm_platform
DB_INFRASTRUCTURE_DATABASE=sgm_infrastructure
```

- [ ] **Step 5: Run the test**

Run: `php artisan test --filter=ModuleConnectionsTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add config/database.php .env.example tests/Unit/Config/ModuleConnectionsTest.php
git commit -m "feat(db): declare one connection per module"
```

---

### Task 2: Bind every model to its module connection

**Files:**
- Modify: `app/Models/User.php`, `UserProfile.php`, `UserPreference.php` → `protected $connection = 'core';`
- Modify: `Equipment.php`, `EquipmentCategory.php`, `Room.php` → `'assets'`
- Modify: `Ticket.php`, `TicketStatus.php`, `TicketType.php`, `TicketComment.php`, `TicketAttachment.php`, `TicketWorkflowHistory.php`, `MaintenancePlan.php` → `'maintenance'`
- Modify: `Part.php`, `PartCategory.php`, `Supplier.php`, `StockMovement.php`, `TaxRate.php` → `'inventory'`
- Modify: `Notification.php`, `Audit.php`, `ExchangeRate.php`, `SystemSetting.php` → `'platform'`
- Test: `tests/Unit/Models/ModuleConnectionTest.php`

**Interfaces:**
- Produces: every model's `getConnectionName()` returns its module name. Later tasks rely on models resolving to their module connection for all queries.

- [ ] **Step 1: Write the failing test**

```php
// tests/Unit/Models/ModuleConnectionTest.php
public function test_every_model_declares_its_module_connection(): void
{
    $expected = [
        \App\Models\User::class => 'core',
        \App\Models\UserProfile::class => 'core',
        \App\Models\UserPreference::class => 'core',
        \App\Models\Equipment::class => 'assets',
        \App\Models\EquipmentCategory::class => 'assets',
        \App\Models\Room::class => 'assets',
        \App\Models\Ticket::class => 'maintenance',
        \App\Models\TicketStatus::class => 'maintenance',
        \App\Models\TicketType::class => 'maintenance',
        \App\Models\TicketComment::class => 'maintenance',
        \App\Models\TicketAttachment::class => 'maintenance',
        \App\Models\TicketWorkflowHistory::class => 'maintenance',
        \App\Models\MaintenancePlan::class => 'maintenance',
        \App\Models\Part::class => 'inventory',
        \App\Models\PartCategory::class => 'inventory',
        \App\Models\Supplier::class => 'inventory',
        \App\Models\StockMovement::class => 'inventory',
        \App\Models\TaxRate::class => 'inventory',
        \App\Models\Notification::class => 'platform',
        \App\Models\Audit::class => 'platform',
        \App\Models\ExchangeRate::class => 'platform',
        \App\Models\SystemSetting::class => 'platform',
    ];

    foreach ($expected as $model => $connection) {
        $this->assertSame($connection, (new $model)->getConnectionName(), $model);
    }
}
```

- [ ] **Step 2: Run it and see it fail**

Run: `php artisan test --filter=ModuleConnectionTest`
Expected: FAIL on the first model.

- [ ] **Step 3: Add the property to each model**

One line in each class body, next to `$table`/`$fillable`:

```php
protected $connection = 'core';
```

(and the module value per the mapping above)

- [ ] **Step 4: Run it**

Run: `php artisan test --filter=ModuleConnectionTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models tests/Unit/Models/ModuleConnectionTest.php
git commit -m "feat(db): bind each model to its module connection"
```

---

### Task 3: Point every migration at its module connection

**Files:**
- Modify: all 36 files listed in the Migration ownership table.
- Test: `tests/Unit/Database/ModuleTableInventoryTest.php`

**Interfaces:**
- Produces: after `php artisan migrate:fresh` with split connections, each module connection holds exactly its tables. Later tasks assume `Schema::connection('<module>')` is the only way migrations touch tables.

- [ ] **Step 1: Write the failing test**

```php
// tests/Unit/Database/ModuleTableInventoryTest.php
public function test_each_module_connection_owns_its_tables(): void
{
    $expected = [
        'core' => ['users', 'user_profiles', 'user_preferences', 'password_reset_tokens'],
        'assets' => ['equipments', 'equipment_categories', 'rooms'],
        'maintenance' => ['tickets', 'ticket_types', 'ticket_statuses', 'ticket_comments', 'ticket_attachments', 'ticket_workflow_history', 'maintenance_plans', 'maintenance_plan_part'],
        'inventory' => ['parts', 'part_categories', 'suppliers', 'part_supplier', 'stock_movements', 'tax_rates'],
        'platform' => ['notifications', 'audits', 'currency_rates', 'system_settings', 'theme_settings'],
        'infrastructure' => ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'],
    ];

    foreach ($expected as $connection => $tables) {
        foreach ($tables as $table) {
            $this->assertTrue(Schema::connection($connection)->hasTable($table), "{$connection}.{$table}");
        }
    }
}
```

- [ ] **Step 2: Run it and see it fail**

Run: `php artisan migrate:fresh --env=testing --force` then `php artisan test --filter=ModuleTableInventoryTest`
Expected: FAIL on `core.users` (tables are still all on the default connection).

- [ ] **Step 3: Convert the migrations**

For each file in the ownership table:
- `Schema::create('x', ...)` → `Schema::connection('<module>')->create('x', ...)`
- `Schema::table('x', ...)` → `Schema::connection('<module>')->table('x', ...)`
- `Schema::hasTable('x')` / `Schema::dropIfExists('x')` → `Schema::connection('<module>')->…`
- `DB::table('x')` → `DB::connection('<module>')->table('x')`
- `DB::statement(...)` on a module table → `DB::connection('<module>')->statement(...)`

Example for `0001_01_01_000005_create_tickets_table.php`:

```php
Schema::connection('maintenance')->create('ticket_types', function (Blueprint $table) { /* unchanged body */ });
Schema::connection('maintenance')->create('ticket_statuses', function (Blueprint $table) { /* unchanged */ });
Schema::connection('maintenance')->create('tickets', function (Blueprint $table) { /* unchanged */ });
Schema::connection('maintenance')->create('ticket_workflow_history', function (Blueprint $table) { /* unchanged */ });
```

and its `down()` drops in reverse order with the same connection.

- [ ] **Step 4: Remove cross-module foreign keys from the historical migrations**

Replace cross-module `constrained()` references with plain indexed columns. Exact list:
- `tickets.user_id`, `assigned_to`, `resolved_by`, `closed_by`, `budget_approved_by` → `$table->foreignId('x')->nullable()->index();` (users)
- `tickets.equipment_id`, `room_id` → `->index()` (assets)
- `ticket_comments.user_id`, `ticket_attachments.user_id` → `->index()`
- `maintenance_plans.equipment_id`, `user_id` (if present) → `->index()`
- `stock_movements.user_id` → `->index()`
- `notifications.user_id` → `->index()`
- `audits.user_id` → `->index()`
- `2026_11_05_000001_constrain_recommended_technician_to_users.php` → keep the index, drop the foreign key.
Intra-module constraints (e.g. `tickets.status_id` → ticket_statuses, `parts.part_category_id` → part_categories) stay.

- [ ] **Step 5: Re-run migrations and the inventory test**

Run: `php artisan migrate:fresh --env=testing --force`
Run: `php artisan test --filter=ModuleTableInventoryTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add database/migrations tests/Unit/Database/ModuleTableInventoryTest.php
git commit -m "feat(db): migrate each module on its own connection"
```

---

### Task 4: Multi-connection test harness

**Files:**
- Modify: `tests/TestCase.php`
- Test: `tests/Unit/Database/SplitConnectionsTest.php`

**Interfaces:**
- Consumes: module connections from Task 1, migrations from Task 3.
- Produces: `TestCase::connectionsToTransact(): array` returning the default connection plus all six module connections. `RefreshDatabase` uses it for per-connection transactions and in-memory PDO caching.

- [ ] **Step 1: Write the failing test**

```php
// tests/Unit/Database/SplitConnectionsTest.php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

public function test_each_module_connection_is_a_separate_database(): void
{
    $pdos = [];
    foreach (['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'] as $module) {
        $pdos[$module] = DB::connection($module)->getPdo();
    }

    $this->assertSame(6, count(array_unique(array_map('spl_object_id', $pdos))));
}

public function test_a_row_written_to_one_module_is_not_visible_in_another(): void
{
    DB::connection('platform')->table('system_settings')->insert(['key' => 'split.test', 'value' => '1']);

    $this->assertSame(1, DB::connection('platform')->table('system_settings')->where('key', 'split.test')->count());
    $this->assertSame(0, DB::connection('inventory')->table('tax_rates')->where('name', 'split.test')->count());
}
```

(The class uses `RefreshDatabase`; add columns only if the target table requires them.)

- [ ] **Step 2: Run it and see it fail**

Run: `php artisan test --filter=SplitConnectionsTest`
Expected: FAIL — only the default connection is transacted, or the in-memory DB of a module is empty/lost between tests.

- [ ] **Step 3: Implement `connectionsToTransact()`**

In `tests/TestCase.php`:

```php
protected function connectionsToTransact(): array
{
    return [
        config('database.default'),
        'core',
        'assets',
        'maintenance',
        'inventory',
        'platform',
        'infrastructure',
    ];
}
```

- [ ] **Step 4: Run the focused localization/DB tests, then the full suite**

Run: `php artisan test --filter=SplitConnectionsTest`
Expected: PASS.
Run: `php -d memory_limit=1G vendor/bin/phpunit`
Expected: all tests pass.

- [ ] **Step 5: Commit**

```bash
git add tests/TestCase.php tests/Unit/Database/SplitConnectionsTest.php
git commit -m "test(db): transact every module connection in tests"
```

---

### Task 5: Refactor the only cross-connection joins

**Files:**
- Modify: `app/Domain/Ticket/Queries/TopEntitiesQuery.php:26,49,72`
- Modify: `app/Repositories/TicketRepository.php` / `app/Services/TicketSearchService.php` only if they gain the helper.
- Test: `tests/Unit/Domain/TopEntitiesQueryTest.php`

**Interfaces:**
- Consumes: models bound to connections (Task 2).
- Produces: `TopEntitiesQuery` returns the same top-N structure without joining across connections.

- [ ] **Step 1: Write the failing test** asserting the query returns the top entity names for a seeded set (e.g. 3 tickets on equipment A) and that it runs with `DB::connection('maintenance')` as the only queried connection (assert via `DB::listen` that every SQL statement's connection is in `['maintenance','assets','core']` and that no statement contains a `join`).
- [ ] **Step 2: Run it and see the join-based failure** (`no such table: equipments` in split mode).
- [ ] **Step 3: Implement two-step aggregation**: aggregate ids/counts on the `tickets` connection, then resolve names with `Equipment::whereIn`, `Room::whereIn`, `User::whereIn` (separate queries), and assemble the result array.
- [ ] **Step 4: Run the test** → PASS; run `php artisan test --testsuite=Unit --filter='TopEntities'` → PASS.
- [ ] **Step 5: Commit** `git commit -m "refactor(db): remove cross-connection joins from top-entities queries"`.

---

### Task 6: Keep writes consistent across connections

**Files:**
- Modify: `app/Observers/AuditObserver.php`, `app/Traits/Auditable.php`, `app/Services/NotificationCreatorService.php` (and any service that writes notifications inside a transaction).
- Create: `docs/database-split-transactions.md`
- Test: `tests/Unit/Database/CrossModuleWriteTest.php`

**Interfaces:**
- Produces: audit/notification rows are written with `DB::connection('platform')->afterCommit(fn () => ...)` when a transaction is active; the document lists every cross-module write with its owner.

- [ ] **Step 1: Write the failing test** that starts `DB::connection('maintenance')->transaction`, saves a `Ticket`, throws before commit, and asserts no audit row was created; then a committed save creates exactly one audit row.
- [ ] **Step 2: Run it and see it fail** (audit row survives the rollback today).
- [ ] **Step 3: Implement deferred writes** using `DB::connection($target)->afterCommit(...)` (or `->getPdo()->...` guard when no transaction is active: write immediately).
- [ ] **Step 4: Inventory the 65 transaction call sites** with `rg -n "DB::transaction|->transaction\(" app` and record in `docs/database-split-transactions.md` each one that writes more than one module, its owner and resolution.
- [ ] **Step 5: Run the focused tests and the full suite** → all pass.
- [ ] **Step 6: Commit** `git commit -m "fix(db): defer cross-module audit and notification writes to commit"`.

---

### Task 7: Route raw seeder queries to module connections

**Files:**
- Modify: every `DB::table(...)` call in `database/seeders/*.php` and `database/seeders/Data/*.php` whose table belongs to another module than `core`/default.
- Test: `tests/Database/Seeders/ComplianceSeedersTest.php` (existing) + `tests/Unit/Database/SeederConnectionTest.php`

**Interfaces:**
- Consumes: table→module map (Task 3 ownership table).
- Produces: seeders run unchanged against split DBs.

- [ ] **Step 1: Write the failing test** asserting `DatabaseSeeder` runs with split connections and each module's row counts are > 0 (users in core, tickets in maintenance, parts in inventory, notifications in platform).
- [ ] **Step 2: Run it** → fails on `no such table` or empty module.
- [ ] **Step 3: Replace `DB::table('x')` with `DB::connection('<module>')->table('x')`** (or `Model::query()` where a model exists). List of tables per module is in the ownership table.
- [ ] **Step 4: Run `php artisan db:seed --env=testing`** and the seeder tests → PASS.
- [ ] **Step 5: Commit** `git commit -m "feat(db): seed each module through its connection"`.

---

### Task 8: Cross-module integrity command

**Files:**
- Create: `app/Console/Commands/CheckDatabaseIntegrity.php`
- Create: `config/database_split.php` (reference map)
- Test: `tests/Unit/Console/CheckDatabaseIntegrityTest.php`

**Interfaces:**
- Produces: `php artisan db:check-integrity` exits `0` when no orphan references exist and `1` otherwise, printing `table.column → referenced: N orphans` lines.
- Reference map format: `['tickets.user_id' => ['users', 'core'], 'tickets.equipment_id' => ['equipments', 'assets'], ...]`.

- [ ] **Step 1: Write the failing test**: insert a ticket with `user_id = 999999` on `maintenance`, run the command, assert exit code `1` and the output line; delete it, assert `0`.
- [ ] **Step 2: Run it** → command does not exist.
- [ ] **Step 3: Implement the command**: read the map from config, for each entry query distinct non-null ids on the owning connection (`pluck` in chunks) and check existence on the referenced connection (`whereIn` in chunks of 1000), print orphans.
- [ ] **Step 4: Run it** → PASS.
- [ ] **Step 5: Commit** `git commit -m "feat(db): add cross-module integrity check"`.

---

### Task 9: Deployment configuration and documentation

**Files:**
- Modify: `compose.yaml` (six MySQL services `db-core`, `db-assets`, `db-maintenance`, `db-inventory`, `db-platform`, `db-infrastructure`, one volume each; wire `DB_<MODULE>_HOST` in the app env)
- Modify: `setup.sh`, `.env.docker.example` (if present) to create the six databases
- Modify: `app/Console/Commands/DatabaseBackup.php` to back up every module connection (default: all; `--connection` still selects one)
- Modify: `config/backup.php` if it names a single connection
- Create: `docs/database-split.md`
- Test: `tests/Unit/Console/DatabaseBackupTest.php` (existing test extended for multiple connections)

- [ ] **Step 1: Write/extend the failing backup test** asserting a backup run produces one artifact per module connection when no `--connection` is given.
- [ ] **Step 2: Run it** → fails (single connection).
- [ ] **Step 3: Implement**: loop over `['core','assets','maintenance','inventory','platform','infrastructure']` (or the configured module list) and call the existing per-connection backup routine for each; filename includes the connection name.
- [ ] **Step 4: Update compose + setup + docs**; run `docker compose config` (if docker is available) or `php -r` lint of compose YAML.
- [ ] **Step 5: Run the backup tests** → PASS.
- [ ] **Step 6: Commit** `git commit -m "feat(db): deploy and back up six physical databases"`.

---

### Task 10: Final verification

- [ ] Run `php -d memory_limit=1G vendor/bin/phpunit` → all suites pass.
- [ ] Run `vendor/bin/pint --test` → passed.
- [ ] Run `vendor/bin/phpstan analyse --memory-limit=1G` → no errors.
- [ ] Run `npm run build` → built.
- [ ] Run `php artisan db:check-integrity` after seeding → exit 0.
- [ ] Run `php docs/i18n/scripts/audit_locales.php` → exit 0 (unaffected, regression guard).
- [ ] Summarize: module map, env variables, what splits physically, and remaining limitations (e.g. PostgreSQL FK handling).
