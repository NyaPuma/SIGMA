<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ModuleTableInventoryTest extends TestCase
{
    /**
     * @var array<string, list<string>>
     */
    private const EXPECTED = [
        'core' => ['users', 'user_profiles', 'user_preferences', 'password_reset_tokens'],
        'assets' => ['equipments', 'equipment_categories', 'rooms'],
        'maintenance' => ['tickets', 'ticket_types', 'ticket_statuses', 'ticket_comments', 'ticket_attachments', 'ticket_workflow_history', 'maintenance_plans', 'maintenance_plan_part'],
        'inventory' => ['parts', 'part_categories', 'suppliers', 'part_supplier', 'stock_movements', 'tax_rates'],
        'platform' => ['notifications', 'audits', 'currency_rates', 'system_settings', 'theme_settings'],
        'infrastructure' => ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'],
    ];

    public function test_each_module_connection_owns_its_tables(): void
    {
        // Each test process opens its own SQLite :memory: database per connection,
        // so the schema has to be built in this process before it can be inspected.
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();

        foreach (self::EXPECTED as $connection => $tables) {
            foreach ($tables as $table) {
                $this->assertTrue(Schema::connection($connection)->hasTable($table), "{$connection}.{$table}");
            }
        }
    }
}
