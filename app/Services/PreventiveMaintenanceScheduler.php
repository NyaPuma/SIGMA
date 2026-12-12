<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CreatePreventiveTicketAction;
use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Models\Equipment;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanOccurrence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Generates preventive maintenance tickets for due day-based plans.
 *
 * One occurrence per plan and due date is guaranteed by the unique index on
 * (maintenance_plan_id, due_date), the plan row lock and the transaction that
 * also advances the plan. A late run never drifts the schedule: the next due
 * date is the previous due date plus the interval, not "today plus interval".
 *
 * Catch-up policy: each run processes at most one occurrence per plan and at
 * most `limit` plans, oldest due date first. A backlog therefore drains over
 * several runs instead of creating an unbounded burst of tickets, and no
 * occurrence is silently skipped.
 */
final readonly class PreventiveMaintenanceScheduler
{
    public function __construct(
        private CreatePreventiveTicketAction $createTicket,
    ) {}

    /**
     * @return array{checked: int, generated: int, skipped: int, errors: int}
     */
    public function run(bool $dryRun = false, int $limit = 50): array
    {
        $limit = max(1, min($limit, 500));
        $summary = ['checked' => 0, 'generated' => 0, 'skipped' => 0, 'errors' => 0];

        $plans = MaintenancePlan::query()
            ->where('active', true)
            ->where('interval_type', MaintenancePlanIntervalTypeEnum::Days->value)
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<=', today())
            ->orderBy('next_due_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($plans as $plan) {
            $summary['checked']++;

            try {
                $outcome = $dryRun ? $this->preview($plan) : $this->generate($plan);
                $summary[$outcome]++;
            } catch (Throwable $e) {
                $summary['errors']++;
                Log::error('Preventive maintenance generation failed', [
                    'plan_id' => $plan->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $summary;
    }

    /**
     * @return 'generated'|'skipped'
     */
    private function preview(MaintenancePlan $plan): string
    {
        $due = $plan->next_due_date;

        if ($due === null) {
            return 'skipped';
        }

        $already = MaintenancePlanOccurrence::query()
            ->where('maintenance_plan_id', $plan->id)
            ->whereDate('due_date', $due->toDateString())
            ->whereNotNull('ticket_id')
            ->exists();

        return $already ? 'skipped' : 'generated';
    }

    /**
     * @return 'generated'|'skipped'
     */
    private function generate(MaintenancePlan $plan): string
    {
        return DB::connection('maintenance')->transaction(function () use ($plan): string {
            /** @var MaintenancePlan|null $locked */
            $locked = MaintenancePlan::query()->lockForUpdate()->find($plan->id);

            if (! $locked instanceof MaintenancePlan
                || ! $locked->active
                || ! $locked->supportsAutomaticScheduling()
                || $locked->next_due_date === null) {
                return 'skipped';
            }

            $due = $locked->next_due_date->copy();
            $interval = max(1, $locked->interval_value);

            if ($due->gt(today())) {
                return 'skipped';
            }

            $equipment = Equipment::query()->find($locked->equipment_id);

            if (! $equipment instanceof Equipment) {
                throw new RuntimeException("Equipment {$locked->equipment_id} no longer exists for plan {$locked->id}.");
            }

            $occurrence = MaintenancePlanOccurrence::query()
                ->where('maintenance_plan_id', $locked->id)
                ->whereDate('due_date', $due->toDateString())
                ->lockForUpdate()
                ->first();

            // A crash after the ticket commit but before the plan advance is
            // healed here instead of blocking the plan forever.
            if ($occurrence !== null && $occurrence->ticket_id !== null) {
                $locked->update(['next_due_date' => $due->copy()->addDays($interval)]);

                return 'skipped';
            }

            if ($occurrence === null) {
                $occurrence = MaintenancePlanOccurrence::create([
                    'maintenance_plan_id' => $locked->id,
                    'due_date' => $due->toDateString(),
                    'generated_at' => now(),
                ]);
            }

            $ticket = $this->createTicket->execute(
                admin: $this->resolveActor(),
                title: $locked->name.' - '.__('maintenance_plan.preventive_maintenance'),
                description: $this->description($locked, $equipment),
                scheduledAt: $due,
                equipmentId: $equipment->id,
                source: 'preventive',
            );

            $occurrence->update(['ticket_id' => $ticket->id]);
            $locked->update([
                'next_due_date' => $due->copy()->addDays($interval),
                'last_generated_at' => now(),
            ]);

            return 'generated';
        });
    }

    /**
     * Optional configured actor; without it the ticket is a system ticket with
     * no reporter (the schema allows it, like public QR tickets).
     */
    private function resolveActor(): ?User
    {
        $rawId = config('maintenance.scheduler.actor_id');

        if ($rawId === null || $rawId === '') {
            return null;
        }

        if (! is_numeric($rawId)) {
            throw new RuntimeException('MAINTENANCE_SCHEDULER_ACTOR_ID must be a user id.');
        }

        $user = User::find((int) $rawId);

        if (! $user instanceof User || ! $user->active || ! $user->isAdmin()) {
            throw new RuntimeException('MAINTENANCE_SCHEDULER_ACTOR_ID must reference an active administrator.');
        }

        return $user;
    }

    private function description(MaintenancePlan $plan, Equipment $equipment): string
    {
        $lines = [
            __('maintenance_plan.scheduled_preventive_maintenance'),
            __('equipment.equipment').': '.$equipment->name,
        ];

        if ($plan->description !== null && trim($plan->description) !== '') {
            $lines[] = trim($plan->description);
        }

        return implode("\n", $lines);
    }
}
