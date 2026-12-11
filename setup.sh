#!/bin/sh
# SIGMA local setup for Linux and macOS (POSIX sh).

set -eu

SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
cd "$SCRIPT_DIR"

MODE=""
SEED_MODE="ask"
NO_START=0
FRESH_SETUP=0

info() { printf '\n[INFO] %s\n' "$*"; }
ok() { printf '[ OK ] %s\n' "$*"; }
warn() { printf '[WARN] %s\n' "$*" >&2; }
fail() { printf '\n[ERROR] %s\n' "$*" >&2; exit 1; }

usage() {
    cat <<'EOF'
SIGMA setup

Usage: ./setup.sh [--docker | --native] [options]

Modes:
  --docker       Build and start the local Docker Compose stack (recommended).
  --native       Use host PHP/Composer/Node and a local SQLite database.

Options:
  --seed-demo    Add synthetic demo data and development accounts.
  --no-seed      Skip demo data.
  --no-start     Prepare dependencies/database without starting app services.
  -h, --help     Show this help.

Requirements:
  Docker mode: Docker Engine/Desktop with the Docker Compose v2 plugin.
  Native mode: PHP 8.5+, Composer 2, Node.js 22+ and required PHP extensions.

This installer checks runtimes; it does not install Docker or system-wide runtimes.
It never runs migrate:fresh and never deletes Docker volumes.
Demo seeding creates accounts with known development passwords. Never use them
on an internet-facing deployment.
EOF
}

env_value() {
    file=$1
    key=$2
    awk -v key="$key" '
        index($0, key "=") == 1 {
            value = substr($0, length(key) + 2)
            gsub(/\r/, "", value)
            if (length(value) >= 2 && substr(value, 1, 1) == "\"" && substr(value, length(value), 1) == "\"") {
                value = substr(value, 2, length(value) - 2)
            }
            print value
            exit
        }
    ' "$file"
}

set_env() {
    file=$1
    key=$2
    value=$3
    tmp="$file.tmp.$$"
    awk -v key="$key" -v value="$value" '
        BEGIN { prefix = key "="; found = 0 }
        index($0, prefix) == 1 {
            if (!found) print prefix value
            found = 1
            next
        }
        { print }
        END { if (!found) print prefix value }
    ' "$file" > "$tmp"
    mv "$tmp" "$file"
}

seed_demo_if_requested() {
    environment=$1
    mode=$2

    [ "$environment" != "production" ] || {
        warn "Demo seeding is disabled for APP_ENV=production."
        return 1
    }

    case "$SEED_MODE" in
        yes) return 0 ;;
        no) return 1 ;;
    esac

    if [ "$FRESH_SETUP" -ne 1 ]; then
        info "Existing database/configuration found; demo data was not added."
        info "Use --seed-demo to request it explicitly. Some seeders are not fully idempotent."
        return 1
    fi

    if [ ! -t 0 ]; then
        info "Non-interactive setup: demo seeding skipped. Pass --seed-demo to include it."
        return 1
    fi

    printf '\nDemo seeders create synthetic data and these local accounts:\n'
    printf '  admin@example.com  / Password123!\n'
    printf '  tech@example.com   / Password123!\n'
    printf '  user@example.com   / Password123!\n'
    printf 'These credentials are public and must only be used locally.\n'
    if [ "$mode" = "docker" ]; then
        printf 'A new .env.docker does not prove that an older Docker volume is empty.\n'
        printf 'Only continue after checking that the database volume is disposable.\n'
        printf 'Add demo data now? [y/N] '
        IFS= read -r answer || answer=""
        case "$answer" in
            y|Y|yes|YES|Yes) return 0 ;;
            *) return 1 ;;
        esac
    else
        printf 'Only continue if this is a new or disposable local database.\n'
        printf 'Add demo data now? [Y/n] '
        IFS= read -r answer || answer=""
        case "$answer" in
            ""|y|Y|yes|YES|Yes) return 0 ;;
            *) return 1 ;;
        esac
    fi
}

