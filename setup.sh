#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT_DIR"

MODE=""
NO_SEED=0

log() { printf '\n[SGM] %s\n' "$*"; }
fail() { printf '\n[SGM] ERROR: %s\n' "$*" >&2; exit 1; }
usage() {
  cat <<'USAGE'
SGM setup

Usage: ./setup.sh [--docker | --local] [--no-seed] [--help]

  --docker   Build and start the complete Docker stack (MySQL, Redis, app, queue, scheduler).
  --local    Install Composer/npm dependencies and configure a local SQLite development setup.
  --no-seed  Do not load demo data into a new database.
  --help     Show this help.

Without --docker or --local, the script asks which setup mode to use.
USAGE
}

while (($#)); do
  case "$1" in
    --docker) MODE="docker" ;;
    --local) MODE="local" ;;
    --no-seed) NO_SEED=1 ;;
    --help|-h) usage; exit 0 ;;
    *) fail "Unknown option: $1 (use --help)." ;;
  esac
  shift
done

if [[ -z "$MODE" ]]; then
  printf 'Choose setup mode:\n  1) Docker (recommended; installs PHP/Node dependencies inside the image)\n  2) Local (requires PHP 8.5+, Composer 2, Node.js 22+)\n'
  read -r -p 'Selection [1/2]: ' selection
  case "$selection" in
    1) MODE="docker" ;;
    2) MODE="local" ;;
    *) fail "Invalid selection." ;;
  esac
fi

read_env() {
  local key="$1" file="$2"
  [[ -f "$file" ]] || return 0
  awk -v key="$key" 'index($0, key "=") == 1 { print substr($0, length(key) + 2); exit }' "$file"
}

set_env() {
  local key="$1" value="$2" file="$3" temporary
  temporary="$(mktemp "${file}.tmp.XXXXXX")"
  ENV_KEY="$key" ENV_VALUE="$value" awk '
    BEGIN { key = ENVIRON["ENV_KEY"]; value = ENVIRON["ENV_VALUE"]; found = 0 }
    index($0, key "=") == 1 { print key "=" value; found = 1; next }
    { print }
    END { if (!found) print key "=" value }
  ' "$file" > "$temporary"
  mv "$temporary" "$file"
}

new_hex_secret() {
  command -v openssl >/dev/null 2>&1 || fail "OpenSSL is required to generate local secrets. Install OpenSSL and rerun."
  openssl rand -hex 32
}

new_laravel_key() {
  command -v openssl >/dev/null 2>&1 || fail "OpenSSL is required to generate APP_KEY. Install OpenSSL and rerun."
  printf 'base64:%s' "$(openssl rand -base64 32 | tr -d '\r\n')"
}

php_db_state() {
  php -r '$app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $schema = Illuminate\Support\Facades\Schema::getFacadeRoot(); if ($schema->hasTable("migrations")) { echo "migrated"; } else { echo count($schema->getTables()) === 0 ? "fresh" : "untracked"; }'
}

