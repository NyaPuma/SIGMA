<?php

declare(strict_types=1);

namespace Tests\Feature\Maintenance;

use App\Actions\MaintenancePlanActions;
use App\Actions\RecordEquipmentMeterReadingAction;
use App\Enums\EquipmentMeterTypeEnum;
use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Equipment;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanMeterOccurrence;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Testing\PendingCommand;
use Tests\Base\FeatureTestCase;

/**
 * Usage-based preventive scheduling: baseline, thresholds, idempotency,
 * catch-up and plan editing.
 */
final class UsageBasedPreventiveMaintenanceSchedulerTest extends FeatureTestCase
{
    private Equipment $equipment;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->technician = $this->createTechnician();
    }

    private function reading(EquipmentMeterTypeEnum $type, string $value): void
    {
        app(RecordEquipmentMeterReadingAction::class)->execute($this->equipment, $type, $value, $this->technician);
    }

    private function plan(array $attributes = []): MaintenancePlan
    {
        return MaintenancePlan::factory()->create(array_merge([
            'equipment_id' => $this->equipment->id,
            'interval_type' => MaintenancePlanIntervalTypeEnum::UsageHours->value,
            'interval_value' => 500,
            'active' => true,
            'next_due_date' => null,
            'next_due_value' => '1500.00',
        ], $attributes));
    }

    private function runScheduler(array $options = []): PendingCommand
    {
        return $this->artisan('maintenance:generate-meter-due', $options);
    }

    // --- baseline ---------------------------------------------------------

    public function test_creating_an_hours_plan_with_a_reading_sets_the_first_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1250.50');

        $plan = app(MaintenancePlanActions::class)->create($this->equipment, 'Hours plan', MaintenancePlanIntervalTypeEnum::UsageHours, 500);

        $this->assertSame('1750.50', $plan->next_due_value);
    }

    public function test_creating_a_cycles_plan_with_a_reading_sets_the_first_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::Cycles, '25000');

        $plan = app(MaintenancePlanActions::class)->create($this->equipment, 'Cycles plan', MaintenancePlanIntervalTypeEnum::Cycles, 10000);

        $this->assertSame('35000.00', $plan->next_due_value);
    }

    public function test_a_plan_without_readings_waits_for_a_baseline_and_generates_nothing(): void
    {
        $plan = $this->plan(['next_due_value' => null]);

        $this->runScheduler()->assertExitCode(0);

        $this->assertNull($plan->fresh()->next_due_value);
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(0, Ticket::where('source', 'preventive')->count());
    }

    public function test_the_first_reading_establishes_the_baseline_without_a_retroactive_ticket(): void
    {
        $plan = $this->plan(['next_due_value' => null]);

        $this->reading(EquipmentMeterTypeEnum::UsageHours, '100');

        $this->runScheduler()->assertExitCode(0);

        // Baseline = reading + interval; no ticket for the past usage.
        $this->assertSame('600.00', $plan->fresh()->next_due_value);
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(0, Ticket::where('source', 'preventive')->count());
    }

    // --- threshold evaluation ---------------------------------------------

    public function test_a_reading_below_the_threshold_generates_nothing(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1499.99');
        $plan = $this->plan();

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame('1500.00', $plan->fresh()->next_due_value);
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
    }

    public function test_a_reading_exactly_at_the_threshold_generates_one_ticket(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1500.00');
        $this->plan();

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(1, Ticket::where('source', 'preventive')->count());
    }

    public function test_a_reading_above_the_threshold_generates_one_ticket(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $this->plan();

        $this->runScheduler()->assertExitCode(0);

        $occurrence = MaintenancePlanMeterOccurrence::sole();
        $this->assertSame('1500.00', $occurrence->due_value);
        $this->assertSame('1600.00', $occurrence->triggered_value);
    }

    public function test_meter_types_are_independent(): void
    {
        $this->reading(EquipmentMeterTypeEnum::Cycles, '100');
        $hoursPlan = $this->plan(['interval_type' => 'usage_hours', 'next_due_value' => '10.00']);
        $cyclesPlan = $this->plan(['interval_type' => 'cycles', 'next_due_value' => '1000.00']);

        $this->runScheduler()->assertExitCode(0);

        // Only the cycles plan has a reading above its threshold? No: cycles 100 < 1000 too.
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame('10.00', $hoursPlan->fresh()->next_due_value);
        $this->assertSame('1000.00', $cyclesPlan->fresh()->next_due_value);
    }

    public function test_an_inactive_plan_generates_nothing(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '2000');
        $this->plan(['active' => false]);

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
    }

    public function test_inactive_equipment_generates_nothing(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '2000');
        $this->equipment->update(['active' => false]);
        $plan = $this->plan();

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame('1500.00', $plan->fresh()->next_due_value);
    }

    public function test_missing_equipment_is_an_error_and_does_not_advance_the_plan(): void
    {
        $plan = $this->plan(['equipment_id' => 999_999]);

        $this->runScheduler()->assertExitCode(1);

        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame('1500.00', $plan->fresh()->next_due_value);
    }

    // --- occurrence generation -------------------------------------------

    public function test_the_generated_ticket_and_occurrence_are_traceable(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan(['name' => 'Hydraulic pump maintenance']);
        $readingId = $this->equipment->meterReadings()->first()->id;

        $this->runScheduler()->assertExitCode(0);

        $occurrence = MaintenancePlanMeterOccurrence::sole();
        $ticket = Ticket::findOrFail($occurrence->ticket_id);

        $this->assertSame($readingId, $occurrence->triggering_reading_id);
        $this->assertSame('1500.00', $occurrence->due_value);
        $this->assertSame('1600.00', $occurrence->triggered_value);
        $this->assertSame('preventive', $ticket->source);
        $this->assertSame($this->equipment->id, $ticket->equipment_id);
        $this->assertSame(TicketStatusEnum::Open->value, $ticket->status?->name);
        $this->assertStringContainsString('Hydraulic pump maintenance', (string) $ticket->title);
        $this->assertStringContainsString('1500', (string) $ticket->description);
        $this->assertStringContainsString('1600', (string) $ticket->description);

        // Threshold advanced from the due value, not from the reading.
        $this->assertSame('2000.00', $plan->fresh()->next_due_value);
    }

    public function test_a_second_run_never_duplicates_the_same_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan();

        $this->runScheduler()->assertExitCode(0);
        $this->runScheduler()->assertExitCode(0);

        // The second run sees 1600 < 2000, so only the 1500 occurrence exists.
        $this->assertSame(1, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(1, Ticket::where('source', 'preventive')->count());
        $this->assertSame('2000.00', $plan->fresh()->next_due_value);
    }

    public function test_a_crash_after_the_occurrence_is_recovered_without_a_second_ticket(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan();

        $ticket = Ticket::factory()->create(['equipment_id' => $this->equipment->id, 'source' => 'preventive']);
        MaintenancePlanMeterOccurrence::create([
            'maintenance_plan_id' => $plan->id,
            'meter_type' => 'usage_hours',
            'due_value' => '1500.00',
            'triggered_value' => '1600.00',
            'ticket_id' => $ticket->id,
            'generated_at' => now(),
        ]);

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanMeterOccurrence::count());
        $this->assertSame('2000.00', $plan->fresh()->next_due_value);
    }

    public function test_the_database_rejects_a_duplicate_threshold_occurrence(): void
    {
        $plan = $this->plan();

        $attributes = [
            'maintenance_plan_id' => $plan->id,
            'meter_type' => 'usage_hours',
            'due_value' => '1500.00',
            'triggered_value' => '1500.00',
            'generated_at' => now(),
        ];

        MaintenancePlanMeterOccurrence::create($attributes);

        $this->expectException(QueryException::class);

        MaintenancePlanMeterOccurrence::create($attributes);
    }

    // --- catch-up ---------------------------------------------------------

    public function test_a_backlog_drains_one_threshold_per_run_without_skipping(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '3200');
        $plan = $this->plan(['next_due_value' => '1500.00', 'interval_value' => 500]);

        $dueValues = [];

        for ($i = 0; $i < 5; $i++) {
            $this->runScheduler()->assertExitCode(0);
            $dueValues = MaintenancePlanMeterOccurrence::orderBy('due_value')->pluck('due_value')->all();
        }

        // Every threshold the reading crossed (<= 3200) is recorded, none skipped.
        $this->assertSame(['1500.00', '2000.00', '2500.00', '3000.00'], array_map(static fn ($v) => (string) $v, $dueValues));
        $this->assertSame('3500.00', $plan->fresh()->next_due_value);
        $this->assertSame(4, Ticket::where('source', 'preventive')->count());
    }

    public function test_the_processing_limit_is_respected(): void
    {
        $other = Equipment::factory()->create();
        app(RecordEquipmentMeterReadingAction::class)->execute($other, EquipmentMeterTypeEnum::UsageHours, '5000', $this->technician);
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '5000');

        $this->plan(['next_due_value' => '10.00']);
        $this->plan(['equipment_id' => $other->id, 'next_due_value' => '20.00']);

        $this->runScheduler(['--limit' => 1])->assertExitCode(0);

        $this->assertSame(1, MaintenancePlanMeterOccurrence::count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan();

        $this->runScheduler(['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(0, Ticket::where('source', 'preventive')->count());
        $this->assertSame('1500.00', $plan->fresh()->next_due_value);
    }

    // --- plan editing -----------------------------------------------------

    public function test_an_interval_update_preserves_an_overdue_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan(['next_due_value' => '1500.00']);

        $updated = app(MaintenancePlanActions::class)->update($plan, $plan->name, MaintenancePlanIntervalTypeEnum::UsageHours, 1000);

        $this->assertSame('1500.00', $updated->next_due_value);
    }

    public function test_an_interval_update_recomputes_a_future_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '100');
        $plan = $this->plan(['next_due_value' => '1500.00']);

        $updated = app(MaintenancePlanActions::class)->update($plan, $plan->name, MaintenancePlanIntervalTypeEnum::UsageHours, 1000);

        $this->assertSame('1100.00', $updated->next_due_value);
    }

    public function test_switching_between_meter_types_never_mixes_values(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '900');
        $this->reading(EquipmentMeterTypeEnum::Cycles, '40');

        $plan = $this->plan(['next_due_value' => '1500.00']);

        $updated = app(MaintenancePlanActions::class)->update($plan, $plan->name, MaintenancePlanIntervalTypeEnum::Cycles, 100);

        // Baseline is the cycles reading (40), never the hours reading (900).
        $this->assertSame('140.00', $updated->next_due_value);
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
    }

    public function test_switching_to_days_clears_the_meter_threshold(): void
    {
        $plan = $this->plan();

        $updated = app(MaintenancePlanActions::class)->update($plan, $plan->name, MaintenancePlanIntervalTypeEnum::Days, 30);

        $this->assertNull($updated->next_due_value);
        $this->assertNotNull($updated->next_due_date);
    }

    public function test_reactivating_a_plan_keeps_its_overdue_threshold(): void
    {
        $this->reading(EquipmentMeterTypeEnum::UsageHours, '1600');
        $plan = $this->plan(['active' => false, 'next_due_value' => '1500.00']);

        $this->runScheduler()->assertExitCode(0);
        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());

        $plan->update(['active' => true]);

        $this->runScheduler()->assertExitCode(0);
        $this->assertSame(1, MaintenancePlanMeterOccurrence::count());
        $this->assertSame('2000.00', $plan->fresh()->next_due_value);
    }

    // --- regression -------------------------------------------------------

    public function test_day_based_plans_are_untouched_by_the_meter_command(): void
    {
        $daysPlan = MaintenancePlan::factory()->create([
            'equipment_id' => $this->equipment->id,
            'interval_type' => MaintenancePlanIntervalTypeEnum::Days->value,
            'interval_value' => 30,
            'active' => true,
            'next_due_date' => today()->subDay()->toDateString(),
            'next_due_value' => null,
        ]);

        $this->runScheduler()->assertExitCode(0);

        $this->assertSame(0, MaintenancePlanMeterOccurrence::count());
        $this->assertSame(today()->subDay()->toDateString(), $daysPlan->fresh()->next_due_date?->toDateString());

        // The day-based command still generates it.
        $this->artisan('maintenance:generate-due')->assertExitCode(0);
        $this->assertSame(1, $daysPlan->fresh()->occurrences()->count());
    }
}
