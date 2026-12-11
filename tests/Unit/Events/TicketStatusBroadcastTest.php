<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\TicketStatusBroadcast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TicketStatusBroadcastTest extends TestCase
{
    #[Test]
    public function it_broadcasts_only_the_allowlisted_status_fields_on_the_ticket_channel(): void
    {
        $event = new TicketStatusBroadcast(ticketId: 12, status: 'closed', updatedAt: '2026-12-11T10:00:00+00:00');

        $this->assertInstanceOf(ShouldBroadcast::class, $event);

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-tickets.12', $channels[0]->name);

        // Explicit allowlist: no title, description, comment, reporter or budget data.
        $this->assertSame([
            'ticket_id' => 12,
            'status' => 'closed',
            'updated_at' => '2026-12-11T10:00:00+00:00',
        ], $event->broadcastWith());
        $this->assertSame('ticket.status', $event->broadcastAs());
    }
}
