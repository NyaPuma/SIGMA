<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the viewers of one ticket that its status changed.
 *
 * The payload is an allowlist of identifiers and enum values: the browser
 * re-fetches GET /tickets/{id} through the authenticated HTTP endpoint for
 * everything else. Titles, descriptions, comments and user data never travel
 * over the socket.
 */
final class TicketStatusBroadcast implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly int $ticketId,
        public readonly string $status,
        public readonly string $updatedAt,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('tickets.'.$this->ticketId)];
    }

    public function broadcastAs(): string
    {
        return 'ticket.status';
    }

    /**
     * @return array{ticket_id: int, status: string, updated_at: string}
     */
    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'status' => $this->status,
            'updated_at' => $this->updatedAt,
        ];
    }
}
