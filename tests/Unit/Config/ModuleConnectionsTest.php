<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

final class ModuleConnectionsTest extends TestCase
{
    /** @var list<string> */
    private const MODULES = ['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'];

    public function test_each_module_has_its_own_connection(): void
    {
        foreach (self::MODULES as $module) {
            $this->assertNotNull(config("database.connections.{$module}"), "missing connection {$module}");
            $this->assertSame(config('database.connections.'.config('database.default'))['driver'], config("database.connections.{$module}.driver"));
        }
    }

    public function test_test_environment_does_not_leak_module_database_paths(): void
    {
        // phpunit.xml pins every module database to :memory:. Without that, a
        // developer .env (or .env.example) leaks a MySQL name such as sgm_core
        // into SQLite CI jobs and breaks artisan commands with
        // "Database file at path [sgm_core] does not exist".
        foreach (self::MODULES as $module) {
            $this->assertSame(
                ':memory:',
                config("database.connections.{$module}.database"),
                "connection {$module} leaks a database path from the environment"
            );
        }
    }

    public function test_framework_stores_default_to_the_infrastructure_connection(): void
    {
        $this->assertSame('infrastructure', config('session.connection'));
        $this->assertSame('infrastructure', config('cache.stores.database.connection'));
        $this->assertSame('infrastructure', config('cache.stores.database.lock_connection'));
        $this->assertSame('infrastructure', config('queue.connections.database.connection'));
    }

    public function test_module_connections_are_distinct_in_split_configuration(): void
    {
        $previous = [];

        // Emulate a split deployment where every module points at its own database.
        // $_SERVER is written directly because phpunit.xml pins the DB_<MODULE>_DATABASE
        // variables and Dotenv's immutable repository refuses to overwrite them.
        foreach (self::MODULES as $module) {
            $key = 'DB_'.strtoupper($module).'_DATABASE';
            $previous[$key] = $_SERVER[$key] ?? null;
            $_SERVER[$key] = "sgm_{$module}";
        }

        try {
            $database = require config_path('database.php');
            $defaultDatabase = $database['connections'][$database['default']]['database'];
            $databases = [];

            foreach (self::MODULES as $module) {
                $databases[$module] = $database['connections'][$module]['database'];

                $this->assertSame("sgm_{$module}", $databases[$module], "connection {$module} ignores DB_".strtoupper($module).'_DATABASE');
                $this->assertNotSame($defaultDatabase, $databases[$module], "connection {$module} points at the default database");
            }

            $this->assertCount(count(self::MODULES), array_unique($databases));

            // In the test environment each named connection opens its own SQLite
            // in-memory database, so every module must resolve to a distinct PDO.
            $pdos = array_map(static fn (string $module): PDO => DB::connection($module)->getPdo(), self::MODULES);

            $this->assertCount(count(self::MODULES), array_unique(array_map('spl_object_id', $pdos)));
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $value;
                }
            }
        }
    }
}