check_native_requirements() {
    missing=""
    for tool in php composer node npm; do
        if ! command -v "$tool" >/dev/null 2>&1; then
            missing="$missing $tool"
        fi
    done
    [ -z "$missing" ] || fail "Missing commands:$missing. Install PHP 8.5+, Composer 2 and Node.js 22+ first."

    php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' ||
        fail "PHP 8.5+ is required; found $(php -r 'echo PHP_VERSION;')."
    node -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 22 ? 0 : 1)' ||
        fail "Node.js 22+ is required; found $(node --version)."

    composer_version=$(composer --version --no-ansi 2>&1) ||
        fail "Composer could not be executed."
    case "$composer_version" in
        *"Composer version 2."*) ;;
        *) fail "Composer 2 is required; found: $composer_version" ;;
    esac

    php -r '
        $required = ["bcmath", "ctype", "curl", "dom", "fileinfo", "filter", "hash", "intl", "mbstring", "openssl", "pcre", "PDO", "pdo_sqlite", "session", "tokenizer", "xml", "gd", "zip"];
        $loaded = array_map("strtolower", get_loaded_extensions());
        $missing = array_values(array_filter($required, static fn ($extension) => ! in_array(strtolower($extension), $loaded, true)));
        if ($missing !== []) {
            fwrite(STDERR, "Missing PHP extensions: ".implode(", ", $missing).PHP_EOL);
            exit(1);
        }
    ' || fail "Install the missing PHP extensions listed above and rerun setup."

    ok "PHP $(php -r 'echo PHP_VERSION;'), Composer 2 and Node.js $(node --version) detected."
}

setup_native() {
    info "Preparing native development environment."

    if [ ! -f .env ]; then
        cp .env.example .env
        set_env .env APP_NAME "SGM"
        set_env .env APP_ENV "local"
        set_env .env APP_DEBUG "true"
        set_env .env APP_URL "http://127.0.0.1:8000"
        set_env .env DB_CONNECTION "sqlite"
        set_env .env DB_DATABASE "database/database.sqlite"
        set_env .env SESSION_SECURE_COOKIE "false"
        set_env .env QUEUE_CONNECTION "database"
        set_env .env CACHE_STORE "database"
        ok "Created .env with a local SQLite configuration."
    else
        info "Existing .env found; preserving its settings."
    fi

    app_env=$(env_value .env APP_ENV)
    [ -n "$app_env" ] || app_env="local"
    [ "$app_env" != "production" ] || fail "Refusing to run local setup with APP_ENV=production."

    db_connection=$(env_value .env DB_CONNECTION)
    if [ -z "$db_connection" ]; then
        db_connection="sqlite"
        set_env .env DB_CONNECTION "$db_connection"
    fi
    [ "$db_connection" = "sqlite" ] ||
        fail "Native setup only migrates local SQLite. DB_CONNECTION is '$db_connection'; no external database has been touched. Use Docker mode or configure a separate local SQLite .env."

    db_path=$(env_value .env DB_DATABASE)
    [ -n "$db_path" ] || db_path="database/database.sqlite"
    [ "$db_path" != ":memory:" ] || fail "A persistent SQLite file is required; set DB_DATABASE=database/database.sqlite."
    set_env .env DB_DATABASE "$db_path"

    # Native mode is a single SQLite file; every module connection points at it.
    for module in core assets maintenance inventory platform infrastructure; do
        module_key=$(printf '%s' "$module" | tr '[:lower:]' '[:upper:]')
        set_env .env "DB_${module_key}_DATABASE" "$db_path"
    done

    db_dir=$(dirname "$db_path")
    mkdir -p "$db_dir"
    if [ ! -f "$db_path" ]; then
        : > "$db_path"
        FRESH_SETUP=1
    fi
    ok "SQLite database ready at $db_path."

    check_native_requirements

    info "Installing locked PHP dependencies."
    composer install --no-interaction --prefer-dist --no-progress

    info "Installing locked JavaScript dependencies and building Vite assets."
    npm ci --no-audit --no-fund
    npm run build

    app_key=$(env_value .env APP_KEY)
    if [ -z "$app_key" ]; then
        php artisan key:generate --force
    else
        ok "Existing APP_KEY preserved."
    fi

    info "Applying pending database migrations (no database reset)."
    php artisan migrate --force

    if seed_demo_if_requested "$app_env" "native"; then
        php artisan db:seed --force
        printf '\nDemo accounts: admin@example.com, tech@example.com, user@example.com\n'
        printf 'Initial password: Password123! — change it before exposing this app to a network.\n'
    else
        info "Demo data skipped."
    fi

    if [ ! -e public/storage ]; then
        php artisan storage:link || warn "Could not create public/storage symlink; check filesystem permissions."
    fi

    php artisan optimize:clear
    php artisan about --only=environment

    ok "Native setup completed."
    printf '\nApplication URL: http://127.0.0.1:8000\n'
    if [ "$NO_START" -eq 1 ]; then
        printf 'Start later with: composer dev\n'
    else
        info "Starting Laravel, queue, scheduler and Vite via composer dev."
        composer dev
    fi
}

