# Development Operations

## Local setup

Use the repository installer for a new local development environment:

- Windows: `setup.bat` (or `setup.bat --docker` / `setup.bat --native`).
- Linux/macOS: `./setup.sh` (or `./setup.sh --docker` / `./setup.sh --native`).

Docker is recommended. The installer checks Docker Engine/Desktop and Compose v2,
creates ignored local credential files, generates the Laravel application key and
MySQL passwords, starts MySQL and Redis, applies migrations, optionally seeds demo
data, and starts the web, queue and scheduler containers.

The Compose stack contains `app`, `queue`, `schedule`, `db` (MySQL 8.4) and
`redis`. It reads Compose interpolation values from the ignored `.env.docker` file.
The application containers receive `.env.docker.runtime`, which deliberately omits
the MySQL root password. The app is bound to the local machine at
`http://127.0.0.1:8000` by default; change `APP_PORT` in `.env.docker` to use
another local port.

For native development, the installer checks PHP 8.5+, Composer 2, Node.js 22+ and
the required PHP extensions. It configures local SQLite, installs dependencies with
the committed lockfiles, builds Vite assets, runs pending migrations, and starts
`composer dev` unless `--no-start` is used.

The demo seeders create synthetic records and predictable development accounts.
Native mode prompts when it creates a new SQLite file. Docker mode prompts when
`.env.docker` is first created and defaults to no because an older MySQL volume may
still exist. Check that the volume is disposable before answering yes. Use
`--seed-demo` to request seeding explicitly. Do not seed production data or expose
the demo credentials publicly.
The installer never runs `migrate:fresh` and never deletes Docker volumes.

## Operational checks

```bash
composer docs:generate
php artisan backup:run --help
CACHE_STORE=array php artisan schedule:list
vendor/bin/pint --test
vendor/bin/phpstan analyse
php artisan test
```

Configure `SENTRY_LARAVEL_DSN` to enable error tracking. Configure
`BACKUP_OFFSITE_ENABLED=true`, `BACKUP_OFFSITE_DISK`, `BACKUP_OFFSITE_PATH`,
and the provider credentials to enable private off-site backups. Keep
`SENTRY_SEND_DEFAULT_PII=false` unless a documented privacy review approves a change.

## Indentation

YAML indentation follows the root `.editorconfig`.

## Locale

`SetLocaleMiddleware` checks the request session first, then the authenticated
user's `users.locale` column, then the cookie, then `Accept-Language`.
`LocaleController::switch()` writes the session value, the user column and the
cookie, so a browser session keeps the selected locale across logins and devices.
