<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Models\Equipment;
use App\Models\MaintenancePlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class MaintenancePlanActions
{
    /**
     * @param  array<int, int>  $parts  mapa part_id => expected_quantity
     */
    public function create(
        Equipment $equipment,
        string $name,
        MaintenancePlanIntervalTypeEnum $intervalType,
        int $intervalValue,
        ?string $description = null,
        bool $active = true,
        array $parts = [],
    ): MaintenancePlan {
        return DB::connection('maintenance')->transaction(function () use ($equipment, $name, $intervalType, $intervalValue, $description, $active, $parts) {
            $plan = MaintenancePlan::create([
                'equipment_id' => $equipment->id,
                'name' => trim($name),
                'interval_type' => $intervalType->value,
                'interval_value' => $intervalValue,
                'description' => $description ? trim($description) : null,
                'active' => $active,
                // Only day-based plans can be scheduled automatically: there is
                // no equipment usage-meter or cycle-reading subsystem yet.
                'next_due_date' => $intervalType === MaintenancePlanIntervalTypeEnum::Days
                    ? now()->addDays(max(1, $intervalValue))->toDateString()
                    : null,
            ]);

            $this->syncParts($plan, $parts);

            return $plan->load('equipment')->loadParts();
        });
    }

    /**
     * @param  array<int, int>  $parts  mapa part_id => expected_quantity
     */
    public function update(
        MaintenancePlan $plan,
        string $name,
        MaintenancePlanIntervalTypeEnum $intervalType,
        int $intervalValue,
        ?string $description = null,
        bool $active = true,
        array $parts = [],
    ): MaintenancePlan {
        return DB::connection('maintenance')->transaction(function () use ($plan, $name, $intervalType, $intervalValue, $description, $active, $parts) {
            $plan->update([
                'name' => trim($name),
                'interval_type' => $intervalType->value,
                'interval_value' => $intervalValue,
                'description' => $description ? trim($description) : null,
                'active' => $active,
                'next_due_date' => $this->nextDueDateAfterUpdate($plan, $intervalType, $intervalValue),
            ]);

            $this->syncParts($plan, $parts);

            return $plan->load('equipment')->loadParts();
        });
    }

    /**
     * Explicit next-due-date behaviour on edit:
     * - non day-based plans are never scheduled automatically (null);
     * - an overdue plan keeps its overdue date (pending work is not hidden);
     * - otherwise the date is recomputed from the last occurrence (or today)
     *   plus the new interval.
     */
    private function nextDueDateAfterUpdate(MaintenancePlan $plan, MaintenancePlanIntervalTypeEnum $intervalType, int $intervalValue): ?string
    {
        if ($intervalType !== MaintenancePlanIntervalTypeEnum::Days) {
            return null;
        }

        $current = $plan->next_due_date;

        if ($current !== null && $current->lte(today())) {
            return $current->toDateString();
        }

        $lastDue = $plan->occurrences()->max('due_date');
        $anchor = is_string($lastDue) && $lastDue !== '' ? Carbon::parse($lastDue) : today();

        return $anchor->addDays(max(1, $intervalValue))->toDateString();
    }

    /**
     * @param  array<int, int>  $parts  mapa part_id => expected_quantity
     */
    private function syncParts(MaintenancePlan $plan, array $parts): void
    {
        $payload = [];

        foreach ($parts as $partId => $quantity) {
            $partId = (int) $partId;
            $quantity = (int) $quantity;

            if ($partId < 1) {
                continue;
            }

            if ($quantity < 1) {
                throw new InvalidArgumentException('The expected quantity for each part must be at least 1.');
            }

            $payload[$partId] = ['expected_quantity' => $quantity];
        }

        // The pivot lives on the plan's connection while parts live on
        // inventory, so it is written directly instead of through a
        // cross-connection belongsToMany.
        $connection = $plan->getConnection();

        $connection->table('maintenance_plan_part')
            ->where('maintenance_plan_id', $plan->getKey())
            ->delete();

        if ($payload === []) {
            return;
        }

        $now = now();
        $rows = [];

        foreach ($payload as $partId => $attributes) {
            $rows[] = [
                'maintenance_plan_id' => $plan->getKey(),
                'part_id' => $partId,
                'expected_quantity' => $attributes['expected_quantity'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $connection->table('maintenance_plan_part')->insert($rows);
    }
}
