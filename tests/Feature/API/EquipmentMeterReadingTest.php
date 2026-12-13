<?php

declare(strict_types=1);

namespace Tests\Feature\API;

use App\Actions\RecordEquipmentMeterReadingAction;
use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Audit;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\Base\FeatureTestCase;

final class EquipmentMeterReadingTest extends FeatureTestCase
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

    // --- model and action -------------------------------------------------

    public function test_a_reading_belongs_to_the_equipment_on_the_assets_connection(): void
    {
        $reading = $this->record('1250.50');

        $this->assertSame('assets', $reading->getConnectionName());
        $this->assertSame($this->equipment->id, $reading->equipment->id);
        $this->assertSame('1250.50', $reading->value);
        $this->assertSame(EquipmentMeterTypeEnum::UsageHours->value, $reading->meter_type);
        $this->assertSame($this->technician->id, $reading->recorded_by);
        $this->assertNotNull($reading->recorded_at);
    }

    public function test_the_first_reading_of_a_meter_is_accepted(): void
    {
        $this->assertSame(0, EquipmentMeterReading::count());

        $this->record('10');

        $this->assertSame(1, EquipmentMeterReading::count());
    }

    public function test_a_higher_reading_is_accepted_and_an_equal_one_too(): void
    {
        $this->record('1250.50');
        $this->record('1275.25');
        $this->record('1275.25');

        $this->assertSame('1275.25', $this->equipment->latestMeterReading(EquipmentMeterTypeEnum::UsageHours)?->value);
    }

    public function test_a_lower_reading_is_rejected_and_nothing_is_written(): void
    {
        $this->record('1250.50');

        try {
            $this->record('1270.00' === '1270.00' ? '1249.99' : '0');
            $this->fail('A decreasing reading must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('value', $e->errors());
        }

        $this->assertSame(1, EquipmentMeterReading::count());
    }

    public function test_meter_types_are_independent(): void
    {
        $this->record('100', EquipmentMeterTypeEnum::UsageHours);
        $this->record('5', EquipmentMeterTypeEnum::Cycles);

        $this->assertSame('100.00', $this->equipment->latestMeterReading(EquipmentMeterTypeEnum::UsageHours)?->value);
        $this->assertSame('5.00', $this->equipment->latestMeterReading(EquipmentMeterTypeEnum::Cycles)?->value);
    }

    public function test_fractional_cycle_readings_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->record('42500.5', EquipmentMeterTypeEnum::Cycles);
    }

    public function test_the_reading_creates_an_audit_entry(): void
    {
        $reading = $this->record('10');

        $this->assertTrue(
            Audit::where('auditable_type', EquipmentMeterReading::class)
                ->where('auditable_id', $reading->id)
                ->exists()
        );
    }

    public function test_history_is_newest_first(): void
    {
        $this->record('1');
        $this->record('2');
        $this->record('3');

        $values = $this->equipment->meterReadings()->ofType(EquipmentMeterTypeEnum::UsageHours)->pluck('value')->all();

        $this->assertSame(['3.00', '2.00', '1.00'], $values);
    }

    // --- API --------------------------------------------------------------

    public function test_an_administrator_can_list_and_record_readings(): void
    {
        $admin = $this->createAdmin();

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", [
                'meter_type' => 'usage_hours',
                'value' => '42.5',
                'notes' => 'After overhaul',
            ])
            ->assertCreated()
            ->assertJsonPath('reading.value', '42.50')
            ->assertJsonPath('reading.recorded_by_name', $admin->name);

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->getJson("/equipments/{$this->equipment->id}/meter-readings")
            ->assertOk()
            ->assertJsonPath('can_record', true)
            ->assertJsonPath('current.usage_hours.value', '42.50')
            ->assertJsonStructure(['current' => ['usage_hours', 'cycles'], 'readings' => ['data', 'meta' => ['current_page']]]);
    }

    public function test_a_technician_can_list_and_record_readings(): void
    {
        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", [
                'meter_type' => 'cycles',
                'value' => '42000',
            ])
            ->assertCreated();

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->getJson("/equipments/{$this->equipment->id}/meter-readings")
            ->assertOk()
            ->assertJsonPath('current.cycles.value', '42000.00');
    }

    public function test_an_operator_receives_forbidden(): void
    {
        $operator = $this->createRegularUser();

        $this->withHeader('X-Auth-Token', (string) $operator->api_token)
            ->getJson("/equipments/{$this->equipment->id}/meter-readings")
            ->assertForbidden();

        $this->withHeader('X-Auth-Token', (string) $operator->api_token)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", [
                'meter_type' => 'usage_hours',
                'value' => '1',
            ])
            ->assertForbidden();
    }

    public function test_an_unauthenticated_user_receives_unauthorized(): void
    {
        $this->getJson("/equipments/{$this->equipment->id}/meter-readings")->assertUnauthorized();
    }

    public function test_invalid_meter_type_negative_and_excess_precision_are_rejected(): void
    {
        $headers = ['X-Auth-Token' => (string) $this->technician->api_token];

        $this->withHeaders($headers)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", ['meter_type' => 'temperature', 'value' => '10'])
            ->assertUnprocessable()->assertJsonValidationErrors('meter_type');

        $this->withHeaders($headers)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", ['meter_type' => 'usage_hours', 'value' => '-5'])
            ->assertUnprocessable()->assertJsonValidationErrors('value');

        $this->withHeaders($headers)
            ->postJson("/equipments/{$this->equipment->id}/meter-readings", ['meter_type' => 'usage_hours', 'value' => '10.123'])
            ->assertUnprocessable()->assertJsonValidationErrors('value');
    }

    public function test_readings_of_another_equipment_are_never_exposed(): void
    {
        $other = Equipment::factory()->create();

        $this->record('111');

        $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->getJson("/equipments/{$other->id}/meter-readings")
            ->assertOk()
            ->assertJsonPath('current.usage_hours', null)
            ->assertJsonCount(0, 'readings.data');
    }

    public function test_the_ui_section_is_rendered_for_authorized_users_only(): void
    {
        $admin = $this->createAdmin();

        $this->withHeader('X-Auth-Token', (string) $admin->api_token)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertOk()
            ->assertSee('id="equipmentMeters"', false)
            ->assertSee('id="meterForm"', false);

        $operator = $this->createRegularUser();

        $this->withHeader('X-Auth-Token', (string) $operator->api_token)
            ->get("/ui/equipments/{$this->equipment->id}")
            ->assertForbidden();
    }
}
