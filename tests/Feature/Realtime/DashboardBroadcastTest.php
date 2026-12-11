<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Events\DashboardUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Ticket lifecycle changes refresh the staff dashboard; rolled-back changes
 * never do.
 */
final class DashboardBroadcastTest extends FeatureTestCase
{
    use CreatesTickets;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
    }

    public function test_ticket_lifecycle_changes_broadcast_a_dashboard_update(): void
    {
        Event::fake([DashboardUpdated::class]);

        $ticket = $this->createTicket();
        Event::assertDispatchedTimes(DashboardUpdated::class, 1);

        $ticket->update(['title' => 'Renamed']);
        Event::assertDispatchedTimes(DashboardUpdated::class, 2);

        $ticket->delete();
        Event::assertDispatchedTimes(DashboardUpdated::class, 3);

        Event::assertDispatched(DashboardUpdated::class, fn (DashboardUpdated $e): bool => $e->reason === DashboardUpdated::REASON_TICKET);
    }

    public function test_a_rolled_back_ticket_change_does_not_broadcast(): void
    {
        Event::fake([DashboardUpdated::class]);

        try {
            DB::connection('maintenance')->transaction(function (): void {
                $this->createTicket();

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(DashboardUpdated::class);
    }
}
