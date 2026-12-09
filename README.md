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
| Database | MySQL (production), SQLite (development) |
| Cache/Queue | Redis |
| App server | Octane (FrankenPHP) |
| AI | OpenAI API |
| Frontend | Blade, Tailwind CSS, Alpine.js, Vite |
| Testing | PHPUnit (8 suites) |
| Quality | PHPStan (level max), Laravel Pint |

## Installation

Prerequisites: PHP 8.5+, Composer 2, Node.js 22, and MySQL 8 or SQLite.

```bash
git clone https://github.com/NyaPuma/Projeto-Final-Cesae.git
cd Projeto-Final-Cesae
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Set the database and queue in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sgm
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
CACHE_STORE=database
```

Then set up the database and start the app:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve   # http://localhost:8000
npm run dev         # Vite dev server
```

In separate terminals, run the queue worker and scheduler:

```bash
php artisan queue:work
php artisan schedule:work
```

## Testing

```bash
php artisan test                    # full suite
php artisan test --filter=Security  # one suite
php artisan test --coverage
```

## Quality checks

```bash
vendor/bin/phpstan analyse
vendor/bin/pint
vendor/bin/pint --test
```

## Production deployment

Build and run the Docker image:

```bash
docker build -t sgm:latest .
docker run -d --name sgm -p 8000:80 \
  -e APP_ENV=production -e APP_DEBUG=false \
  -e DB_HOST=postgres.internal -e REDIS_HOST=redis.internal \
  sgm:latest
```

Before deploying:

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
composer install --no-dev --optimize-autoloader
php artisan test
composer audit --locked
```

Health check: `curl http://127.0.0.1:8000/health`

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

OCTANE_SERVER=frankenphp
OCTANE_WORKERS=8
```

## Architecture

```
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
```

The application follows a layered design: HTTP, service, action/domain,
repository, model, and database. Main patterns are repositories, action
classes, DTOs, value objects, model observers, and policy-based authorization.

## Documentation

More documentation is in [`/docs`](docs):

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
4. Run `php artisan test` and `vendor/bin/pint`.
5. Open a pull request.

Code standards: declare `strict_types=1`, add type hints to all parameters and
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

MIT. See [LICENSE](LICENSE).

## Team

Project Lead: André Moreira
Organization: CESAE Digital
Program: Final Project (Integrated Systems and Database Administration)
Year: 2026
