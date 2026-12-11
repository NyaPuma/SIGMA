@echo off
setlocal EnableExtensions
cd /d "%~dp0" || exit /b 1

set "MODE="
set "SEED_MODE=ask"
set "NO_START=0"
set "FRESH_SETUP=0"
set "RESULT="
set "APP_PORT=8000"

:parseArgs
if "%~1"=="" goto argsDone
if /I "%~1"=="--docker" set "MODE=docker"
if /I "%~1"=="--native" set "MODE=native"
if /I "%~1"=="--seed-demo" set "SEED_MODE=yes"
if /I "%~1"=="--no-seed" set "SEED_MODE=no"
if /I "%~1"=="--no-start" set "NO_START=1"
if /I "%~1"=="--help" goto help
if /I "%~1"=="-h" goto help
if /I not "%~1"=="--docker" if /I not "%~1"=="--native" if /I not "%~1"=="--seed-demo" if /I not "%~1"=="--no-seed" if /I not "%~1"=="--no-start" if /I not "%~1"=="--help" if /I not "%~1"=="-h" (
    echo [ERROR] Unknown option: %~1
    exit /b 1
)
shift
goto parseArgs

:argsDone
if defined MODE goto modeSelected
echo.
echo SIGMA setup
echo.
echo   1^) Docker ^(recommended^)
echo   2^) Native ^(PHP 8.5+, Composer 2 and Node.js 22+ required^)
where docker >nul 2>nul
if errorlevel 1 goto defaultNative
docker info >nul 2>nul
if errorlevel 1 goto defaultNative
docker compose version >nul 2>nul
if errorlevel 1 goto defaultNative
set "CHOICE=1"
goto askMode
:defaultNative
set "CHOICE=2"
:askMode
set /p "CHOICE=Choose [1/2] (default %CHOICE%): "
if "%CHOICE%"=="1" set "MODE=docker"
if "%CHOICE%"=="2" set "MODE=native"
if not defined MODE (
    echo [ERROR] Choose 1 for Docker or 2 for native setup.
    exit /b 1
)

:modeSelected
if /I "%MODE%"=="docker" goto dockerSetup
if /I "%MODE%"=="native" goto nativeSetup
echo [ERROR] Invalid setup mode.
exit /b 1

:help
echo SIGMA setup
echo.
echo Usage: setup.bat [--docker ^| --native] [options]
echo.
echo   --docker       Build and start the local Docker Compose stack (recommended).
echo   --native       Use host PHP/Composer/Node and local SQLite.
echo   --seed-demo    Add synthetic demo data and development accounts.
echo   --no-seed      Skip demo data.
echo   --no-start     Prepare dependencies/database without starting app services.
echo   -h, --help     Show this help.
echo.
echo Requirements:
echo   Docker mode: Docker Desktop/Engine with Docker Compose v2.
echo   Native mode: PHP 8.5+, Composer 2, Node.js 22+ and required PHP extensions.
echo   This script checks system runtimes; it does not install Docker or system-wide runtimes.
echo.
echo Safety:
echo   Demo seeding creates accounts with known development passwords.
echo   The installer never runs migrate:fresh or deletes Docker volumes.
exit /b 0

:nativeSetup
echo.
echo [INFO] Preparing native development environment.

where php >nul 2>nul || goto missingNative
where composer >nul 2>nul || goto missingNative
where node >nul 2>nul || goto missingNative
where npm >nul 2>nul || goto missingNative

php -r "exit(PHP_VERSION_ID >= 80500 ? 0 : 1);"
if errorlevel 1 (
    for /f "delims=" %%V in ('php -r "echo PHP_VERSION;"') do echo [ERROR] PHP 8.5 or newer is required. Detected: %%V
    exit /b 1
)
node -e "process.exit(Number(process.versions.node.split('.')[0]) >= 22 ? 0 : 1)"
if errorlevel 1 (
    echo [ERROR] Node.js 22 or newer is required. Detected:
    node --version
    exit /b 1
)
composer --version --no-ansi | findstr /C:"Composer version 2." >nul
if errorlevel 1 (
    echo [ERROR] Composer 2 is required.
    exit /b 1
)

