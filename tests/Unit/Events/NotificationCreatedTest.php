<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\NotificationCreated;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NotificationCreatedTest extends TestCase
{
    #[Test]
    public function it_broadcasts_only_the_notification_id_to_the_owner_private_channel(): void
    {
        $event = new NotificationCreated(notificationId: 42, userId: 7);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);

        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-App.Models.User.7', $channels[0]->name);

        // Explicit allowlist: no title, message, email, ticket or budget data.
        $this->assertSame(['notification_id' => 42], $event->broadcastWith());
        $this->assertSame('notification.created', $event->broadcastAs());
    }
}
