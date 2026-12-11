<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\TicketActivityBroadcast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TicketActivityBroadcastTest extends TestCase
{
    #[Test]
    public function it_broadcasts_only_the_allowlisted_activity_fields_on_the_ticket_channel(): void
    {
        $comment = new TicketActivityBroadcast(12, TicketActivityBroadcast::ACTIVITY_COMMENT, commentId: 4);
        $assignment = new TicketActivityBroadcast(12, TicketActivityBroadcast::ACTIVITY_ASSIGNMENT, assignedTo: 3);

        $this->assertInstanceOf(ShouldBroadcast::class, $comment);

        $channels = $comment->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-tickets.12', $channels[0]->name);
        $this->assertSame('ticket.activity', $comment->broadcastAs());

        // Explicit allowlist: no comment text, user names or ticket content.
        $this->assertSame(
            ['ticket_id' => 12, 'activity' => 'comment', 'comment_id' => 4],
            $comment->broadcastWith()
        );
        $this->assertSame(
            ['ticket_id' => 12, 'activity' => 'assignment', 'assigned_to' => 3],
            $assignment->broadcastWith()
        );
    }
}
