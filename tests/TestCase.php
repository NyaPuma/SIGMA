<?php

namespace Tests;

use App\Services\TicketStatusService;
use App\Support\DatabaseModules;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OpenAI\Laravel\Facades\OpenAI;

abstract class TestCase extends BaseTestCase
{
    /**
     * Keep every module's in-memory database alive between tests and roll its
     * writes back with the test.
     *
     * RefreshDatabase reads this property; an inherited connectionsToTransact()
     * method would be shadowed by the trait the test classes use themselves.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $this->connectionsToTransact = [
            config('database.default'),
            'core',
            'assets',
            'maintenance',
            'inventory',
            'platform',
            'infrastructure',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        OpenAI::fake();

        // The state cache (static + Cache) persists across tests within the same process,
        // but RefreshDatabase resets SQLite auto-increments on every rollback.
        // Without the flush, cached IDs point to wrong states after a re-seed.
        if (Schema::connection($this->connectionForTable('ticket_statuses'))->hasTable('ticket_statuses')) {
            app(TicketStatusService::class)->flush();
        }

        $buildDir = public_path('build');
        $manifest = $buildDir.'/manifest.json';

        @mkdir($buildDir, 0755, true);

        $existing = [];
        if (file_exists($manifest)) {
            $existing = json_decode(file_get_contents($manifest), true) ?: [];
        }

        $stub = $existing + [
            'resources/js/early-theme.js' => [
                'file' => 'assets/early-theme.js',
                'name' => 'early-theme',
                'src' => 'resources/js/early-theme.js',
                'isEntry' => true,
            ],
            'resources/css/app.css' => [
                'file' => 'assets/app.css',
                'name' => 'app',
                'names' => ['app.css'],
                'src' => 'resources/css/app.css',
                'isEntry' => true,
            ],
            'resources/js/app.js' => [
                'file' => 'assets/app.js',
                'name' => 'app',
                'src' => 'resources/js/app.js',
                'isEntry' => true,
                'dynamicImports' => [
                    'resources/js/pages/equipments.js',
                    'resources/js/pages/rooms.js',
                ],
            ],
            'resources/js/pages/equipments.js' => [
                'file' => 'assets/equipments.js',
                'name' => 'equipments',
                'src' => 'resources/js/pages/equipments.js',
                'isDynamicEntry' => true,
            ],
            'resources/js/pages/rooms.js' => [
                'file' => 'assets/rooms.js',
                'name' => 'rooms',
                'src' => 'resources/js/pages/rooms.js',
                'isDynamicEntry' => true,
            ],
            'resources/css/swagger/swagger.css' => [
                'file' => 'assets/swagger.css',
                'name' => 'swagger',
                'src' => 'resources/css/swagger/swagger.css',
                'isEntry' => true,
            ],
            'resources/js/swagger/utils.js' => [
                'file' => 'assets/swagger-utils.js',
                'name' => 'swagger-utils',
                'src' => 'resources/js/swagger/utils.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/search.js' => [
                'file' => 'assets/swagger-search.js',
                'name' => 'swagger-search',
                'src' => 'resources/js/swagger/search.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/badges.js' => [
                'file' => 'assets/swagger-badges.js',
                'name' => 'swagger-badges',
                'src' => 'resources/js/swagger/badges.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/counters.js' => [
                'file' => 'assets/swagger-counters.js',
                'name' => 'swagger-counters',
                'src' => 'resources/js/swagger/counters.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/expand.js' => [
                'file' => 'assets/swagger-expand.js',
                'name' => 'swagger-expand',
                'src' => 'resources/js/swagger/expand.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/scrollspy.js' => [
                'file' => 'assets/swagger-scrollspy.js',
                'name' => 'swagger-scrollspy',
                'src' => 'resources/js/swagger/scrollspy.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/toolbar.js' => [
                'file' => 'assets/swagger-toolbar.js',
                'name' => 'swagger-toolbar',
                'src' => 'resources/js/swagger/toolbar.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/sidebar.js' => [
                'file' => 'assets/swagger-sidebar.js',
                'name' => 'swagger-sidebar',
                'src' => 'resources/js/swagger/sidebar.js',
                'isEntry' => true,
            ],
            'resources/js/swagger/init.js' => [
                'file' => 'assets/swagger-init.js',
                'name' => 'swagger-init',
                'src' => 'resources/js/swagger/init.js',
                'isEntry' => true,
            ],
        ];

        file_put_contents($manifest, json_encode($stub, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Resolve a table name to its module connection before delegating to
     * Laravel's assertions; an explicitly passed connection always wins.
     */
    protected function assertDatabaseHas($table, array $data = [], $connection = null)
    {
        return parent::assertDatabaseHas($table, $data, $connection ?? $this->moduleConnectionFor($table));
    }

    protected function assertDatabaseMissing($table, array $data = [], $connection = null)
    {
        return parent::assertDatabaseMissing($table, $data, $connection ?? $this->moduleConnectionFor($table));
    }

    protected function assertDatabaseCount($table, ?int $count = null, $connection = null)
    {
        return parent::assertDatabaseCount($table, $count, $connection ?? $this->moduleConnectionFor($table));
    }

    protected function assertDatabaseEmpty($table, $connection = null)
    {
        return parent::assertDatabaseEmpty($table, $connection ?? $this->moduleConnectionFor($table));
    }

    protected function assertSoftDeleted($table, array $data = [], $connection = null, $deletedAtColumn = 'deleted_at')
    {
        return parent::assertSoftDeleted($table, $data, $connection ?? $this->moduleConnectionFor($table), $deletedAtColumn);
    }

    protected function assertNotSoftDeleted($table, array $data = [], $connection = null, $deletedAtColumn = 'deleted_at')
    {
        return parent::assertNotSoftDeleted($table, $data, $connection ?? $this->moduleConnectionFor($table), $deletedAtColumn);
    }

    /**
     * Name of the connection that owns a table, for direct schema/query checks.
     */
    protected function connectionForTable(string $table): string
    {
        return DatabaseModules::connectionFor($table) ?? (string) config('database.default');
    }

    /**
     * Query builder on the connection that owns the table.
     */
    protected function dbTable(string $table): Builder
    {
        return DB::connection($this->connectionForTable($table))->table($table);
    }

    /**
     * Enable the query log on every connection the suite transacts. Models
     * query their module connection, so DB::enableQueryLog() alone (which
     * only covers the default connection) records nothing for them.
     */
    protected function enableQueryLog(): void
    {
        foreach ($this->connectionsToTransact as $name) {
            DB::connection($name)->flushQueryLog();
            DB::connection($name)->enableQueryLog();
        }
    }

    protected function disableQueryLog(): void
    {
        foreach ($this->connectionsToTransact as $name) {
            DB::connection($name)->disableQueryLog();
        }
    }

    /**
     * @return list<array{query: string, bindings: array<mixed>, time: float|null}>
     */
    protected function getQueryLog(): array
    {
        $log = [];

        foreach ($this->connectionsToTransact as $name) {
            $log = [...$log, ...DB::connection($name)->getQueryLog()];
        }

        return array_values($log);
    }

    private function moduleConnectionFor(mixed $table): ?string
    {
        return is_string($table) ? DatabaseModules::connectionFor($table) : null;
    }
}