prepare_docker_env() {
    command -v openssl >/dev/null 2>&1 || fail "OpenSSL is required to generate local Docker secrets."

    if [ ! -f .env.docker ]; then
        cp .env.example .env.docker
        FRESH_SETUP=1
        ok "Created .env.docker from .env.example."
    else
        info "Existing .env.docker found; preserving its secrets."
    fi

    current_env=$(env_value .env.docker APP_ENV)
    [ "$current_env" != "production" ] ||
        fail "Refusing to repurpose an existing APP_ENV=production Docker configuration."

    app_key=$(env_value .env.docker APP_KEY)
    [ -n "$app_key" ] || app_key="base64:$(openssl rand -base64 32 | tr -d '\r\n')"

    db_password=$(env_value .env.docker DB_PASSWORD)
    [ -n "$db_password" ] || db_password=$(openssl rand -hex 32)

    root_password=$(env_value .env.docker MYSQL_ROOT_PASSWORD)
    [ -n "$root_password" ] || root_password=$(openssl rand -hex 32)

    reverb_app_id=$(env_value .env.docker REVERB_APP_ID)
    [ -n "$reverb_app_id" ] || reverb_app_id=$(openssl rand -hex 8)

    reverb_app_key=$(env_value .env.docker REVERB_APP_KEY)
    [ -n "$reverb_app_key" ] || reverb_app_key=$(openssl rand -hex 16)

    reverb_app_secret=$(env_value .env.docker REVERB_APP_SECRET)
    [ -n "$reverb_app_secret" ] || reverb_app_secret=$(openssl rand -hex 16)

    reverb_public_port=$(env_value .env.docker REVERB_PUBLIC_PORT)
    [ -n "$reverb_public_port" ] || reverb_public_port="8080"

    app_port=$(env_value .env.docker APP_PORT)
    [ -n "$app_port" ] || app_port="8000"
    case "$app_port" in
        *[!0-9]*|"") fail "APP_PORT in .env.docker must be a numeric TCP port." ;;
    esac
    [ "$app_port" -ge 1 ] && [ "$app_port" -le 65535 ] ||
        fail "APP_PORT must be between 1 and 65535."

    db_name=$(env_value .env.docker DB_DATABASE)
    [ -n "$db_name" ] || db_name="sgm"
    [ "$db_name" != "laravel" ] || db_name="sgm"

    # An existing single database becomes the core database, so the default
    # connection never points at a database that no Compose service creates.
    core_db=$(env_value .env.docker DB_CORE_DATABASE)
    [ -n "$core_db" ] || core_db="$db_name"

    db_user=$(env_value .env.docker DB_USERNAME)
    [ -n "$db_user" ] && [ "$db_user" != "root" ] || db_user="sgm"

    set_env .env.docker APP_NAME "SGM"
    set_env .env.docker APP_ENV "local"
    set_env .env.docker APP_DEBUG "true"
    set_env .env.docker APP_URL "http://127.0.0.1:$app_port"
    set_env .env.docker APP_KEY "$app_key"
    set_env .env.docker APP_PORT "$app_port"
    set_env .env.docker DB_CONNECTION "mysql"
    set_env .env.docker DB_HOST "db-core"
    set_env .env.docker DB_PORT "3306"
    set_env .env.docker DB_DATABASE "$core_db"
    set_env .env.docker DB_USERNAME "$db_user"
    set_env .env.docker DB_PASSWORD "$db_password"
    set_env .env.docker MYSQL_ROOT_PASSWORD "$root_password"

    # One physical database per module, each served by its own Compose service.
    set_env .env.docker DB_CORE_DATABASE "$core_db"
    set_env .env.docker DB_CORE_HOST "db-core"
    for module in assets maintenance inventory platform infrastructure; do
        module_key=$(printf '%s' "$module" | tr '[:lower:]' '[:upper:]')
        module_db=$(env_value .env.docker "DB_${module_key}_DATABASE")
        [ -n "$module_db" ] || module_db="sgm_${module}"
        set_env .env.docker "DB_${module_key}_DATABASE" "$module_db"
        set_env .env.docker "DB_${module_key}_HOST" "db-${module}"
    done
    set_env .env.docker SESSION_DRIVER "redis"
    set_env .env.docker SESSION_SECURE_COOKIE "false"
    set_env .env.docker CACHE_STORE "redis"
    set_env .env.docker QUEUE_CONNECTION "redis"
    set_env .env.docker REDIS_CLIENT "phpredis"
    set_env .env.docker REDIS_HOST "redis"
    set_env .env.docker REDIS_PORT "6379"
    # Reverb: the server publishes to the internal service, the browser connects
    # to the public endpoint (localhost or the reverse proxy).
    set_env .env.docker BROADCAST_CONNECTION "reverb"
    set_env .env.docker REVERB_APP_ID "$reverb_app_id"
    set_env .env.docker REVERB_APP_KEY "$reverb_app_key"
    set_env .env.docker REVERB_APP_SECRET "$reverb_app_secret"
    set_env .env.docker REVERB_HOST "reverb"
    set_env .env.docker REVERB_PORT "8080"
    set_env .env.docker REVERB_SCHEME "http"
    set_env .env.docker REVERB_SERVER_HOST "0.0.0.0"
    set_env .env.docker REVERB_SERVER_PORT "8080"
    set_env .env.docker REVERB_PUBLIC_HOST "127.0.0.1"
    set_env .env.docker REVERB_PUBLIC_PORT "$reverb_public_port"
    set_env .env.docker REVERB_PUBLIC_SCHEME "http"
    set_env .env.docker MAIL_MAILER "log"
    set_env .env.docker LOG_CHANNEL "stderr"
    set_env .env.docker LOG_LEVEL "debug"

    # Compose needs the root password for MySQL initialisation, but PHP services do not.
    awk '!/^MYSQL_ROOT_PASSWORD=/' .env.docker > .env.docker.runtime
    chmod 600 .env.docker .env.docker.runtime
    ok "Generated/preserved APP_KEY and MySQL credentials; root password is excluded from app containers."
}