php -r "$required = ['bcmath','ctype','curl','dom','fileinfo','filter','hash','intl','mbstring','openssl','pcre','PDO','pdo_sqlite','session','tokenizer','xml','gd','zip']; $loaded = array_map('strtolower', get_loaded_extensions()); $missing = array_values(array_filter($required, static fn($e) => !in_array(strtolower($e), $loaded, true))); if ($missing) { fwrite(STDERR, 'Missing PHP extensions: '.implode(', ', $missing).PHP_EOL); exit(1); }"
if errorlevel 1 (
    echo [ERROR] Install the missing PHP extensions listed above and rerun setup.
    exit /b 1
)
echo [ OK ] PHP, Composer, Node.js and required PHP extensions detected.

if exist ".env" goto nativeEnvReady
copy ".env.example" ".env" >nul || exit /b 1
call :setEnv ".env" "APP_NAME" "SGM"
call :setEnv ".env" "APP_ENV" "local"
call :setEnv ".env" "APP_DEBUG" "true"
call :setEnv ".env" "APP_URL" "http://127.0.0.1:8000"
call :setEnv ".env" "DB_CONNECTION" "sqlite"
call :setEnv ".env" "DB_DATABASE" "database/database.sqlite"
call :setEnv ".env" "SESSION_SECURE_COOKIE" "false"
call :setEnv ".env" "QUEUE_CONNECTION" "database"
call :setEnv ".env" "CACHE_STORE" "database"
echo [ OK ] Created .env with a local SQLite configuration.

:nativeEnvReady
call :readEnv ".env" "APP_ENV"
set "APP_ENV_VALUE=%RESULT%"
if not defined APP_ENV_VALUE set "APP_ENV_VALUE=local"
if /I "%APP_ENV_VALUE%"=="production" (
    echo [ERROR] Refusing to run local setup with APP_ENV=production.
    exit /b 1
)
call :readEnv ".env" "DB_CONNECTION"
set "DB_CONNECTION_VALUE=%RESULT%"
if not defined DB_CONNECTION_VALUE (
    set "DB_CONNECTION_VALUE=sqlite"
    call :setEnv ".env" "DB_CONNECTION" "sqlite"
)
if /I not "%DB_CONNECTION_VALUE%"=="sqlite" (
    echo [ERROR] Native setup only migrates local SQLite. DB_CONNECTION=%DB_CONNECTION_VALUE%.
    echo         No external database has been touched. Use Docker mode or a separate local SQLite .env.
    exit /b 1
)
call :readEnv ".env" "DB_DATABASE"
set "DB_PATH=%RESULT%"
if not defined DB_PATH set "DB_PATH=database/database.sqlite"
if "%DB_PATH%"==":memory:" (
    echo [ERROR] A persistent SQLite file is required. Set DB_DATABASE=database/database.sqlite.
    exit /b 1
)
call :setEnv ".env" "DB_DATABASE" "%DB_PATH%"
for %%M in (CORE ASSETS MAINTENANCE INVENTORY PLATFORM INFRASTRUCTURE) do call :setEnv ".env" "DB_%%M_DATABASE" "%DB_PATH%"
for %%D in ("%DB_PATH%") do if not exist "%%~dpD" mkdir "%%~dpD"
if not exist "%DB_PATH%" (
    type nul > "%DB_PATH%"
    set "FRESH_SETUP=1"
)
echo [ OK ] SQLite database ready at %DB_PATH%.

echo.
echo [INFO] Installing locked PHP dependencies.
composer install --no-interaction --prefer-dist --no-progress
if errorlevel 1 exit /b 1

echo.
echo [INFO] Installing locked JavaScript dependencies and building Vite assets.
npm ci --no-audit --no-fund
if errorlevel 1 exit /b 1
npm run build
if errorlevel 1 exit /b 1

call :readEnv ".env" "APP_KEY"
if not defined RESULT (
    php artisan key:generate --force
    if errorlevel 1 exit /b 1
) else (
    echo [ OK ] Existing APP_KEY preserved.
)

echo.
echo [INFO] Applying pending migrations (no database reset).
php artisan migrate --force
if errorlevel 1 exit /b 1

call :shouldSeed "%APP_ENV_VALUE%" "native"
if "%DO_SEED%"=="1" (
    php artisan db:seed --force
    if errorlevel 1 exit /b 1
    echo Demo accounts: admin@example.com, tech@example.com, user@example.com
    echo Initial password: Password123! -- change it before exposing this app to a network.
) else (
    echo [INFO] Demo data skipped.
)

