<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Domain\Ticket\Actions\CloseTicketAction;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

final class TransactionConnectionTest extends TestCase
{
    use CreatesTickets;
    use RefreshDatabase;

    public function test_a_ticket_close_is_rolled_back_when_the_transaction_throws(): void
    {
        $ticket = $this->createTicket();
        $openStatusId = $ticket->status_id;

        // `updated` fires after the UPDATE ran, so only a transaction opened on
        // the ticket's own connection can undo the write.
        Ticket::updated(static function (): void {
            throw new RuntimeException('forced failure inside the close transaction');
        });

        try {
            app(CloseTicketAction::class)->execute($ticket, cost: 10.0, report: 'must not persist');
            $this->fail('The forced failure did not surface.');
        } catch (RuntimeException) {
            // expected
        }

        $fresh = $ticket->fresh();

        $this->assertSame($openStatusId, $fresh->status_id);
        $this->assertNull($fresh->technical_report);
    }

    public function test_no_bare_db_transaction_remains_in_app(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            if (preg_match('/DB::transaction\s*\(/', $file->getContents()) === 1) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders, 'Transactions opened on the default connection: '.implode(', ', $offenders));
    }
}