setup_docker() {
  log "Checking Docker and Docker Compose"
  command -v docker >/dev/null 2>&1 || fail "Docker was not found. Install Docker Desktop (Windows/macOS) or Docker Engine + Compose plugin (Linux), then rerun ./setup.sh --docker."
  docker info >/dev/null 2>&1 || fail "Docker is installed but its daemon is not running. Start Docker and rerun the setup."
  docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required (docker compose). Update Docker Desktop/Compose and rerun."
  [[ -f .env.example ]] || fail ".env.example is missing. Run this script from the SIGMA repository."

  local created_env=0 created_db_env=0 app_key db_password db_root_password
  if [[ ! -f .env.docker ]]; then
    cp .env.example .env.docker
    created_env=1
  fi

  app_key="$(read_env APP_KEY .env.docker)"
  db_password="$(read_env DB_PASSWORD .env.docker)"
  [[ -n "$app_key" ]] || app_key="$(new_laravel_key)"
  [[ -n "$db_password" ]] || db_password="$(new_hex_secret)"
  set_env APP_KEY "$app_key" .env.docker
  set_env DB_PASSWORD "$db_password" .env.docker

  # The MySQL root credential is kept in a separate ignored file and is never
  # injected into the Laravel application, queue worker, or scheduler containers.
  if [[ ! -f .env.docker.db ]]; then
    printf '# MySQL container-only credentials; do not commit.\n' > .env.docker.db
    created_db_env=1
  fi
  db_root_password="$(read_env DB_ROOT_PASSWORD .env.docker.db)"
  [[ -n "$db_root_password" ]] || db_root_password="$(new_hex_secret)"
  set_env DB_ROOT_PASSWORD "$db_root_password" .env.docker.db

  # Set defaults only on first initialization; preserve later local customizations.
  if [[ "$created_env" -eq 1 ]]; then
    set_env APP_NAME SGM .env.docker
    set_env APP_ENV local .env.docker
    set_env APP_DEBUG false .env.docker
    set_env APP_URL http://localhost:8000 .env.docker
    set_env DB_CONNECTION mysql .env.docker
    set_env DB_HOST db .env.docker
    set_env DB_PORT 3306 .env.docker
    set_env DB_DATABASE sgm .env.docker
    set_env DB_USERNAME sgm .env.docker
    set_env CACHE_STORE redis .env.docker
    set_env QUEUE_CONNECTION redis .env.docker
    set_env SESSION_DRIVER redis .env.docker
    set_env SESSION_SECURE_COOKIE false .env.docker
    set_env REDIS_HOST redis .env.docker
    set_env REDIS_CLIENT phpredis .env.docker
    set_env MAIL_MAILER log .env.docker
  fi
  if [[ "$created_env" -eq 1 ]]; then
    printf '\n# Managed by the SGM setup script\n' >> .env.docker
  fi
  if [[ "$created_db_env" -eq 1 ]]; then
    printf '# Managed by the SGM setup script\n' >> .env.docker.db
  fi

  [[ "$(read_env DB_HOST .env.docker)" == "db" ]] || fail ".env.docker must use DB_HOST=db for the bundled MySQL service."
  [[ "$(read_env REDIS_HOST .env.docker)" == "redis" ]] || fail ".env.docker must use REDIS_HOST=redis for the bundled Redis service."
  [[ "$(read_env DB_CONNECTION .env.docker)" == "mysql" ]] || fail ".env.docker must use DB_CONNECTION=mysql for the bundled MySQL service."
  [[ "$(read_env APP_ENV .env.docker)" != "production" ]] || fail "The local Docker setup must not use APP_ENV=production."
  [[ -n "$(read_env DB_DATABASE .env.docker)" && -n "$(read_env DB_USERNAME .env.docker)" && -n "$(read_env DB_PASSWORD .env.docker)" && -n "$(read_env DB_ROOT_PASSWORD .env.docker.db)" ]] || fail "Docker database name, user and passwords must not be empty."
  chmod 600 .env.docker .env.docker.db 2>/dev/null || true

  log "Validating Docker Compose configuration"
  docker compose --env-file .env.docker --env-file .env.docker.db config --quiet

  log "Building and starting MySQL, Redis, Laravel, queue worker, and scheduler"
  docker compose --env-file .env.docker --env-file .env.docker.db up -d --build --force-recreate

  log "Waiting for the application container to become available"
  local ready=0
  for ((attempt=1; attempt<=120; attempt++)); do
    if docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan --version >/dev/null 2>&1; then
      ready=1
      break
    fi
    sleep 2
  done
  [[ "$ready" -eq 1 ]] || {
    docker compose --env-file .env.docker --env-file .env.docker.db ps || true
    docker compose --env-file .env.docker --env-file .env.docker.db logs --tail=80 db app || true
    fail "The application container did not become ready. See the Docker logs above."
  }

  log "Checking whether this database is new"
  local db_state
  db_state="$(docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php -r '$app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $schema = Illuminate\Support\Facades\Schema::getFacadeRoot(); if ($schema->hasTable("migrations")) { echo "migrated"; } else { echo count($schema->getTables()) === 0 ? "fresh" : "untracked"; }' | tr -d '\r')"
  [[ "$db_state" == "fresh" || "$db_state" == "migrated" ]] || fail "Database is not an empty new database or a Laravel-migrated database (state: ${db_state:-unknown}). Refusing to modify it. No migrations or seeders were run."

  log "Running pending database migrations"
  docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan migrate --force

  if [[ "$db_state" == "fresh" && "$NO_SEED" -eq 0 ]]; then
    log "Populating the new database with development/demo data"
    docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan db:seed --force
  elif [[ "$db_state" == "migrated" ]]; then
    log "Existing database detected; demo seeders were skipped to prevent duplicate data."
  else
    log "--no-seed selected; migrations were applied but demo data was not loaded."
  fi

  printf '\n[SGM] Docker setup complete.\n'
  printf '[SGM] Application: http://localhost:8000\n'
  printf '[SGM] Logs: docker compose --env-file .env.docker --env-file .env.docker.db logs -f app\n'
  printf '[SGM] Stop: docker compose --env-file .env.docker --env-file .env.docker.db down\n'
  printf '[SGM] Persistent database and Redis data are stored in named Docker volumes.\n'
  if [[ "$db_state" == "fresh" && "$NO_SEED" -eq 0 ]]; then
    printf '\n[SGM] Demo accounts (change their passwords before exposing the app):\n'
    printf '       Administrator: admin@example.com / Password123!\n'
    printf '       Technician:    tech@example.com / Password123!\n'
    printf '       Operator:      user@example.com / Password123!\n'
    printf '       Synthetic demo users use the password: password\n'
  fi
}

