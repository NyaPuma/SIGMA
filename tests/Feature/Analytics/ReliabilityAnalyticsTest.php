<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Actions\CaptureTicketMeterSnapshots;
use App\Actions\CreatePreventiveTicketAction;
use App\Actions\CreatePublicTicketAction;
use App\Actions\CreateTicketAction;
use App\Actions\RecordEquipmentMeterReadingAction;
use App\Actions\ResetEquipmentMeterAction;
use App\DTOs\CreateTicketData;
use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Enums\PublicTicketProblemTypeEnum;
use App\Enums\TicketPriorityEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Equipment;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\AnalyticsDashboardService;
use Illuminate\Support\Facades\Cache;
use Tests\Base\FeatureTestCase;

/**
 * Reliability KPIs: failure-time snapshots, MTTR from repair minutes, MTBF
 * from cumulative operating hours, coverage and monthly grouping.
 */
final class ReliabilityAnalyticsTest extends FeatureTestCase
{
    private Equipment $equipment;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->equipment = Equipment::factory()->create();
        $this->technician = $this->createTechnician();
    }

    private function reading(string $value, EquipmentMeterTypeEnum $type = EquipmentMeterTypeEnum::UsageHours): void
    {
        app(RecordEquipmentMeterReadingAction::class)->execute($this->equipment, $type, $value, $this->technician);
    }

    private function correctiveTicketThroughAction(): Ticket
    {
        $reporter = $this->createRegularUser();

        return app(CreateTicketAction::class)->execute($reporter, new CreateTicketData(
            title: 'Bearing noise',
            description: 'Abnormal noise on the drive.',
            priority: TicketPriorityEnum::Medium,
            equipmentId: $this->equipment->id,
            roomId: null,
        ));
    }

    private function closedStatusId(): int
    {
        return (int) TicketStatus::where('name', TicketStatusEnum::Closed->value)->value('id');
    }

    private function payload(): array
    {
        Cache::flush();

        return app(AnalyticsDashboardService::class)->getDashboardPayload();
    }

    // --- snapshots --------------------------------------------------------

    public function test_a_corrective_ticket_captures_the_latest_meter_reading(): void
    {
        $this->reading('1000.50');

        $ticket = $this->correctiveTicketThroughAction();

        $snapshot = TicketMeterSnapshot::where('ticket_id', $ticket->id)->sole();
        $this->assertSame('usage_hours', $snapshot->meter_type);
        $this->assertSame($this->equipment->id, $snapshot->equipment_id);
        $this->assertSame('1000.50', $snapshot->raw_value);
        $this->assertSame('1000.50', $snapshot->cumulative_value);
        $this->assertSame(1, $snapshot->meter_generation);
        $this->assertNotNull($snapshot->meter_reading_recorded_at);
        $this->assertNotNull($snapshot->captured_at);
    }

    public function test_a_public_qr_ticket_captures_available_readings(): void
    {
        $this->reading('800');

        $ticket = app(CreatePublicTicketAction::class)->execute(
            $this->equipment,
            PublicTicketProblemTypeEnum::Breakdown,
            'Machine stopped.',
        );

        $this->assertSame(1, TicketMeterSnapshot::where('ticket_id', $ticket->id)->count());
    }

    public function test_a_ticket_without_readings_is_still_created(): void
    {
        $ticket = $this->correctiveTicketThroughAction();

        $this->assertNotNull($ticket->id);
        $this->assertSame(0, TicketMeterSnapshot::where('ticket_id', $ticket->id)->count());
    }

    public function test_a_preventive_ticket_does_not_capture_a_failure_snapshot(): void
    {
        $this->reading('500');
        $admin = $this->createAdmin();

        $ticket = app(CreatePreventiveTicketAction::class)->execute($admin, 'Quarterly check', null, null, null, $this->equipment->id, 'preventive');

        $this->assertSame(0, TicketMeterSnapshot::where('ticket_id', $ticket->id)->count());
    }

    public function test_a_snapshot_is_unique_per_ticket_and_meter_type(): void
    {
        $this->reading('100');
        $ticket = $this->correctiveTicketThroughAction();

        app(CaptureTicketMeterSnapshots::class)->execute($ticket->fresh());

        $this->assertSame(1, TicketMeterSnapshot::where('ticket_id', $ticket->id)->where('meter_type', 'usage_hours')->count());
    }

    // --- MTTR -------------------------------------------------------------

    public function test_mttr_averages_recorded_repair_minutes_only(): void
    {
        $closed = $this->closedStatusId();
        $cancelled = TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Cancelled->value], ['code' => 'CANCELLED']);

        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 30, 'source' => 'web']);
        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 90, 'source' => 'web']);
        // Excluded: null minutes, preventive, cancelled, no equipment, deleted.
        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => null]);
        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 500, 'source' => 'preventive']);
        Ticket::factory()->create(['status_id' => $cancelled->id, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 500]);
        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => null, 'minutes_spent' => 500]);
        Ticket::factory()->create(['status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 500])->delete();

        $payload = $this->payload();

        $this->assertSame(60.0, (float) $payload['mttr_minutes']);
        $this->assertSame(2, $payload['mttr_sample_count']);
        // Lead time stays a separate metric.
        $this->assertArrayHasKey('average_resolution_minutes', $payload);
    }

    public function test_mttr_is_null_without_valid_observations(): void
    {
        $payload = $this->payload();

        $this->assertNull($payload['mttr_minutes']);
        $this->assertSame(0, $payload['mttr_sample_count']);
    }

    // --- MTBF / MCBF ------------------------------------------------------

    public function test_mtbf_uses_cumulative_operating_hours_between_failures(): void
    {
        foreach (['1000', '1500', '2100'] as $value) {
            $this->reading($value);
            $this->correctiveTicketThroughAction();
        }

        $payload = $this->payload();

        // (500 + 600) / 2 = 550 operating hours, 2 intervals.
        $this->assertSame(550.0, (float) $payload['mtbf_operating_hours']);
        $this->assertSame(2, $payload['mtbf_interval_count']);
    }

    public function test_mtbf_does_not_mix_equipment_items(): void
    {
        $other = Equipment::factory()->create();

        $this->reading('1000');
        $this->correctiveTicketThroughAction();
        $this->reading('2000');
        $this->correctiveTicketThroughAction();

        app(RecordEquipmentMeterReadingAction::class)->execute($other, EquipmentMeterTypeEnum::UsageHours, '50', $this->technician);
        $reporter = $this->createRegularUser();
        app(CreateTicketAction::class)->execute($reporter, new CreateTicketData('Other', 'Other', TicketPriorityEnum::Low, $other->id, null));

        $payload = $this->payload();

        // Equipment A contributes 1000; B has one failure and no interval.
        $this->assertSame(1000.0, (float) $payload['mtbf_operating_hours']);
        $this->assertSame(1, $payload['mtbf_interval_count']);
    }

    public function test_mtbf_is_continuous_across_meter_generations(): void
    {
        $this->reading('8500');
        $this->correctiveTicketThroughAction();

        app(ResetEquipmentMeterAction::class)->execute(
            $this->equipment,
            EquipmentMeterTypeEnum::UsageHours,
            '0',
            EquipmentMeterResetReasonEnum::Replacement,
            $this->technician,
        );

        $this->reading('500');
        $this->correctiveTicketThroughAction();

        $payload = $this->payload();

        // Cumulative 8500 -> 9000 across the replacement: 500 hours.
        $this->assertSame(500.0, (float) $payload['mtbf_operating_hours']);
        $this->assertSame(1, $payload['mtbf_interval_count']);
    }

    public function test_mcbf_uses_cycles_and_is_separate_from_mtbf(): void
    {
        foreach (['1000', '3000'] as $value) {
            $this->reading($value, EquipmentMeterTypeEnum::Cycles);
            $reporter = $this->createRegularUser();
            app(CreateTicketAction::class)->execute($reporter, new CreateTicketData('Cycle failure', 'Cycle failure', TicketPriorityEnum::Low, $this->equipment->id, null));
        }

        $payload = $this->payload();

        $this->assertSame(2000.0, (float) $payload['mcbf_cycles']);
        $this->assertSame(1, $payload['mcbf_interval_count']);
        $this->assertNull($payload['mtbf_operating_hours']);
    }

    public function test_mtbf_is_null_with_insufficient_observations(): void
    {
        $this->reading('1000');
        $this->correctiveTicketThroughAction();

        $payload = $this->payload();

        $this->assertNull($payload['mtbf_operating_hours']);
        $this->assertSame(0, $payload['mtbf_interval_count']);
    }

    // --- coverage and monthly --------------------------------------------

    public function test_coverage_reports_missing_readings(): void
    {
        $this->correctiveTicketThroughAction();

        $payload = $this->payload();
        $coverage = $payload['failure_measurement_coverage'];

        $this->assertSame(1, $coverage['corrective_with_equipment']);
        $this->assertSame(0, $coverage['with_usage_snapshot']);
        $this->assertSame(1, $coverage['without_reading']);
        $this->assertSame(168, $coverage['stale_threshold_hours']);
    }

    public function test_equipment_reliability_distinguishes_unavailable_from_zero(): void
    {
        $this->reading('1000');
        $this->correctiveTicketThroughAction();

        $row = collect($this->payload()['equipment_reliability'])
            ->firstWhere('equipment_id', $this->equipment->id);

        $this->assertNotNull($row);
        $this->assertSame(1, $row['failures']);
        $this->assertSame(0, $row['intervals']);
        $this->assertNull($row['mtbf']);
        $this->assertSame(100.0, (float) $row['coverage_percent']);
    }

    public function test_monthly_mttr_groups_repair_minutes_by_completion_month(): void
    {
        $closed = $this->closedStatusId();
        $this->travelTo('2026-11-15 10:00:00');

        Ticket::factory()->create([
            'status_id' => $closed, 'equipment_id' => $this->equipment->id, 'minutes_spent' => 40,
            'opened_at' => '2026-11-01 08:00:00', 'closed_at' => '2026-11-15 10:00:00',
        ]);

        $payload = $this->payload();
        $index = array_search('2026-11', $payload['monthly_mttr']['labels'], true);

        $this->assertNotFalse($index);
        $this->assertSame(40.0, (float) $payload['monthly_mttr']['data'][$index]);
        // The lead time series is separate (14 days 2 h = 20280 minutes).
        $this->assertSame(20280.0, (float) $payload['monthly_resolution_lead_time']['data'][$index]);
    }

    // --- eligibility consistency -----------------------------------------

    public function test_cancelled_rejected_and_deleted_tickets_are_excluded_everywhere(): void
    {
        $cancelled = TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Cancelled->value], ['code' => 'CANCELLED']);
        $rejected = TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Rejected->value], ['code' => 'REJECTED']);

        $this->reading('1000');
        $first = $this->correctiveTicketThroughAction();
        $this->reading('1500');
        $second = $this->correctiveTicketThroughAction();
        $this->reading('1800');
        $badCancelled = $this->correctiveTicketThroughAction();
        $this->reading('2100');
        $badRejected = $this->correctiveTicketThroughAction();
        $this->reading('2400');
        $badDeleted = $this->correctiveTicketThroughAction();

        $badCancelled->update(['status_id' => $cancelled->id]);
        $badRejected->update(['status_id' => $rejected->id]);
        $badDeleted->delete();

        $payload = $this->payload();

        // Only the two eligible failures remain: 1000 -> 1500.
        $this->assertSame(500.0, (float) $payload['mtbf_operating_hours']);
        $this->assertSame(1, $payload['mtbf_interval_count']);
        $this->assertSame(2, $payload['failure_measurement_coverage']['corrective_with_equipment']);
        $this->assertSame(2, $payload['failure_measurement_coverage']['with_usage_snapshot']);
        $this->assertSame(0, $payload['failure_measurement_coverage']['without_reading']);

        $row = collect($payload['equipment_reliability'])->firstWhere('equipment_id', $this->equipment->id);
        $this->assertSame(2, $row['failures']);
        $this->assertSame(1, $row['intervals']);
        $this->assertSame(500.0, (float) $row['mtbf']);
        $this->assertNotNull($first->opened_at);
        $this->assertSame($second->opened_at?->toDateTimeString(), $row['last_failure_at']);
    }

    public function test_per_equipment_and_global_mtbf_agree(): void
    {
        $this->reading('1000');
        $this->correctiveTicketThroughAction();
        $this->reading('1400');
        $this->correctiveTicketThroughAction();
        $this->reading('1900');
        $this->correctiveTicketThroughAction();

        $payload = $this->payload();

        $row = collect($payload['equipment_reliability'])->firstWhere('equipment_id', $this->equipment->id);

        $this->assertSame($payload['mtbf_interval_count'], $row['intervals']);
        $this->assertSame((float) $payload['mtbf_operating_hours'], (float) $row['mtbf']);
    }

    public function test_staleness_is_measured_at_capture_time_not_at_view_time(): void
    {
        $ticket = $this->correctiveTicketThroughAction();

        // Captured 30 days ago with a 1-hour-old reading: fresh when captured.
        TicketMeterSnapshot::create([
            'ticket_id' => $ticket->id,
            'equipment_id' => $this->equipment->id,
            'meter_type' => 'cycles',
            'raw_value' => '1.00',
            'cumulative_value' => '1.00',
            'meter_generation' => 1,
            'meter_reading_recorded_at' => now()->subDays(30)->subHour(),
            'captured_at' => now()->subDays(30),
        ]);

        // Captured now from a 300-hour-old reading: stale at capture.
        TicketMeterSnapshot::create([
            'ticket_id' => $ticket->id,
            'equipment_id' => $this->equipment->id,
            'meter_type' => 'usage_hours',
            'raw_value' => '10.00',
            'cumulative_value' => '10.00',
            'meter_generation' => 1,
            'meter_reading_recorded_at' => now()->subHours(300),
            'captured_at' => now(),
        ]);

        $coverage = $this->payload()['failure_measurement_coverage'];

        $this->assertSame(1, $coverage['stale_snapshots']);
        $this->assertSame(300, $coverage['oldest_source_age_hours']);
    }

    public function test_a_snapshot_without_reading_timestamp_is_handled_safely(): void
    {
        $ticket = $this->correctiveTicketThroughAction();

        TicketMeterSnapshot::create([
            'ticket_id' => $ticket->id,
            'equipment_id' => $this->equipment->id,
            'meter_type' => 'usage_hours',
            'raw_value' => '5.00',
            'cumulative_value' => '5.00',
            'meter_generation' => 1,
            'meter_reading_recorded_at' => null,
            'captured_at' => now(),
        ]);

        $coverage = $this->payload()['failure_measurement_coverage'];

        $this->assertSame(0, $coverage['stale_snapshots']);
        $this->assertNull($coverage['oldest_source_age_hours']);
    }

    // --- authorization ----------------------------------------------------

    public function test_analytics_authorization_is_unchanged(): void
    {
        $operator = $this->createRegularUser();
        $admin = $this->createAdmin();

        $this->getJson('/api/analytics/stats')->assertUnauthorized();
        $this->withHeader('X-Auth-Token', (string) $operator->api_token)->getJson('/api/analytics/stats')->assertForbidden();
        $this->flushHeaders();
        $this->withHeader('X-Auth-Token', (string) $admin->api_token)->getJson('/api/analytics/stats')->assertOk()
            ->assertJsonStructure(['mttr_minutes', 'mttr_sample_count', 'average_resolution_minutes', 'mtbf_operating_hours', 'mtbf_interval_count', 'failure_measurement_coverage', 'equipment_reliability', 'monthly_mttr', 'monthly_resolution_lead_time']);
    }
}
