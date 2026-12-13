<?php

declare(strict_types=1);

namespace Tests\Feature\API\Controllers;

use App\Models\Equipment;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanOccurrence;
use Tests\Base\FeatureTestCase;

final class MaintenancePlanRecurrenceApiTest extends FeatureTestCase
{
    public function test_the_api_exposes_the_next_due_date_and_automatic_support(): void
    {
        $admin = $this->createAdmin();
        $equipment = Equipment::factory()->create();

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->postJson('/admin/maintenance-plans', [
                'equipment_id' => $equipment->id,
                'name' => 'Quarterly HVAC',
                'interval_type' => 'days',
                'interval_value' => 90,
            ])
            ->assertCreated()
            ->assertJsonPath('plan.auto_scheduling_supported', true)
            ->assertJsonPath('plan.next_due_date', today()->addDays(90)->toDateString())
            ->assertJsonPath('plan.is_overdue', false);

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->postJson('/admin/maintenance-plans', [
                'equipment_id' => $equipment->id,
                'name' => 'Hour based',
                'interval_type' => 'usage_hours',
                'interval_value' => 500,
            ])
            ->assertCreated()
            ->assertJsonPath('plan.auto_scheduling_supported', true)
            ->assertJsonPath('plan.next_due_value', null)
            ->assertJsonPath('plan.awaiting_baseline', true)
            ->assertJsonPath('plan.next_due_date', null);
    }

    public function test_the_plan_detail_lists_its_generated_occurrences(): void
    {
        $admin = $this->createAdmin();
        $equipment = Equipment::factory()->create();

        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $equipment->id,
            'interval_type' => 'days',
            'interval_value' => 30,
            'active' => true,
            'next_due_date' => today()->subDay()->toDateString(),
        ]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $occurrence = MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->sole();

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->getJson('/admin/maintenance-plans/'.$plan->id)
            ->assertOk()
            ->assertJsonPath('plan.occurrences.0.due_date', $occurrence->due_date->toDateString())
            ->assertJsonPath('plan.occurrences.0.ticket_id', $occurrence->ticket_id);
    }

    public function test_an_overdue_plan_is_reported_as_overdue(): void
    {
        $admin = $this->createAdmin();
        $plan = MaintenancePlan::factory()->create([
            'interval_type' => 'days',
            'interval_value' => 30,
            'active' => true,
            'next_due_date' => today()->subDays(3)->toDateString(),
        ]);

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->getJson('/admin/maintenance-plans/'.$plan->id)
            ->assertOk()
            ->assertJsonPath('plan.is_overdue', true);
    }
}