if not exist "public\storage" (
    php artisan storage:link
    if errorlevel 1 echo [WARN] Could not create public\storage symlink. Check Windows Developer Mode or permissions.
)
php artisan optimize:clear
if errorlevel 1 exit /b 1
php artisan about --only=environment
if errorlevel 1 exit /b 1

echo.
echo [ OK ] Native setup completed.
echo Application URL: http://127.0.0.1:8000
if "%NO_START%"=="1" (
    echo Start later with: composer dev
    exit /b 0
)
echo [INFO] Starting Laravel, queue, scheduler and Vite via composer dev.
composer dev
exit /b %errorlevel%

:missingNative
echo [ERROR] Native mode requires PHP 8.5+, Composer 2, Node.js 22+ and the required PHP extensions.
echo PHP and Composer: https://laravel.com/docs/13.x/installation
echo Node.js 22: https://nodejs.org/en/download/
exit /b 1

:dockerSetup
where docker >nul 2>nul || (
    echo [ERROR] Docker CLI not found. Install Docker Desktop/Engine and Compose v2 first.
    exit /b 1
)
docker compose version >nul 2>nul || (
    echo [ERROR] Docker Compose v2 is required.
    exit /b 1
)
docker info >nul 2>nul || (
    echo [ERROR] Docker is installed but its daemon is not running. Start Docker and rerun setup.
    exit /b 1
)

if exist ".env.docker" goto dockerEnvReady
copy ".env.example" ".env.docker" >nul || exit /b 1
set "FRESH_SETUP=1"
echo [ OK ] Created .env.docker from .env.example.

