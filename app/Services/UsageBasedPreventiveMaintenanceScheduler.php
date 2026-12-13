<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CreatePreventiveTicketAction;
use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanMeterOccurrence;
use App\Services\Concerns\ResolvesMaintenanceSchedulerActor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Generates preventive maintenance tickets when an equipment meter reaches a
 * plan threshold.
 *
 * One occurrence per plan and due value is guaranteed by the unique index,
 * the plan row lock and the transaction that also advances the threshold.
 * Catch-up policy: at most one occurrence per plan per run and at most
 * `limit` generated tickets, oldest threshold first - a backlog drains over
 * several runs and no threshold is skipped.
 */
final readonly class UsageBasedPreventiveMaintenanceScheduler
{
    use ResolvesMaintenanceSchedulerActor;

    public function __construct(
        private CreatePreventiveTicketAction $createTicket,
    ) {}

    /**
     * @return array{checked: int, generated: int, skipped: int, awaiting_baseline: int, errors: int}
     */
    public function run(bool $dryRun = false, int $limit = 50): array
    {
        $limit = max(1, min($limit, 500));
        $summary = ['checked' => 0, 'generated' => 0, 'skipped' => 0, 'awaiting_baseline' => 0, 'errors' => 0];

        // Plans without a threshold wait for the first reading; that reading
        // becomes the baseline and never generates a retroactive ticket.
        $baselinePlans = MaintenancePlan::query()
            ->where('active', true)
            ->whereIn('interval_type', $this->meterTypes())
            ->whereNull('next_due_value')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($baselinePlans as $plan) {
            $summary['checked']++;

            try {
                $outcome = $dryRun ? 'awaiting_baseline' : $this->establishBaseline($plan);
                $summary[$outcome]++;
            } catch (Throwable $e) {
                $summary['errors']++;
                Log::error('Usage-based preventive baseline failed', [
                    'plan_id' => $plan->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $candidates = MaintenancePlan::query()
            ->where('active', true)
            ->whereIn('interval_type', $this->meterTypes())
            ->whereNotNull('next_due_value')
            ->orderBy('next_due_value')
            ->orderBy('id')
            // Bounded look-ahead: only due plans count against the limit.
            ->limit($limit * 5)
            ->get();

        $readings = $this->latestReadings($candidates);

        // Orphaned plans (equipment deleted in assets) must surface as errors,
        // not silently wait forever for a reading that can never arrive.
        $existingEquipmentIds = Equipment::query()
            ->whereIn('id', $candidates->pluck('equipment_id')->unique()->values()->all())
            ->pluck('id')
            ->all();

        $candidates = $candidates->filter(function (MaintenancePlan $plan) use ($existingEquipmentIds, &$summary): bool {
            if (in_array($plan->equipment_id, $existingEquipmentIds, true)) {
                return true;
            }

            $summary['errors']++;
            Log::error('Usage-based preventive maintenance plan references a missing equipment', [
                'plan_id' => $plan->id,
                'equipment_id' => $plan->equipment_id,
            ]);

            return false;
        });

        $due = $candidates->filter(function (MaintenancePlan $plan) use ($readings): bool {
            $meterType = $plan->meterType();
            $reading = $meterType !== null ? $readings[$plan->equipment_id.':'.$meterType->value] ?? null : null;
            $readingValue = $reading instanceof EquipmentMeterReading ? (string) ($reading->cumulative_value ?? $reading->value) : null;
            $due = $plan->next_due_value;

            return $readingValue !== null
                && is_numeric($readingValue)
                && is_numeric($due)
                && bccomp($readingValue, $due, 2) >= 0;
        })->take($limit);

        foreach ($due as $plan) {
            $summary['checked']++;

            try {
                $outcome = $dryRun ? 'generated' : $this->generate($plan);
                $summary[$outcome]++;
            } catch (Throwable $e) {
                $summary['errors']++;
                Log::error('Usage-based preventive maintenance generation failed', [
                    'plan_id' => $plan->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Authoritative count: baseline plans processed above may have left it.
        $summary['awaiting_baseline'] = MaintenancePlan::query()
            ->where('active', true)
            ->whereIn('interval_type', $this->meterTypes())
            ->whereNull('next_due_value')
            ->count();

        return $summary;
    }

    /**
     * Latest reading per equipment and meter type in one assets query.
     *
     * @param  Collection<int, MaintenancePlan>  $plans
     * @return array<string, EquipmentMeterReading>
     */
    private function latestReadings(Collection $plans): array
    {
        $equipmentIds = $plans->pluck('equipment_id')->unique()->values()->all();

        if ($equipmentIds === []) {
            return [];
        }

        $latest = [];

        // Ascending order: the last row for a key is the newest.
        foreach (EquipmentMeterReading::query()
            ->whereIn('equipment_id', $equipmentIds)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get() as $reading) {
            $latest[$reading->equipment_id.':'.$reading->meter_type] = $reading;
        }

        return $latest;
    }

    /**
     * First reading of a plan: it becomes the baseline, no ticket is created.
     *
     * @return 'skipped'|'awaiting_baseline'
     */
    private function establishBaseline(MaintenancePlan $plan): string
    {
        return DB::connection('maintenance')->transaction(function () use ($plan): string {
            /** @var MaintenancePlan|null $locked */
            $locked = MaintenancePlan::query()->lockForUpdate()->find($plan->id);

            if (! $locked instanceof MaintenancePlan || ! $locked->active || ! $locked->requiresMeterReading() || $locked->next_due_value !== null) {
                return 'skipped';
            }

            $meterType = $locked->meterType();

            if ($meterType === null) {
                return 'skipped';
            }

            $reading = EquipmentMeterReading::query()
                ->where('equipment_id', $locked->equipment_id)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            if (! $reading instanceof EquipmentMeterReading || ! is_numeric((string) $reading->value)) {
                return 'awaiting_baseline';
            }

            $locked->update([
                'next_due_value' => bcadd((string) $reading->value, (string) max(1, $locked->interval_value), 2),
            ]);

            return 'skipped';
        });
    }

    /**
     * @return 'generated'|'skipped'|'awaiting_baseline'
     */
    private function generate(MaintenancePlan $plan): string
    {
        return DB::connection('maintenance')->transaction(function () use ($plan): string {
            /** @var MaintenancePlan|null $locked */
            $locked = MaintenancePlan::query()->lockForUpdate()->find($plan->id);

            if (! $locked instanceof MaintenancePlan
                || ! $locked->active
                || ! $locked->requiresMeterReading()
                || $locked->next_due_value === null) {
                return 'skipped';
            }

            $meterType = $locked->meterType();

            if ($meterType === null) {
                return 'skipped';
            }

            $equipment = Equipment::query()->find($locked->equipment_id);

            if (! $equipment instanceof Equipment) {
                throw new RuntimeException("Equipment {$locked->equipment_id} no longer exists for plan {$locked->id}.");
            }

            if (! $equipment->active) {
                Log::warning('Usage-based preventive maintenance skipped for inactive equipment', [
                    'plan_id' => $locked->id,
                    'equipment_id' => $equipment->id,
                ]);

                return 'skipped';
            }

            $reading = EquipmentMeterReading::query()
                ->where('equipment_id', $equipment->id)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            if (! $reading instanceof EquipmentMeterReading) {
                return 'awaiting_baseline';
            }

            $due = (string) $locked->next_due_value;

            if (! is_numeric($due)) {
                throw new RuntimeException("Plan {$locked->id} has an invalid due value.");
            }

            $readingValue = (string) ($reading->cumulative_value ?? $reading->value);

            if (! is_numeric($readingValue)) {
                throw new RuntimeException("Reading {$reading->id} has an invalid value.");
            }

            if (bccomp($readingValue, $due, 2) < 0) {
                return 'skipped';
            }

            $interval = (string) max(1, $locked->interval_value);
            $next = bcadd($due, $interval, 2);

            $occurrence = MaintenancePlanMeterOccurrence::query()
                ->where('maintenance_plan_id', $locked->id)
                ->where('due_value', $due)
                ->lockForUpdate()
                ->first();

            // Crash recovery: the occurrence exists but the workflow stopped
            // before the plan advanced. Finish the advance, never duplicate.
            if ($occurrence !== null && $occurrence->ticket_id !== null) {
                $locked->update(['next_due_value' => $next]);

                return 'skipped';
            }

            if ($occurrence === null) {
                $occurrence = MaintenancePlanMeterOccurrence::create([
                    'maintenance_plan_id' => $locked->id,
                    'meter_type' => $meterType->value,
                    'due_value' => $due,
                    // `triggered_value` keeps its historical meaning (the raw
                    // meter at generation); the cumulative value is explicit.
                    'triggered_value' => (string) $reading->value,
                    'triggered_cumulative_value' => (string) ($reading->cumulative_value ?? $reading->value),
                    'meter_generation' => $reading->meter_generation,
                    'triggering_reading_id' => $reading->id,
                    'generated_at' => $reading->recorded_at,
                ]);
            }

            $ticket = $this->createTicket->execute(
                admin: $this->resolveActor(),
                title: $locked->name.' - '.__('maintenance_plan.preventive_maintenance'),
                description: $this->description($locked, $equipment, $meterType, $due, (string) ($reading->cumulative_value ?? $reading->value)),
                scheduledAt: $reading->recorded_at,
                equipmentId: $equipment->id,
                source: 'preventive',
            );

            $occurrence->update(['ticket_id' => $ticket->id]);
            $locked->update([
                'next_due_value' => $next,
                'last_generated_at' => now(),
            ]);

            return 'generated';
        });
    }

    private function description(
        MaintenancePlan $plan,
        Equipment $equipment,
        EquipmentMeterTypeEnum $meterType,
        string $due,
        string $reading,
    ): string {
        $unit = $meterType->unit();

        $lines = [
            __('maintenance_plan.scheduled_preventive_maintenance'),
            __('equipment.equipment').': '.$equipment->name,
            __('maintenance_plan.due_threshold').': '.$due.($unit !== '' ? ' '.$unit : ''),
            __('maintenance_plan.triggering_reading').': '.$reading.($unit !== '' ? ' '.$unit : ''),
        ];

        if ($plan->description !== null && trim($plan->description) !== '') {
            $lines[] = trim($plan->description);
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    private function meterTypes(): array
    {
        return ['usage_hours', 'cycles'];
    }
}
