<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\DashboardUpdated;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DashboardUpdatedTest extends TestCase
{
    #[Test]
    public function it_broadcasts_only_the_reason_on_the_staff_dashboard_channel(): void
    {
        $event = new DashboardUpdated(DashboardUpdated::REASON_TICKET);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-dashboard.staff', $channels[0]->name);
        $this->assertSame('dashboard.updated', $event->broadcastAs());

        // Only a coarse reason: no metrics, ticket or user data.
        $this->assertSame(['reason' => 'ticket'], $event->broadcastWith());
    }
}