:dockerEnvReady
powershell -NoProfile -ExecutionPolicy Bypass -Command "$p='.env.docker'; $lines=[IO.File]::ReadAllLines($p); $v=@{}; foreach($line in $lines){ if($line -match '^([A-Za-z0-9_]+)=(.*)$'){ $v[$Matches[1]]=$Matches[2].Trim().Trim([char]34) } }; if($v['APP_ENV'] -eq 'production'){ throw 'Refusing to overwrite an APP_ENV=production configuration.' }; function Secret($kind){ $b=New-Object byte[] 32; $r=[Security.Cryptography.RandomNumberGenerator]::Create(); $r.GetBytes($b); if($kind -eq 'base64'){ return 'base64:' + [Convert]::ToBase64String($b) }; return ([BitConverter]::ToString($b)).Replace('-','').ToLowerInvariant() }; $port=$v['APP_PORT']; if(-not $port){$port='8000'}; if($port -notmatch '^[0-9]+$' -or [int]$port -lt 1 -or [int]$port -gt 65535){ throw 'APP_PORT must be a number from 1 to 65535.' }; $name=$v['DB_DATABASE']; if(-not $name -or $name -eq 'laravel'){$name='sgm'}; $modules=@{}; foreach($module in 'core','assets','maintenance','inventory','platform','infrastructure'){ $key='DB_' + $module.ToUpper() + '_DATABASE'; $value=$v[$key]; if(-not $value){ if($module -eq 'core'){$value=$name}else{$value='sgm_' + $module} }; $modules[$module]=$value }; $name=$modules['core']; $user=$v['DB_USERNAME']; if(-not $user -or $user -eq 'root'){$user='sgm'}; $reverbId=$(if($v['REVERB_APP_ID']){$v['REVERB_APP_ID']}else{Secret 'hex'}); $reverbKey=$(if($v['REVERB_APP_KEY']){$v['REVERB_APP_KEY']}else{Secret 'hex'}); $reverbSecret=$(if($v['REVERB_APP_SECRET']){$v['REVERB_APP_SECRET']}else{Secret 'hex'}); $s=@{APP_NAME='SGM';APP_ENV='local';APP_DEBUG='true';APP_URL=('http://127.0.0.1:' + $port);APP_PORT=$port;APP_KEY=$(if($v['APP_KEY']){$v['APP_KEY']}else{Secret 'base64'});DB_CONNECTION='mysql';DB_HOST='db-core';DB_PORT='3306';DB_DATABASE=$name;DB_USERNAME=$user;DB_PASSWORD=$(if($v['DB_PASSWORD']){$v['DB_PASSWORD']}else{Secret 'hex'});MYSQL_ROOT_PASSWORD=$(if($v['MYSQL_ROOT_PASSWORD']){$v['MYSQL_ROOT_PASSWORD']}else{Secret 'hex'});SESSION_DRIVER='redis';SESSION_SECURE_COOKIE='false';CACHE_STORE='redis';QUEUE_CONNECTION='redis';REDIS_CLIENT='phpredis';REDIS_HOST='redis';REDIS_PORT='6379';MAIL_MAILER='log';LOG_CHANNEL='stderr';LOG_LEVEL='debug';BROADCAST_CONNECTION='reverb';REVERB_APP_ID=$reverbId;REVERB_APP_KEY=$reverbKey;REVERB_APP_SECRET=$reverbSecret;REVERB_HOST='reverb';REVERB_PORT='8080';REVERB_SCHEME='http';REVERB_SERVER_HOST='0.0.0.0';REVERB_SERVER_PORT='8080';REVERB_PUBLIC_HOST='127.0.0.1';REVERB_PUBLIC_PORT='8080';REVERB_PUBLIC_SCHEME='http'}; foreach($module in $modules.Keys){ $s['DB_' + $module.ToUpper() + '_DATABASE']=$modules[$module]; $s['DB_' + $module.ToUpper() + '_HOST']='db-' + $module }; $out=New-Object 'System.Collections.Generic.List[string]'; $seen=@{}; foreach($line in $lines){ if($line -match '^([A-Za-z0-9_]+)='){ $k=$Matches[1]; if($s.ContainsKey($k)){ if(-not $seen.ContainsKey($k)){ $out.Add($k + '=' + $s[$k]); $seen[$k]=$true } } else { $out.Add($line) } } else { $out.Add($line) } }; foreach($k in $s.Keys){ if(-not $seen.ContainsKey($k)){ $out.Add($k + '=' + $s[$k]) } }; [IO.File]::WriteAllLines($p,$out.ToArray(),[System.Text.UTF8Encoding]::new($false)); $runtime=$out | Where-Object { $_ -notmatch '^MYSQL_ROOT_PASSWORD=' }; [IO.File]::WriteAllLines('.env.docker.runtime',[string[]]$runtime,[System.Text.UTF8Encoding]::new($false))"
if errorlevel 1 (
    echo [ERROR] Could not prepare Docker environment or generate local secrets.
    exit /b 1
)
call :readEnv ".env.docker" "APP_ENV"
if /I "%RESULT%"=="production" (
    echo [ERROR] This installer only prepares a local Docker environment.
    exit /b 1
)
call :readEnv ".env.docker" "APP_PORT"
set "APP_PORT=%RESULT%"
echo [ OK ] Generated/preserved APP_KEY and MySQL credentials. Root password is excluded from app containers.

echo.
echo [INFO] Validating Docker Compose configuration.
docker compose --env-file .env.docker config --quiet
if errorlevel 1 exit /b 1

echo.
echo [INFO] Building the SIGMA image. The first build downloads the runtime images.
docker compose --env-file .env.docker build
if errorlevel 1 exit /b 1

echo.
echo [INFO] Starting MySQL and Redis.
docker compose --env-file .env.docker up -d db-core db-assets db-maintenance db-inventory db-platform db-infrastructure redis
if errorlevel 1 exit /b 1

echo.
echo [INFO] Applying database migrations.
docker compose --env-file .env.docker run --rm app php artisan migrate --force
if errorlevel 1 exit /b 1

call :shouldSeed "local" "docker"
if "%DO_SEED%"=="1" (
    docker compose --env-file .env.docker run --rm app php artisan db:seed --force
    if errorlevel 1 exit /b 1
    echo Demo accounts: admin@example.com, tech@example.com, user@example.com
    echo Initial password: Password123! -- change it before exposing this app to a network.
) else (
    echo [INFO] Demo data skipped.
)

if "%NO_START%"=="1" (
    echo [ OK ] Docker image and database are prepared; app containers were not started.
    echo Start later with: docker compose --env-file .env.docker up -d app queue schedule reverb
    exit /b 0
)

echo.
echo [INFO] Starting the application, queue worker and scheduler.
docker compose --env-file .env.docker up -d app queue schedule reverb
if errorlevel 1 exit /b 1

