@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0"

set "MODE="
set "NO_SEED=0"
set "DB_STATE="

:parse_args
if "%~1"=="" goto args_done
if /i "%~1"=="--docker" (
  set "MODE=docker"
  shift
  goto parse_args
)
if /i "%~1"=="--local" (
  set "MODE=local"
  shift
  goto parse_args
)
if /i "%~1"=="--no-seed" (
  set "NO_SEED=1"
  shift
  goto parse_args
)
if /i "%~1"=="--help" goto help
if /i "%~1"=="-h" goto help
echo [SGM] ERROR: Unknown option %~1. Use --help.
exit /b 1

:args_done
if not defined MODE (
  echo Choose setup mode:
  echo   1^) Docker - recommended; PHP and Node dependencies are installed inside the image.
  echo   2^) Local  - requires PHP 8.5+, Composer 2, and Node.js 22+.
  choice /C 12 /N /M "Selection [1/2]: "
  if errorlevel 2 (set "MODE=local") else set "MODE=docker"
)
if /i "%MODE%"=="docker" goto docker_setup
goto local_setup

:help
echo SGM setup
echo.
echo Usage: setup.bat [--docker ^| --local] [--no-seed] [--help]
echo.
echo   --docker   Build and start MySQL, Redis, Laravel, queue worker, and scheduler.
echo   --local    Install Composer/npm dependencies and configure local SQLite development.
echo   --no-seed  Do not load demo data into a new database.
echo   --help     Show this help.
echo.
echo Without --docker or --local, the script asks which setup mode to use.
exit /b 0

:docker_setup
echo.
echo [SGM] Checking Docker and Docker Compose...
where docker >nul 2>nul || (echo [SGM] ERROR: Docker was not found. Install Docker Desktop or Docker Engine + Compose v2.& exit /b 1)
docker info >nul 2>nul || (echo [SGM] ERROR: Docker daemon is not running. Start Docker and rerun setup.bat.& exit /b 1)
docker compose version >nul 2>nul || (echo [SGM] ERROR: Docker Compose v2 is required (docker compose).& exit /b 1)
if not exist .env.example (echo [SGM] ERROR: .env.example is missing. Run setup.bat from the SIGMA repository.& exit /b 1)

powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -Command ^
"$ErrorActionPreference='Stop'; ^
$path='.env.docker'; ^
$createdEnv = -not (Test-Path $path); if ($createdEnv) { Copy-Item '.env.example' $path }; ^
$script:lines = [System.Collections.Generic.List[string]]::new(); ^
foreach ($item in [IO.File]::ReadAllLines($path)) { $script:lines.Add($item) }; ^
function Get-Value([string]$name) { foreach ($line in $script:lines) { if ($line.StartsWith($name + '=')) { return $line.Substring($name.Length + 1) } }; return '' }; ^
function Set-Value([string]$name,[string]$value) { $found=$false; for ($i=0; $i -lt $script:lines.Count; $i++) { if ($script:lines[$i].StartsWith($name + '=')) { $script:lines[$i]=$name + '=' + $value; $found=$true; break } }; if (-not $found) { $script:lines.Add($name + '=' + $value) } }; ^
$rng=[Security.Cryptography.RandomNumberGenerator]::Create(); ^
if ([string]::IsNullOrWhiteSpace((Get-Value 'APP_KEY'))) { $bytes=[byte[]]::new(32); $rng.GetBytes($bytes); Set-Value 'APP_KEY' ('base64:' + [Convert]::ToBase64String($bytes)) }; ^
if ([string]::IsNullOrWhiteSpace((Get-Value 'DB_PASSWORD'))) { $bytes=[byte[]]::new(32); $rng.GetBytes($bytes); Set-Value 'DB_PASSWORD' ([BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant()) }; ^
if ($createdEnv) { ^
Set-Value 'APP_NAME' 'SGM'; Set-Value 'APP_ENV' 'local'; Set-Value 'APP_DEBUG' 'false'; Set-Value 'APP_URL' 'http://localhost:8000'; ^
Set-Value 'DB_CONNECTION' 'mysql'; Set-Value 'DB_HOST' 'db'; Set-Value 'DB_PORT' '3306'; Set-Value 'DB_DATABASE' 'sgm'; Set-Value 'DB_USERNAME' 'sgm'; ^
Set-Value 'CACHE_STORE' 'redis'; Set-Value 'QUEUE_CONNECTION' 'redis'; Set-Value 'SESSION_DRIVER' 'redis'; Set-Value 'SESSION_SECURE_COOKIE' 'false'; ^
Set-Value 'REDIS_HOST' 'redis'; Set-Value 'REDIS_CLIENT' 'phpredis'; Set-Value 'MAIL_MAILER' 'log'; ^
$script:lines.Add('# Managed by the SGM setup script'); ^
}; ^
if ((Get-Value 'DB_HOST') -ne 'db' -or (Get-Value 'REDIS_HOST') -ne 'redis' -or (Get-Value 'DB_CONNECTION') -ne 'mysql' -or (Get-Value 'APP_ENV') -eq 'production') { throw 'The existing .env.docker must use DB_HOST=db, REDIS_HOST=redis, DB_CONNECTION=mysql, and APP_ENV=local.' }; ^
[IO.File]::WriteAllLines((Join-Path (Get-Location) $path), $script:lines, ([System.Text.UTF8Encoding]::new($false))); ^
$dbPath='.env.docker.db'; ^
if (-not (Test-Path $dbPath)) { [IO.File]::WriteAllText($dbPath, '# MySQL container-only credentials; do not commit.' + [Environment]::NewLine, ([System.Text.UTF8Encoding]::new($false))) }; ^
$script:lines = [System.Collections.Generic.List[string]]::new(); foreach ($item in [IO.File]::ReadAllLines($dbPath)) { $script:lines.Add($item) }; ^
if ([string]::IsNullOrWhiteSpace((Get-Value 'DB_ROOT_PASSWORD'))) { $bytes=[byte[]]::new(32); $rng.GetBytes($bytes); Set-Value 'DB_ROOT_PASSWORD' ([BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant()) }; ^
if (-not $script:lines.Contains('# Managed by the SGM setup script')) { $script:lines.Add('# Managed by the SGM setup script') }; ^
[IO.File]::WriteAllLines((Join-Path (Get-Location) $dbPath), $script:lines, ([System.Text.UTF8Encoding]::new($false)))"
if errorlevel 1 (echo [SGM] ERROR: Could not create .env.docker or generate secrets.& exit /b 1)

if not exist .env.docker (echo [SGM] ERROR: .env.docker was not created.& exit /b 1)
if not exist .env.docker.db (echo [SGM] ERROR: .env.docker.db was not created.& exit /b 1)
echo.
echo [SGM] Validating Docker Compose configuration...
docker compose --env-file .env.docker --env-file .env.docker.db config --quiet || exit /b 1

echo.
echo [SGM] Building and starting the Docker stack...
docker compose --env-file .env.docker --env-file .env.docker.db up -d --build --force-recreate || exit /b 1

echo.
echo [SGM] Waiting for the application container...
for /L %%I in (1,1,120) do (
  docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan --version >nul 2>nul
  if not errorlevel 1 goto docker_ready
  timeout /t 2 /nobreak >nul
)
echo [SGM] ERROR: Application container did not become ready.
docker compose --env-file .env.docker --env-file .env.docker.db ps
docker compose --env-file .env.docker --env-file .env.docker.db logs --tail=80 db app
exit /b 1

:docker_ready
echo.
echo [SGM] Checking database state...
for /f "usebackq delims=" %%A in (`docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php -r "$app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $schema = Illuminate\Support\Facades\Schema::getFacadeRoot(); if ($schema->hasTable('migrations')) { echo 'migrated'; } else { echo count($schema->getTables()) === 0 ? 'fresh' : 'untracked'; }"`) do set "DB_STATE=%%A"
if not "%DB_STATE%"=="fresh" if not "%DB_STATE%"=="migrated" (echo [SGM] ERROR: Database is not an empty new database or a Laravel-migrated database. Refusing to modify it.& exit /b 1)

echo.
echo [SGM] Running pending migrations...
docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan migrate --force || exit /b 1

if "%DB_STATE%"=="fresh" (
  if "%NO_SEED%"=="0" (
    echo.
    echo [SGM] Populating the new database with development/demo data...
    docker compose --env-file .env.docker --env-file .env.docker.db exec -T app php artisan db:seed --force || exit /b 1
  ) else echo [SGM] --no-seed selected; demo data was not loaded.
) else echo [SGM] Existing database detected; demo seeders were skipped to prevent duplicate data.

echo.
echo [SGM] Docker setup complete.
echo [SGM] Application: http://localhost:8000
echo [SGM] Logs: docker compose --env-file .env.docker --env-file .env.docker.db logs -f app
echo [SGM] Stop: docker compose --env-file .env.docker --env-file .env.docker.db down
echo [SGM] Database and Redis data are stored in named Docker volumes.
if "%DB_STATE%"=="fresh" if "%NO_SEED%"=="0" (
  echo.
  echo [SGM] Demo accounts - change their passwords before exposing the app:
  echo       Administrator: admin@example.com / Password123!
  echo       Technician:    tech@example.com / Password123!
  echo       Operator:      user@example.com / Password123!
  echo       Synthetic demo users use the password: password
)
exit /b 0

:local_setup
echo.
echo [SGM] Checking local development prerequisites...
where php >nul 2>nul || (echo [SGM] ERROR: PHP 8.5+ was not found. Install PHP 8.5 and rerun setup.bat --local.& exit /b 1)
where composer >nul 2>nul || (echo [SGM] ERROR: Composer 2 was not found. Install Composer and rerun setup.bat --local.& exit /b 1)
where node >nul 2>nul || (echo [SGM] ERROR: Node.js 22+ was not found. Install Node.js 22 and rerun setup.bat --local.& exit /b 1)
where npm >nul 2>nul || (echo [SGM] ERROR: npm was not found. Install npm with Node.js 22 and rerun setup.bat --local.& exit /b 1)
if not exist .env.example (echo [SGM] ERROR: .env.example is missing. Run setup.bat from the SIGMA repository.& exit /b 1)
php -r "exit(PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 90000 ? 0 : 1);" || (echo [SGM] ERROR: This project requires PHP 8.5 or newer (composer.json requires ^8.5).& exit /b 1)
composer --version | findstr /r /c:"Composer version 2\." >nul || (echo [SGM] ERROR: Composer 2 is required.& exit /b 1)
node -e "process.exit(Number(process.versions.node.split('.')[0]) >= 22 ? 0 : 1);" || (echo [SGM] ERROR: Node.js 22 or newer is required.& exit /b 1)

set "MISSING="
for %%E in (bcmath ctype curl dom fileinfo filter gd hash intl mbstring openssl pcre pdo pdo_sqlite session tokenizer xml zip) do call :check_extension %%E
if defined MISSING (echo [SGM] ERROR: Missing PHP extensions were listed above. Install them and rerun setup.bat --local.& exit /b 1)

if not exist .env (
  powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -Command ^
  "$ErrorActionPreference='Stop'; Copy-Item '.env.example' '.env'; $script:lines=[System.Collections.Generic.List[string]]::new(); foreach ($item in [IO.File]::ReadAllLines('.env')) { $script:lines.Add($item) }; function Set-Value([string]$name,[string]$value) { $found=$false; for ($i=0; $i -lt $script:lines.Count; $i++) { if ($script:lines[$i].StartsWith($name + '=')) { $script:lines[$i]=$name + '=' + $value; $found=$true; break } }; if (-not $found) { $script:lines.Add($name + '=' + $value) } }; Set-Value 'APP_NAME' 'SGM'; Set-Value 'APP_ENV' 'local'; Set-Value 'APP_DEBUG' 'true'; Set-Value 'APP_URL' 'http://127.0.0.1:8000'; Set-Value 'DB_CONNECTION' 'sqlite'; Set-Value 'DB_DATABASE' 'database/database.sqlite'; Set-Value 'SESSION_DRIVER' 'database'; Set-Value 'CACHE_STORE' 'database'; Set-Value 'QUEUE_CONNECTION' 'database'; Set-Value 'SESSION_SECURE_COOKIE' 'false'; Set-Value 'MAIL_MAILER' 'log'; [IO.File]::WriteAllLines((Join-Path (Get-Location) '.env'), $script:lines, ([System.Text.UTF8Encoding]::new($false)))"
  if errorlevel 1 (echo [SGM] ERROR: Could not create the local .env file.& exit /b 1)
  echo [SGM] Created .env with a local SQLite development configuration.
) else (
  powershell -NoLogo -NoProfile -Command "$lines=[IO.File]::ReadAllLines('.env'); $line=$null; foreach ($item in $lines) { if ($item.StartsWith('APP_ENV=')) { $line=$item; break } }; if ($line -and $line.Substring(8).Trim([char]34) -eq 'production') { exit 1 } else { exit 0 }"
  if errorlevel 1 (echo [SGM] ERROR: Refusing local setup with APP_ENV=production. Use a dedicated development .env.& exit /b 1)
  echo [SGM] Existing .env found; its database and application settings will be preserved.
)

powershell -NoLogo -NoProfile -Command "$lines=[IO.File]::ReadAllLines('.env'); function Get-Value([string]$name) { foreach ($item in $lines) { if ($item.StartsWith($name + '=')) { return $item.Substring($name.Length + 1).Trim([char]34) } }; return '' }; $driver=Get-Value 'DB_CONNECTION'; $hostValue=Get-Value 'DB_HOST'; $url=Get-Value 'DB_URL'; $database=Get-Value 'DB_DATABASE'; if ($url) { exit 2 }; if ($driver -match '^(mysql|mariadb|pgsql|sqlsrv)$' -and $hostValue -notin @('localhost','127.0.0.1','::1')) { exit 3 }; if ($driver -eq 'sqlite' -and $database -eq ':memory:') { exit 4 }; exit 0"
if errorlevel 1 (echo [SGM] ERROR: Native setup only migrates a local database. Remove DB_URL, use a loopback DB_HOST, and use a persistent SQLite file.& exit /b 1)

if not exist vendor\autoload.php (
  echo.
  echo [SGM] Installing Composer dependencies...
) else echo [SGM] Checking/installing Composer dependencies...
composer install --no-interaction --prefer-dist || exit /b 1

echo.
echo [SGM] Installing npm dependencies...
npm ci || exit /b 1

powershell -NoLogo -NoProfile -Command "$lines=[IO.File]::ReadAllLines('.env'); $line=$null; foreach ($item in $lines) { if ($item.StartsWith('APP_KEY=')) { $line=$item; break } }; if (-not $line -or [string]::IsNullOrWhiteSpace($line.Substring(8).Trim([char]34))) { exit 1 } else { exit 0 }"
if errorlevel 1 (
  echo [SGM] Generating Laravel APP_KEY...
  php artisan key:generate || exit /b 1
)

powershell -NoLogo -NoProfile -Command "$lines=[IO.File]::ReadAllLines('.env'); $c=$null; $d=$null; foreach ($item in $lines) { if ($item.StartsWith('DB_CONNECTION=')) { $c=$item }; if ($item.StartsWith('DB_DATABASE=')) { $d=$item } }; if ($c -and $c.Substring(14).Trim([char]34) -eq 'sqlite') { $db=if ($d) { $d.Substring(12).Trim([char]34) } else { 'database/database.sqlite' }; if ($db -ne ':memory:') { $full=[IO.Path]::GetFullPath($db); $dir=[IO.Path]::GetDirectoryName($full); if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Force $dir | Out-Null }; if (-not (Test-Path $full)) { New-Item -ItemType File -Force $full | Out-Null } } }"
if errorlevel 1 (echo [SGM] ERROR: Could not prepare the configured SQLite database path.& exit /b 1)

echo.
echo [SGM] Clearing stale framework caches...
php artisan config:clear || exit /b 1
php artisan route:clear || exit /b 1
php artisan view:clear || exit /b 1
php artisan event:clear || exit /b 1

echo.
echo [SGM] Checking database state...
for /f "usebackq delims=" %%A in (`php -r "$app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $schema = Illuminate\Support\Facades\Schema::getFacadeRoot(); if ($schema->hasTable('migrations')) { echo 'migrated'; } else { echo count($schema->getTables()) === 0 ? 'fresh' : 'untracked'; }"`) do set "DB_STATE=%%A"
if not "%DB_STATE%"=="fresh" if not "%DB_STATE%"=="migrated" (echo [SGM] ERROR: Database is not an empty new database or a Laravel-migrated database. Refusing to modify it.& exit /b 1)

echo.
echo [SGM] Running pending database migrations...
php artisan migrate --force || exit /b 1

if "%DB_STATE%"=="fresh" (
  if "%NO_SEED%"=="0" (
    echo.
    echo [SGM] Populating the new database with development/demo data...
    php artisan db:seed --force || exit /b 1
  ) else (
    echo [SGM] --no-seed selected; migrations were applied but demo data was not loaded.
  )
) else (
  echo [SGM] Existing database detected; demo seeders were skipped to prevent duplicate data.
)

if not exist public\storage php artisan storage:link

echo.
echo [SGM] Building frontend assets...
npm run build || exit /b 1

echo.
echo [SGM] Local setup complete.
echo [SGM] Start the app, queue worker, scheduler, and Vite with: composer run dev
echo [SGM] Open: http://localhost:8000
if "%DB_STATE%"=="fresh" if "%NO_SEED%"=="0" (
  echo.
  echo [SGM] Demo accounts - change their passwords before exposing the app:
  echo       Administrator: admin@example.com / Password123!
  echo       Technician:    tech@example.com / Password123!
  echo       Operator:      user@example.com / Password123!
  echo       Synthetic demo users use the password: password
)
exit /b 0

:check_extension
php -r "exit(extension_loaded('%~1') ? 0 : 1);" >nul 2>nul
if errorlevel 1 (echo [SGM] Missing PHP extension: %~1& set "MISSING=1")
exit /b 0