setup_local() {
  log "Checking local development prerequisites"
  command -v php >/dev/null 2>&1 || fail "PHP was not found. Install PHP 8.5+ with the required extensions, then rerun ./setup.sh --local."
  command -v composer >/dev/null 2>&1 || fail "Composer was not found. Install Composer 2, then rerun ./setup.sh --local."
  command -v node >/dev/null 2>&1 || fail "Node.js was not found. Install Node.js 22+, then rerun ./setup.sh --local."
  command -v npm >/dev/null 2>&1 || fail "npm was not found. Install npm with Node.js 22+, then rerun ./setup.sh --local."

  php -r 'exit(PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 90000 ? 0 : 1);' || fail "This project requires PHP 8.5 or newer (composer.json requires ^8.5)."
  composer --version --no-ansi | grep -Eq 'Composer version 2\.' || fail "Composer 2 is required."
  node -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 22 ? 0 : 1);' || fail "Node.js 22 or newer is required."

  local missing=() extension
  for extension in bcmath ctype curl dom fileinfo filter gd hash intl mbstring openssl pcre pdo pdo_sqlite session tokenizer xml zip; do
    if ! php -r "exit(extension_loaded('$extension') ? 0 : 1);" >/dev/null 2>&1; then
      missing+=("$extension")
    fi
  done
  ((${#missing[@]} == 0)) || fail "Missing PHP extensions: ${missing[*]}. Install them and rerun the setup."

  if [[ ! -f .env ]]; then
    cp .env.example .env
    set_env APP_NAME SGM .env
    set_env APP_ENV local .env
    set_env APP_DEBUG true .env
    set_env APP_URL http://127.0.0.1:8000 .env
    set_env DB_CONNECTION sqlite .env
    set_env DB_DATABASE database/database.sqlite .env
    set_env SESSION_DRIVER database .env
    set_env CACHE_STORE database .env
    set_env QUEUE_CONNECTION database .env
    set_env SESSION_SECURE_COOKIE false .env
    set_env MAIL_MAILER log .env
    chmod 600 .env 2>/dev/null || true
    log "Created a local .env configured for SQLite."
  else
    local configured_env
    configured_env="$(read_env APP_ENV .env | tr -d '\r' | tr -d '"')"
    [[ "$configured_env" != "production" ]] || fail "Refusing to run a local setup with APP_ENV=production. Use a dedicated development .env."
    log "Existing .env found; its database and application settings will be preserved."
  fi

  log "Installing locked PHP and JavaScript dependencies"
  composer install --no-interaction --prefer-dist
  npm ci

  if [[ -z "$(read_env APP_KEY .env)" ]]; then
    log "Generating Laravel APP_KEY"
    php artisan key:generate
  fi

  local connection db_path db_state configured_env
  connection="$(read_env DB_CONNECTION .env | tr -d '\r' | tr -d '"')"
  local db_host db_url
  db_host="$(read_env DB_HOST .env | tr -d '\r' | tr -d '"')"
  db_url="$(read_env DB_URL .env | tr -d '\r' | tr -d '"')"
  [[ -z "$db_url" ]] || fail "DB_URL is configured. For safety, setup.sh will not migrate a database URL whose target cannot be verified; remove DB_URL and configure local DB_HOST/DB_DATABASE settings."
  case "$connection" in
    mysql|mariadb|pgsql|sqlsrv)
      case "$db_host" in
        localhost|127.0.0.1|::1) ;;
        *) fail "Refusing to run migrations against non-local database host '$db_host'. Use --docker or configure a local development database." ;;
      esac
      ;;
  esac
  if [[ "$connection" == "sqlite" ]]; then
    db_path="$(read_env DB_DATABASE .env | tr -d '\r' | tr -d '"')"
    [[ -n "$db_path" ]] || db_path="database/database.sqlite"
    [[ "$db_path" != ":memory:" ]] || fail "DB_DATABASE=:memory: is not supported by this multi-command setup. Use a persistent SQLite file."
    if [[ ! -f "$db_path" ]]; then
      mkdir -p "$(dirname "$db_path")"
      touch "$db_path"
    fi
  fi

  log "Clearing stale framework configuration before database inspection"
  php artisan config:clear
  php artisan route:clear
  php artisan view:clear
  php artisan event:clear

  log "Checking whether this database is new"
  db_state="$(php_db_state | tr -d '\r')"
  [[ "$db_state" == "fresh" || "$db_state" == "migrated" ]] || fail "Database is not an empty new database or a Laravel-migrated database (state: ${db_state:-unknown}). Refusing to modify it. No migrations or seeders were run."

  log "Running pending database migrations"
  php artisan migrate --force

  configured_env="$(read_env APP_ENV .env | tr -d '\r' | tr -d '"')"
  if [[ "$db_state" == "fresh" && "$NO_SEED" -eq 0 && "$configured_env" != "production" ]]; then
    log "Populating the new database with development/demo data"
    php artisan db:seed --force
  elif [[ "$db_state" == "migrated" ]]; then
    log "Existing database detected; demo seeders were skipped to prevent duplicate data."
  elif [[ "$NO_SEED" -eq 1 ]]; then
    log "--no-seed selected; migrations were applied but demo data was not loaded."
  else
    log "APP_ENV=production; demo seeders were skipped."
  fi

  if [[ ! -e public/storage ]]; then
    php artisan storage:link
  fi
  npm run build

  printf '\n[SGM] Local setup complete.\n'
  printf '[SGM] Start the app, queue worker, scheduler, and Vite with: composer run dev\n'
  printf '[SGM] Open: http://localhost:8000\n'
  if [[ "$db_state" == "fresh" && "$NO_SEED" -eq 0 && "$configured_env" != "production" ]]; then
    printf '\n[SGM] Demo accounts (change their passwords before exposing the app):\n'
    printf '       Administrator: admin@example.com / Password123!\n'
    printf '       Technician:    tech@example.com / Password123!\n'
    printf '       Operator:      user@example.com / Password123!\n'
    printf '       Synthetic demo users use the password: password\n'
  fi
}

if [[ "$MODE" == "docker" ]]; then
  setup_docker
else
  setup_local
fi
