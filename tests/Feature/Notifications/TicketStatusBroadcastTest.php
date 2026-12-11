<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\TicketStatusEnum;
use App\Events\TicketStatusBroadcast;
use App\Models\TicketStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * A committed ticket status transition is announced once; a rolled-back one
 * is never announced.
 */
final class TicketStatusBroadcastTest extends FeatureTestCase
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

    private function closedStatusId(): int
    {
        return (int) TicketStatus::where('name', TicketStatusEnum::Closed->value)->value('id');
    }

    public function test_a_status_transition_broadcasts_once_with_the_new_status(): void
    {
        Event::fake([TicketStatusBroadcast::class]);

        $ticket = $this->createTicket();

        $ticket->update(['status_id' => $this->closedStatusId()]);

        Event::assertDispatchedTimes(TicketStatusBroadcast::class, 1);
        Event::assertDispatched(
            TicketStatusBroadcast::class,
            fn (TicketStatusBroadcast $event): bool => $event->ticketId === $ticket->id
                && $event->status === TicketStatusEnum::Closed->value
        );
    }

    public function test_a_rolled_back_transition_is_not_broadcast(): void
    {
        Event::fake([TicketStatusBroadcast::class]);

        $ticket = $this->createTicket();

        try {
            DB::connection('maintenance')->transaction(function () use ($ticket): void {
                $ticket->update(['status_id' => $this->closedStatusId()]);

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(TicketStatusBroadcast::class);
    }

    public function test_a_committed_transition_is_broadcast_once(): void
    {
        Event::fake([TicketStatusBroadcast::class]);

        $ticket = $this->createTicket();

        DB::connection('maintenance')->transaction(function () use ($ticket): void {
            $ticket->update(['status_id' => $this->closedStatusId()]);
        });

        Event::assertDispatchedTimes(TicketStatusBroadcast::class, 1);
    }

    public function test_no_broadcast_when_no_status_changes(): void
    {
        Event::fake([TicketStatusBroadcast::class]);

        $ticket = $this->createTicket();
        $ticket->update(['title' => 'Only the title changed']);

        Event::assertNotDispatched(TicketStatusBroadcast::class);
    }
}
