<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\AssignOperatingCalendarAction;
use App\Actions\SaveOperatingCalendarAction;
use App\Models\Equipment;
use App\Models\EquipmentDowntimeEvent;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\Operating\OperatingCalendarRevision;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EquipmentAvailabilityCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Availability = (planned - downtime within planned) / planned, planned from
 * the operating-calendar resolver, downtime from actual period timestamps.
 */
final class EquipmentAvailabilityTest extends FeatureTestCase
{
    use CreatesTickets;

    private Equipment $equipment;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->admin = $this->createAdmin();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $shifts
     */
    private function calendar(array $shifts, string $timezone = 'UTC'): OperatingCalendar
    {
        return app(SaveOperatingCalendarAction::class)->create('Plant', $timezone, $shifts, [], $this->admin, null, '2025-12-01');
    }

    private function assign(OperatingCalendar $calendar, string $effectiveFrom = '2026-01-01'): void
    {
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, $effectiveFrom, $this->admin);
    }

    /** Monday 08:00-16:00 (480 planned minutes on 2026-01-05). */
    private function mondayCalendar(): OperatingCalendar
    {
        $calendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00']]);
        $this->assign($calendar);

        return $calendar;
    }

    private function downtime(string $startedAt, ?string $restoredAt): EquipmentDowntimePeriod
    {
        $ticket = $this->createTicket(['equipment_id' => $this->equipment->id]);

        return EquipmentDowntimePeriod::create([
            'equipment_id' => $this->equipment->id,
            'ticket_id' => $ticket->id,
            'started_at' => $startedAt,
            'restored_at' => $restoredAt,
            'active_equipment_id' => $restoredAt === null ? $this->equipment->id : null,
        ]);
    }

    /**
     * @return array{configured: bool, fully_configured: bool, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int, availability_percentage: float|null, availability_status: string, planned_intervals: list<array{start: string, end: string}>, downtime_intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    private function availability(string $from, string $to, string $timezone = 'UTC'): array
    {
        return app(EquipmentAvailabilityCalculator::class)->calculate(
            $this->equipment,
            CarbonImmutable::parse($from, $timezone),
            CarbonImmutable::parse($to, $timezone),
        );
    }

    private function as(User $user): self
    {
        $this->withHeader('X-Auth-Token', (string) $user->api_token);

        return $this;
    }

    // --- 6.1 basic calculation ---------------------------------------------

    public function test_480_planned_and_60_downtime_is_87_5_percent(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 09:00:00', '2026-01-05 10:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(EquipmentAvailabilityCalculator::STATUS_CALCULATED, $result['availability_status']);
        $this->assertSame(480, $result['planned_minutes']);
        $this->assertSame(60, $result['downtime_within_planned_minutes']);
        $this->assertSame(420, $result['available_minutes']);
        $this->assertSame(87.5, $result['availability_percentage']);
    }

    public function test_no_downtime_is_100_percent(): void
    {
        $this->mondayCalendar();

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(480, $result['available_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    public function test_downtime_equal_to_planned_time_is_zero_percent(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 08:00:00', '2026-01-05 16:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(0, $result['available_minutes']);
        $this->assertSame(0.0, $result['availability_percentage']);
    }

    // --- 6.2 downtime intersection ------------------------------------------

    public function test_downtime_outside_planned_interval_does_not_reduce_availability(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 16:00:00', '2026-01-05 18:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(0, $result['downtime_within_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
        $this->assertCount(1, $result['downtime_intervals']);
    }

    public function test_partially_overlapping_downtime_is_clipped(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 06:00:00', '2026-01-05 09:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(60, $result['downtime_within_planned_minutes']);
        $this->assertSame(87.5, $result['availability_percentage']);
    }

    public function test_downtime_spanning_intervals_and_a_non_operating_day_counts_only_planned_time(): void
    {
        $calendar = $this->calendar([
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00'],
            ['weekday' => 3, 'start_time' => '08:00', 'end_time' => '16:00'],
        ]);
        $this->assign($calendar);
        // Monday 12:00 -> Wednesday 12:00 spans non-operating Tuesday.
        $this->downtime('2026-01-05 12:00:00', '2026-01-07 12:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-08 00:00');

        $this->assertSame(960, $result['planned_minutes']);
        $this->assertSame(480, $result['downtime_within_planned_minutes']);
        $this->assertSame(50.0, $result['availability_percentage']);
    }

    // --- 6.3 overlapping downtime -------------------------------------------

    public function test_overlapping_and_adjacent_downtime_is_counted_once(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 09:00:00', '2026-01-05 11:00:00');
        $this->downtime('2026-01-05 10:00:00', '2026-01-05 12:00:00');
        $this->downtime('2026-01-05 12:00:00', '2026-01-05 13:00:00');
        // Ends exactly at the planned start: contributes nothing.
        $this->downtime('2026-01-05 06:00:00', '2026-01-05 08:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(240, $result['downtime_within_planned_minutes']);
        $this->assertSame(50.0, $result['availability_percentage']);
        $this->assertCount(2, $result['downtime_intervals']);
    }

    public function test_sub_minute_fragments_are_rounded_once_in_total(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-05 08:00:30', '2026-01-05 08:01:00');
        $this->downtime('2026-01-05 09:00:00', '2026-01-05 09:00:30');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(1, $result['downtime_within_planned_minutes']);
    }

    public function test_downtime_touching_the_range_boundaries_is_excluded(): void
    {
        $this->mondayCalendar();
        // Ends exactly at the range start / starts exactly at the range end.
        $this->downtime('2026-01-04 23:00:00', '2026-01-05 00:00:00');
        $this->downtime('2026-01-06 00:00:00', '2026-01-06 01:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(0, $result['downtime_within_planned_minutes']);
        $this->assertCount(0, $result['downtime_intervals']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    // --- 6.4 active downtime --------------------------------------------------

    public function test_active_downtime_ends_at_now(): void
    {
        $this->mondayCalendar();
        Carbon::setTestNow('2026-01-05 12:00:00');
        $this->downtime('2026-01-05 10:00:00', null);

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(120, $result['downtime_within_planned_minutes']);
        $this->assertSame(75.0, $result['availability_percentage']);
    }

    public function test_active_downtime_is_clipped_at_the_requested_end(): void
    {
        $this->mondayCalendar();
        Carbon::setTestNow('2026-01-05 12:00:00');
        $this->downtime('2026-01-05 10:00:00', null);

        $result = $this->availability('2026-01-05 00:00', '2026-01-05 11:00:00');

        $this->assertSame(60, $result['downtime_within_planned_minutes']);
    }

    public function test_active_downtime_is_never_counted_in_future_time(): void
    {
        $this->mondayCalendar();
        Carbon::setTestNow('2026-01-05 12:00:00');
        $this->downtime('2026-01-05 10:00:00', null);

        // Next Monday is fully in the future relative to the active period.
        $result = $this->availability('2026-01-12 00:00', '2026-01-13 00:00');

        $this->assertSame(0, $result['downtime_within_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    public function test_active_period_starting_after_the_range_is_excluded(): void
    {
        $this->mondayCalendar();
        Carbon::setTestNow('2026-01-07 12:00:00');
        $this->downtime('2026-01-06 10:00:00', null);

        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(0, $result['downtime_within_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    // --- 6.5 incomplete configuration -----------------------------------------

    public function test_no_assignment_is_not_configured(): void
    {
        $result = $this->availability('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(EquipmentAvailabilityCalculator::STATUS_NOT_CONFIGURED, $result['availability_status']);
        $this->assertNull($result['availability_percentage']);
        $this->assertSame(0, $result['planned_minutes']);
        $this->assertSame(0, $result['available_minutes']);
        $this->assertFalse($result['configured']);
    }

    public function test_partially_configured_range_has_null_percentage_but_keeps_known_minutes(): void
    {
        $calendar = $this->calendar([
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00'],
            ['weekday' => 2, 'start_time' => '08:00', 'end_time' => '16:00'],
        ]);
        $this->assign($calendar, '2026-01-06');
        $this->downtime('2026-01-06 08:00:00', '2026-01-06 09:00:00');

        $result = $this->availability('2026-01-05 00:00', '2026-01-07 00:00');

        $this->assertSame(EquipmentAvailabilityCalculator::STATUS_PARTIALLY_CONFIGURED, $result['availability_status']);
        $this->assertNull($result['availability_percentage']);
        $this->assertSame(480, $result['planned_minutes']);
        $this->assertSame(60, $result['downtime_within_planned_minutes']);
        $this->assertSame(420, $result['available_minutes']);
        $this->assertCount(1, $result['unconfigured_intervals']);
    }

    public function test_fully_configured_without_planned_time_has_null_percentage(): void
    {
        $this->mondayCalendar();
        $this->downtime('2026-01-06 08:00:00', '2026-01-06 10:00:00');

        // Tuesday: configured, but no shift.
        $result = $this->availability('2026-01-06 00:00', '2026-01-07 00:00');

        $this->assertSame(EquipmentAvailabilityCalculator::STATUS_NO_PLANNED_TIME, $result['availability_status']);
        $this->assertNull($result['availability_percentage']);
        $this->assertTrue($result['fully_configured']);
        $this->assertSame(0, $result['planned_minutes']);
    }

    // --- 6.6 timezone / DST -----------------------------------------------------

    public function test_spring_forward_intersects_utc_downtime_with_utc_planned_intervals(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts, 'Europe/Lisbon'));
        $this->downtime('2026-03-29 01:00:00', '2026-03-29 03:00:00');

        $result = $this->availability('2026-03-29 00:00', '2026-03-30 00:00', 'Europe/Lisbon');

        $this->assertSame(23 * 60, $result['planned_minutes']);
        $this->assertSame(120, $result['downtime_within_planned_minutes']);
        $this->assertSame(91.3, $result['availability_percentage']);
    }

    public function test_fall_back_intersects_utc_downtime_with_utc_planned_intervals(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts, 'Europe/Lisbon'));
        $this->downtime('2026-10-25 01:00:00', '2026-10-25 03:00:00');

        $result = $this->availability('2026-10-25 00:00', '2026-10-26 00:00', 'Europe/Lisbon');

        $this->assertSame(25 * 60, $result['planned_minutes']);
        $this->assertSame(120, $result['downtime_within_planned_minutes']);
        $this->assertSame(92.0, $result['availability_percentage']);
    }

    // --- 6.7 endpoint authorization and validation ------------------------------

    public function test_administrator_can_read_availability_without_modifying_records(): void
    {
        $this->mondayCalendar();
        $ticket = $this->createTicket(['equipment_id' => $this->equipment->id]);
        EquipmentDowntimePeriod::create([
            'equipment_id' => $this->equipment->id,
            'ticket_id' => $ticket->id,
            'started_at' => '2026-01-05 09:00:00',
            'restored_at' => '2026-01-05 10:00:00',
        ]);
        $before = [
            OperatingCalendarRevision::count(),
            EquipmentOperatingCalendarAssignment::count(),
            EquipmentDowntimePeriod::count(),
            EquipmentDowntimeEvent::count(),
            Ticket::count(),
            $ticket->fresh()?->opened_at?->toIso8601String(),
        ];

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/availability?from=2026-01-05&to=2026-01-06")
            ->assertOk()
            ->assertJsonPath('equipment_id', $this->equipment->id)
            ->assertJsonPath('availability_status', 'calculated')
            ->assertJsonPath('planned_minutes', 480)
            ->assertJsonPath('downtime_within_planned_minutes', 60)
            ->assertJsonPath('availability_percentage', 87.5);

        $this->assertSame($before, [
            OperatingCalendarRevision::count(),
            EquipmentOperatingCalendarAssignment::count(),
            EquipmentDowntimePeriod::count(),
            EquipmentDowntimeEvent::count(),
            Ticket::count(),
            $ticket->fresh()?->opened_at?->toIso8601String(),
        ]);
    }

    public function test_technician_can_read_availability(): void
    {
        $this->mondayCalendar();

        $this->as($this->createTechnician())
            ->getJson("/equipments/{$this->equipment->id}/availability?from=2026-01-05&to=2026-01-06")
            ->assertOk()
            ->assertJsonPath('availability_percentage', 100);
    }

    public function test_operator_is_forbidden_and_guest_is_unauthenticated(): void
    {
        $this->as($this->createRegularUser())
            ->getJson("/equipments/{$this->equipment->id}/availability?from=2026-01-05&to=2026-01-06")
            ->assertForbidden();

        $this->flushHeaders();
        $this->getJson("/equipments/{$this->equipment->id}/availability?from=2026-01-05&to=2026-01-06")
            ->assertUnauthorized();
    }

    public function test_invalid_ranges_are_rejected(): void
    {
        $url = "/equipments/{$this->equipment->id}/availability";

        $this->as($this->admin)->getJson("{$url}?from=not-a-date&to=2026-01-06")
            ->assertUnprocessable()->assertJsonValidationErrors('from');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-06&to=2026-01-05")
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-05&to=2026-01-05")
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-01&to=2027-06-01")
            ->assertUnprocessable();

        $this->as($this->admin)->getJson($url)
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
    }

    public function test_exactly_400_days_is_allowed(): void
    {
        $this->mondayCalendar();

        // 2026-01-01 -> 2027-02-05 is exactly 400 days.
        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/availability?from=2026-01-01&to=2027-02-05")
            ->assertOk()
            ->assertJsonPath('availability_status', 'calculated');
    }

    public function test_unknown_equipment_is_not_found(): void
    {
        $this->as($this->admin)
            ->getJson('/equipments/999999/availability?from=2026-01-05&to=2026-01-06')
            ->assertNotFound();
    }
}
