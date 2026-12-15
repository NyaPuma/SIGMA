<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\AssignOperatingCalendarAction;
use App\Actions\SaveOperatingCalendarAction;
use App\Models\Equipment;
use App\Models\Operating\OperatingCalendar;
use App\Models\User;
use Tests\Base\FeatureTestCase;

/**
 * HTTP integration of operating calendars, assignments and the planned-time
 * resolver. Domain rules live in OperatingCalendarTest; this covers access.
 */
final class OperatingCalendarApiTest extends FeatureTestCase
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
     * @param  list<array{weekday: int, start_time: string, end_time: string}>|null  $shifts
     */
    private function calendar(?array $shifts = null, string $timezone = 'UTC'): OperatingCalendar
    {
        $shifts ??= array_map(fn (int $d): array => ['weekday' => $d, 'start_time' => '00:00', 'end_time' => '00:00'], range(1, 7));

        // Effective before any test date so historical ranges resolve.
        return app(SaveOperatingCalendarAction::class)->create('Plant', $timezone, $shifts, [], $this->admin, null, '2025-12-01');
    }

    private function as(User $user, array $headers = []): self
    {
        $this->withHeader('X-Auth-Token', (string) $user->api_token);

        return $this;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Two shifts',
            'timezone' => 'Europe/Lisbon',
            'shifts' => [
                ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '17:00'],
                ['weekday' => 2, 'start_time' => '22:00', 'end_time' => '06:00'],
            ],
            'exceptions' => [
                ['date' => '2026-12-25', 'is_closed' => true, 'notes' => 'Christmas'],
            ],
        ], $overrides);
    }

    // --- calendar management ---------------------------------------------

    public function test_an_administrator_can_manage_calendars(): void
    {
        $this->as($this->admin, [])
            ->postJson('/admin/operating-calendars', $this->payload())
            ->assertCreated()
            ->assertJsonPath('calendar.current_revision', 1)
            ->assertJsonPath('calendar.timezone', 'Europe/Lisbon');

        $calendar = OperatingCalendar::sole();

        $this->as($this->admin)
            ->getJson('/admin/operating-calendars?q=Two')
            ->assertOk()
            ->assertJsonPath('calendars.data.0.id', $calendar->id);

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('calendar.name', 'Renamed');

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}/active", ['active' => false])
            ->assertOk()
            ->assertJsonPath('calendar.active', false);

        $this->as($this->admin)
            ->getJson("/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertJsonCount(1, 'calendar.revisions');
    }

    public function test_a_new_revision_is_created_and_old_ones_are_kept(): void
    {
        $calendar = $this->calendar();

        $this->as($this->admin)
            ->postJson("/admin/operating-calendars/{$calendar->id}/revisions", [
                'timezone' => 'UTC',
                'effective_from' => '2026-12-20',
                'shifts' => [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00']],
                'exceptions' => [],
            ])
            ->assertCreated()
            ->assertJsonPath('calendar.current_revision', 2);

        $this->assertSame(2, $calendar->fresh()->revisions()->count());
    }

    public function test_invalid_inputs_are_rejected(): void
    {
        $this->as($this->admin)
            ->postJson('/admin/operating-calendars', $this->payload(['timezone' => 'Not/AZone']))
            ->assertUnprocessable()->assertJsonValidationErrors('timezone');

        $this->as($this->admin)
            ->postJson('/admin/operating-calendars', $this->payload([
                'shifts' => [
                    ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
                    ['weekday' => 1, 'start_time' => '11:00', 'end_time' => '15:00'],
                ],
            ]))
            ->assertUnprocessable();

        $this->as($this->admin)
            ->postJson('/admin/operating-calendars', $this->payload(['shifts' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors('shifts');
    }

    // --- metadata ---------------------------------------------------------

    public function test_metadata_updates_do_not_touch_revisions_or_assignments(): void
    {
        $calendar = $this->calendar();
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, '2026-01-01', $this->admin);

        $calendar->load(['revisions.shifts', 'revisions.exceptions', 'assignments']);
        $revision = $calendar->revisions->sole();
        $assignment = $calendar->assignments->sole();
        $revisionSnapshot = [
            'id' => $revision->id,
            'revision' => $revision->revision,
            'timezone' => $revision->timezone,
            'effective_from' => $revision->effective_from->toDateString(),
            'shifts' => $revision->shifts->map(fn ($shift): array => [$shift->weekday, $shift->start_time, $shift->end_time])->all(),
            'exceptions' => $revision->exceptions->count(),
        ];
        $assignmentSnapshot = [$assignment->id, $assignment->equipment_id, $assignment->effective_from->toDateString()];

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", [
                'name' => 'Factory Operating Schedule',
                'description' => 'Standard operating hours for the main production facility.',
            ])
            ->assertOk()
            ->assertJsonPath('calendar.name', 'Factory Operating Schedule')
            ->assertJsonPath('calendar.description', 'Standard operating hours for the main production facility.');

        $fresh = $calendar->fresh();
        $this->assertSame('Factory Operating Schedule', $fresh->name);
        $this->assertSame('Standard operating hours for the main production facility.', $fresh->description);
        $this->assertSame('UTC', $fresh->timezone);
        $this->assertSame($calendar->current_revision, $fresh->current_revision);
        $this->assertSame(1, $fresh->revisions()->count());

        $reloaded = $fresh->load(['revisions.shifts', 'revisions.exceptions', 'assignments']);
        $this->assertSame($revisionSnapshot, [
            'id' => $reloaded->revisions->sole()->id,
            'revision' => $reloaded->revisions->sole()->revision,
            'timezone' => $reloaded->revisions->sole()->timezone,
            'effective_from' => $reloaded->revisions->sole()->effective_from->toDateString(),
            'shifts' => $reloaded->revisions->sole()->shifts->map(fn ($shift): array => [$shift->weekday, $shift->start_time, $shift->end_time])->all(),
            'exceptions' => $reloaded->revisions->sole()->exceptions->count(),
        ]);
        $this->assertSame($assignmentSnapshot, [
            $reloaded->assignments->sole()->id,
            $reloaded->assignments->sole()->equipment_id,
            $reloaded->assignments->sole()->effective_from->toDateString(),
        ]);
    }

    public function test_an_empty_description_is_cleared_to_null(): void
    {
        $calendar = $this->calendar();
        $calendar->update(['description' => 'Temporary']);

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['description' => ''])
            ->assertOk()
            ->assertJsonPath('calendar.description', null);

        $this->assertNull($calendar->fresh()->description);

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['description' => '   '])
            ->assertOk()
            ->assertJsonPath('calendar.description', null);

        $this->assertNull($calendar->fresh()->description);
    }

    public function test_invalid_metadata_is_rejected(): void
    {
        $calendar = $this->calendar();

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => ['array']])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => str_repeat('a', 121)])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->as($this->admin)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['description' => str_repeat('a', 1001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description');

        $this->assertSame('Plant', $calendar->fresh()->name);
    }

    public function test_metadata_updates_are_restricted_to_administrators(): void
    {
        $technician = $this->createTechnician();
        $operator = $this->createRegularUser();
        $calendar = $this->calendar();

        $this->as($technician)->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => 'Nope'])->assertForbidden();
        $this->as($operator)->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => 'Nope'])->assertForbidden();
        $this->flushHeaders();
        $this->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => 'Nope'])->assertUnauthorized();

        $this->assertSame('Plant', $calendar->fresh()->name);
    }

    // --- authorization ----------------------------------------------------

    public function test_a_technician_can_read_but_not_manage(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar();

        $this->as($technician)
            ->getJson('/admin/operating-calendars')
            ->assertOk()
            ->assertJsonPath('calendars.data.0.id', $calendar->id);

        $this->as($technician)
            ->getJson("/admin/operating-calendars/{$calendar->id}")
            ->assertOk();

        $this->as($technician)
            ->postJson('/admin/operating-calendars', $this->payload())
            ->assertForbidden();

        $this->as($technician)
            ->patchJson("/admin/operating-calendars/{$calendar->id}", ['name' => 'Nope'])
            ->assertForbidden();

        $this->as($technician)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendar->id,
                'effective_from' => '2026-01-01',
            ])
            ->assertForbidden();
    }

    public function test_operators_and_guests_are_restricted(): void
    {
        $operator = $this->createRegularUser();

        $this->as($operator)->getJson('/admin/operating-calendars')->assertForbidden();
        $this->as($operator)->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-01&to=2026-01-02")->assertForbidden();

        $this->flushHeaders();
        $this->getJson('/admin/operating-calendars')->assertUnauthorized();
    }

    // --- assignments ------------------------------------------------------

    public function test_assigning_replacing_and_history(): void
    {
        $first = $this->calendar();
        $second = $this->calendar();

        $this->as($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $first->id,
                'effective_from' => '2026-01-01',
            ])->assertCreated();

        $this->as($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $second->id,
                'effective_from' => '2026-02-01',
            ])->assertCreated();

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-calendar")
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonCount(2, 'history')
            // Future-effective assignment is visible in the history.
            ->assertJsonPath('history.0.effective_from', '2026-02-01')
            ->assertJsonPath('history.0.calendar_name', 'Plant');
    }

    public function test_an_inactive_calendar_cannot_be_assigned(): void
    {
        $calendar = $this->calendar();
        $calendar->update(['active' => false]);

        $this->as($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendar->id,
                'effective_from' => '2026-01-01',
            ])->assertUnprocessable();
    }

    public function test_the_equipment_page_renders_the_operating_schedule_section(): void
    {
        $technician = $this->createTechnician();

        foreach ([$this->admin, $technician] as $user) {
            $this->as($user)
                ->get("/ui/equipments/{$this->equipment->id}")
                ->assertOk()
                ->assertSee('id="operatingSchedule"', false)
                ->assertSee('id="operatingSchedulePreviewForm"', false)
                ->assertSee('id="operatingAvailabilityResult"', false)
                ->assertSee('data-url-availability="'.route('equipments.availability.preview', $this->equipment).'"', false)
                ->assertSee(__('equipment.not_configured'));
        }
    }

    public function test_operators_and_guests_cannot_view_the_equipment_operating_schedule_page(): void
    {
        $operator = $this->createRegularUser();

        $this->as($operator)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertForbidden()
            ->assertDontSee('id="operatingAvailabilityResult"', false)
            ->assertDontSee('data-url-availability', false);

        $this->flushHeaders();
        $this->get("/ui/equipments/{$this->equipment->id}")
            ->assertRedirect('/ui/login')
            ->assertDontSee('id="operatingAvailabilityResult"', false);
    }

    // --- planned operating time preview -----------------------------------

    public function test_the_preview_reports_a_fully_configured_range(): void
    {
        $calendar = $this->calendar();
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, '2026-01-01', $this->admin);

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-05&to=2026-01-08")
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('fully_configured', true)
            ->assertJsonPath('minutes', 3 * 24 * 60)
            ->assertJsonCount(0, 'unconfigured_intervals');
    }

    public function test_the_preview_reports_a_partially_configured_range(): void
    {
        $calendar = $this->calendar();
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, '2026-01-03', $this->admin);

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-01&to=2026-01-05")
            ->assertOk()
            ->assertJsonPath('fully_configured', false)
            ->assertJsonPath('minutes', 2 * 24 * 60)
            ->assertJsonCount(1, 'unconfigured_intervals');
    }

    public function test_the_preview_reports_an_unconfigured_equipment(): void
    {
        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-05&to=2026-01-06")
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('fully_configured', false)
            ->assertJsonPath('minutes', 0);
    }

    public function test_the_preview_reports_a_configured_range_with_zero_minutes(): void
    {
        $calendar = $this->calendar([['weekday' => 1, 'start_time' => '08:00', 'end_time' => '09:00']]);
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, '2026-01-01', $this->admin);

        // Tuesday has no shift: configured but zero planned minutes.
        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-06&to=2026-01-07")
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('fully_configured', true)
            ->assertJsonPath('minutes', 0);
    }

    public function test_the_preview_clips_the_range_and_limits_its_size(): void
    {
        $calendar = $this->calendar();
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendar, '2026-01-01', $this->admin);

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-05 10:00&to=2026-01-05 12:00")
            ->assertOk()
            ->assertJsonPath('minutes', 120);

        $this->as($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-schedule?from=2026-01-01&to=2027-06-01")
            ->assertUnprocessable();
    }
}
