<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Models\Room;
use App\Support\DatabaseModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DatabaseModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_module_table_maps_to_its_connection(): void
    {
        $this->assertSame('maintenance', DatabaseModules::connectionFor('tickets'));
        $this->assertSame('core', DatabaseModules::connectionFor('users'));
        $this->assertSame('inventory', DatabaseModules::connectionFor('stock_movements'));
        $this->assertSame('platform', DatabaseModules::connectionFor('audits'));
        $this->assertSame('assets', DatabaseModules::connectionFor('equipments'));
        $this->assertSame('infrastructure', DatabaseModules::connectionFor('sessions'));
        $this->assertNull(DatabaseModules::connectionFor('migrations'));
        $this->assertNull(DatabaseModules::connectionFor('unknown_table'));
    }

    public function test_assert_database_has_uses_the_module_connection(): void
    {
        Room::factory()->create(['name' => 'Mapped Room']);

        $this->assertDatabaseHas('rooms', ['name' => 'Mapped Room']);
    }

    public function test_other_database_assertions_use_the_module_connection(): void
    {
        $this->assertDatabaseEmpty('rooms');

        Room::factory()->create(['name' => 'Mapped Room']);

        $this->assertDatabaseCount('rooms', 1);
        $this->assertDatabaseMissing('rooms', ['name' => 'Missing Room']);
    }
}
