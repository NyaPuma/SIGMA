<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Enums\TicketStatusEnum;
use App\Events\DashboardUpdated;
use App\Events\TicketActivityBroadcast;
use App\Models\Part;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Parts operations announce on the ticket channel and hint the stock dashboard,
 * but only after the inventory transaction commits successfully.
 */
final class TicketPartsRealtimeTest extends FeatureTestCase
{
    use CreatesTickets;

    private User $technician;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        $this->technician = $this->createTechnician();
        $this->ticket = $this->createTicket(['assigned_to' => $this->technician->id]);
        $this->ticket->update([
            'status_id' => TicketStatus::where('name', TicketStatusEnum::InProgress->value)->value('id'),
        ]);
        $this->ticket->refresh();
    }

    /**
     * @param  array<int, array{part_id: int, quantity: int}>  $items
     */
    private function consume(array $items, string $key): TestResponse
    {
        return $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/tickets/{$this->ticket->id}/parts/consume", [
                'items' => $items,
                'idempotency_key' => $key,
            ]);
    }

    public function test_a_committed_consumption_announces_parts_and_stock_changes(): void
    {
        Event::fake([TicketActivityBroadcast::class, DashboardUpdated::class]);

        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 2]], 'rt-1')->assertCreated();

        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);
        Event::assertDispatched(
            TicketActivityBroadcast::class,
            fn (TicketActivityBroadcast $e): bool => $e->ticketId === $this->ticket->id
                && $e->activity === TicketActivityBroadcast::ACTIVITY_PARTS
                && $e->broadcastWith() === ['ticket_id' => $this->ticket->id, 'activity' => 'parts_consumption']
        );

        Event::assertDispatchedTimes(DashboardUpdated::class, 1);
        Event::assertDispatched(
            DashboardUpdated::class,
            fn (DashboardUpdated $e): bool => $e->reason === DashboardUpdated::REASON_STOCK
        );
    }

    public function test_a_failed_consumption_broadcasts_nothing(): void
    {
        Event::fake([TicketActivityBroadcast::class, DashboardUpdated::class]);

        $part = Part::factory()->create(['current_stock' => 1]);

        $this->consume([['part_id' => $part->id, 'quantity' => 5]], 'rt-2')->assertUnprocessable();

        Event::assertNotDispatched(TicketActivityBroadcast::class);
        Event::assertNotDispatched(DashboardUpdated::class);
    }

    public function test_a_replayed_idempotent_request_does_not_broadcast_again(): void
    {
        Event::fake([TicketActivityBroadcast::class, DashboardUpdated::class]);

        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 2]], 'rt-3')->assertCreated();
        $this->consume([['part_id' => $part->id, 'quantity' => 2]], 'rt-3')->assertCreated();

        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);
        Event::assertDispatchedTimes(DashboardUpdated::class, 1);
    }
}
