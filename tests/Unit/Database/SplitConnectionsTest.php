<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class SplitConnectionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private const MODULES = ['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'];

    public function test_each_module_connection_is_a_separate_database(): void
    {
        $pdos = [];
        foreach (self::MODULES as $module) {
            $pdos[$module] = DB::connection($module)->getPdo();
        }

        $this->assertSame(6, count(array_unique(array_map('spl_object_id', $pdos))));
    }

    public function test_a_row_written_to_one_module_is_not_visible_in_another(): void
    {
        DB::connection('platform')->table('system_settings')->insert(['key' => 'split.test', 'value' => '1']);

        $this->assertSame(1, DB::connection('platform')->table('system_settings')->where('key', 'split.test')->count());

        $this->assertTrue(Schema::connection('inventory')->hasTable('tax_rates'));
        $this->assertFalse(Schema::connection('inventory')->hasTable('system_settings'));

        $this->assertTrue(Schema::connection('platform')->hasTable('system_settings'));
        $this->assertFalse(Schema::connection('platform')->hasTable('tax_rates'));
    }
}
