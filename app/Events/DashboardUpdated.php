<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the staff currently looking at the dashboard that its data changed.
 *
 * Only a coarse reason travels over the socket; the page re-fetches its own
 * authorized endpoints, so no metric, ticket or user data is broadcast.
 */
final class DashboardUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public const REASON_TICKET = 'ticket';

    public const REASON_STOCK = 'stock';

    public function __construct(public readonly string $reason) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('dashboard.staff')];
    }

    public function broadcastAs(): string
    {
        return 'dashboard.updated';
    }

    /**
     * @return array{reason: string}
     */
    public function broadcastWith(): array
    {
        return ['reason' => $this->reason];
    }
}