set /a ATTEMPT=1
:dockerHealth
powershell -NoProfile -Command "try { $r=Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:%APP_PORT%/up' -TimeoutSec 5; if ($r.StatusCode -eq 200) { exit 0 }; exit 1 } catch { exit 1 }"
if not errorlevel 1 goto dockerHealthy
if %ATTEMPT% GEQ 30 goto dockerHealthFailed
timeout /t 2 /nobreak >nul
set /a ATTEMPT+=1
goto dockerHealth

:dockerHealthFailed
docker compose --env-file .env.docker logs --tail=80 app
echo [ERROR] Application did not become healthy. Inspect logs with:
echo docker compose --env-file .env.docker logs -f
exit /b 1

:dockerHealthy
docker compose --env-file .env.docker ps
echo.
echo [ OK ] Docker setup completed.
echo Application URL: http://127.0.0.1:%APP_PORT%
echo Stop containers without deleting data:
echo docker compose --env-file .env.docker down
exit /b 0

:shouldSeed
set "DO_SEED=0"
if "%SEED_MODE%"=="no" exit /b 0
if /I "%~1"=="production" exit /b 0
if "%SEED_MODE%"=="yes" (
    set "DO_SEED=1"
    exit /b 0
)
if not "%FRESH_SETUP%"=="1" (
    echo [INFO] Existing database/configuration found. Demo data was not added automatically.
    echo        Use --seed-demo to request it explicitly; some seeders are not fully idempotent.
    exit /b 0
)
echo.
echo Demo seeders create synthetic records and these local accounts:
echo   admin@example.com  / Password123!
echo   tech@example.com   / Password123!
echo   user@example.com   / Password123!
echo These public credentials must only be used locally.
if /I "%~2"=="docker" (
    call :seedDockerPrompt
) else (
    call :seedNativePrompt
)
if /I "%SEED_ANSWER%"=="y" set "DO_SEED=1"
if /I "%SEED_ANSWER%"=="yes" set "DO_SEED=1"
exit /b 0

:seedDockerPrompt
echo A new .env.docker does not prove that an older Docker volume is empty.
echo Only continue after checking that the database volume is disposable.
set "SEED_ANSWER="
set /p "SEED_ANSWER=Add demo data now? [y/N]: "
if not defined SEED_ANSWER set "SEED_ANSWER=n"
exit /b 0

:seedNativePrompt
echo Only continue if this is a new or disposable local database.
set "SEED_ANSWER="
set /p "SEED_ANSWER=Add demo data now? [Y/n]: "
if not defined SEED_ANSWER set "SEED_ANSWER=y"
exit /b 0

:readEnv
set "TARGET_FILE=%~1"
set "TARGET_KEY=%~2"
set "RESULT="
set "READ_TMP=%TEMP%\sigma-env-%RANDOM%.tmp"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$p='%TARGET_FILE%'; $k='%TARGET_KEY%'; $tmp='%READ_TMP%'; $line=[IO.File]::ReadAllLines($p) | Where-Object { $_ -match ('^'+[regex]::Escape($k)+'=') } | Select-Object -First 1; $v=''; if ($null -ne $line) { $v=$line.Substring($k.Length+1).Trim().Trim([char]34) }; [IO.File]::WriteAllText($tmp,$v,[System.Text.UTF8Encoding]::new($false))"
if errorlevel 1 exit /b 1
if exist "%READ_TMP%" set /p "RESULT="<"%READ_TMP%"
del "%READ_TMP%" >nul 2>nul
exit /b 0

:setEnv
set "TARGET_FILE=%~1"
set "TARGET_KEY=%~2"
set "TARGET_VALUE=%~3"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$p='%TARGET_FILE%'; $k='%TARGET_KEY%'; $v='%TARGET_VALUE%'; $lines=[IO.File]::ReadAllLines($p); $updated=New-Object 'System.Collections.Generic.List[string]'; $found=$false; foreach($line in $lines){ if($line -match ('^'+[regex]::Escape($k)+'=')){ if(-not $found){$updated.Add($k+'='+$v);$found=$true} } else {$updated.Add($line)} }; if(-not $found){$updated.Add($k+'='+$v)}; [IO.File]::WriteAllLines($p,$updated.ToArray(),[System.Text.UTF8Encoding]::new($false))"
if errorlevel 1 exit /b 1
exit /b 0
