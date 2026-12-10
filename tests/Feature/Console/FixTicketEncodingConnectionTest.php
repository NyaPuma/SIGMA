<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FixTicketEncodingConnectionTest extends TestCase
{
    #[Test]
    public function it_runs_every_schema_and_query_operation_on_the_maintenance_connection(): void
    {
        $query = Mockery::mock(QueryBuilder::class);
        $query->shouldReceive('select')->andReturnSelf();
        $query->shouldReceive('whereRaw')->andReturnSelf();
        $query->shouldReceive('get')->andReturn(collect());

        $schema = Mockery::mock(SchemaBuilder::class);
        $schema->shouldReceive('hasTable')->with('tickets')->andReturn(true);
        $schema->shouldReceive('hasColumn')->with('tickets', Mockery::type('string'))->andReturn(true);

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('getSchemaBuilder')->andReturn($schema);
        $connection->shouldReceive('table')->with('tickets')->andReturn($query);

        DB::shouldReceive('connection')->with('maintenance')->andReturn($connection);

        $exitCode = Artisan::call('tickets:fix-encoding');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('No mojibake records', Artisan::output());
    }
}
