<?php

declare(strict_types=1);

namespace Tests\Feature\Maintenance;

use App\Actions\MaintenancePlanActions;
use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Audit;
use App\Models\Equipment;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanOccurrence;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Tests\Base\FeatureTestCase;

/**
 * Recurring preventive maintenance: recurrence math, generation, idempotency
 * and catch-up behaviour.
 */
final class PreventiveMaintenanceSchedulerTest extends FeatureTestCase
{
    private function duePlan(array $attributes = []): MaintenancePlan
    {
        $equipment = Equipment::factory()->create();

        return MaintenancePlan::factory()->create(array_merge([
            'equipment_id' => $equipment->id,
            'interval_type' => MaintenancePlanIntervalTypeEnum::Days->value,
            'interval_value' => 30,
            'active' => true,
            'next_due_date' => today()->subDay()->toDateString(),
        ], $attributes));
    }

    private function latestTicketFor(MaintenancePlan $plan): ?Ticket
    {
        $occurrence = MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->latest('id')->first();

        return $occurrence?->ticket_id !== null ? Ticket::find($occurrence->ticket_id) : null;
    }

    // --- recurrence -------------------------------------------------------

    public function test_a_day_based_plan_gets_its_initial_due_date_on_creation(): void
    {
        Carbon::setTestNow('2026-12-12 10:00:00');

        $equipment = Equipment::factory()->create();
        $plan = app(MaintenancePlanActions::class)->create($equipment, 'Quarterly HVAC', MaintenancePlanIntervalTypeEnum::Days, 90);

        $this->assertSame('2027-03-12', $plan->next_due_date?->toDateString());

        Carbon::setTestNow();
    }

    public function test_a_non_day_plan_is_not_processed_by_the_day_scheduler(): void
    {
        $equipment = Equipment::factory()->create();
        $plan = app(MaintenancePlanActions::class)->create($equipment, 'Hour based', MaintenancePlanIntervalTypeEnum::UsageHours, 500);

        $this->assertNull($plan->next_due_date);
        // Usage-based plans are scheduled by the meter command (Phase 15), not here.
        $this->assertTrue($plan->supportsAutomaticScheduling());

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(0, $plan->fresh()->occurrences()->count());
    }

    public function test_an_interval_update_recomputes_a_future_due_date(): void
    {
        $plan = $this->duePlan(['next_due_date' => today()->addDays(10)->toDateString(), 'interval_value' => 30]);

        $updated = app(MaintenancePlanActions::class)->update(
            $plan,
            $plan->name,
            MaintenancePlanIntervalTypeEnum::Days,
            60,
        );

        $this->assertSame(today()->addDays(60)->toDateString(), $updated->next_due_date?->toDateString());
    }

    public function test_an_interval_update_keeps_an_overdue_due_date(): void
    {
        $overdue = today()->subDays(5)->toDateString();
        $plan = $this->duePlan(['next_due_date' => $overdue]);

        $updated = app(MaintenancePlanActions::class)->update(
            $plan,
            $plan->name,
            MaintenancePlanIntervalTypeEnum::Days,
            90,
        );

        $this->assertSame($overdue, $updated->next_due_date?->toDateString());
    }

    public function test_switching_to_a_non_day_interval_clears_the_due_date(): void
    {
        $plan = $this->duePlan();

        $updated = app(MaintenancePlanActions::class)->update(
            $plan,
            $plan->name,
            MaintenancePlanIntervalTypeEnum::Cycles,
            100,
        );

        $this->assertNull($updated->next_due_date);
    }

    // --- generation -------------------------------------------------------

    public function test_a_due_plan_generates_one_ticket_and_one_occurrence(): void
    {
        $plan = $this->duePlan();
        $due = $plan->next_due_date->toDateString();

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $occurrence = MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->sole();
        $this->assertSame($due, $occurrence->due_date->toDateString());
        $this->assertNotNull($occurrence->ticket_id);

        $ticket = Ticket::findOrFail($occurrence->ticket_id);
        $this->assertSame($plan->equipment_id, $ticket->equipment_id);
        $this->assertSame(TicketStatusEnum::Open->value, $ticket->status?->name);
        $this->assertSame($due, $ticket->scheduled_at?->toDateString());
        $this->assertSame('preventive', $ticket->source);
        $this->assertNull($ticket->assigned_to);

        // The plan advanced by exactly one interval from the due date.
        $this->assertSame(
            Carbon::parse($due)->addDays(30)->toDateString(),
            $plan->fresh()->next_due_date?->toDateString()
        );
    }

