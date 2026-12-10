<?php

namespace Tests\Unit\Database;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_writes_each_module_through_its_connection(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, $this->dbTable('users')->count(), 'core.users');
        $this->assertGreaterThan(0, $this->dbTable('equipments')->count(), 'assets.equipments');
        $this->assertGreaterThan(0, $this->dbTable('tickets')->count(), 'maintenance.tickets');
        $this->assertGreaterThan(0, $this->dbTable('maintenance_plan_part')->count(), 'maintenance.maintenance_plan_part');
        $this->assertGreaterThan(0, $this->dbTable('parts')->count(), 'inventory.parts');
        $this->assertGreaterThan(0, $this->dbTable('notifications')->count(), 'platform.notifications');
        $this->assertGreaterThan(0, $this->dbTable('audits')->count(), 'platform.audits');
    }
}
