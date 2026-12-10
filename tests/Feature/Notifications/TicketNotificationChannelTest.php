<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\TicketStatusEnum;
use App\Enums\UserRoleEnum;
use App\Models\Ticket;
use App\Notifications\NewTicketNotification;
use App\Notifications\TicketStatusChanged;
use Tests\Base\FeatureTestCase;

/**
 * Ticket e-mail notifications must not try to write to the framework `database`
 * channel: the `notifications` table belongs to the internal panel and has a schema
 * incompatible (auto-increment id, required user_id/title).
 */
final class TicketNotificationChannelTest extends FeatureTestCase
{
    public function test_new_ticket_notification_is_delivered_without_a_framework_database_row(): void
    {
        $technician = $this->createUserWithToken(UserRoleEnum::Technician->value);
        $ticket = Ticket::factory()->create(['user_id' => $technician->id]);

        $technician->notify(new NewTicketNotification($ticket));

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_status_changed_notification_is_delivered_without_a_framework_database_row(): void
    {
        $technician = $this->createUserWithToken(UserRoleEnum::Technician->value);
        $ticket = Ticket::factory()->create(['user_id' => $technician->id]);

        $technician->notify(new TicketStatusChanged(
            $ticket,
            TicketStatusEnum::InProgress->value,
            TicketStatusEnum::Closed->value,
        ));

        $this->assertDatabaseCount('notifications', 0);
    }
}
