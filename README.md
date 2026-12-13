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
- Preventive maintenance plans with automatic recurring ticket generation, by calendar or by equipment usage meters (with audited meter replacement)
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
| Runtime | PHP 8.5+ (PHP 8.6 is the target runtime) |
| Framework | Laravel 13 |
| Database | MySQL 8.4 in Docker (six module connections: core, assets, maintenance, inventory, platform, infrastructure), SQLite for local development and tests |
| Cache/Queue | Redis 7 (Docker), database (local development) |
| App server | Octane (FrankenPHP) |
| AI | OpenAI API (optional configuration) |
| Frontend | Blade, Tailwind CSS, Alpine.js, Vite |
| Testing | PHPUnit (8 suites) |
| Quality | PHPStan (level max), Laravel Pint |

## Quick setup

The repository includes one installer for Windows and one POSIX shell installer for Linux and macOS. **Docker is the recommended option** because the application runtime, MySQL and Redis run in containers.

### Windows

Double-click `setup.bat` and choose Docker, or run:

```bat
setup.bat --docker
```

To use PHP, Composer and Node.js installed on Windows instead:

```bat
setup.bat --native
```

### Linux and macOS

```sh
chmod +x setup.sh
./setup.sh
```

Choose Docker in the menu (default), or select native mode explicitly:

```sh
./setup.sh --native
```

### What the installer does

- Checks the required runtimes and tools before changing the environment.
- Installs PHP dependencies from `composer.lock` and JavaScript dependencies from `package-lock.json` in native mode, then builds the Vite assets.
- Creates a local environment file when one does not exist and preserves existing settings and application keys.
- Generates a Laravel `APP_KEY` and random MySQL application/root passwords for Docker.
- Creates the databases (six module databases in Docker), runs pending migrations, and checks the local application health endpoint.
- Starts the Laravel application, queue worker and scheduler.

The Docker setup stores credentials in ignored files named `.env.docker` and `.env.docker.runtime`. Do not commit or share them. The root MySQL password is kept out of the application/worker environment file.

The installer does **not** install Docker or system-wide PHP/Node runtimes. Install Docker Desktop/Engine with Compose v2 for Docker mode, or PHP 8.5+ (8.6 recommended), Composer 2 and Node.js 22+ for native mode. Native mode uses a local SQLite database. It refuses to migrate a non-SQLite database.

### Demo data and accounts

For a new native SQLite database, the installer asks whether to add synthetic demo data (the default answer is yes). In Docker mode, the prompt appears when `.env.docker` is first created and defaults to no: deleting that file does not delete an existing MySQL volume, so check that the database volume is disposable before answering yes. Use `--seed-demo` to request seeding explicitly or `--no-seed` to skip it. The seeders create these local development accounts:

| Role | Email | Initial password |
|---|---|---|
| Administrator | `admin@example.com` | `Password123!` |
| Technician | `tech@example.com` | `Password123!` |
| Operator | `user@example.com` | `Password123!` |

These are public, predictable development credentials. Change their passwords immediately and never expose a seeded instance to the public internet. The installer does not seed an existing database automatically.

### Useful commands

```sh
# Prepare dependencies/database without starting app services
./setup.sh --docker --no-start

# Start/stop Docker services (stopping does not delete database volumes)
docker compose --env-file .env.docker up -d app queue schedule
docker compose --env-file .env.docker down

# View application logs
docker compose --env-file .env.docker logs -f app
```

The installer never runs `migrate:fresh` and never removes Docker volumes.

## Testing

~~~bash
php artisan test                    # full suite
php artisan test --testsuite=Security  # one suite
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

Health check: `curl http://127.0.0.1:8000/up`

Key production settings:

```env
APP_ENV=production
APP_DEBUG=false
LOG_CHANNEL=stderr
LOG_LEVEL=error

DB_CONNECTION=mysql
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
```

Health check: `GET /up`.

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

The persistence layer is a modular monolith: each domain module owns a Laravel
database connection (`core`, `assets`, `maintenance`, `inventory`, `platform`,
`infrastructure`). All modules can share one physical database for development, or
run as six separate databases - see [docs/database-split.md](docs/database-split.md).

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
- [Database split](docs/database-split.md) and [transaction notes](docs/database-split-transactions.md)
- [Architecture decision records](docs/architecture/README.md)
- [Internationalization progress](docs/i18n-progress.md)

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
