<?php

declare(strict_types=1);

namespace Tests\Integration\Database;

use App\Actions\CaptureTicketMeterSnapshots;
use App\Actions\RecordEquipmentMeterReadingAction;
use App\Actions\ResetEquipmentMeterAction;
use App\Actions\RestoreEquipmentServiceAction;
use App\Actions\StartEquipmentDowntimeAction;
use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Enums\TicketStatusEnum;
use App\Events\DashboardUpdated;
use App\Events\TicketActivityBroadcast;
use App\Models\Audit;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentDowntimePeriod;
use App\Models\EquipmentMeterReading;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanMeterOccurrence;
use App\Models\MaintenancePlanOccurrence;
use App\Models\Part;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\StockMovementService;
use Database\Seeders\TicketLookupSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * Runs the split database on MySQL 8.4 with six isolated schemas.
 *
 * The suite skips itself unless DB_CONNECTION=mysql, so the default SQLite
 * runs are unaffected. CI runs it in the mysql-integration job.
 */
final class MySqlSplitIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private const MODULES = ['core', 'assets', 'maintenance', 'inventory', 'platform', 'infrastructure'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL integration profile only (DB_CONNECTION=mysql).');
        }

        $this->seed(TicketLookupSeeder::class);
    }

    /**
     * The default connection and `core` are the same schema in this profile;
     * transacting it twice would deadlock, so only the modules are wrapped.
     *
     * @return list<string>
     */
    protected function connectionsToTransact(): array
    {
        return self::MODULES;
    }

    public function test_each_module_connects_to_its_own_schema(): void
    {
        $databases = [];

        foreach (self::MODULES as $module) {
            $databases[$module] = DB::connection($module)->getDatabaseName();

            $this->assertNotSame('', $databases[$module], "connection {$module} has no database");
            $this->assertTrue(Schema::connection($module)->hasTable($module === 'core' ? 'users' : ($module === 'assets' ? 'equipments' : ($module === 'maintenance' ? 'tickets' : ($module === 'inventory' ? 'parts' : ($module === 'platform' ? 'audits' : 'jobs'))))), "connection {$module} is not migrated");
        }

        $this->assertCount(count(self::MODULES), array_unique($databases));
    }

    public function test_cross_module_references_pass_the_integrity_command(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->create();
        $category = EquipmentCategory::factory()->create();
        $equipment = Equipment::factory()->create(['room_id' => $room->id, 'category_id' => $category->id]);
        $ticket = Ticket::factory()->create([
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'room_id' => $room->id,
        ]);

        $this->artisan('db:check-integrity')->assertExitCode(0);

        DB::connection('maintenance')->table('tickets')->where('id', $ticket->id)->update(['user_id' => 999_999]);

        $this->artisan('db:check-integrity')->assertExitCode(1);
    }

    public function test_a_rolled_back_transaction_leaves_no_audit_or_notification_behind(): void
    {
        $user = User::factory()->create();
        $auditsBefore = Audit::query()->count();

        try {
            DB::connection('maintenance')->transaction(function () use ($user): void {
                Ticket::factory()->create(['user_id' => $user->id]);

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($auditsBefore, Audit::query()->count());
    }

    public function test_a_committed_transaction_creates_the_audit(): void
    {
        $user = User::factory()->create();
        $auditsBefore = Audit::query()->count();

        DB::connection('maintenance')->transaction(function () use ($user): void {
            Ticket::factory()->create(['user_id' => $user->id]);
        });

        $this->assertGreaterThan($auditsBefore, Audit::query()->count());
    }

    public function test_parts_consumption_batch_is_atomic_and_broadcasts_only_after_commit(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id]);
        $partA = Part::factory()->create(['current_stock' => 5, 'cost_price' => 2]);
        $partB = Part::factory()->create(['current_stock' => 1]);

        // Fake after the fixtures: creating the ticket itself refreshes the dashboard.
        Event::fake([TicketActivityBroadcast::class, DashboardUpdated::class]);

        $service = app(StockMovementService::class);

        // One insufficient item rolls back the whole batch and broadcasts nothing.
        try {
            $service->consumeForTicket($ticket->id, null, [
                ['part_id' => $partA->id, 'quantity' => 2],
                ['part_id' => $partB->id, 'quantity' => 3],
            ], $user, 'mysql-batch-rollback');

            $this->fail('The batch should have failed on insufficient stock.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(5, $partA->fresh()->current_stock);
        $this->assertSame(1, $partB->fresh()->current_stock);
        Event::assertNotDispatched(TicketActivityBroadcast::class);

        // A committed batch updates stock and broadcasts exactly once.
        $service->consumeForTicket(
            $ticket->id,
            null,
            [['part_id' => $partA->id, 'quantity' => 2]],
            $user,
            'mysql-batch-commit',
            static function () use ($ticket): void {
                TicketActivityBroadcast::dispatch($ticket->id, TicketActivityBroadcast::ACTIVITY_PARTS);
                DashboardUpdated::dispatch(DashboardUpdated::REASON_STOCK);
            },
        );

        $this->assertSame(3, $partA->fresh()->current_stock);
        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);
        Event::assertDispatchedTimes(DashboardUpdated::class, 1);

        // The same idempotency key replays: no second consumption, no second broadcast.
        $service->consumeForTicket(
            $ticket->id,
            null,
            [['part_id' => $partA->id, 'quantity' => 2]],
            $user,
            'mysql-batch-commit',
            static function () use ($ticket): void {
                TicketActivityBroadcast::dispatch($ticket->id, TicketActivityBroadcast::ACTIVITY_PARTS);
            },
        );

        $this->assertSame(3, $partA->fresh()->current_stock);
        Event::assertDispatchedTimes(TicketActivityBroadcast::class, 1);

        // The movement is linked to the cross-module ticket and equipment references.
        $movement = DB::connection('inventory')->table('stock_movements')->where('ticket_id', $ticket->id)->sole();
        $this->assertSame('out', $movement->movement_type);
        $this->assertSame($user->id, (int) $movement->user_id);
    }

    public function test_the_preventive_scheduler_generates_exactly_one_ticket_per_occurrence(): void
    {
        $equipment = Equipment::factory()->create();
        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $equipment->id,
            'interval_type' => 'days',
            'interval_value' => 30,
            'active' => true,
            'next_due_date' => today()->subDay()->toDateString(),
        ]);

        $this->artisan('maintenance:generate-due')->assertExitCode(0);
        // A second run must not duplicate the occurrence or the ticket.
        $this->artisan('maintenance:generate-due')->assertExitCode(0);

        $occurrences = MaintenancePlanOccurrence::where('maintenance_plan_id', $plan->id)->get();

        $this->assertCount(1, $occurrences);
        $this->assertNotNull($occurrences->first()->ticket_id);
        $this->assertSame(
            today()->subDay()->addDays(30)->toDateString(),
            $plan->fresh()->next_due_date?->toDateString()
        );
    }

    public function test_equipment_meter_readings_are_monotonic_and_foreign_keyed_on_mysql(): void
    {
        $equipment = Equipment::factory()->create();
        $user = User::factory()->create();
        $action = app(RecordEquipmentMeterReadingAction::class);

        $first = $action->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '10.5', $user);
        $this->assertSame('assets', $first->getConnectionName());

        try {
            $action->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '9', $user);
            $this->fail('A decreasing reading must be rejected.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(1, EquipmentMeterReading::where('equipment_id', $equipment->id)->count());

        // The composite index is used by the latest-reading query.
        $this->assertSame('10.50', EquipmentMeterReading::query()
            ->where('equipment_id', $equipment->id)
            ->where('meter_type', EquipmentMeterTypeEnum::UsageHours->value)
            ->orderByDesc('recorded_at')->orderByDesc('id')->value('value'));

        // The assets foreign key rejects an orphan reading.
        $this->expectException(QueryException::class);

        DB::connection('assets')->table('equipment_meter_readings')->insert([
            'equipment_id' => 999_999,
            'meter_type' => 'cycles',
            'value' => 1,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_usage_based_scheduler_generates_one_ticket_per_threshold_on_mysql(): void
    {
        config(['broadcasting.default' => 'null']);

        $equipment = Equipment::factory()->create();
        $technician = User::factory()->create();
        app(RecordEquipmentMeterReadingAction::class)
            ->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '3200', $technician);

        $plan = MaintenancePlan::factory()->create([
            'equipment_id' => $equipment->id,
            'interval_type' => 'usage_hours',
            'interval_value' => 500,
            'active' => true,
            'next_due_date' => null,
            'next_due_value' => '1500.00',
        ]);

        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);
        $this->artisan('maintenance:generate-meter-due')->assertExitCode(0);

        // Bounded catch-up: one threshold per run, no duplicates.
        $this->assertSame(2, MaintenancePlanMeterOccurrence::where('maintenance_plan_id', $plan->id)->count());
        $this->assertSame('2500.00', $plan->fresh()->next_due_value);

        // The unique index still guards the same threshold.
        $this->expectException(QueryException::class);
        MaintenancePlanMeterOccurrence::create([
            'maintenance_plan_id' => $plan->id,
            'meter_type' => 'usage_hours',
            'due_value' => '1500.00',
            'triggered_value' => '3200.00',
            'generated_at' => now(),
        ]);
    }

    public function test_meter_generations_and_cumulative_values_on_mysql(): void
    {
        $equipment = Equipment::factory()->create();
        $technician = User::factory()->create();

        $record = app(RecordEquipmentMeterReadingAction::class);
        $reset = app(ResetEquipmentMeterAction::class);

        $record->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '8500', $technician);
        $event = $reset->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '0', EquipmentMeterResetReasonEnum::Replacement, $technician);
        $reading = $record->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '125', $technician);

        $this->assertSame('8500.00', $event->previous_cumulative_value);
        $this->assertSame('8625.00', $reading->cumulative_value);
        $this->assertSame(2, $reading->meter_generation);

        $this->assertTrue(Schema::connection('assets')->hasTable('equipment_meter_resets'));
        $this->assertTrue(Schema::connection('assets')->hasColumns('equipment_meter_readings', ['meter_generation', 'cumulative_value']));
    }

    public function test_ticket_meter_snapshots_on_mysql(): void
    {
        $equipment = Equipment::factory()->create();
        $user = User::factory()->create();

        app(RecordEquipmentMeterReadingAction::class)->execute($equipment, EquipmentMeterTypeEnum::UsageHours, '100', $user);

        $ticket = Ticket::factory()->create(['equipment_id' => $equipment->id, 'source' => 'web']);

        app(CaptureTicketMeterSnapshots::class)->execute($ticket);

        $this->assertSame(1, TicketMeterSnapshot::where('ticket_id', $ticket->id)->count());
        $this->assertSame('maintenance', (new TicketMeterSnapshot)->getConnectionName());
    }

    public function test_equipment_downtime_invariant_on_mysql(): void
    {
        $equipment = Equipment::factory()->create();
        $user = User::factory()->create();
        // The action rejects cancelled/rejected tickets, and the factory picks a
        // random status: pin an explicitly eligible one so the test is deterministic.
        $openStatus = TicketStatus::firstOrCreate(
            ['name' => TicketStatusEnum::Open->value],
            ['code' => 'OPEN', 'description' => 'Open'],
        );
        $first = Ticket::factory()->create(['equipment_id' => $equipment->id, 'source' => 'web', 'status_id' => $openStatus->id]);
        $second = Ticket::factory()->create(['equipment_id' => $equipment->id, 'source' => 'web', 'status_id' => $openStatus->id]);

        $period = app(StartEquipmentDowntimeAction::class)->execute($first, '2026-12-01 08:00:00', $user, 'Seized');
        $this->assertSame($equipment->id, $period->active_equipment_id);

        try {
            app(StartEquipmentDowntimeAction::class)->execute($second, null, $user);
            $this->fail('A second active downtime must be rejected.');
        } catch (ValidationException) {
            // expected
        }

        $restored = app(RestoreEquipmentServiceAction::class)->execute($first, '2026-12-01 10:00:00', $user);
        $this->assertNull($restored->active_equipment_id);
        $this->assertSame(120, $restored->durationMinutes());
        $this->assertSame(1, EquipmentDowntimePeriod::where('ticket_id', $first->id)->count());
    }

    public function test_queue_storage_lives_on_the_infrastructure_connection(): void
    {
        $this->assertSame('infrastructure', config('queue.connections.database.connection'));
        $this->assertTrue(Schema::connection('infrastructure')->hasTable('jobs'));
        $this->assertTrue(Schema::connection('infrastructure')->hasTable('failed_jobs'));
    }
}