    public function test_a_future_plan_generates_nothing(): void
    {
        $plan = $this->duePlan(['next_due_date' => today()->addDay()->toDateString()]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
        $this->assertSame(today()->addDay()->toDateString(), $plan->fresh()->next_due_date?->toDateString());
    }

    public function test_an_inactive_plan_generates_nothing(): void
    {
        $this->duePlan(['active' => false]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
    }

    public function test_a_soft_deleted_plan_generates_nothing(): void
    {
        $plan = $this->duePlan();
        $plan->delete();

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
    }

    public function test_usage_hours_and_cycles_are_never_generated_automatically(): void
    {
        foreach ([MaintenancePlanIntervalTypeEnum::UsageHours, MaintenancePlanIntervalTypeEnum::Cycles] as $type) {
            $this->duePlan(['interval_type' => $type->value]);
        }

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $plan = $this->duePlan();
        $due = $plan->next_due_date->toDateString();

        $this->artisan('maintenance:generate-due', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
        $this->assertSame(0, Ticket::where('source', 'preventive')->count());
        $this->assertSame($due, $plan->fresh()->next_due_date?->toDateString());
    }

    public function test_the_generation_is_audited_after_commit(): void
    {
        $plan = $this->duePlan();

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $ticket = $this->latestTicketFor($plan);
        $this->assertNotNull($ticket);
        $this->assertTrue(
            Audit::where('auditable_type', Ticket::class)->where('auditable_id', $ticket->id)->exists()
        );
    }

    // --- reliability ------------------------------------------------------

    public function test_running_twice_never_duplicates_a_ticket(): void
    {
        $plan = $this->duePlan();

        $this->artisan('maintenance:generate-due')->assertExitCode(0);
        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->count());
        $this->assertSame(1, Ticket::where('source', 'preventive')->count());
    }

    public function test_the_database_rejects_a_duplicate_occurrence(): void
    {
        $plan = $this->duePlan();
        $due = $plan->next_due_date->toDateString();

        MaintenancePlanOccurrence::create(['maintenance_plan_id' => $plan->id, 'due_date' => $due, 'generated_at' => now()]);

        $this->expectException(QueryException::class);

        MaintenancePlanOccurrence::create(['maintenance_plan_id' => $plan->id, 'due_date' => $due, 'generated_at' => now()]);
    }

    public function test_an_existing_occurrence_with_a_ticket_heals_the_plan_instead_of_duplicating(): void
    {
        $plan = $this->duePlan();
        $due = $plan->next_due_date->toDateString();
        $ticket = Ticket::factory()->create(['equipment_id' => $plan->equipment_id]);

        // Simulates a crash after the ticket commit but before the plan advance.
        MaintenancePlanOccurrence::create([
            'maintenance_plan_id' => $plan->id,
            'due_date' => $due,
            'ticket_id' => $ticket->id,
            'generated_at' => now(),
        ]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->count());
        $this->assertSame(
            Carbon::parse($due)->addDays(30)->toDateString(),
            $plan->fresh()->next_due_date?->toDateString()
        );
    }

    public function test_a_failed_generation_does_not_advance_the_plan_or_leave_records(): void
    {
        // Equipment that does not exist in the assets connection.
        $plan = $this->duePlan(['equipment_id' => 999_999]);
        $due = $plan->next_due_date->toDateString();

        $this->artisan('maintenance:generate-due')->assertExitCode(1);

        $this->assertSame(0, MaintenancePlanOccurrence::count());
        $this->assertSame($due, $plan->fresh()->next_due_date?->toDateString());
    }

    public function test_a_missed_occurrence_backlog_drains_one_occurrence_per_run(): void
    {
        $plan = $this->duePlan([
            'next_due_date' => today()->subDays(95)->toDateString(),
            'interval_value' => 30,
        ]);
        $firstDue = $plan->next_due_date->toDateString();

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        // Only the oldest missed occurrence is generated; the plan advances one
        // interval (not to today), so the rest stay due for later runs.
        $this->assertSame(1, MaintenancePlanOccurrence::count());
        $this->assertSame(
            Carbon::parse($firstDue)->addDays(30)->toDateString(),
            $plan->fresh()->next_due_date?->toDateString()
        );
        $this->assertTrue($plan->fresh()->next_due_date->lte(today()));

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame(2, MaintenancePlanOccurrence::count());
    }

    public function test_the_processing_limit_leaves_remaining_plans_due(): void
    {
        $first = $this->duePlan(['next_due_date' => today()->subDays(3)->toDateString()]);
        $second = $this->duePlan(['next_due_date' => today()->subDays(1)->toDateString()]);

        $this->artisan('maintenance:generate-due', ['--limit' => 1])->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanOccurrence::count());
        $this->assertTrue(MaintenancePlanOccurrence::where('maintenance_plan_id', $first->id)->exists());
        $this->assertTrue($second->fresh()->next_due_date->lte(today()));
    }

    public function test_a_leap_year_due_date_is_handled_by_carbon(): void
    {
        Carbon::setTestNow('2028-02-29 08:00:00');

        $plan = $this->duePlan([
            'next_due_date' => '2028-01-31',
            'interval_value' => 29,
        ]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $this->assertSame('2028-02-29', $plan->fresh()->next_due_date?->toDateString());

        Carbon::setTestNow();
    }
}
