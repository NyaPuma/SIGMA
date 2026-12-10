# Database split

SIGMA runs as a modular monolith on six database connections, one per module.
Each module owns its tables, so a module can be scaled, backed up or restored
without touching the others. The default connection only keeps Laravel's
migrations repository and any non-module tables.

| Module | Tables | Connection |
| --- | --- | --- |
| core | `users`, `user_profiles`, `user_preferences`, `password_reset_tokens` | `core` |
| assets | `equipments`, `equipment_categories`, `rooms` | `assets` |
| maintenance | `tickets`, `ticket_types`, `ticket_statuses`, `ticket_comments`, `ticket_attachments`, `ticket_workflow_history`, `maintenance_plans`, `maintenance_plan_part` | `maintenance` |
| inventory | `parts`, `part_categories`, `suppliers`, `part_supplier`, `stock_movements`, `tax_rates` | `inventory` |
| platform | `notifications`, `audits`, `currency_rates`, `system_settings`, `theme_settings` | `platform` |
| infrastructure | `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | `infrastructure` |

The table-to-module map lives in `app/Support/DatabaseModules.php`; models
declare their connection with `protected $connection`.

## Environment variables

Every module connection is built from the default connection and can override
it with:

```dotenv
DB_CORE_DATABASE=sgm_core
DB_CORE_HOST=db-core
DB_CORE_PORT=3306
DB_CORE_USERNAME=sgm
DB_CORE_PASSWORD=secret
```

The same `DB_<MODULE>_*` names exist for `ASSETS`, `MAINTENANCE`, `INVENTORY`,
`PLATFORM` and `INFRASTRUCTURE`. `_DATABASE` is the only one set in
`.env.example`; `_HOST`, `_PORT`, `_USERNAME` and `_PASSWORD` fall back to
`DB_HOST`, `DB_PORT`, `DB_USERNAME` and `DB_PASSWORD` when unset.

`DB_CONNECTION` and the other `DB_*` values configure the default connection,
which still holds the migrations table.

## Running split mode

- Docker: `./setup.sh --docker` (or `setup.bat`) generates `.env.docker` with one
  database per module and starts six MySQL services (`db-core`, `db-assets`,
  `db-maintenance`, `db-inventory`, `db-platform`, `db-infrastructure`), each
  with its own named volume. `docker compose --env-file .env.docker up -d`
  runs them.
- Native: `./setup.sh --native` points every module at the same local SQLite
  file, which is enough for development.
- Migrations declare the connection they belong to, so `php artisan migrate`
  applies each migration on its module connection while tracking progress in
  the default connection's `migrations` table.

## Destructive commands in split mode

`migrate:fresh` and `db:wipe` are **not split-aware**: they act on the default
connection only, which in split mode is the core database.

- `php artisan migrate:fresh` drops every table on the default connection and
  then runs all migrations. The module connections still hold their tables, so
  it aborts with "table already exists" after the core database has already
  been wiped. The other five databases keep their old data, leaving a
  half-reset deployment.
- `php artisan db:wipe` empties only the default connection.

To reset a split deployment, wipe each connection explicitly and then migrate:

```sh
for connection in core assets maintenance inventory platform infrastructure; do
  php artisan db:wipe --database="$connection" --force
