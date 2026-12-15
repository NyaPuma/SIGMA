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
 * Administrative Blade pages for operating calendars.
 */
final class OperatingCalendarUiTest extends FeatureTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
    }

    private function calendar(string $name = 'Plant schedule'): OperatingCalendar
    {
        return app(SaveOperatingCalendarAction::class)->create(
            $name,
            'Europe/Lisbon',
            [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '17:00']],
            [['date' => '2026-12-25', 'is_closed' => true, 'notes' => 'Christmas']],
            $this->admin,
            null,
            '2026-01-01',
        );
    }

    private function as(User $user): self
    {
        $this->withHeader('X-Auth-Token', (string) $user->api_token);

        return $this;
    }

    public function test_an_administrator_can_open_the_calendar_pages(): void
    {
        $calendar = $this->calendar();

        $this->as($this->admin)->get('/ui/admin/operating-calendars')->assertOk()->assertSee('Plant schedule');
        $this->as($this->admin)->get('/ui/admin/operating-calendars/create')->assertOk()->assertSee('id="operatingCalendarEditorForm"', false);
        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")->assertOk()
            ->assertSee('Europe/Lisbon')
            ->assertSee('Christmas');
        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}/revisions/create")->assertOk()
            ->assertSee('08:00');
    }

    public function test_the_navigation_entry_is_visible_to_admins_and_technicians_only(): void
    {
        $technician = $this->createTechnician();
        $operator = $this->createRegularUser();

        $this->as($this->admin)->get('/ui')->assertOk()->assertSee(__('operating_calendar.title'));
        $this->as($technician)->get('/ui')->assertOk()->assertSee(__('operating_calendar.title'));
        $this->as($operator)->get('/ui')->assertOk()->assertDontSee(__('operating_calendar.title'));

        // These pages do not pass $user to the layout; the sidebar must still
        // resolve the role from the request (regression: it silently lost the
        // admin entries).
        $this->as($this->admin)->get('/ui/admin/operating-calendars')->assertOk()
            ->assertSee(__('common.users'))
            ->assertSee(__('common.Analytics'));
    }

    public function test_the_revision_history_labels_shifts_with_iso_weekdays(): void
    {
        $calendar = $this->calendar();

        // Weekday 1 is Monday. With a locale-aware startOfWeek() the labels
        // started on Sunday while the shifts stayed keyed 1..7.
        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSeeInOrder(['Monday', '08:00-17:00']);
    }

    public function test_the_create_action_is_administrator_only(): void
    {
        $technician = $this->createTechnician();

        $this->as($this->admin)->get('/ui/admin/operating-calendars')->assertOk()
            ->assertSee(route('ui.operating-calendars.create'));
        $this->as($technician)->get('/ui/admin/operating-calendars')->assertOk()
            ->assertDontSee(route('ui.operating-calendars.create'));
    }

    public function test_search_and_active_filter_apply(): void
    {
        $this->calendar('Alpha calendar');
        $this->calendar('Beta calendar')->update(['active' => false]);

        $this->as($this->admin)->get('/ui/admin/operating-calendars?q=Alpha')
            ->assertOk()->assertSee('Alpha calendar')->assertDontSee('Beta calendar');

        $this->as($this->admin)->get('/ui/admin/operating-calendars?active=0')
            ->assertOk()->assertSee('Beta calendar')->assertDontSee('Alpha calendar');
    }

    public function test_a_technician_can_read_but_not_manage(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar();

        $this->as($technician)->get('/ui/admin/operating-calendars')->assertOk();
        $this->as($technician)->get("/ui/admin/operating-calendars/{$calendar->id}")->assertOk();
        $this->as($technician)->get('/ui/admin/operating-calendars/create')->assertForbidden();
        $this->as($technician)->get("/ui/admin/operating-calendars/{$calendar->id}/revisions/create")->assertForbidden();
    }

    public function test_operators_and_guests_are_restricted(): void
    {
        $operator = $this->createRegularUser();

        $this->as($operator)->get('/ui/admin/operating-calendars')->assertForbidden();
        $this->flushHeaders();
        $this->get('/ui/admin/operating-calendars')->assertRedirect('/ui/login');
    }

    public function test_the_assignment_form_uses_a_searchable_equipment_selector(): void
    {
        $calendar = $this->calendar();

        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSee('id="assignEquipmentSearch"', false)
            ->assertSee('id="assignEquipmentId"', false)
            ->assertSee('name="equipment_id" type="hidden"', false)
            ->assertSee('id="assignEffectiveFrom"', false)
            ->assertSee('value="'.today()->toDateString().'"', false)
            ->assertSee('/equipments/__ID__/operating-calendar', false)
            ->assertDontSee('name="equipment_id" type="number"', false);
    }

    public function test_technicians_do_not_see_the_assignment_controls(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar();

        $this->as($technician)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertDontSee('id="assignCalendarForm"', false)
            ->assertDontSee('id="assignEquipmentSearch"', false);
    }

    public function test_assignments_render_with_equipment_names(): void
    {
        $calendar = $this->calendar();
        $equipment = Equipment::factory()->create(['name' => 'Hydraulic press']);

        app(AssignOperatingCalendarAction::class)->execute($equipment, $calendar, '2026-01-01', $this->admin);

        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSee('Hydraulic press');
    }

    public function test_an_administrator_sees_prefilled_metadata_editing_controls(): void
    {
        $calendar = $this->calendar();
        $calendar->update(['description' => 'Standard operating hours']);

        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSee('id="calendarMetadataSection"', false)
            ->assertSee('id="btnEditCalendarMetadata"', false)
            ->assertSee('id="calendarMetadataForm"', false)
            ->assertSee('id="calendarMetadataSubmit"', false)
            ->assertSee('id="calendarMetadataCancel"', false)
            ->assertSee('id="calendarMetadataFeedback"', false)
            ->assertSee('id="calendarMetadataName"', false)
            ->assertSee('id="calendarMetadataDescription"', false)
            ->assertSee('data-calendar-heading', false)
            ->assertSee('id="calendarMetadataNameInput"', false)
            ->assertSee('value="Plant schedule"', false)
            ->assertSee('id="calendarMetadataDescriptionInput"', false)
            ->assertSee('Standard operating hours')
            ->assertSee('data-url-metadata="'.route('admin.operating-calendars.update', $calendar).'"', false);
    }

    public function test_technicians_see_metadata_read_only(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar();
        $calendar->update(['description' => 'Standard operating hours']);

        $this->as($technician)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSee('Plant schedule')
            ->assertSee('Standard operating hours')
            ->assertDontSee('id="btnEditCalendarMetadata"', false)
            ->assertDontSee('id="calendarMetadataForm"', false);
    }

    public function test_an_administrator_sees_the_activation_control_with_its_deactivation_confirmation(): void
    {
        $calendar = $this->calendar();

        $this->as($this->admin)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertSee('id="btnToggleCalendarActive"', false)
            ->assertSee('<p id="calendarActiveFeedback" class="w-full text-xs font-medium text-danger" role="status" aria-live="polite"></p>', false)
            ->assertSee(__('operating_calendar.deactivate_confirm'))
            ->assertSee('data-msg-deactivate-confirm="'.__('operating_calendar.deactivate_confirm').'"', false);
    }

    public function test_technicians_cannot_see_the_activation_control_or_its_confirmation(): void
    {
        $technician = $this->createTechnician();
        $calendar = $this->calendar();

        $this->as($technician)->get("/ui/admin/operating-calendars/{$calendar->id}")
            ->assertOk()
            ->assertDontSee('id="btnToggleCalendarActive"', false)
            ->assertDontSee('id="calendarActiveFeedback"', false)
            ->assertDontSee('data-msg-deactivate-confirm', false)
            ->assertDontSee(__('operating_calendar.deactivate_confirm'));
    }

    public function test_operators_and_guests_cannot_open_the_detail_page(): void
    {
        $operator = $this->createRegularUser();
        $calendar = $this->calendar();

        $this->as($operator)->get("/ui/admin/operating-calendars/{$calendar->id}")->assertForbidden();
        $this->flushHeaders();
        $this->get("/ui/admin/operating-calendars/{$calendar->id}")->assertRedirect('/ui/login');
    }
}
