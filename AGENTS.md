# AGENTS.md — SGM (Integrated Maintenance Management System)

## Project Overview

SGM is an enterprise-grade Laravel 13 web platform for digitalizing the complete
maintenance/fault management lifecycle within an organization's Maintenance
Department. Three roles: Operator (standard user), Technician, Administrator
(Operations Director).

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Runtime | PHP 8.5+ (PHP 8.6 is the target runtime) |
| Framework | Laravel 13 |
| Database | SQLite (dev/tests), PostgreSQL/MySQL (prod) |
| Auth | Laravel Sanctum + session, RBAC via UserProfile |
| Frontend | Blade + Tailwind CSS + Alpine.js + Vite |
| Queue | sync (dev), database/redis (prod) |
| Testing | PHPUnit 13, 8 suites (CI enforces at least 80% line coverage) |
| Static | PHPStan level max (Larastan), Laravel Pint |
| AI | OpenAI PHP (ticket categorization/recommendations) |
| Exports | maatwebsite/excel, barryvdh/laravel-dompdf |

## Project Structure

```
app/
├── Actions/          # Single-purpose action classes (readonly)
├── Console/          # Artisan commands
├── Domain/           # Domain queries/actions (Ticket)
├── DTOs/             # Data transfer objects
├── Enums/            # Backed enums
├── Events/ Listeners/ # Domain events
├── Exports/          # Excel/PDF exports
├── Http/
│   ├── Controllers/  # HTTP controllers
│   ├── Middleware/   # Custom middleware
│   ├── Requests/     # Form requests (validation)
│   └── Resources/    # API resources
├── Jobs/             # Queued jobs
├── Mail/ Notifications/
├── Models/           # Eloquent models
├── Observers/        # Model observers
├── Policies/         # Authorization policies
├── Providers/
├── Repositories/     # Repository layer
├── Services/         # Business services
├── Traits/
└── ValueObjects/
routes/
├── web.php           # Web routes
├── api.php           # API routes
resources/views/       # Blade templates
tests/                # PHPUnit suites
docs/                 # Documentation
```

## Key Commands

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
npm ci && npm run build

# Dev
composer dev   # serves + queue + pail + vite + scheduler

# Tests
php artisan test
php artisan test --filter=TestName
vendor/bin/phpunit tests/Unit

# Static analysis and formatting
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint
vendor/bin/pint --test
```

## Environment

- `DB_CONNECTION=sqlite`, `DB_DATABASE=database/database.sqlite` (local development default).
- `APP_KEY` is required.
- `APP_ENV=testing`, SQLite in-memory, and `en-US` locale are configured in `phpunit.xml`.

## Conventions

- PHP 8.5+ (8.6 target) strict types, readonly actions, constructor promotion.
- Keep controllers thin; use Form Requests for HTTP validation and DTOs where the existing workflow uses them.
- Use Actions/Domain Actions for single-purpose operations and Services for orchestration.
- Eloquent models use explicit `$fillable`, `$casts()`, relationships, and scopes.
- Enforce authorization in Policies and route middleware; never rely on hidden UI controls.
- Responses: JSON/API Resources for API routes, Blade views for web routes.
- i18n: lookup keys are English semantic keys (e.g. `__('common.language_not_supported')`); the default and fallback locale is `en-US`, `lang/en-US` is the single translation source of truth, and `lang/` is the only active translation directory. `pt-PT` exists only as values in `lang/pt-PT`.
- Tests use PHPUnit 13 and SQLite in-memory. CI currently runs eight suites.

## Testing

- Framework: PHPUnit 13 (`phpunit/phpunit` ^13.4.7).
- Suites: `tests/{Unit,Feature,Performance,Security,Integration,Authentication,Authorization,Database}`.
- Run focused tests first, then the affected suite; run `php artisan test` before broad changes when practical.
- CI gates include Pint, Larastan/PHPStan at max level, Composer/npm audits, scheduler and queue checks, Vite build, migration/cache checks, OpenAPI generation, and all eight suites.
- CI enforces at least 80% line coverage with PCOV. Do not weaken assertions, skip tests, or lower the threshold to make a change pass.
- SQLite does not reproduce every MySQL/PostgreSQL behaviour. Review driver-specific SQL, quoting, constraints, and migrations rather than treating a passing SQLite test as proof of production compatibility.

## AI Tooling

- This file is the always-on project guidance. Task-specific skills are in `.agents/skills/` and should be loaded only when relevant.
- See `docs/ai-tooling.md` before changing MCP registrations or project skills.
- Laravel Boost is installed in this workspace (`composer require laravel/boost --dev`) and the project `opencode.jsonc` enables the MCP. Do not point Boost/database MCPs at production credentials or production data.

## Notes

- AGENTS.md formerly described an unrelated Node/Express project; corrected 2026-10-30.
- See `docs/audit-report-2026.md` and `docs/audit-checklist.md`.