done
php artisan migrate --force
```

Alternatively run `migrate:fresh` against a scratch deployment. Never run
these commands against a database whose data you want to keep; take a backup
first (`php artisan db:backup`).

## Upgrading from the single database

The previous Compose stack used one `db` service and a `mysql-data` volume.
The split stack mounts six new volumes and does not read the old one, so the
data has to be moved explicitly.

1. Stop the application containers, keeping the old database running:

   ```sh
   docker compose --env-file .env.docker stop app queue schedule
   ```

2. Dump the old database:

   ```sh
   docker compose --env-file .env.docker exec db \
     sh -c 'mysqldump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
     > sgm-old.sql
   ```

3. Switch to this version and prepare the six databases with their new
   schema: `./setup.sh --docker --no-start` (it also starts them and applies
   the migrations). `setup.sh` keeps an existing `DB_DATABASE` as
   `DB_CORE_DATABASE`, so the default connection stays aligned with `db-core`.

4. Load the old dump into a scratch database on `db-core`:

   ```sh
   docker compose --env-file .env.docker exec -T db-core \
     sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE sgm_old"'
   docker compose --env-file .env.docker exec -T db-core \
     sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" sgm_old' < sgm-old.sql
   ```

5. Copy each module's data from the scratch database into its own database.
   The pattern (replace `db-assets` and `sgm_assets` with the module's
   `DB_<MODULE>_HOST` and `DB_<MODULE>_DATABASE`):

   ```sh
   docker compose --env-file .env.docker exec -T db-core sh -c '
     mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --no-create-info --complete-insert --skip-triggers \
       sgm_old equipments equipment_categories rooms |
       mysql -h db-assets -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" sgm_assets
   '
   ```

   The data-only dump keeps the schema (and the intra-module foreign keys)
   created by the migrations instead of the old cross-module constraints.

   | Destination | Tables to copy |
   | --- | --- |
   | core (`db-core`) | `users`, `user_profiles`, `user_preferences`, `password_reset_tokens` |
   | assets (`db-assets`) | `equipments`, `equipment_categories`, `rooms` |
   | maintenance (`db-maintenance`) | `tickets`, `ticket_types`, `ticket_statuses`, `ticket_comments`, `ticket_attachments`, `ticket_workflow_history`, `maintenance_plans`, `maintenance_plan_part` |
   | inventory (`db-inventory`) | `parts`, `part_categories`, `suppliers`, `part_supplier`, `stock_movements`, `tax_rates` |
   | platform (`db-platform`) | `notifications`, `audits`, `currency_rates`, `system_settings`, `theme_settings` |
   | infrastructure (`db-infrastructure`) | `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |

   For core, dump from `sgm_old` and pipe into `mysql "$MYSQL_DATABASE"` on the
   same container. The migrations table is not copied: the fresh migrations
   already recorded it in the core database.

6. Drop the scratch database, then check the cross-module references:

   ```sh
   docker compose --env-file .env.docker exec -T db-core \
     sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE sgm_old"'
   docker compose --env-file .env.docker run --rm app php artisan db:check-integrity
   ```

## Backup and restore

`php artisan db:backup` (alias `backup:run`) backs up all six module
connections when no connection is selected. Each artifact is named
`backup_<timestamp>_<connection>.sql` (`.gz` when compression is on), so the
module is identifiable from the filename. One storage archive is created per
run, and off-site upload covers every database artifact.

Options:

- `--connection=core` backs up a single connection. `DB_BACKUP_CONNECTION` in
  the environment (or `backup.database.connection` in `config/backup.php`) is
  the same explicit override.
- `--path=/some/dir` changes the destination, `--no-compress` disables gzip,
  `--offsite` uploads to the configured disk and `--clean` applies the
  retention period.

A backup run is only restorable as a set: restore all six files from the same
timestamp, into the matching databases:

```sh
gunzip -c backup_2026-12-10_120000_core.sql.gz | \
  mysql --host=db-core --user="$DB_USERNAME" --password="$DB_PASSWORD" sgm_core
```

Repeat for `assets`, `maintenance`, `inventory`, `platform` and
`infrastructure`, using `DB_<MODULE>_HOST` and `DB_<MODULE>_DATABASE` for each.
A failed backup run deletes the artifacts it produced, so a partial set is
never left behind.

## Checking integrity after a restore

Cross-module references are plain indexed columns instead of foreign keys,
because a foreign key cannot span databases. `config/database_split.php` maps
each reference and `php artisan db:check-integrity` walks it, reporting rows
whose referenced id no longer exists:

```sh
php artisan db:check-integrity
```

It exits non-zero when orphans are found. Run it after restoring a backup, and
after deleting rows directly in a module database. The transaction rules for
writes that span modules are described in `docs/database-split-transactions.md`.