setup_docker() {
    command -v docker >/dev/null 2>&1 || fail "Docker CLI not found. Install Docker Desktop/Engine and Compose v2 first."
    docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 plugin is required."
    docker info >/dev/null 2>&1 || fail "Docker is installed but its daemon is not running."

    prepare_docker_env

    info "Validating Docker Compose configuration."
    docker compose --env-file .env.docker config --quiet

    info "Building the SIGMA image. The first build downloads the runtime images."
    docker compose --env-file .env.docker build

    info "Starting the six MySQL databases and Redis."
    docker compose --env-file .env.docker up -d \
        db-core db-assets db-maintenance db-inventory db-platform db-infrastructure redis

    info "Applying database migrations."
    docker compose --env-file .env.docker run --rm app php artisan migrate --force

    if seed_demo_if_requested "local" "docker"; then
        docker compose --env-file .env.docker run --rm app php artisan db:seed --force
        printf '\nDemo accounts: admin@example.com, tech@example.com, user@example.com\n'
        printf 'Initial password: Password123! — change it before exposing this app to a network.\n'
    else
        info "Demo data skipped."
    fi

    if [ "$NO_START" -eq 1 ]; then
        ok "Docker image and database are prepared; app containers were not started."
        printf 'Start later with: docker compose --env-file .env.docker up -d app queue schedule reverb\n'
        return
    fi

    info "Starting the application, queue worker and scheduler."
    docker compose --env-file .env.docker up -d app queue schedule reverb

    app_port=$(env_value .env.docker APP_PORT)
    if command -v curl >/dev/null 2>&1; then
        attempt=1
        while [ "$attempt" -le 30 ]; do
            if curl --fail --silent "http://127.0.0.1:$app_port/up" >/dev/null 2>&1; then
                ok "Application health endpoint returned HTTP 200."
                break
            fi
            if [ "$attempt" -eq 30 ]; then
                docker compose --env-file .env.docker logs --tail=80 app || true
                fail "Application did not become healthy. Inspect logs with docker compose --env-file .env.docker logs -f."
            fi
            sleep 2
            attempt=$((attempt + 1))
        done
    else
        warn "curl is not installed; skipped the host HTTP check. Docker still performs its container health check."
    fi

    docker compose --env-file .env.docker ps
    ok "Docker setup completed."
    printf '\nApplication URL: http://127.0.0.1:%s\n' "$app_port"
    printf 'Stop containers without deleting data: docker compose --env-file .env.docker down\n'
}

for argument in "$@"; do
    case "$argument" in
        --docker) MODE="docker" ;;
        --native) MODE="native" ;;
        --seed-demo) SEED_MODE="yes" ;;
        --no-seed) SEED_MODE="no" ;;
        --no-start) NO_START=1 ;;
        -h|--help) usage; exit 0 ;;
        *) fail "Unknown option: $argument. Use --help." ;;
    esac
done

if [ -z "$MODE" ]; then
    printf 'SIGMA setup\n\n'
    printf '  1) Docker (recommended)\n'
    printf '  2) Native (PHP/Composer/Node installed on this machine)\n'

    if command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        default_choice="1"
    else
        default_choice="2"
    fi

    printf 'Choose [1/2] (default %s): ' "$default_choice"
    if [ -t 0 ]; then
        IFS= read -r choice || choice=""
    else
        choice="$default_choice"
    fi
    [ -n "$choice" ] || choice="$default_choice"

    case "$choice" in
        1) MODE="docker" ;;
        2) MODE="native" ;;
        *) fail "Choose 1 for Docker or 2 for native setup." ;;
    esac
fi

case "$MODE" in
    docker) setup_docker ;;
    native) setup_native ;;
    *) fail "Invalid setup mode." ;;
esac
