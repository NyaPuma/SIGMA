# Integrated Maintenance Management System (SGM)

An enterprise-grade web platform built with **Laravel 13** for managing the full
maintenance and fault lifecycle of an organization's Maintenance Department.

It replaces informal communication with organized workflows: problems are
reported as tickets, assigned to technicians, tracked, resolved, and recorded
with their costs and history. Three roles use the system: **Operator**
(standard user), **Technician**, and **Administrator** (Operations Director).

New to programming? See [NON_TECHNICAL_PROJECT_GUIDE.md](NON_TECHNICAL_PROJECT_GUIDE.md).

## Features

- Fault/ticket management: create, assign, track, resolve
- Preventive maintenance plans with automatic alerts
- Stock and inventory tracking with low-stock notifications
- Role-based access control (Operator, Technician, Admin)
- Notifications and dashboard alerts
- Audit trail with user tracking and timestamps
- AI-assisted ticket categorization and technician recommendations
- Multi-language support with per-user preferences
- CSV, PDF and Excel reports
- Responsive interface built with Tailwind CSS

## Roles

| Role | Can do |
|---|---|
| Operator | Report problems, track own tickets, view own history |
| Technician | Receive assigned tickets, log repairs and parts used, resolve |
| Administrator | Manage tickets, equipment, stock, users, budgets, reports |

## Technology

| Layer | Technology |
|---|---|
| Runtime | PHP 8.5+ |
| Framework | Laravel 13 |
| Database | MySQL 8.4 (Docker), SQLite (local development) |
| Cache/Queue | Redis 7 (Docker), database (local development) |
| App server | Octane (FrankenPHP) |
| AI | OpenAI API (optional configuration) |
| Frontend | Blade, Tailwind CSS, Alpine.js, Vite |
| Testing | PHPUnit (8 suites) |
| Quality | PHPStan (level max), Laravel Pint |

## Installation and setup

The repository includes one-command setup scripts for Windows, Linux, and macOS.
Run the script from the repository root.

### Windows

~~~bat
setup.bat
~~~

### Linux and macOS

~~~bash
chmod +x setup.sh
./setup.sh
~~~

The scripts ask which setup mode to use. You can also choose a mode directly:

| Command | Result |
|---|---|
| **setup.bat --docker** / **./setup.sh --docker** | Build and start the complete Docker development stack: FrankenPHP/PHP 8.5, MySQL 8.4, Redis 7, queue worker, scheduler, and compiled frontend assets. |
| **setup.bat --local** / **./setup.sh --local** | Verify local PHP 8.5+, Composer 2, Node.js 22+, npm, and required PHP extensions; install locked dependencies; configure SQLite on a first run; generate the Laravel key; migrate, seed a new database, and build frontend assets. |
| Add **--no-seed** | Skip demo data on a new database. |
| Add **--help** | Show available options. |

**Docker mode** only requires Docker Desktop (Windows/macOS) or Docker Engine with
Docker Compose v2 (Linux). It builds the application image and supplies MySQL and
Redis services. The web port is bound to 127.0.0.1:8000 and is not exposed to the
local network by default. Generated secrets are stored in the ignored files
.env.docker and .env.docker.db; keep both files safe and do not commit them.
The MySQL root password is kept separately from the Laravel application environment.
Do not delete these files while the Docker database volume is in use: the stored
passwords must continue to match that volume.

**Local mode** requires PHP 8.5+, Composer 2, Node.js 22+, npm, and the PHP extensions
used by the project. The script creates .env with a persistent SQLite database only
when .env does not already exist. Existing local environment settings are preserved.
For safety, local mode refuses remote database URLs/hosts, production environments,
and SQLite :memory: databases.

Both modes are safe to rerun: pending migrations are applied, but demo seeders run
only when the database has no tables and no Laravel migrations table. Existing or
untracked databases are not seeded; databases with tables but no migration history
are left untouched for manual inspection. The scripts never run migrate:fresh,
remove database files, or delete Docker volumes.

After local setup, start the application, queue worker, scheduler, and Vite with:

~~~bash
composer run dev
~~~

Open http://localhost:8000.

After Docker setup, open http://localhost:8000. Useful commands:

~~~bash
# View application and worker logs
docker compose --env-file .env.docker --env-file .env.docker.db logs -f

# Stop containers while preserving database and Redis volumes
docker compose --env-file .env.docker --env-file .env.docker.db down
~~~

### Demo accounts

A fresh database is populated with development data by default. The following
seeded accounts are intended only for local development:

| Role | Email | Password |
|---|---|---|
| Administrator | admin@example.com | Password123! |
| Technician | tech@example.com | Password123! |
| Operator | user@example.com | Password123! |

Synthetic demo accounts use password. Change all demo passwords before exposing
a development instance to another network. Do not use seeded credentials in production.

## Testing

~~~bash
php artisan test                    # full suite
php artisan test --filter=Security  # one suite
php artisan test --coverage
~~~

## Quality checks

~~~bash
vendor/bin/phpstan analyse
vendor/bin/pint
vendor/bin/pint --test
composer audit --locked
npm audit --audit-level=high
~~~

## Production deployment

The setup scripts create a **development environment**, not a production deployment.
For production, configure dedicated secrets, a managed or secured MySQL/Redis service,
HTTPS, backups, restricted network access, and an appropriate APP_ENV=production
configuration. Build and run the Docker image using your deployment platform, not the
local development .env.docker files.

Before deploying:

~~~bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
composer install --no-dev --optimize-autoloader
php artisan test
composer audit --locked
~~~

Health check: GET /up.

## Architecture

~~~
app/
├── Actions/       # Single-purpose command handlers
├── Http/          # Controllers, middleware, requests, resources
├── Models/        # Eloquent models
├── Services/      # Business logic
├── Repositories/  # Data access layer
├── DTOs/          # Data transfer objects
├── Enums/         # Backed enums
├── Events/        # Domain events
├── Jobs/          # Queued jobs
├── Observers/     # Model lifecycle hooks
├── Policies/      # Authorization policies
└── Console/       # Artisan commands
~~~

The application follows a layered design: HTTP, service, action/domain,
repository, model, and database. Main patterns are repositories, action
classes, DTOs, value objects, model observers, and policy-based authorization.

## Documentation

More documentation is in /docs:

- [Project Plan](docs/plano-projeto.md)
- [Product Backlog](docs/product-backlog.md)
- [Requirements](docs/Requisitos.md)
- [Authorization and Permissions](docs/permissoes.md)
- [Data Architecture](docs/diagrama-arquitetura.md)
- [API Endpoints](docs/api-endpoints.md)
- [User Guide](docs/guia-utilizador.md)
- [Test Plan](docs/Plano-Testes.md)
- [Workflow and Integrations](docs/workflow-integracoes.md)

## Contributing

1. Fork the repository and create a feature branch.
2. Follow the code standards below.
3. Add tests for new features.
4. Run php artisan test and vendor/bin/pint.
5. Open a pull request.

Code standards: declare strict_types=1, add type hints to all parameters and
returns, follow PSR-12 (enforced by Pint), and keep test coverage up.

## Security

- Authentication with opaque API tokens (HMAC-SHA256 hashed at rest)
- Role-based authorization on every route
- FormRequest validation on all endpoints
- CSRF protection and parameterized queries
- Rate limiting on sensitive endpoints
- Complete audit trail
- Regular dependency audits

## License

MIT. See LICENSE.

## Team

Project Lead: André Moreira
Year: 2026
