<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Equipment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Read-only portfolio availability over all active, non-deleted equipment.
 *
 * The percentage is weighted by planned operating minutes and only the
 * equipment whose individual status is `calculated` contributes:
 *
 *   Portfolio (%) = (Sum of available / Sum of planned) * 100
 *
 * `not_configured`, `partially_configured` and `no_planned_time` equipment
 * are counted and reported separately but never enter the denominator, and
 * when nothing is calculated the percentage is null (there is no valid
 * denominator) rather than an invented 0% or 100%. Equipment is processed
 * in bounded id chunks through the batch calculator, so the query count
 * grows with the number of chunks, not with the number of equipment items,
 * and the assets and maintenance connections are queried independently.
 */
final readonly class PortfolioEquipmentAvailabilityService
{
    private const CHUNK_SIZE = 100;

    /** @var list<string> */
    private const STATUSES = [
        EquipmentAvailabilityCalculator::STATUS_CALCULATED,
        EquipmentAvailabilityCalculator::STATUS_NOT_CONFIGURED,
        EquipmentAvailabilityCalculator::STATUS_PARTIALLY_CONFIGURED,
        EquipmentAvailabilityCalculator::STATUS_NO_PLANNED_TIME,
    ];

    public function __construct(private EquipmentAvailabilityCalculator $calculator) {}

    /**
     * @return array{from: string, to: string, scope: string, total_active_equipment: int, status_counts: array<string, int>, calculated_coverage_count: int, calculated_coverage_percentage: float|null, total_planned_minutes: int, total_downtime_within_planned_minutes: int, total_available_minutes: int, availability_percentage: float|null}
     */
    public function aggregate(CarbonInterface $from, CarbonInterface $to): array
    {
        if (abs($from->diffInDays($to)) > EquipmentOperatingScheduleResolver::MAX_DAYS) {
            throw new InvalidArgumentException('The requested range is too large to resolve.');
        }

        /** @var array<string, int> $statusCounts */
        $statusCounts = array_fill_keys(self::STATUSES, 0);
        $totalActive = 0;
        $totalPlanned = 0;
        $totalDowntime = 0;
        $totalAvailable = 0;

        Equipment::query()
            ->active()
            ->select(['id'])
            ->chunkById(self::CHUNK_SIZE, function (Collection $chunk) use ($from, $to, &$statusCounts, &$totalActive, &$totalPlanned, &$totalDowntime, &$totalAvailable): void {
                foreach ($this->calculator->calculateMany($chunk, $from, $to) as $result) {
                    $status = $result['availability_status'];
                    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
                    $totalActive++;

                    if ($status === EquipmentAvailabilityCalculator::STATUS_CALCULATED) {
                        $totalPlanned += $result['planned_minutes'];
                        $totalDowntime += $result['downtime_within_planned_minutes'];
                        $totalAvailable += $result['available_minutes'];
                    }
                }
            });

        $calculated = $statusCounts[EquipmentAvailabilityCalculator::STATUS_CALCULATED];

        return [
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'scope' => 'active',
            'total_active_equipment' => $totalActive,
            'status_counts' => $statusCounts,
            'calculated_coverage_count' => $calculated,
            'calculated_coverage_percentage' => $totalActive > 0
                ? round($calculated / $totalActive * 100, 2)
                : null,
            'total_planned_minutes' => $totalPlanned,
            'total_downtime_within_planned_minutes' => $totalDowntime,
            'total_available_minutes' => $totalAvailable,
            'availability_percentage' => $totalPlanned > 0
                ? round($totalAvailable / $totalPlanned * 100, 2)
                : null,
        ];
    }
}
