<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\AssignOperatingCalendarAction;
use App\Actions\SaveOperatingCalendarAction;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Operating\OperatingCalendar;
use App\Models\Room;
use App\Models\User;
use App\Services\EquipmentAvailabilityCalculator;
use App\Services\PortfolioEquipmentAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Portfolio availability is the planned-minutes-weighted aggregate of the
 * individually `calculated` equipment only; every other status is counted
 * and reported separately, never treated as zero availability.
 */
final class PortfolioEquipmentAvailabilityTest extends FeatureTestCase
{
    use CreatesTickets;

    private User $admin;

    private int $calendarSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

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
        return app(SaveOperatingCalendarAction::class)->create(
            'Plant '.(++$this->calendarSequence),
            $timezone,
            $shifts,
            [],
            $this->admin,
            null,
            '2025-12-01',
        );
    }

    /**
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $shifts
     * @param  array<string, mixed>  $equipmentAttributes
     */
    private function equipmentWithCalendar(
        array $shifts,
        string $effectiveFrom = '2026-01-01',
        string $timezone = 'UTC',
        array $equipmentAttributes = [],
    ): Equipment {
        $equipment = Equipment::factory()->create($equipmentAttributes);
        $calendar = $this->calendar($shifts, $timezone);
        app(AssignOperatingCalendarAction::class)->execute($equipment, $calendar, $effectiveFrom, $this->admin);

        return $equipment;
    }

    /**
     * Monday 08:00-16:00: 480 planned minutes on 2026-01-05.
     *
     * @param  array<string, mixed>  $equipmentAttributes
     */
    private function mondayEquipment(array $equipmentAttributes = []): Equipment
    {
        return $this->equipmentWithCalendar(
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00']],
            equipmentAttributes: $equipmentAttributes,
        );
    }

    private function downtime(Equipment $equipment, string $startedAt, ?string $restoredAt): EquipmentDowntimePeriod
    {
        $ticket = $this->createTicket(['equipment_id' => $equipment->id]);

        return EquipmentDowntimePeriod::create([
            'equipment_id' => $equipment->id,
            'ticket_id' => $ticket->id,
            'started_at' => $startedAt,
            'restored_at' => $restoredAt,
            'active_equipment_id' => $restoredAt === null ? $equipment->id : null,
        ]);
    }

    /**
     * @return array{from: string, to: string, scope: string, total_active_equipment: int, status_counts: array<string, int>, calculated_coverage_count: int, calculated_coverage_percentage: float|null, total_planned_minutes: int, total_downtime_within_planned_minutes: int, total_available_minutes: int, availability_percentage: float|null, lowest_availability_equipment: list<array{rank: int, equipment_id: int, name: string, serial: string|null, availability_percentage: float, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int}>}
     */
    private function portfolio(string $from, string $to): array
    {
        return app(PortfolioEquipmentAvailabilityService::class)->aggregate(
            CarbonImmutable::parse($from, 'UTC'),
            CarbonImmutable::parse($to, 'UTC'),
        );
    }

    private function as(User $user): self
    {
        $this->withHeader('X-Auth-Token', (string) $user->api_token);

        return $this;
    }

    // --- weighted aggregation -------------------------------------------------

    public function test_portfolio_percentage_is_weighted_by_planned_minutes_not_a_simple_average(): void
    {
        // A: 600 planned, 60 down -> 540 available (90%).
        $a = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '18:00']]);
        $this->downtime($a, '2026-01-05 09:00:00', '2026-01-05 10:00:00');
        // B: 60 planned, 30 down -> 30 available (50%).
        $b = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '09:00']]);
        $this->downtime($b, '2026-01-05 08:00:00', '2026-01-05 08:30:00');

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        // (540 + 30) / (600 + 60) * 100 = 86.36, not (90 + 50) / 2 = 70.
        $this->assertSame(86.36, $result['availability_percentage']);
        $this->assertSame(660, $result['total_planned_minutes']);
        $this->assertSame(90, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(570, $result['total_available_minutes']);
        $this->assertSame(2, $result['status_counts']['calculated']);
        $this->assertSame(2, $result['total_active_equipment']);
        $this->assertSame(2, $result['calculated_coverage_count']);
        $this->assertSame(100.0, $result['calculated_coverage_percentage']);
    }

    public function test_zero_and_hundred_percent_equipment_both_contribute_to_the_denominator(): void
    {
        $zero = $this->mondayEquipment();
        $this->downtime($zero, '2026-01-05 08:00:00', '2026-01-05 16:00:00');
        $this->mondayEquipment(); // 100%, no downtime.

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(960, $result['total_planned_minutes']);
        $this->assertSame(480, $result['total_available_minutes']);
        $this->assertSame(50.0, $result['availability_percentage']);
    }

    public function test_coverage_percentage_is_derived_from_calculated_and_active_counts(): void
    {
        $this->mondayEquipment();
        $this->mondayEquipment();
        Equipment::factory()->create(); // not_configured

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(3, $result['total_active_equipment']);
        $this->assertSame(2, $result['calculated_coverage_count']);
        $this->assertSame(66.67, $result['calculated_coverage_percentage']);
    }

    // --- status handling -------------------------------------------------------

    public function test_not_configured_equipment_is_counted_but_excluded_from_totals(): void
    {
        $this->mondayEquipment();
        Equipment::factory()->create();

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(['calculated' => 1, 'not_configured' => 1, 'partially_configured' => 0, 'no_planned_time' => 0], $result['status_counts']);
        $this->assertSame(480, $result['total_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
        $this->assertSame(50.0, $result['calculated_coverage_percentage']);
    }

    public function test_partially_configured_equipment_is_counted_but_excluded_from_totals(): void
    {
        $this->mondayEquipment();
        // Assigned from Tuesday: Monday of the range is uncovered.
        $partial = $this->equipmentWithCalendar(
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00'], ['weekday' => 2, 'start_time' => '08:00', 'end_time' => '16:00']],
            effectiveFrom: '2026-01-06',
        );
        $this->downtime($partial, '2026-01-06 08:00:00', '2026-01-06 10:00:00');

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-07 00:00');

        $this->assertSame(1, $result['status_counts']['partially_configured']);
        $this->assertSame(1, $result['status_counts']['calculated']);
        // Only the fully calculated equipment (Monday 480) is aggregated;
        // the partially configured equipment's known 480 must not leak in.
        $this->assertSame(480, $result['total_planned_minutes']);
        $this->assertSame(0, $result['total_downtime_within_planned_minutes']);
    }

    public function test_no_planned_time_equipment_is_counted_separately(): void
    {
        $this->mondayEquipment();

        // Tuesday: configured, but the calendar has no Tuesday shift.
        $result = $this->portfolio('2026-01-06 00:00', '2026-01-07 00:00');

        $this->assertSame(1, $result['status_counts']['no_planned_time']);
        $this->assertSame(0, $result['total_planned_minutes']);
        $this->assertNull($result['availability_percentage']);
    }

    public function test_portfolio_without_calculated_equipment_has_null_percentage(): void
    {
        $this->mondayEquipment(); // no_planned_time on Tuesday
        Equipment::factory()->create(); // not_configured

        $result = $this->portfolio('2026-01-06 00:00', '2026-01-07 00:00');

        $this->assertNull($result['availability_percentage']);
        $this->assertSame(0, $result['calculated_coverage_count']);
        $this->assertSame(0.0, $result['calculated_coverage_percentage']);
        $this->assertSame(0, $result['total_available_minutes']);
    }

    public function test_no_active_equipment_yields_zero_totals_and_null_percentages(): void
    {
        Equipment::factory()->create(['active' => false]);

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(0, $result['total_active_equipment']);
        $this->assertSame(['calculated' => 0, 'not_configured' => 0, 'partially_configured' => 0, 'no_planned_time' => 0], $result['status_counts']);
        $this->assertNull($result['availability_percentage']);
        $this->assertNull($result['calculated_coverage_percentage']);
    }

    public function test_inactive_and_soft_deleted_equipment_are_excluded_from_the_portfolio(): void
    {
        $this->mondayEquipment();
        $inactive = $this->mondayEquipment(['active' => false]);
        $this->downtime($inactive, '2026-01-05 08:00:00', '2026-01-05 16:00:00');
        $deleted = $this->mondayEquipment();
        $this->downtime($deleted, '2026-01-05 08:00:00', '2026-01-05 16:00:00');
        $deleted->delete();

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(1, $result['total_active_equipment']);
        $this->assertSame(480, $result['total_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    // --- lowest-availability ranking ----------------------------------------------

    public function test_lowest_availability_ranking_orders_by_percentage_with_ranks_and_values(): void
    {
        // Created in reverse ranking order: 100% first, 0% last.
        $hundred = $this->mondayEquipment(['name' => 'Hundred', 'serial' => 'SN-HUNDRED']);
        $fifty = $this->mondayEquipment(['name' => 'Fifty', 'serial' => 'SN-FIFTY']);
        $this->downtime($fifty, '2026-01-05 08:00:00', '2026-01-05 12:00:00');
        $zero = $this->mondayEquipment(['name' => 'Zero', 'serial' => 'SN-ZERO']);
        $this->downtime($zero, '2026-01-05 08:00:00', '2026-01-05 16:00:00');

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame([
            ['rank' => 1, 'equipment_id' => $zero->id, 'name' => 'Zero', 'serial' => 'SN-ZERO', 'availability_percentage' => 0.0, 'planned_minutes' => 480, 'downtime_within_planned_minutes' => 480, 'available_minutes' => 0],
            ['rank' => 2, 'equipment_id' => $fifty->id, 'name' => 'Fifty', 'serial' => 'SN-FIFTY', 'availability_percentage' => 50.0, 'planned_minutes' => 480, 'downtime_within_planned_minutes' => 240, 'available_minutes' => 240],
            ['rank' => 3, 'equipment_id' => $hundred->id, 'name' => 'Hundred', 'serial' => 'SN-HUNDRED', 'availability_percentage' => 100.0, 'planned_minutes' => 480, 'downtime_within_planned_minutes' => 0, 'available_minutes' => 480],
        ], $result['lowest_availability_equipment']);
    }

    public function test_ranking_excludes_every_non_calculated_status(): void
    {
        // Tuesday: configured but no planned time, plus never configured.
        $monday = $this->mondayEquipment();
        Equipment::factory()->create();

        $result = $this->portfolio('2026-01-06 00:00', '2026-01-07 00:00');

        $this->assertSame([], $result['lowest_availability_equipment']);
        $this->assertNull($result['availability_percentage']);

        $this->as($this->admin)
            ->getJson('/api/analytics/equipment-availability?from=2026-01-06&to=2026-01-07')
            ->assertOk()
            ->assertJsonPath('lowest_availability_equipment', []);

        // Monday-Tuesday: partially configured (assigned from Tuesday) only.
        $partial = $this->equipmentWithCalendar(
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00'], ['weekday' => 2, 'start_time' => '08:00', 'end_time' => '16:00']],
            effectiveFrom: '2026-01-06',
        );
        $this->downtime($partial, '2026-01-06 08:00:00', '2026-01-06 16:00:00');

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-07 00:00');

        $this->assertSame(1, $result['status_counts']['partially_configured']);
        // The Monday equipment is calculated over this range; the partially
        // configured one (its Tuesday is 0% if wrongly calculated) is excluded.
        $this->assertSame([(int) $monday->id], array_column($result['lowest_availability_equipment'], 'equipment_id'));
    }

    public function test_ranking_tie_breaks_by_equipment_id_and_caps_at_ten(): void
    {
        $equipment = [];

        for ($i = 0; $i < 12; $i++) {
            $equipment[] = $this->mondayEquipment();
        }

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertCount(10, $result['lowest_availability_equipment']);
        $this->assertSame(
            array_map(fn (Equipment $item): int => (int) $item->id, array_slice($equipment, 0, 10)),
            array_column($result['lowest_availability_equipment'], 'equipment_id'),
        );
        $this->assertSame(range(1, 10), array_column($result['lowest_availability_equipment'], 'rank'));

        // Repeated aggregation with unchanged fixtures is identical.
        $this->assertSame(
            $result['lowest_availability_equipment'],
            $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00')['lowest_availability_equipment'],
        );
    }

    public function test_ranking_accumulates_the_lowest_across_chunk_boundaries(): void
    {
        $calendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00']]);
        $assign = app(AssignOperatingCalendarAction::class);
        $room = Room::factory()->create();
        $category = EquipmentCategory::factory()->create();
        $created = [];

        for ($i = 0; $i < 101; $i++) {
            $item = Equipment::factory()->create([
                'serial' => "SN-RANK-{$i}",
                'room_id' => $room->id,
                'category_id' => $category->id,
            ]);
            $assign->execute($item, $calendar, '2026-01-01', $this->admin);
            $created[] = $item;
        }

        $this->downtime($created[0], '2026-01-05 08:00:00', '2026-01-05 12:00:00'); // 50%, first chunk
        $this->downtime($created[100], '2026-01-05 08:00:00', '2026-01-05 16:00:00'); // 0%, second chunk

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');
        $ranking = $result['lowest_availability_equipment'];

        $this->assertCount(10, $ranking);
        $this->assertSame((int) $created[100]->id, $ranking[0]['equipment_id']);
        $this->assertSame(0.0, $ranking[0]['availability_percentage']);
        $this->assertSame((int) $created[0]->id, $ranking[1]['equipment_id']);
        $this->assertSame(50.0, $ranking[1]['availability_percentage']);
        $this->assertSame(
            array_map(fn (Equipment $item): int => (int) $item->id, array_slice($created, 1, 8)),
            array_column(array_slice($ranking, 2), 'equipment_id'),
        );
        $this->assertSame(101, $result['status_counts']['calculated']);
    }

    public function test_ranking_values_match_the_individual_calculator_and_leave_totals_unchanged(): void
    {
        $a = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '18:00']]);
        $this->downtime($a, '2026-01-05 09:00:00', '2026-01-05 10:00:00'); // 600 planned, 90%
        $b = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '09:00']]);
        $this->downtime($b, '2026-01-05 08:00:00', '2026-01-05 08:30:00'); // 60 planned, 50%

        $from = CarbonImmutable::parse('2026-01-05 00:00', 'UTC');
        $to = CarbonImmutable::parse('2026-01-06 00:00', 'UTC');
        $calculator = app(EquipmentAvailabilityCalculator::class);
        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(86.36, $result['availability_percentage']);
        $this->assertSame(660, $result['total_planned_minutes']);
        $this->assertSame(90, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(570, $result['total_available_minutes']);
        $this->assertSame([(int) $b->id, (int) $a->id], array_column($result['lowest_availability_equipment'], 'equipment_id'));

        foreach ([$a, $b] as $item) {
            $individual = $calculator->calculate($item, $from, $to);
            $entry = collect($result['lowest_availability_equipment'])
                ->firstWhere('equipment_id', (int) $item->id);
            $this->assertNotNull($entry);
            $this->assertSame($individual['availability_percentage'], $entry['availability_percentage']);
            $this->assertSame($individual['planned_minutes'], $entry['planned_minutes']);
            $this->assertSame($individual['downtime_within_planned_minutes'], $entry['downtime_within_planned_minutes']);
            $this->assertSame($individual['available_minutes'], $entry['available_minutes']);
            $this->assertSame($item->serial, $entry['serial']);
        }
    }

    public function test_ranking_sorts_by_percentage_not_by_available_minutes(): void
    {
        // 600 planned, 300 down -> 50% with 300 available minutes.
        $big = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '18:00']]);
        $this->downtime($big, '2026-01-05 08:00:00', '2026-01-05 13:00:00');
        // 60 planned, no downtime -> 100% with only 60 available minutes.
        $small = $this->equipmentWithCalendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '09:00']]);

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame([(int) $big->id, (int) $small->id], array_column($result['lowest_availability_equipment'], 'equipment_id'));
    }

    public function test_ranking_excludes_inactive_and_soft_deleted_equipment(): void
    {
        $active = $this->mondayEquipment();
        $inactive = $this->mondayEquipment(['active' => false]);
        $this->downtime($inactive, '2026-01-05 08:00:00', '2026-01-05 16:00:00');
        $deleted = $this->mondayEquipment();
        $this->downtime($deleted, '2026-01-05 08:00:00', '2026-01-05 16:00:00');
        $deleted->delete();

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame([(int) $active->id], array_column($result['lowest_availability_equipment'], 'equipment_id'));
    }

    // --- calculation correctness -------------------------------------------------

    public function test_downtime_outside_planned_time_and_overlaps_do_not_reduce_the_aggregate(): void
    {
        $equipment = $this->mondayEquipment();
        $this->downtime($equipment, '2026-01-05 16:00:00', '2026-01-05 18:00:00'); // outside planned
        $this->downtime($equipment, '2026-01-05 09:00:00', '2026-01-05 11:00:00');
        $this->downtime($equipment, '2026-01-05 10:00:00', '2026-01-05 12:00:00'); // overlapping

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(180, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(300, $result['total_available_minutes']);
        $this->assertSame(62.5, $result['availability_percentage']);
    }

    public function test_active_downtime_is_capped_at_now_in_the_aggregate(): void
    {
        $equipment = $this->mondayEquipment();
        Carbon::setTestNow('2026-01-05 12:00:00');
        $this->downtime($equipment, '2026-01-05 10:00:00', null);

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(120, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(75.0, $result['availability_percentage']);
    }

    public function test_effective_dated_assignments_and_revisions_are_respected(): void
    {
        // Assignment change: Monday 480 from Jan 5, then Monday 240 from Jan 12.
        $byAssignment = $this->mondayEquipment();
        $shortCalendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00']]);
        app(AssignOperatingCalendarAction::class)->execute($byAssignment, $shortCalendar, '2026-01-12', $this->admin);

        // Revision change on the same calendar: same effective dates, same result.
        $byRevisionEquipment = Equipment::factory()->create();
        $calendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00']]);
        app(AssignOperatingCalendarAction::class)->execute($byRevisionEquipment, $calendar, '2026-01-01', $this->admin);
        app(SaveOperatingCalendarAction::class)->createRevision(
            $calendar,
            'UTC',
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00']],
            [],
            $this->admin,
            '2026-01-12',
        );

        // Range covers Mondays Jan 5 (480) and Jan 12 (240) for each equipment.
        $result = $this->portfolio('2026-01-05 00:00', '2026-01-14 00:00');

        $this->assertSame(1440, $result['total_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    public function test_dst_spring_forward_planned_time_is_preserved_in_the_aggregate(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $equipment = $this->equipmentWithCalendar($shifts, timezone: 'Europe/Lisbon');
        $this->downtime($equipment, '2026-03-29 01:00:00', '2026-03-29 03:00:00');

        // The Lisbon local day 2026-03-29 is [00:00Z, 23:00Z) (spring forward).
        $result = $this->portfolio('2026-03-29 00:00', '2026-03-29 23:00');

        $this->assertSame(23 * 60, $result['total_planned_minutes']);
        $this->assertSame(120, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(91.3, $result['availability_percentage']);
    }

    public function test_fall_back_dst_planned_time_is_preserved_in_the_aggregate(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $equipment = $this->equipmentWithCalendar($shifts, timezone: 'Europe/Lisbon');
        $this->downtime($equipment, '2026-10-25 01:00:00', '2026-10-25 03:00:00');

        // The Lisbon local day 2026-10-25 is [2026-10-24 23:00Z, 2026-10-26 00:00Z) (fall back).
        $result = $this->portfolio('2026-10-24 23:00', '2026-10-26 00:00');

        $this->assertSame(25 * 60, $result['total_planned_minutes']);
        $this->assertSame(120, $result['total_downtime_within_planned_minutes']);
        $this->assertSame(92.0, $result['availability_percentage']);
    }

    public function test_totals_accumulate_across_chunk_boundaries(): void
    {
        $calendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '16:00']]);
        $assign = app(AssignOperatingCalendarAction::class);
        $room = Room::factory()->create();
        $category = EquipmentCategory::factory()->create();

        for ($i = 0; $i < 101; $i++) {
            $equipment = Equipment::factory()->create([
                'serial' => "SN-{$i}",
                'room_id' => $room->id,
                'category_id' => $category->id,
            ]);
            $assign->execute($equipment, $calendar, '2026-01-01', $this->admin);
        }

        $result = $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(101, $result['total_active_equipment']);
        $this->assertSame(101, $result['status_counts']['calculated']);
        $this->assertSame(101 * 480, $result['total_planned_minutes']);
        $this->assertSame(100.0, $result['availability_percentage']);
    }

    public function test_batch_calculation_matches_single_calculation_for_mixed_timezones_and_assignments(): void
    {
        $allDays = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '08:00', 'end_time' => '16:00'], range(1, 7));

        // Lisbon equipment with downtime.
        $lisbon = $this->equipmentWithCalendar($allDays, timezone: 'Europe/Lisbon');
        $this->downtime($lisbon, '2026-03-29 10:00:00', '2026-03-29 11:00:00');

        // UTC equipment, no downtime.
        $utc = $this->equipmentWithCalendar($allDays);

        // Assignment switches from a Lisbon calendar to a UTC calendar mid-range.
        $switching = $this->equipmentWithCalendar($allDays, timezone: 'Europe/Lisbon');
        $utcCalendar = $this->calendar([['weekday' => 7, 'start_time' => '09:00', 'end_time' => '12:00']]);
        app(AssignOperatingCalendarAction::class)->execute($switching, $utcCalendar, '2026-03-30', $this->admin);

        // Never configured.
        $unconfigured = Equipment::factory()->create();

        $from = CarbonImmutable::parse('2026-03-28 00:00', 'UTC');
        $to = CarbonImmutable::parse('2026-04-02 00:00', 'UTC');
        $calculator = app(EquipmentAvailabilityCalculator::class);
        $batch = $calculator->calculateMany(collect([$lisbon, $utc, $switching, $unconfigured]), $from, $to);

        foreach ([$lisbon, $utc, $switching, $unconfigured] as $equipment) {
            $this->assertSame(
                $calculator->calculate($equipment, $from, $to),
                $batch[$equipment->id],
                "Batch result must match the single calculation for equipment {$equipment->id}.",
            );
        }
    }

    public function test_reversed_range_exceeding_the_maximum_is_rejected_by_the_service(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->portfolio('2027-06-01 00:00', '2026-01-01 00:00');
    }

    // --- query behaviour -----------------------------------------------------------

    public function test_query_count_does_not_grow_with_portfolio_size_within_a_batch(): void
    {
        $this->mondayEquipment();
        $this->mondayEquipment();

        $small = $this->measureQueries(fn (): array => $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00'));

        for ($i = 0; $i < 8; $i++) {
            $this->mondayEquipment();
        }

        $larger = $this->measureQueries(fn (): array => $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00'));

        $this->assertGreaterThan(0, $small);
        $this->assertSame($small, $larger, 'Queries must be bounded by batch, not by equipment count.');
    }

    public function test_assets_and_maintenance_connections_are_queried_independently_without_joins(): void
    {
        $equipment = $this->mondayEquipment();
        $this->downtime($equipment, '2026-01-05 09:00:00', '2026-01-05 10:00:00');

        $logs = $this->measureConnectionLogs(fn (): array => $this->portfolio('2026-01-05 00:00', '2026-01-06 00:00'));

        $maintenanceSql = implode(' ', array_column($logs['maintenance'], 'query'));
        $assetsSql = implode(' ', array_column($logs['assets'], 'query'));

        $this->assertStringContainsString('equipment_downtime_periods', $maintenanceSql);
        $this->assertStringContainsString('equipment_operating_calendar_assignments', $assetsSql);
        $this->assertStringNotContainsString('join', strtolower($maintenanceSql));
        $this->assertStringNotContainsString('join', strtolower($assetsSql));
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function measureQueries(callable $callback): int
    {
        $logs = $this->measureConnectionLogs($callback);

        return count($logs['assets']) + count($logs['maintenance']);
    }

    /**
     * Runs the callback with only its own queries captured, per connection.
     *
     * @param  callable(): mixed  $callback
     * @return array{assets: list<array{query: string}>, maintenance: list<array{query: string}>}
     */
    private function measureConnectionLogs(callable $callback): array
    {
        $connections = ['assets', 'maintenance'];

        foreach ($connections as $connection) {
            DB::connection($connection)->enableQueryLog();
            DB::connection($connection)->flushQueryLog();
        }

        try {
            $callback();
        } finally {
            $logs = [];
            foreach ($connections as $connection) {
                $logs[$connection] = DB::connection($connection)->getQueryLog();
                DB::connection($connection)->flushQueryLog();
                DB::connection($connection)->disableQueryLog();
            }
        }

        return $logs;
    }

    // --- endpoint authorization and validation ---------------------------------------

    public function test_administrator_can_read_portfolio_availability(): void
    {
        $equipment = $this->mondayEquipment();
        $this->downtime($equipment, '2026-01-05 09:00:00', '2026-01-05 10:00:00');

        $this->as($this->admin)
            ->getJson('/api/analytics/equipment-availability?from=2026-01-05&to=2026-01-06')
            ->assertOk()
            ->assertJsonPath('from', '2026-01-05T00:00:00+00:00')
            ->assertJsonPath('to', '2026-01-06T00:00:00+00:00')
            ->assertJsonPath('scope', 'active')
            ->assertJsonPath('total_active_equipment', 1)
            ->assertJsonPath('status_counts.calculated', 1)
            ->assertJsonPath('calculated_coverage_count', 1)
            ->assertJsonPath('calculated_coverage_percentage', 100)
            ->assertJsonPath('total_planned_minutes', 480)
            ->assertJsonPath('total_downtime_within_planned_minutes', 60)
            ->assertJsonPath('total_available_minutes', 420)
            ->assertJsonPath('availability_percentage', 87.5)
            ->assertJsonPath('lowest_availability_equipment.0.rank', 1)
            ->assertJsonPath('lowest_availability_equipment.0.equipment_id', $equipment->id)
            ->assertJsonPath('lowest_availability_equipment.0.name', $equipment->name)
            ->assertJsonPath('lowest_availability_equipment.0.serial', $equipment->serial)
            ->assertJsonPath('lowest_availability_equipment.0.availability_percentage', 87.5)
            ->assertJsonPath('lowest_availability_equipment.0.planned_minutes', 480)
            ->assertJsonPath('lowest_availability_equipment.0.downtime_within_planned_minutes', 60)
            ->assertJsonPath('lowest_availability_equipment.0.available_minutes', 420);
    }

    public function test_technician_and_operator_cannot_read_portfolio_availability(): void
    {
        $this->as($this->createTechnician())
            ->getJson('/api/analytics/equipment-availability?from=2026-01-05&to=2026-01-06')
            ->assertForbidden();

        $this->as($this->createRegularUser())
            ->getJson('/api/analytics/equipment-availability?from=2026-01-05&to=2026-01-06')
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/analytics/equipment-availability?from=2026-01-05&to=2026-01-06')
            ->assertUnauthorized();
    }

    public function test_invalid_ranges_are_rejected(): void
    {
        $url = '/api/analytics/equipment-availability';

        $this->as($this->admin)->getJson("{$url}?from=not-a-date&to=2026-01-06")
            ->assertUnprocessable()->assertJsonValidationErrors('from');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-06&to=2026-01-05")
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-05&to=2026-01-05")
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->as($this->admin)->getJson("{$url}?from=2026-01-01&to=2027-06-01")
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->as($this->admin)->getJson($url)
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
    }

    public function test_exactly_400_days_is_allowed(): void
    {
        $this->mondayEquipment();

        // 2026-01-01 -> 2027-02-05 is exactly 400 days.
        $this->as($this->admin)
            ->getJson('/api/analytics/equipment-availability?from=2026-01-01&to=2027-02-05')
            ->assertOk()
            ->assertJsonPath('status_counts.calculated', 1);
    }
}
