<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\RecordEquipmentMeterReadingAction;
use App\Actions\ResetEquipmentMeterAction;
use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Audit;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\EquipmentMeterReset;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanMeterOccurrence;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Base\FeatureTestCase;

/**
 * Meter generations: a physical replacement never resets the logical usage,
 * and preventive thresholds survive it.
 */
final class EquipmentMeterLifecycleTest extends FeatureTestCase
{
    private Equipment $equipment;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->technician = $this->createTechnician();
    }

    private function record(string $value, EquipmentMeterTypeEnum $type = EquipmentMeterTypeEnum::UsageHours): EquipmentMeterReading
    {
        return app(RecordEquipmentMeterReadingAction::class)->execute($this->equipment, $type, $value, $this->technician);
    }

    private function reset(string $baseline, EquipmentMeterTypeEnum $type = EquipmentMeterTypeEnum::UsageHours, EquipmentMeterResetReasonEnum $reason = EquipmentMeterResetReasonEnum::Replacement): EquipmentMeterReset
    {
        return app(ResetEquipmentMeterAction::class)->execute($this->equipment, $type, $baseline, $reason, $this->technician);
    }

    private function latest(EquipmentMeterTypeEnum $type = EquipmentMeterTypeEnum::UsageHours): EquipmentMeterReading
    {
        return $this->equipment->latestMeterReading($type);
    }

    // --- lifecycle --------------------------------------------------------

    public function test_replacing_an_operating_hours_meter_keeps_the_cumulative_usage(): void
    {
        $this->record('8000');
        $this->record('8500');

        $event = $this->reset('0');

        $this->assertSame(1, $event->previous_generation);
        $this->assertSame(2, $event->new_generation);
        $this->assertSame('8500.00', $event->previous_cumulative_value);
        $this->assertSame('0.00', $event->new_baseline_value);
        $this->assertSame('8500.00', $event->new_offset);
        $this->assertSame('8500.00', $this->latest()->cumulative_value);
        $this->assertSame(2, $this->latest()->meter_generation);
        $this->assertSame('0.00', $this->latest()->value);
    }

    public function test_a_new_generation_accepts_lower_raw_values_and_computes_cumulative(): void
    {
        $this->record('8500');
        $this->reset('0');

        $this->record('125');

        $this->assertSame('125.00', $this->latest()->value);
        $this->assertSame('8625.00', $this->latest()->cumulative_value);

        try {
            $this->record('100');
            $this->fail('A lower reading in the same generation must be rejected.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame('125.00', $this->latest()->value);
    }

    public function test_multiple_replacements_keep_the_cumulative_usage_monotonic(): void
    {
        $this->record('8000');
        $this->record('8500');
        $this->reset('0');
        $this->record('125');
        $this->reset('100');
        $this->record('350');

        $this->assertSame('8875.00', $this->latest()->cumulative_value);
        $this->assertSame(3, $this->latest()->meter_generation);
        $this->assertSame(2, EquipmentMeterReset::count());
    }

    public function test_a_cycles_meter_can_be_replaced(): void
    {
        $this->record('42000', EquipmentMeterTypeEnum::Cycles);
        $this->reset('0', EquipmentMeterTypeEnum::Cycles);
        $this->record('500', EquipmentMeterTypeEnum::Cycles);

        $this->assertSame('42500.00', $this->latest(EquipmentMeterTypeEnum::Cycles)->cumulative_value);
        $this->assertSame(2, $this->latest(EquipmentMeterTypeEnum::Cycles)->meter_generation);
    }

    public function test_a_counter_rollover_is_a_supported_reason(): void
    {
        $this->record('999999');

        $event = $this->reset('10', reason: EquipmentMeterResetReasonEnum::CounterRollover);

        $this->assertSame('counter_rollover', $event->reason);
        $this->assertSame('999999.00', $this->latest()->cumulative_value);
    }

    public function test_a_reset_without_a_baseline_reading_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->reset('0');
    }

    public function test_an_invalid_baseline_is_rejected(): void
    {
        $this->record('100');

        try {
            $this->reset('12.345');
            $this->fail('Three decimals must be rejected.');
        } catch (ValidationException) {
            // expected
        }

        try {
            $this->reset('10.5', EquipmentMeterTypeEnum::Cycles);
            $this->fail('Fractional cycles must be rejected.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, EquipmentMeterReset::count());
    }

    public function test_the_previous_generation_history_is_never_overwritten(): void
    {
        $first = $this->record('8000');
        $second = $this->record('8500');
        $this->reset('0');

        $this->assertSame('8000.00', $first->fresh()->value);
        $this->assertSame('8500.00', $second->fresh()->value);
        $this->assertSame(1, $second->fresh()->meter_generation);
    }

    public function test_the_reset_is_audited(): void
    {
        $this->record('100');
        $event = $this->reset('0');

        $this->assertTrue(
            Audit::where('auditable_type', EquipmentMeterReset::class)->where('auditable_id', $event->id)->exists()
        );
    }

    public function test_a_failed_reset_leaves_no_records(): void
    {
        $this->record('100');
        $this->equipment->delete();

        try {
            app(ResetEquipmentMeterAction::class)->execute(
                $this->equipment,
                EquipmentMeterTypeEnum::UsageHours,
                '0',
                EquipmentMeterResetReasonEnum::Replacement,
                $this->technician,
            );
            $this->fail('A reset for a deleted equipment must fail.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, EquipmentMeterReset::count());
    }

    // --- API --------------------------------------------------------------

    public function test_an_administrator_can_reset_through_the_api(): void
    {
        $admin = $this->createAdmin();
        $this->record('500');

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings/reset", [
                'meter_type' => 'usage_hours',
                'baseline_value' => '0',
                'reason' => 'replacement',
                'notes' => 'New meter installed',
            ])
            ->assertCreated()
            ->assertJsonPath('reset.new_generation', 2)
            ->assertJsonPath('reset.previous_cumulative_value', '500.00')
            ->assertJsonPath('reset.recorded_by_name', $admin->name);
    }

    public function test_a_technician_can_reset_through_the_api(): void
    {
        $this->record('500');

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings/reset", [
                'meter_type' => 'usage_hours',
                'baseline_value' => '0',
                'reason' => 'hardware_reset',
            ])
            ->assertCreated();
    }

    public function test_an_operator_cannot_reset(): void
    {
        $operator = $this->createRegularUser();
        $this->record('500');

        $this->withHeader('X-Auth-Token', (string) $operator->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings/reset", [
                'meter_type' => 'usage_hours',
                'baseline_value' => '0',
                'reason' => 'replacement',
            ])
            ->assertForbidden();
    }

    public function test_a_guest_cannot_reset(): void
    {
        $this->postJson("/equipments/{$this->equipment->id}/meter-readings/reset", [
            'meter_type' => 'usage_hours',
            'baseline_value' => '0',
            'reason' => 'replacement',
        ])->assertUnauthorized();
    }

    public function test_an_invalid_reason_is_rejected(): void
    {
        $this->record('500');

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings/reset", [
                'meter_type' => 'usage_hours',
                'baseline_value' => '0',
                'reason' => 'because',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    // --- preventive maintenance continuity -------------------------------

    public function test_a_replacement_does_not_change_the_threshold_and_generates_no_ticket(): void
    {
        $this->record('8500');

        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $this->equipment->id,
            'interval_type' => 'usage_hours',
            'interval_value' => 500,
            'active' => true,
            'next_due_date' => null,
            'next_due_value' => '9000.00',
        ]);

        $this->reset('0');

        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);

        $this->assertSame('9000.00', $plan->fresh()->next_due_value);
        $this->assertSame(0, Ticket::where('source', 'preventive')->count());
    }

    public function test_reaching_the_original_threshold_after_a_replacement_generates_one_ticket(): void
    {
        $this->record('8500');

        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $this->equipment->id,
            'interval_type' => 'usage_hours',
            'interval_value' => 500,
            'active' => true,
            'next_due_date' => null,
            'next_due_value' => '9000.00',
        ]);

        $this->reset('0');
        $this->record('500');

        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);

        $occurrence = $plan->meterOccurrences()->sole();
        $this->assertSame('9000.00', $occurrence->due_value);
        $this->assertSame('9000.00', $occurrence->triggered_cumulative_value);
        $this->assertSame('500.00', $occurrence->triggered_value);
        $this->assertSame(2, $occurrence->meter_generation);
        $this->assertSame(1, Ticket::where('source', 'preventive')->count());
        $this->assertSame('9500.00', $plan->fresh()->next_due_value);
    }

    public function test_catch_up_continues_across_generations(): void
    {
        $this->record('8500');

        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $this->equipment->id,
            'interval_type' => 'usage_hours',
            'interval_value' => 500,
            'active' => true,
            'next_due_date' => null,
            'next_due_value' => '9000.00',
        ]);

        $this->reset('0');
        $this->record('2000'); // cumulative 10500

        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);
        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);

        $dueValues = MaintenancePlanMeterOccurrence::where('maintenance_plan_id', $plan->id)
            ->orderBy('due_value')
            ->pluck('due_value')
            ->map(fn ($v) => (string) $v)
            ->all();
        $this->assertSame(['9000.00', '9500.00'], $dueValues);
        $this->assertSame('10000.00', $plan->fresh()->next_due_value);
    }

    public function test_the_ui_shows_the_reset_workflow_to_authorized_users(): void
    {
        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee('id="meterResetForm"', false)
            ->assertSee('id="equipmentMeters"', false);
    }

    public function test_the_index_exposes_generations_resets_and_permissions(): void
    {
        $this->record('100');
        $this->reset('0');

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->getJson("/equipments/{$this->equipment->id}/meter-readings")
            ->assertOk()
            ->assertJsonPath('current.usage_hours.meter_generation', 2)
            ->assertJsonPath('current.usage_hours.cumulative_value', '100.00')
            ->assertJsonPath('resets.0.new_generation', 2)
            ->assertJsonPath('can_reset', true)
            ->assertJsonPath('can_record', true);
    }
}
