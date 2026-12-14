<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Models\Equipment;
use App\Models\EquipmentDowntimeEvent;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Explicit downtime periods: actual vs recorded times, concurrency invariant,
 * ticket lifecycle integration and authorization.
 */
final class EquipmentDowntimeTest extends FeatureTestCase
{
    use CreatesTickets;

    private Equipment $equipment;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->technician = $this->createTechnician();
    }

    private function ticketFor(?User $technician = null, array $attributes = []): Ticket
    {
        return $this->createTicket(array_merge([
            'equipment_id' => $this->equipment->id,
            'assigned_to' => ($technician ?? $this->technician)->id,
        ], $attributes));
    }

    private function start(Ticket $ticket, User $user, array $payload = []): TestResponse
    {
        return $this->withHeader('X-Auth-Token', (string) $user->api_token)
            ->postJson("/tickets/{$ticket->id}/downtime", $payload);
    }

    private function restore(Ticket $ticket, User $user, array $payload = []): TestResponse
    {
        return $this->withHeader('X-Auth-Token', (string) $user->api_token)
            ->postJson("/tickets/{$ticket->id}/downtime/restore", $payload);
    }

    // --- domain -----------------------------------------------------------

    public function test_starting_downtime_records_the_actual_time_and_actor(): void
    {
        $ticket = $this->ticketFor();

        $this->start($ticket, $this->technician, ['started_at' => '2026-12-01 08:30:00', 'notes' => 'Pump seized'])
            ->assertCreated()
            ->assertJsonPath('period.equipment_id', $this->equipment->id)
            ->assertJsonPath('period.active', true);

        $period = EquipmentDowntimePeriod::sole();
        $this->assertSame('2026-12-01 08:30:00', $period->started_at->toDateTimeString());
        $this->assertSame($this->technician->id, $period->started_by);
        // The system recording time is independent from the actual event time.
        $this->assertNotSame($period->started_at->toDateTimeString(), $period->created_at?->toDateTimeString());

        $event = EquipmentDowntimeEvent::sole();
        $this->assertSame(EquipmentDowntimeEvent::TYPE_STARTED, $event->event_type);
        $this->assertSame('2026-12-01 08:30:00', $event->occurred_at->toDateTimeString());
        $this->assertNotSame($event->occurred_at->toDateTimeString(), $event->recorded_at->toDateTimeString());
    }

    public function test_starting_defaults_to_now(): void
    {
        $ticket = $this->ticketFor();

        $this->start($ticket, $this->technician)->assertCreated();

        $period = EquipmentDowntimePeriod::sole();
        $this->assertLessThanOrEqual(60, (int) $period->started_at->diffInSeconds(now()));
    }

    public function test_a_future_start_is_rejected(): void
    {
        $ticket = $this->ticketFor();

        $this->start($ticket, $this->technician, ['started_at' => now()->addDay()->toDateTimeString()])
            ->assertUnprocessable();

        $this->assertSame(0, EquipmentDowntimePeriod::count());
    }

    public function test_preventive_tickets_have_no_downtime(): void
    {
        $ticket = $this->ticketFor(attributes: ['source' => 'preventive']);

        $this->start($ticket, $this->technician)->assertUnprocessable();
        $this->assertSame(0, EquipmentDowntimePeriod::count());
    }

    public function test_a_ticket_without_equipment_is_rejected(): void
    {
        $ticket = $this->createTicket(['assigned_to' => $this->technician->id]);

        $this->start($ticket, $this->technician)->assertUnprocessable();
    }

    public function test_an_equipment_cannot_have_two_active_downtimes(): void
    {
        $first = $this->ticketFor();
        $second = $this->ticketFor();

        $this->start($first, $this->technician)->assertCreated();
        $this->start($second, $this->technician)->assertUnprocessable();

        $this->assertSame(1, EquipmentDowntimePeriod::count());
        $this->assertSame(1, EquipmentDowntimePeriod::whereNotNull('active_equipment_id')->count());
    }

    public function test_restoring_service_records_the_event_and_clears_the_active_slot(): void
    {
        $ticket = $this->ticketFor();
        $this->start($ticket, $this->technician, ['started_at' => '2026-12-01 08:00:00'])->assertCreated();

        $this->restore($ticket, $this->technician, ['restored_at' => '2026-12-01 10:30:00', 'notes' => 'Seal replaced'])
            ->assertOk()
            ->assertJsonPath('period.active', false);

        $period = EquipmentDowntimePeriod::sole();
        $this->assertSame('2026-12-01 10:30:00', $period->restored_at?->toDateTimeString());
        $this->assertNull($period->active_equipment_id);
        $this->assertSame(150, $period->durationMinutes());

        // Both transitions are preserved and immutable.
        $types = EquipmentDowntimeEvent::orderBy('id')->pluck('event_type')->all();
        $this->assertSame([EquipmentDowntimeEvent::TYPE_STARTED, EquipmentDowntimeEvent::TYPE_RESTORED], $types);
    }

    public function test_restoration_cannot_precede_the_start(): void
    {
        $ticket = $this->ticketFor();
        $this->start($ticket, $this->technician, ['started_at' => '2026-12-01 10:00:00'])->assertCreated();

        $this->restore($ticket, $this->technician, ['restored_at' => '2026-12-01 09:00:00'])->assertUnprocessable();

        $this->assertNull(EquipmentDowntimePeriod::sole()->restored_at);
    }

    public function test_a_duplicate_restoration_is_rejected(): void
    {
        $ticket = $this->ticketFor();
        $this->start($ticket, $this->technician)->assertCreated();
        $this->restore($ticket, $this->technician)->assertOk();
        $this->restore($ticket, $this->technician)->assertUnprocessable();

        $this->assertSame(1, EquipmentDowntimeEvent::where('event_type', EquipmentDowntimeEvent::TYPE_RESTORED)->count());
    }

    // --- lifecycle --------------------------------------------------------

    public function test_a_ticket_cannot_be_closed_while_its_equipment_is_down(): void
    {
        $ticket = $this->ticketFor();
        $this->start($ticket, $this->technician)->assertCreated();

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/tickets/{$ticket->id}/close", ['actual_cost' => 10, 'force' => true])
            ->assertUnprocessable();

        $this->restore($ticket, $this->technician)->assertOk();

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/tickets/{$ticket->id}/close", ['actual_cost' => 10, 'force' => true])
            ->assertOk();
    }

    public function test_a_ticket_cannot_be_cancelled_while_its_equipment_is_down(): void
    {
        // Cancellation belongs to the reporting common user who owns the ticket.
        $reporter = $this->createRegularUser();
        $ticket = $this->ticketFor(attributes: ['user_id' => $reporter->id]);
        $this->start($ticket, $this->technician)->assertCreated();

        $this->withHeader('X-Auth-Token', (string) $reporter->api_token)
            ->postJson("/tickets/{$ticket->id}/cancel")
            ->assertUnprocessable();

        $this->restore($ticket, $this->technician)->assertOk();

        $this->withHeader('X-Auth-Token', (string) $reporter->api_token)
            ->postJson("/tickets/{$ticket->id}/cancel")
            ->assertOk();
    }

    public function test_a_ticket_can_have_multiple_historical_periods(): void
    {
        $ticket = $this->ticketFor();

        $this->start($ticket, $this->technician, ['started_at' => '2026-12-01 08:00:00'])->assertCreated();
        $this->restore($ticket, $this->technician, ['restored_at' => '2026-12-01 09:00:00'])->assertOk();
        $this->start($ticket, $this->technician, ['started_at' => '2026-12-02 08:00:00'])->assertCreated();

        $this->assertSame(2, EquipmentDowntimePeriod::where('ticket_id', $ticket->id)->count());

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->getJson("/tickets/{$ticket->id}/downtime")
            ->assertOk()
            ->assertJsonCount(2, 'periods')
            ->assertJsonPath('active.started_at', '2026-12-02T08:00:00+00:00');
    }

    // --- authorization ----------------------------------------------------

    public function test_the_assigned_technician_can_manage_downtime_but_a_colleague_cannot(): void
    {
        $other = $this->createTechnician();
        $ticket = $this->ticketFor();

        $this->start($ticket, $other)->assertForbidden();

        $this->start($ticket, $this->technician)->assertCreated();
    }

    public function test_an_administrator_can_manage_downtime(): void
    {
        $admin = $this->createAdmin();
        $ticket = $this->ticketFor();

        $this->start($ticket, $admin)->assertCreated();
        $this->restore($ticket, $admin)->assertOk();
    }

    public function test_operators_and_guests_cannot_manage_downtime(): void
    {
        $operator = $this->createRegularUser();
        $ticket = $this->ticketFor();

        $this->start($ticket, $operator)->assertForbidden();
        $this->flushHeaders();
        $this->postJson("/tickets/{$ticket->id}/downtime")->assertUnauthorized();
    }

    public function test_the_ui_renders_the_downtime_card(): void
    {
        $ticket = $this->ticketFor();

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->get("/ui/tickets/{$ticket->id}")
            ->assertOk()
            ->assertSee('id="downtimeCard"', false)
            ->assertSee('id="downtimeStartForm"', false);
    }
}
