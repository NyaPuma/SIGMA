<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\AssignOperatingCalendarAction;
use App\Actions\SaveOperatingCalendarAction;
use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\User;
use Tests\Base\FeatureTestCase;

final class EquipmentOperatingCalendarAssignmentUiTest extends FeatureTestCase
{
    private User $admin;

    private Equipment $equipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->equipment = Equipment::factory()->create();
    }

    private function calendar(string $name = 'Plant schedule', bool $active = true): OperatingCalendar
    {
        $calendar = app(SaveOperatingCalendarAction::class)->create(
            $name,
            'Europe/Lisbon',
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '17:00']],
            [],
            $this->admin,
            null,
            '2026-01-01',
        );

        if (! $active) {
            $calendar->update(['active' => false]);
        }

        return $calendar->refresh();
    }

    private function asUser(User $user): self
    {
        $this->withHeader('X-Auth-Token', (string) $user->api_token);

        return $this;
    }

    public function test_an_administrator_can_access_the_equipment_assignment_interface(): void
    {
        $this->calendar('Main calendar');

        $this->asUser($this->admin)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee('id="operatingCalendarAssignForm"', false)
            ->assertSee('name="operating_calendar_id"', false)
            ->assertSee('Main calendar')
            ->assertSee('name="effective_from"', false)
            ->assertSee('value="'.today()->toDateString().'"', false)
            ->assertSee(route('equipments.operating-calendar.assign', $this->equipment), false);
    }

    public function test_an_administrator_can_successfully_assign_an_active_calendar(): void
    {
        $calendar = $this->calendar('Main calendar');

        $response = $this->asUser($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendar->id,
                'effective_from' => '2026-12-14',
            ]);

        $response->assertCreated()->assertJsonPath('assignment.operating_calendar_id', $calendar->id);

        $assignment = EquipmentOperatingCalendarAssignment::query()
            ->where('equipment_id', $this->equipment->id)
            ->sole();
        $this->assertSame($calendar->id, $assignment->operating_calendar_id);
        $this->assertSame('2026-12-14', $assignment->effective_from->toDateString());
        $this->assertNull($assignment->effective_to);
    }

    public function test_future_effective_assignments_preserve_the_currently_active_assignment(): void
    {
        $calendarA = $this->calendar('Calendar A');
        $calendarB = $this->calendar('Calendar B');

        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendarA, '2026-01-01', $this->admin);

        $this->asUser($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendarB->id,
                'effective_from' => '2027-01-01',
            ])->assertCreated();

        $assignments = EquipmentOperatingCalendarAssignment::query()
            ->where('equipment_id', $this->equipment->id)
            ->orderBy('effective_from')
            ->get();

        $this->assertCount(2, $assignments);
        $this->assertSame($calendarA->id, $assignments[0]->operating_calendar_id);
        $this->assertSame('2026-01-01', $assignments[0]->effective_from->toDateString());
        $this->assertSame('2026-12-31', $assignments[0]->effective_to?->toDateString());
        $this->assertSame($calendarB->id, $assignments[1]->operating_calendar_id);
        $this->assertSame('2027-01-01', $assignments[1]->effective_from->toDateString());
        $this->assertNull($assignments[1]->effective_to);

        $this->asUser($this->admin)
            ->getJson("/equipments/{$this->equipment->id}/operating-calendar")
            ->assertOk()
            ->assertJsonPath('current.operating_calendar_id', $calendarA->id)
            ->assertJsonCount(2, 'history');
    }

    public function test_assignment_history_is_displayed_correctly(): void
    {
        $calendarA = $this->calendar('Calendar A');
        $calendarB = $this->calendar('Calendar B');

        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendarA, '2026-01-01', $this->admin);
        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendarB, '2026-06-01', $this->admin);

        $this->asUser($this->admin)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee('Calendar A')
            ->assertSee('Calendar B')
            ->assertSee('2026-01-01')
            ->assertSee('2026-06-01');
    }

    public function test_inactive_calendars_cannot_be_assigned(): void
    {
        $inactive = $this->calendar('Inactive calendar', false);

        $this->asUser($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $inactive->id,
                'effective_from' => '2026-12-14',
            ])->assertUnprocessable()->assertJsonValidationErrors('operating_calendar_id');

        $this->assertDatabaseCount('equipment_operating_calendar_assignments', 0, 'assets');
    }

    public function test_duplicate_effective_dates_are_rejected(): void
    {
        $calendarA = $this->calendar('Calendar A');
        $calendarB = $this->calendar('Calendar B');

        app(AssignOperatingCalendarAction::class)->execute($this->equipment, $calendarA, '2026-12-14', $this->admin);

        $this->asUser($this->admin)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendarB->id,
                'effective_from' => '2026-12-14',
            ])->assertUnprocessable()->assertJsonValidationErrors('effective_from');

        $this->assertDatabaseCount('equipment_operating_calendar_assignments', 1, 'assets');
    }

    public function test_technicians_can_view_schedules_but_cannot_access_assignment_controls(): void
    {
        $technician = $this->createTechnician();
        $this->calendar('Main calendar');

        $this->asUser($technician)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee('id="operatingSchedule"', false)
            ->assertSee('id="operatingSchedulePreviewForm"', false)
            ->assertDontSee('id="operatingCalendarAssignForm"', false)
            ->assertDontSee('name="operating_calendar_id"', false);
    }

    public function test_technicians_cannot_bypass_authorization_through_the_api(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar('Main calendar');

        $this->asUser($technician)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendar->id,
                'effective_from' => '2026-12-14',
            ])->assertForbidden();

        $this->assertDatabaseCount('equipment_operating_calendar_assignments', 0, 'assets');
    }

    public function test_users_without_permission_cannot_manage_operating_calendars(): void
    {
        $operator = $this->createRegularUser();
        $calendar = $this->calendar('Main calendar');

        $this->asUser($operator)
            ->postJson("/equipments/{$this->equipment->id}/operating-calendar", [
                'operating_calendar_id' => $calendar->id,
                'effective_from' => '2026-12-14',
            ])->assertForbidden();

        $this->assertDatabaseCount('equipment_operating_calendar_assignments', 0, 'assets');
    }

    public function test_assignment_interface_shows_empty_state_when_no_active_calendars_exist(): void
    {
        $this->asUser($this->admin)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee(__('operating_calendar.no_active_calendars'))
            ->assertSee(route('ui.operating-calendars.index'), false)
            ->assertDontSee('id="operatingCalendarAssignForm"', false);
    }
}
