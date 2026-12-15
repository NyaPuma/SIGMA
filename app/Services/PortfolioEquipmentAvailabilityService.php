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
 *
 * In the same pass, the ten lowest-availability `calculated` equipment
 * items are retained in a bounded list sorted by percentage ascending and
 * equipment id ascending; no second calculation pass is made.
 */
final readonly class PortfolioEquipmentAvailabilityService
{
    private const CHUNK_SIZE = 100;

    private const RANKING_LIMIT = 10;

    /** @var list<string> */
    private const STATUSES = [
        EquipmentAvailabilityCalculator::STATUS_CALCULATED,
        EquipmentAvailabilityCalculator::STATUS_NOT_CONFIGURED,
        EquipmentAvailabilityCalculator::STATUS_PARTIALLY_CONFIGURED,
        EquipmentAvailabilityCalculator::STATUS_NO_PLANNED_TIME,
    ];

    public function __construct(private EquipmentAvailabilityCalculator $calculator) {}

    /**
     * @return array{from: string, to: string, scope: string, total_active_equipment: int, status_counts: array<string, int>, calculated_coverage_count: int, calculated_coverage_percentage: float|null, total_planned_minutes: int, total_downtime_within_planned_minutes: int, total_available_minutes: int, availability_percentage: float|null, lowest_availability_equipment: list<array{rank: int, equipment_id: int, name: string, serial: string|null, availability_percentage: float, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int}>}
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

        /** @var list<array{equipment_id: int, name: string, serial: string|null, availability_percentage: float, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int}> $lowest */
        $lowest = [];

        Equipment::query()
            ->active()
            ->select(['id', 'name', 'serial'])
            ->chunkById(self::CHUNK_SIZE, function (Collection $chunk) use ($from, $to, &$statusCounts, &$totalActive, &$totalPlanned, &$totalDowntime, &$totalAvailable, &$lowest): void {
                /** @var array<int, Equipment> $equipmentById */
                $equipmentById = [];

                foreach ($chunk as $item) {
                    $equipmentById[(int) $item->id] = $item;
                }

                foreach ($this->calculator->calculateMany($chunk, $from, $to) as $equipmentId => $result) {
                    $status = $result['availability_status'];
                    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
                    $totalActive++;

                    if ($status === EquipmentAvailabilityCalculator::STATUS_CALCULATED) {
                        $totalPlanned += $result['planned_minutes'];
                        $totalDowntime += $result['downtime_within_planned_minutes'];
                        $totalAvailable += $result['available_minutes'];

                        $percentage = $result['availability_percentage'];

                        // shortcut: the calculator guarantees a percentage for
                        // `calculated`; this only narrows the type, never coerces.
                        if ($percentage === null) {
                            continue;
                        }

                        $equipment = $equipmentById[(int) $equipmentId];

                        $serial = $equipment->getAttribute('serial');

                        $this->considerForRanking($lowest, [
                            'equipment_id' => (int) $equipmentId,
                            'name' => (string) $equipment->name,
                            // Raw attribute read: preserves a stored null should
                            // the NOT NULL serial column ever become nullable.
                            'serial' => is_string($serial) ? $serial : null,
                            'availability_percentage' => $percentage,
                            'planned_minutes' => $result['planned_minutes'],
                            'downtime_within_planned_minutes' => $result['downtime_within_planned_minutes'],
                            'available_minutes' => $result['available_minutes'],
                        ]);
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
            'lowest_availability_equipment' => array_map(
                static fn (int $index, array $entry): array => ['rank' => $index + 1] + $entry,
                array_keys($lowest),
                $lowest,
            ),
        ];
    }

    /**
     * Keeps at most ten candidates, always the lowest by percentage
     * ascending then equipment id ascending, so memory stays bounded
     * however large the portfolio is.
     *
     * @param  list<array{equipment_id: int, name: string, serial: string|null, availability_percentage: float, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int}>  $lowest
     * @param  array{equipment_id: int, name: string, serial: string|null, availability_percentage: float, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int}  $candidate
     */
    private function considerForRanking(array &$lowest, array $candidate): void
    {
        if (count($lowest) >= self::RANKING_LIMIT) {
            $worst = $lowest[array_key_last($lowest)];
            $comparison = ($candidate['availability_percentage'] <=> $worst['availability_percentage'])
                ?: ($candidate['equipment_id'] <=> $worst['equipment_id']);

            if ($comparison >= 0) {
                return;
            }

            $lowest[array_key_last($lowest)] = $candidate;
        } else {
            $lowest[] = $candidate;
        }

        usort(
            $lowest,
            static fn (array $a, array $b): int => ($a['availability_percentage'] <=> $b['availability_percentage'])
                ?: ($a['equipment_id'] <=> $b['equipment_id']),
        );
    }
}
