<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the viewers of one ticket that its activity changed (a comment or an
 * assignment), so the page can re-fetch over HTTP.
 *
 * The payload is an explicit allowlist of ids and a fixed activity name.
 * Comments, user names and ticket content never travel over the socket.
 */
final class TicketActivityBroadcast implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public const ACTIVITY_COMMENT = 'comment';

    public const ACTIVITY_ASSIGNMENT = 'assignment';

    public const ACTIVITY_PARTS = 'parts_consumption';

    public function __construct(
        public readonly int $ticketId,
        public readonly string $activity,
        public readonly ?int $commentId = null,
        public readonly ?int $assignedTo = null,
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
        return 'ticket.activity';
    }

    /**
     * @return array{ticket_id: int, activity: string, comment_id?: int, assigned_to?: int}
     */
    public function broadcastWith(): array
    {
        return array_filter([
            'ticket_id' => $this->ticketId,
            'activity' => $this->activity,
            'comment_id' => $this->commentId,
            'assigned_to' => $this->assignedTo,
        ], static fn (int|string|null $value): bool => $value !== null);
    }
}
