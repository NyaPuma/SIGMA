<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Illuminate\Support\Env;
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

    public function test_module_connections_are_distinct_in_split_configuration(): void
    {
        $repository = Env::getRepository();
        $previous = [];

        // Emulate a split deployment where every module points at its own database.
        foreach (self::MODULES as $module) {
            $key = 'DB_'.strtoupper($module).'_DATABASE';
            $previous[$key] = $repository->get($key);
            $repository->set($key, "sgm_{$module}");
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
                $value === null ? $repository->clear($key) : $repository->set($key, $value);
            }
        }
    }
}
