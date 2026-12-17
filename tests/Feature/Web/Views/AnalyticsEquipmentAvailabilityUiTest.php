<?php

declare(strict_types=1);

namespace Tests\Feature\Web\Views;

use Illuminate\Support\Carbon;
use Tests\Base\FeatureTestCase;

/**
 * The portfolio equipment availability section of the Analytics dashboard:
 * rendered server-side with the default [today-30d, today) range, while the
 * platform availability KPI (`metricAvailability`) stays untouched.
 */
final class AnalyticsEquipmentAvailabilityUiTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_administrator_sees_the_equipment_availability_section_with_defaults(): void
    {
        Carbon::setTestNow('2026-01-31 12:00:00');

        $this->withHeader('X-Auth-Token', (string) $this->createAdmin()->api_token)
            ->get('/ui/analytics')
            ->assertOk()
            ->assertSee('id="equipmentAvailability"', false)
            ->assertSee('Equipment availability')
            ->assertSee('From (inclusive)')
            ->assertSee('To (exclusive)')
            ->assertSee('id="equipmentAvailabilityForm"', false)
            ->assertSee('id="equipmentAvailabilityFrom"', false)
            ->assertSee('id="equipmentAvailabilityTo"', false)
            ->assertSee('id="equipmentAvailabilitySubmit"', false)
            ->assertSee('id="equipmentAvailabilityResult"', false)
            ->assertSee('id="equipmentAvailabilityFeedback"', false)
            // Default range: last 30 completed days, end exclusive (today).
            ->assertSee('value="2026-01-01"', false)
            ->assertSee('value="2026-01-31"', false)
            // Labels are associated with their inputs.
            ->assertSee('for="equipmentAvailabilityFrom"', false)
            ->assertSee('for="equipmentAvailabilityTo"', false)
            // The section exists outside the reliability panel it must survive.
            ->assertSee('id="reliabilityPanel"', false)
            // The reliability table serial header resolves its translation
            // (a missing key would leak the literal "equipment.serial").
            ->assertSee('Serial Number')
            ->assertDontSee('equipment.serial', false)
            // The platform availability KPI is still present and unchanged.
            ->assertSee('id="metricAvailability"', false)
            ->assertSee('99.9%', false)
            // The ranking subsection reuses the same section and response: its
            // detail URL template comes from the named equipment route, and
            // its labels travel through the analytics locale bridge.
            ->assertSee('data-equipment-url-template="http://localhost/ui/equipments/__EQUIPMENT_ID__"', false)
            ->assertSee('equipmentAvailabilityRankingTitle', false)
            ->assertSee('equipmentAvailabilityRankingDescription', false)
            ->assertSee('equipmentAvailabilityRankingEmpty', false)
            ->assertSee('equipmentAvailabilityRankingView', false)
            ->assertSee('equipmentAvailabilityRankingEquipment', false)
            ->assertSee('equipmentAvailabilityRankingSerial', false)
            ->assertSee('equipmentAvailabilityRankingAvailability', false)
            // Translations resolve instead of leaking raw keys.
            ->assertDontSee('analytics.equipment_availability_title', false)
            ->assertDontSee('analytics.equipment_availability_ranking_title', false)
            ->assertDontSee('analytics.equipment_availability_ranking_description', false);
    }

    public function test_guest_is_redirected_and_non_admin_cannot_open_the_page(): void
    {
        $this->get('/ui/analytics')->assertRedirect('/ui/login');

        $this->withHeader('X-Auth-Token', (string) $this->createTechnician()->api_token)
            ->get('/ui/analytics')
            ->assertStatus(302);

        $this->withHeader('X-Auth-Token', (string) $this->createRegularUser()->api_token)
            ->get('/ui/analytics')
            ->assertStatus(302);
    }
}
