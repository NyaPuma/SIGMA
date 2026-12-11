<?php

declare(strict_types=1);

namespace Tests\Feature\API\TicketParts;

use App\Enums\TicketStatusEnum;
use App\Models\Part;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

final class TicketPartsAuthorizationTest extends FeatureTestCase
{
    use CreatesTickets;

    private function inProgressTicket(array $attributes = []): Ticket
    {
        $ticket = $this->createTicket($attributes);

        $ticket->update([
            'status_id' => TicketStatus::where('name', TicketStatusEnum::InProgress->value)->value('id'),
        ]);

        return $ticket->refresh();
    }

    private function consume(Ticket $ticket, User $user): int
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        return $this->withHeader('X-Auth-Token', (string) $user->api_token)
            ->postJson("/tickets/{$ticket->id}/parts/consume", [
                'items' => [['part_id' => $part->id, 'quantity' => 1]],
                'idempotency_key' => 'auth-test-'.uniqid('', true),
            ])
            ->status();
    }

    public function test_the_assigned_technician_can_consume_parts(): void
    {
        $technician = $this->createTechnician();
        $ticket = $this->inProgressTicket(['assigned_to' => $technician->id]);

        $this->assertSame(201, $this->consume($ticket, $technician));
    }

    public function test_an_unassigned_technician_cannot_consume_parts(): void
    {
        $technician = $this->createTechnician();
        $ticket = $this->inProgressTicket();

        $this->assertSame(403, $this->consume($ticket, $technician));
    }

    public function test_another_technician_cannot_consume_parts_for_a_colleagues_ticket(): void
    {
        $owner = $this->createTechnician();
        $other = $this->createTechnician();
        $ticket = $this->inProgressTicket(['assigned_to' => $owner->id]);

        $this->assertSame(403, $this->consume($ticket, $other));
    }

    public function test_an_administrator_can_consume_parts(): void
    {
        $admin = $this->createAdmin();
        $ticket = $this->inProgressTicket(['assigned_to' => $this->createTechnician()->id]);

        $this->assertSame(201, $this->consume($ticket, $admin));
    }

    public function test_a_regular_user_cannot_consume_parts(): void
    {
        $user = $this->createRegularUser();
        $ticket = $this->inProgressTicket();

        $this->assertSame(403, $this->consume($ticket, $user));
    }

    public function test_a_guest_cannot_consume_parts(): void
    {
        $ticket = $this->inProgressTicket();

        $this->postJson("/tickets/{$ticket->id}/parts/consume", [
            'items' => [['part_id' => 1, 'quantity' => 1]],
            'idempotency_key' => 'guest',
        ])->assertUnauthorized();
    }

    public function test_a_closed_ticket_rejects_consumption(): void
    {
        $technician = $this->createTechnician();
        $ticket = $this->createTicket(['assigned_to' => $technician->id]);
        $ticket->update(['status_id' => TicketStatus::where('name', TicketStatusEnum::Closed->value)->value('id')]);

        $this->assertSame(403, $this->consume($ticket->refresh(), $technician));
    }

    public function test_the_reporter_can_read_the_parts_but_cannot_handle_them(): void
    {
        $reporter = $this->createRegularUser();
        $ticket = $this->inProgressTicket(['user_id' => $reporter->id]);

        $this->withHeader('X-Auth-Token', (string) $reporter->api_token)
            ->getJson("/tickets/{$ticket->id}/parts")
            ->assertOk()
            ->assertJsonPath('can_handle', false);
    }
}
