<?php

declare(strict_types=1);

namespace Tests\Feature\Maintenance;

use App\Actions\AssignOperatingCalendarAction;
use App\Actions\SaveOperatingCalendarAction;
use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\User;
use App\Services\EquipmentOperatingScheduleResolver;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Base\FeatureTestCase;

/**
 * Operating calendars: weekly shifts, exceptions, revisions, assignments and
 * the planned-time resolver (timezone/DST aware).
 */
final class OperatingCalendarTest extends FeatureTestCase
{
    private Equipment $equipment;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->admin = $this->createAdmin();
    }

    /**
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $shifts
     * @param  list<array{date: string, is_closed?: bool, intervals?: list<array{start_time: string, end_time: string}>}>  $exceptions
     */
    private function calendar(array $shifts, array $exceptions = [], string $timezone = 'UTC', ?string $effectiveFrom = null): OperatingCalendar
    {
        // Default the revision before the test assignments so history resolves.
        return app(SaveOperatingCalendarAction::class)->create('Plant schedule', $timezone, $shifts, $exceptions, $this->admin, null, $effectiveFrom ?? '2025-12-01');
    }

    private function assign(OperatingCalendar $calendar, string $from = '2026-01-01'): void
    {
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, $from, $this->admin);
    }

    /**
     * @return array{configured: bool, minutes: int, intervals: list<array{start: string, end: string}>}
     */
    private function resolve(string $from, string $to, string $timezone = 'UTC'): array
    {
        return app(EquipmentOperatingScheduleResolver::class)->resolve(
            $this->equipment,
            Carbon::parse($from, $timezone),
            Carbon::parse($to, $timezone),
        );
    }

    private function weekdays(string $start = '08:00', string $end = '17:00'): array
    {
        return array_map(fn (int $day): array => ['weekday' => $day, 'start_time' => $start, 'end_time' => $end], range(1, 5));
    }

    // --- definitions and validation ---------------------------------------

    public function test_a_calendar_is_created_with_an_immutable_first_revision(): void
    {
        $calendar = $this->calendar($this->weekdays());

        $this->assertSame('assets', $calendar->getConnectionName());
        $this->assertSame(1, $calendar->current_revision);
        $this->assertSame(1, $calendar->revisions()->count());
        $this->assertSame(5, $calendar->revisions()->first()->shifts()->count());
        $this->assertSame($this->admin->id, $calendar->created_by);
    }

    public function test_an_invalid_timezone_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->calendar($this->weekdays(), [], 'Mars/Olympus');
    }

    public function test_an_invalid_time_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->calendar([['weekday' => 1, 'start_time' => '8:00', 'end_time' => '17:00']]);
    }

    public function test_overlapping_shifts_on_the_same_day_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->calendar([
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['weekday' => 1, 'start_time' => '11:00', 'end_time' => '15:00'],
        ]);
    }

    public function test_an_overnight_shift_overlapping_the_next_morning_shift_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->calendar([
            ['weekday' => 1, 'start_time' => '22:00', 'end_time' => '06:00'],
            ['weekday' => 2, 'start_time' => '04:00', 'end_time' => '08:00'],
        ]);
    }

    public function test_a_new_revision_does_not_change_the_previous_one(): void
    {
        $calendar = $this->calendar($this->weekdays('08:00', '17:00'), [], 'UTC', '2026-01-01');
        $this->assign($calendar);

        app(SaveOperatingCalendarAction::class)->createRevision(
            $calendar,
            'UTC',
            $this->weekdays('06:00', '14:00'),
            [],
            $this->admin,
            '2026-01-08',
        );

        $calendar->refresh();
        $this->assertSame(2, $calendar->current_revision);
        $this->assertSame(5, $calendar->revisions()->where('revision', 1)->first()->shifts()->count());
        $this->assertSame('17:00', substr((string) $calendar->revisions()->where('revision', 1)->first()->shifts()->first()->end_time, 0, 5));
        $this->assertSame('14:00', substr((string) $calendar->revisions()->where('revision', 2)->first()->shifts()->first()->end_time, 0, 5));

        // The revision starts on Thursday: Mon-Wed keep 9 h, Thu-Fri use 8 h.
        $this->assertSame((3 * 9 + 2 * 8) * 60, $this->resolve('2026-01-05 00:00', '2026-01-10 00:00')['minutes']);
        $this->assertSame(40 * 60, $this->resolve('2026-01-12 00:00', '2026-01-17 00:00')['minutes']);
    }

    // --- assignments ------------------------------------------------------

    public function test_assigning_a_calendar_closes_the_previous_assignment(): void
    {
        $first = $this->calendar($this->weekdays());
        $second = $this->calendar($this->weekdays('06:00', '14:00'));

        $this->assign($first, '2026-01-01');
        $this->assign($second, '2026-01-10');

        $assignments = EquipmentOperatingCalendarAssignment::orderBy('effective_from')->get();
        $this->assertCount(2, $assignments);
        $this->assertSame('2026-01-09', $assignments[0]->effective_to?->toDateString());
        $this->assertNull($assignments[1]->effective_to);
    }

    public function test_two_assignments_on_the_same_date_are_rejected(): void
    {
        $first = $this->calendar($this->weekdays());
        $second = $this->calendar($this->weekdays());

        $this->assign($first, '2026-01-01');

        $this->expectException(ValidationException::class);

        $this->assign($second, '2026-01-01');
    }

    public function test_a_future_assignment_bounds_the_current_one(): void
    {
        $first = $this->calendar($this->weekdays());
        $second = $this->calendar($this->weekdays());

        $this->assign($second, '2026-02-01');
        $this->assign($first, '2026-01-01');

        $current = EquipmentOperatingCalendarAssignment::orderBy('effective_from')->first();
        $this->assertSame('2026-01-31', $current->effective_to?->toDateString());
    }

    public function test_an_inactive_calendar_cannot_be_assigned(): void
    {
        $calendar = $this->calendar($this->weekdays());
        $calendar->update(['active' => false]);

        $this->expectException(ValidationException::class);

        $this->assign($calendar->refresh());
    }

    // --- resolver ---------------------------------------------------------

    public function test_weekly_operating_minutes(): void
    {
        $this->assign($this->calendar($this->weekdays()));

        // Monday to Friday, 9 h each, in one UTC week.
        $this->assertSame(45 * 60, $this->resolve('2026-01-05 00:00', '2026-01-12 00:00')['minutes']);
    }

    public function test_multiple_shifts_per_day(): void
    {
        $shifts = array_merge(
            array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '06:00', 'end_time' => '14:00'], range(1, 5)),
            array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '14:00', 'end_time' => '22:00'], range(1, 5)),
        );
        $this->assign($this->calendar($shifts));

        $this->assertSame(16 * 5 * 60, $this->resolve('2026-01-05 00:00', '2026-01-12 00:00')['minutes']);
    }

    public function test_overnight_shifts(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '22:00', 'end_time' => '06:00'], range(1, 5));
        $this->assign($this->calendar($shifts));

        // Five 8-hour night shifts starting Monday..Friday.
        $this->assertSame(5 * 8 * 60, $this->resolve('2026-01-05 00:00', '2026-01-12 00:00')['minutes']);
    }

    public function test_continuous_operation(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts));

        $this->assertSame(7 * 24 * 60, $this->resolve('2026-01-05 00:00', '2026-01-12 00:00')['minutes']);
    }

    public function test_adjacent_shifts_are_not_double_counted(): void
    {
        $shifts = [
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '16:00'],
        ];
        $this->assign($this->calendar($shifts));

        $result = $this->resolve('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertSame(8 * 60, $result['minutes']);
        $this->assertCount(1, $result['intervals']);
    }

    public function test_the_range_is_clipped(): void
    {
        $this->assign($this->calendar($this->weekdays()));

        $this->assertSame(120, $this->resolve('2026-01-05 10:00', '2026-01-05 12:00')['minutes']);
    }

    public function test_equipment_without_a_calendar_is_unconfigured(): void
    {
        $result = $this->resolve('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertFalse($result['configured']);
        $this->assertSame(0, $result['minutes']);
    }

    public function test_a_closed_date_overrides_the_weekly_pattern(): void
    {
        $this->assign($this->calendar($this->weekdays(), [
            ['date' => '2026-01-05', 'is_closed' => true],
        ]));

        // Tuesday..Friday remain (4 × 9 h).
        $this->assertSame(4 * 9 * 60, $this->resolve('2026-01-05 00:00', '2026-01-10 00:00')['minutes']);
    }

    public function test_a_special_operating_date_can_add_weekend_hours(): void
    {
        $this->assign($this->calendar($this->weekdays(), [
            ['date' => '2026-01-10', 'is_closed' => false, 'intervals' => [['start_time' => '10:00', 'end_time' => '12:00']]],
        ]));

        // Saturday is not in the weekly pattern but the exception opens it.
        $this->assertSame(120, $this->resolve('2026-01-10 00:00', '2026-01-11 00:00')['minutes']);
    }

    public function test_an_assignment_change_mid_range_is_honoured(): void
    {
        $open = $this->calendar(array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7)));
        $closed = $this->calendar([]);

        $this->assign($open, '2026-01-01');
        $this->assign($closed, '2026-01-03');

        $this->assertSame(2 * 24 * 60, $this->resolve('2026-01-01 00:00', '2026-01-05 00:00')['minutes']);
    }

    // --- configuration coverage ------------------------------------------

    public function test_a_fully_configured_range_has_no_unconfigured_intervals(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts));

        $result = $this->resolve('2026-01-05 00:00', '2026-01-08 00:00');

        $this->assertTrue($result['configured']);
        $this->assertTrue($result['fully_configured']);
        $this->assertSame([], $result['unconfigured_intervals']);
    }

    public function test_a_partially_configured_range_reports_its_gaps(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts), '2026-01-03');

        $result = $this->resolve('2026-01-01 00:00', '2026-01-05 00:00');

        $this->assertTrue($result['configured']);
        $this->assertFalse($result['fully_configured']);
        $this->assertSame(2 * 24 * 60, $result['minutes']);
        $this->assertCount(1, $result['unconfigured_intervals']);
        $this->assertSame('2026-01-01T00:00:00+00:00', $result['unconfigured_intervals'][0]['start']);
        $this->assertSame('2026-01-03T00:00:00+00:00', $result['unconfigured_intervals'][0]['end']);
    }

    public function test_unconfigured_equipment_reports_the_whole_range_as_unconfigured(): void
    {
        $result = $this->resolve('2026-01-05 00:00', '2026-01-06 00:00');

        $this->assertFalse($result['configured']);
        $this->assertFalse($result['fully_configured']);
        $this->assertSame(0, $result['minutes']);
        $this->assertCount(1, $result['unconfigured_intervals']);
    }

    // --- DST --------------------------------------------------------------

    public function test_spring_forward_loses_one_hour(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts, [], 'Europe/Lisbon'));

        $result = $this->resolve('2026-03-29 00:00', '2026-03-30 00:00', 'Europe/Lisbon');

        // 01:00 WET jumps to 02:00 WEST: 23 real hours.
        $this->assertSame(23 * 60, $result['minutes']);
    }

    public function test_fall_back_gains_one_hour(): void
    {
        $shifts = array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));
        $this->assign($this->calendar($shifts, [], 'Europe/Lisbon'));

        $result = $this->resolve('2026-10-25 00:00', '2026-10-26 00:00', 'Europe/Lisbon');

        // 02:00 WEST falls back to 01:00 WET: 25 real hours.
        $this->assertSame(25 * 60, $result['minutes']);
    }
}
