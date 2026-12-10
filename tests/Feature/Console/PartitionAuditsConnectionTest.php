<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PartitionAuditsConnectionTest extends TestCase
{
    #[Test]
    public function it_reads_and_alters_partitions_on_the_platform_connection(): void
    {
        $query = Mockery::mock(QueryBuilder::class);
        $query->shouldReceive('where')->andReturnSelf();
        $query->shouldReceive('whereNotNull')->andReturnSelf();
        $query->shouldReceive('pluck')->with('partition_name')->andReturn(collect());

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->once()->andReturn('mysql');
        $connection->shouldReceive('getDatabaseName')->andReturn('sgm_platform');
        $connection->shouldReceive('table')->with('information_schema.partitions')->andReturn($query);

        DB::shouldReceive('connection')->with('platform')->andReturn($connection);

        $exitCode = Artisan::call('audit:partition', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('[DRY-RUN] Would execute SQL: ALTER TABLE audits REORGANIZE PARTITION', $output);
        $this->assertStringContainsString('Partition management completed successfully.', $output);
    }
}
