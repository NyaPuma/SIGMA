<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Base\FeatureTestCase;

class CheckDatabaseIntegrityTest extends FeatureTestCase
{
    #[Test]
    public function it_reports_orphan_cross_module_references_and_fails(): void
    {
        $ticketId = DB::connection('maintenance')->table('tickets')->insertGetId([
            'reference' => 'ORPHAN-1',
            'user_id' => 999999,
            'title' => 'Ticket pointing at a missing user',
            'description' => 'The user was deleted but the ticket kept its id',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('maintenance')->table('ticket_workflow_history')->insert([
            'ticket_id' => $ticketId,
            'technician_id' => 999999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('db:check-integrity')
            ->expectsOutputToContain('tickets.user_id → users: 1 orphans')
            ->expectsOutputToContain('ticket_workflow_history.technician_id → users: 1 orphans')
            ->assertExitCode(1);

        DB::connection('maintenance')->table('ticket_workflow_history')->where('ticket_id', $ticketId)->delete();
        DB::connection('maintenance')->table('tickets')->where('id', $ticketId)->delete();

        $this->artisan('db:check-integrity')
            ->expectsOutputToContain('No cross-module orphans found.')
            ->assertExitCode(0);
    }
}
