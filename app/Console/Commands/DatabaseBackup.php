<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

class DatabaseBackup extends Command
{
    /**
     * The module connections backed up when no connection is selected.
     *
     * @var list<string>
     */
    private const MODULES = ['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'];

    protected $aliases = ['backup:run'];

    protected $signature = 'db:backup
                    {--connection= : The database connection to use}
                    {--path= : Custom path for the backups}
                    {--no-compress : Skip gzip compression}
                    {--offsite : Upload database and storage artifacts to the configured off-site disk}
                    {--clean : Remove backups older than the retention period}';

    protected $description = 'Creates a database backup using native tools (mysqldump/pg_dump/sqlite3)';

    public function handle(): int
    {
        $connections = $this->connections();

        $rawBackupDir = $this->option('path') ?? config('backup.database.destination.path', null);
        $backupDir = is_string($rawBackupDir) ? $rawBackupDir : storage_path('app/backups');
        File::makeDirectory($backupDir, 0755, true, true);

        $timestamp = now()->format('Y-m-d_His');
        $artifacts = [];
        $filepath = null;
        $activeConnection = null;

        try {
            foreach ($connections as $connection) {
                $activeConnection = $connection;

                if ($this->connectionConfig($connection) === null) {
                    throw new RuntimeException("The connection '{$connection}' was not found in config/database.php");
                }

                $filepath = rtrim($backupDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR."backup_{$timestamp}_{$connection}.sql";
                $artifacts[] = $this->backupConnection($connection, $filepath);
                $filepath = null;
                $activeConnection = null;
            }

            if ((bool) config('backup.storage.enabled', true)) {
                $storageArchive = $this->createStorageArchive($backupDir, $timestamp);
                $artifacts[] = $storageArchive;
                $this->info("Application storage archive created successfully: {$storageArchive}");
            }

            if ((bool) config('backup.offsite.enabled', false) || $this->option('offsite')) {
                foreach ($artifacts as $artifact) {
                    $this->uploadOffsite($artifact);
                }
            }

            if ($this->option('clean')) {
                $this->cleanOldBackups($backupDir);
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Failed to create the backup: {$e->getMessage()}");
            Log::error('Application backup failed', [
                'metric' => 'backup.failure',
                // The connection being backed up when it failed, or null for
                // failures that are not tied to one (storage archive, upload).
                'connection' => $activeConnection,
                'exception' => $e->getMessage(),
            ]);

            try {
                \Sentry\captureException($e);
            } catch (Throwable) {
                // Backup failure reporting must never hide the original failure.
            }

            // Remove the incomplete file and the artifacts of this run if it failed
            $incomplete = $filepath !== null ? [$filepath, $filepath.'.gz'] : [];
            foreach (array_unique([...$artifacts, ...$incomplete]) as $artifact) {
                if (File::exists($artifact)) {
                    File::delete($artifact);
                }
            }

            return self::FAILURE;
        }
    }

    /**
     * The connections to back up: an explicit selection, or every module.
     *
     * @return list<string>
     */
    private function connections(): array
    {
        $selected = $this->option('connection') ?? config('backup.database.connection');

        if (is_scalar($selected) && (string) $selected !== '') {
            return [(string) $selected];
        }

        return self::MODULES;
    }

    /**
     * The connection's configuration, or null when the connection is not defined.
     *
     * @return array<string, mixed>|null
     */
    private function connectionConfig(string $connection): ?array
    {
        $config = config("database.connections.{$connection}");

        if (! is_array($config)) {
            return null;
        }

        $typed = [];
        foreach ($config as $key => $value) {
            if (is_string($key)) {
                $typed[$key] = $value;
            }
        }

        return $typed;
    }

    private function backupConnection(string $connection, string $filepath): string
    {
        $config = $this->connectionConfig($connection);

        if ($config === null) {
            throw new RuntimeException("The connection '{$connection}' was not found in config/database.php");
        }

        $this->info("Starting backup of connection: {$connection}");
        $driverRaw = $config['driver'] ?? null;
        $driver = is_string($driverRaw) ? $driverRaw : '';
        $this->info("Driver: {$driver}");

        match ($driver) {
            'mysql' => $this->backupMysql($config, $filepath),
            'pgsql' => $this->backupPostgres($config, $filepath),
            'sqlite' => $this->backupSqlite($config, $filepath),
            default => throw new RuntimeException("Unsupported driver: {$driver}"),
        };

        $this->info("Backup created successfully: {$filepath}");
        $this->info('Original size: '.number_format(File::size($filepath)).' bytes');

        if (! $this->option('no-compress') && config('backup.database.compression', true)) {
            return $this->compressBackup($filepath);
        }

        return $filepath;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function backupMysql(array $config, string $filepath): void
    {
        /** @var array<string, mixed> $config */
        $hostRaw = $config['host'] ?? null;
        $host = is_string($hostRaw) ? $hostRaw : '127.0.0.1';
        $portRaw = $config['port'] ?? null;
        $port = is_numeric($portRaw) ? (int) $portRaw : 3306;
        $databaseRaw = $config['database'] ?? null;
        $database = is_string($databaseRaw) ? $databaseRaw : '';
        $usernameRaw = $config['username'] ?? null;
        $username = is_string($usernameRaw) ? $usernameRaw : 'root';
        $passwordRaw = $config['password'] ?? null;
        $password = is_string($passwordRaw) ? $passwordRaw : '';

        $excludeTablesRaw = config('backup.database.exclude_tables', []);
        /** @var array<int, mixed> $excludeTables */
        $excludeTables = is_array($excludeTablesRaw) ? $excludeTablesRaw : [];

        $ignoreArgs = $excludeTables !== []
            ? implode(' ', array_map('escapeshellarg', array_map(
                fn ($t) => "--ignore-table={$database}.".(is_scalar($t) ? (string) $t : ''),
                $excludeTables
            )))
            : '';

        // We don't pass the password via CLI to avoid exposing it in the process table
        $cmd = sprintf(
            'mysqldump -h %s -P %d -u %s %s %s --routines --triggers --single-transaction --result-file=%s',
            escapeshellarg($host),
            (int) $port,
            escapeshellarg($username),
            escapeshellarg($database),
            $ignoreArgs,
            escapeshellarg($filepath)
        );

        // Inject the password securely via the MYSQL_PWD environment variable
        $result = Process::env(['MYSQL_PWD' => $password])
            ->timeout(600) // 10-minute timeout for larger databases
            ->run($cmd);

        if ($result->failed()) {
            throw new RuntimeException('mysqldump failed: '.$result->errorOutput());
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function backupPostgres(array $config, string $filepath): void
    {
        $hostRaw = $config['host'] ?? null;
        $host = is_string($hostRaw) ? $hostRaw : '127.0.0.1';
        $portRaw = $config['port'] ?? null;
        $port = is_numeric($portRaw) ? (int) $portRaw : 5432;
        $databaseRaw = $config['database'] ?? null;
        $database = is_string($databaseRaw) ? $databaseRaw : '';
        $usernameRaw = $config['username'] ?? null;
        $username = is_string($usernameRaw) ? $usernameRaw : 'postgres';
        $passwordRaw = $config['password'] ?? null;
        $password = is_string($passwordRaw) ? $passwordRaw : '';

        $excludeTablesRaw = config('backup.database.exclude_tables', []);
        /** @var array<int, mixed> $excludeTables */
        $excludeTables = is_array($excludeTablesRaw) ? $excludeTablesRaw : [];

        // pg_dump treats an unqualified -T pattern as matching that table in any schema.
        $excludeArgs = implode('', array_map(
            fn ($table): string => ' --exclude-table='.escapeshellarg(is_scalar($table) ? (string) $table : ''),
            $excludeTables
        ));

        // --no-password keeps cron runs from blocking on an interactive prompt;
        // the secret travels through PGPASSWORD so it never appears in the process table.
        $cmd = sprintf(
            'pg_dump --no-locks --format=plain --encoding=UTF8 --host=%s --port=%d --username=%s --no-password --dbname=%s%s --file=%s',
            escapeshellarg($host),
            (int) $port,
            escapeshellarg($username),
            escapeshellarg($database),
            $excludeArgs,
            escapeshellarg($filepath)
        );

        $result = Process::env(['PGPASSWORD' => $password])
            ->timeout(600)
            ->run($cmd);

        if ($result->failed()) {
            throw new RuntimeException('pg_dump failed: '.$result->errorOutput());
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function backupSqlite(array $config, string $filepath): void
    {
        $databaseRaw = $config['database'] ?? database_path('database.sqlite');
        $database = is_string($databaseRaw) ? $databaseRaw : (is_scalar($databaseRaw) ? (string) $databaseRaw : database_path('database.sqlite'));

        if (! File::exists($database)) {
            throw new RuntimeException("SQLite database file not found: {$database}");
        }

        $cmd = sprintf(
            'sqlite3 %s .dump > %s',
            escapeshellarg($database),
            escapeshellarg($filepath)
        );

        $result = Process::timeout(600)->run($cmd);

        if ($result->failed()) {
            throw new RuntimeException('sqlite3 dump failed: '.$result->errorOutput());
        }
    }

    /**
     * Compresses the backup file using PHP's native zlib extension.
     */
    private function compressBackup(string $filepath): string
    {
        $gzFile = $filepath.'.gz';

        $fpOut = gzopen($gzFile, 'wb9');
        $fpIn = fopen($filepath, 'rb');

        if (! $fpOut || ! $fpIn) {
            throw new RuntimeException('Could not initialise the Gzip compression streams.');
        }

        while (! feof($fpIn)) {
            $chunk = fread($fpIn, 524288); // Read in 512KB chunks

            if ($chunk === false || $chunk === '') {
                break;
            }

            gzwrite($fpOut, $chunk);
        }

        fclose($fpIn);
        gzclose($fpOut);

        if (File::exists($gzFile)) {
            File::delete($filepath);
            $this->info("Compressed successfully: {$gzFile} (".number_format(File::size($gzFile)).' bytes)');

            return $gzFile;
        }

        return $filepath;
    }

    private function cleanOldBackups(string $backupDir): void
    {
        $retentionRaw = config('backup.retention.days', 30);
        $retentionDays = is_numeric($retentionRaw) ? (int) $retentionRaw : 30;
        $cutoff = now()->subDays($retentionDays);

        $files = File::glob($backupDir.DIRECTORY_SEPARATOR.'backup_*');
        $removed = 0;

        foreach ($files as $file) {
            $path = is_string($file) ? $file : (is_scalar($file) ? (string) $file : '');
            if ($path === '') {
                continue;
            }
            if (File::lastModified($path) < $cutoff->timestamp) {
                File::delete($path);
                $removed++;
            }
        }

        $this->info("Removed {$removed} backups older than {$retentionDays} days.");
    }

    private function createStorageArchive(string $backupDir, string $timestamp): string
    {
        $archivePath = rtrim($backupDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR."storage_{$timestamp}.zip";
        $rootRaw = config('backup.storage.path', storage_path('app'));
        $root = is_string($rootRaw) ? $rootRaw : (is_scalar($rootRaw) ? (string) $rootRaw : storage_path('app'));
        $zip = new ZipArchive;

        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the application storage archive.');
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $backupPrefix = rtrim($backupDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || ! $file->isFile() || str_starts_with($file->getPathname(), $backupPrefix)) {
                continue;
            }

            $zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($rootPrefix)));
        }

        $zip->close();

        return $archivePath;
    }

    private function uploadOffsite(string $filepath): void
    {
        $diskRaw = config('backup.offsite.disk', 's3');
        $disk = is_string($diskRaw) ? $diskRaw : (is_scalar($diskRaw) ? (string) $diskRaw : 's3');
        $prefixRaw = config('backup.offsite.path', 'application-backups');
        $prefix = trim(is_string($prefixRaw) ? $prefixRaw : (is_scalar($prefixRaw) ? (string) $prefixRaw : 'application-backups'), '/');
        $remotePath = $prefix.'/'.basename($filepath);
        $stream = fopen($filepath, 'rb');

        if ($stream === false) {
            throw new RuntimeException("Could not open backup artifact: {$filepath}");
        }

        try {
            $uploaded = Storage::disk($disk)->put($remotePath, $stream, ['visibility' => 'private']);
        } finally {
            fclose($stream);
        }

        if (! $uploaded) {
            throw new RuntimeException("Could not upload backup artifact to disk '{$disk}'.");
        }

        $this->info("Backup artifact uploaded to {$disk}: {$remotePath}");
        Log::info('Backup artifact uploaded successfully', [
            'metric' => 'backup.offsite_upload',
            'disk' => $disk,
            'path' => $remotePath,
        ]);
    }
}
