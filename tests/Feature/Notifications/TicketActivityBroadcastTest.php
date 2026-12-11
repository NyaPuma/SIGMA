<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Events\TicketActivityBroadcast;
use App\Models\TicketComment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Comments and assignments are announced once on the ticket channel after
 * commit - never for unrelated updates and never after a rollback.
 */
final class TicketActivityBroadcastTest extends FeatureTestCase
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

    public function test_a_new_comment_broadcasts_once_with_its_id(): void
    {
        Event::fake([TicketActivityBroadcast::class]);

        $ticket = $this->createTicket();
        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'comment' => 'Checking the pump now.',
        ]);

        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);
        Event::assertDispatched(
            TicketActivityBroadcast::class,
            fn (TicketActivityBroadcast $event): bool => $event->ticketId === $ticket->id
                && $event->activity === TicketActivityBroadcast::ACTIVITY_COMMENT
                && $event->commentId === $comment->id
        );
    }

    public function test_an_assignment_change_broadcasts_the_new_technician(): void
    {
        Event::fake([TicketActivityBroadcast::class]);

        $technical = $this->createTechnician();
        $ticket = $this->createTicket();

        $ticket->update(['assigned_to' => $technical->id]);

        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);
        Event::assertDispatched(
            TicketActivityBroadcast::class,
            fn (TicketActivityBroadcast $event): bool => $event->ticketId === $ticket->id
                && $event->activity === TicketActivityBroadcast::ACTIVITY_ASSIGNMENT
                && $event->assignedTo === $technical->id
        );
    }

    public function test_an_unrelated_ticket_update_does_not_broadcast_activity(): void
    {
        Event::fake([TicketActivityBroadcast::class]);

        $ticket = $this->createTicket();
        $ticket->update(['title' => 'Only the title changed']);

        Event::assertNotDispatched(TicketActivityBroadcast::class);
    }

    public function test_a_rolled_back_comment_is_not_broadcast(): void
    {
        Event::fake([TicketActivityBroadcast::class]);

        $ticket = $this->createTicket();

        try {
            DB::connection('maintenance')->transaction(function () use ($ticket): void {
                TicketComment::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $ticket->user_id,
                    'comment' => 'This comment never committed.',
                ]);

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(TicketActivityBroadcast::class);
    }
}
