<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Queries;

use App\Enums\EquipmentMeterTypeEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Equipment;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;

/**
 * Per-equipment reliability comparison.
 *
 * MTBF is computed exactly like MeanTimeBetweenFailuresQuery but per equipment,
 * so a low-but-valid MTBF and an unavailable MTBF (insufficient intervals) are
 * reported as different states: `mtbf` is null when no interval exists.
 */
final readonly class EquipmentReliabilityQuery
{
    public function __construct(
        private EquipmentMeterTypeEnum $meterType = EquipmentMeterTypeEnum::UsageHours,
    ) {}

    /**
     * @return array<int, array{equipment_id: int, name: string, asset_tag: string|null, failures: int, intervals: int, mtbf: float|null, without_snapshot: int, coverage_percent: float, last_failure_at: string|null}>
     */
    public function execute(int $limit = 50): array
    {
        $failures = Ticket::query()
            ->whereNull('tickets.deleted_at')
            ->whereNotNull('tickets.equipment_id')
            ->where(function ($query): void {
                $query->whereNull('tickets.source')->orWhere('tickets.source', '!=', 'preventive');
            })
            ->join('ticket_statuses', 'ticket_statuses.id', '=', 'tickets.status_id')
            ->whereNotIn('ticket_statuses.name', [TicketStatusEnum::Cancelled->value, TicketStatusEnum::Rejected->value])
            ->groupBy('tickets.equipment_id')
            ->selectRaw('tickets.equipment_id, COUNT(*) as failures, MAX(tickets.opened_at) as last_failure')
            ->pluck('failures', 'tickets.equipment_id');

        $last = Ticket::query()
            ->whereNull('tickets.deleted_at')
            ->whereNotNull('tickets.equipment_id')
            ->groupBy('tickets.equipment_id')
            ->selectRaw('tickets.equipment_id, MAX(tickets.opened_at) as last_failure')
            ->pluck('last_failure', 'tickets.equipment_id');

        /** @var array<int, array{snapshots: int, intervals: int, sum: string}> $intervals */
        $intervals = [];
        /** @var array<int, string> $previous */
        $previous = [];

        $rows = TicketMeterSnapshot::query()
            ->join('tickets', 'tickets.id', '=', 'ticket_meter_snapshots.ticket_id')
            ->where('ticket_meter_snapshots.meter_type', $this->meterType->value)
            ->whereNull('tickets.deleted_at')
            ->whereNotNull('tickets.opened_at')
            ->orderBy('ticket_meter_snapshots.equipment_id')
            ->orderBy('tickets.opened_at')
            ->orderBy('tickets.id')
            ->select(['ticket_meter_snapshots.equipment_id', 'ticket_meter_snapshots.cumulative_value'])
            ->cursor();

        foreach ($rows as $row) {
            $equipmentId = (int) $row->equipment_id;
            $value = (string) $row->cumulative_value;

            if (! is_numeric($value)) {
                continue;
            }

            $intervals[$equipmentId] ??= ['snapshots' => 0, 'intervals' => 0, 'sum' => '0'];
            $intervals[$equipmentId]['snapshots']++;

            $lastValue = $previous[$equipmentId] ?? null;

            if ($lastValue !== null && is_numeric($lastValue)) {
                $difference = bcsub($value, $lastValue, 2);

                $currentSum = $intervals[$equipmentId]['sum'];

                if (bccomp($difference, '0', 2) > 0 && is_numeric($currentSum)) {
                    $intervals[$equipmentId]['sum'] = bcadd($currentSum, $difference, 2);
                    $intervals[$equipmentId]['intervals']++;
                }
            }

            $previous[$equipmentId] = $value;
        }

        $equipmentIds = collect(array_keys($intervals))
            ->merge($failures->keys())
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        /** @var array<int, Equipment> $catalog */
        $catalog = Equipment::query()->whereIn('id', $equipmentIds)->get()->keyBy('id')->all();

        $result = [];

        foreach ($equipmentIds as $equipmentId) {
            $rawFailures = $failures[$equipmentId] ?? 0;
            $failureCount = is_numeric($rawFailures) ? (int) $rawFailures : 0;
            $meter = $intervals[$equipmentId] ?? ['snapshots' => 0, 'intervals' => 0, 'sum' => '0'];
            $equipment = $catalog[$equipmentId] ?? null;

            $result[] = [
                'equipment_id' => $equipmentId,
                'name' => $equipment->name ?? '#'.$equipmentId,
                'asset_tag' => $equipment->asset_tag ?? null,
                'failures' => $failureCount,
                'intervals' => $meter['intervals'],
                'mtbf' => $meter['intervals'] > 0 && is_numeric($meter['sum'])
                    ? round((float) $meter['sum'] / $meter['intervals'], 2)
                    : null,
                'without_snapshot' => max($failureCount - $meter['snapshots'], 0),
                'coverage_percent' => $failureCount > 0
                    ? round(min(100, $meter['snapshots'] / $failureCount * 100), 1)
                    : 0.0,
                'last_failure_at' => is_string($last[$equipmentId] ?? null) ? $last[$equipmentId] : null,
            ];
        }

        usort($result, static fn (array $a, array $b): int => [$b['failures'], $b['equipment_id']] <=> [$a['failures'], $a['equipment_id']]);

        return array_slice($result, 0, $limit);
    }
}
