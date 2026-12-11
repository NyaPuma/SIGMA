<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells one authenticated user that a new notification row exists.
 *
 * The payload is deliberately minimal: the browser only needs to know that
 * something arrived, then it fetches the notification through the existing
 * authenticated HTTP endpoint. Titles, messages, emails, ticket data and
 * budgets never travel over the socket.
 */
final class NotificationCreated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly int $notificationId,
        public readonly int $userId,
    ) {}

    /**
     * The user's own private channel - never a public channel.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /**
     * Explicit allowlist: the notification id and nothing else.
     *
     * @return array{notification_id: int}
     */
    public function broadcastWith(): array
    {
        return ['notification_id' => $this->notificationId];
    }
}
