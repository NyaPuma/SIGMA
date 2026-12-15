<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Equipment;
use App\Models\EquipmentDowntimePeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Equipment availability over a bounded range:
 *
 *   Availability (%) = ((Planned Operating Minutes - Downtime During Planned
 *   Operating Minutes) / Planned Operating Minutes) * 100
 *
 * Planned intervals come solely from {@see EquipmentOperatingScheduleResolver}
 * (UTC, half-open [start, end)). Actual downtime comes from
 * `EquipmentDowntimePeriod.started_at`/`restored_at` only — never ticket or
 * audit timestamps. Downtime intervals are clipped to the range, merged, and
 * intersected with the planned intervals, so downtime outside scheduled
 * operation never reduces availability and overlapping periods (possible
 * historically) are never double-counted. An active period ends at the
 * earliest of the range end and now.
 *
 * Statuses: `not_configured` (no assignment covers the range),
 * `partially_configured` (some of the range uncovered), `no_planned_time`
 * (fully configured, zero planned minutes) and `calculated`. The percentage
 * is null in every status except `calculated`.
 */
final readonly class EquipmentAvailabilityCalculator
{
    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_PARTIALLY_CONFIGURED = 'partially_configured';

    public const STATUS_NO_PLANNED_TIME = 'no_planned_time';

    public const STATUS_CALCULATED = 'calculated';

    public function __construct(private EquipmentOperatingScheduleResolver $resolver) {}

    /**
     * @return array{configured: bool, fully_configured: bool, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int, availability_percentage: float|null, availability_status: string, planned_intervals: list<array{start: string, end: string}>, downtime_intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    public function calculate(Equipment $equipment, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        $planned = $this->resolver->resolve($equipment, $from, $to);

        return $this->compose($planned, $this->downtimeRanges($equipment, $fromUtc, $toUtc));
    }

    /**
     * Batch variant of {@see calculate()} for many equipment items: planned
     * intervals come from {@see EquipmentOperatingScheduleResolver::resolveMany()}
     * and downtime is loaded with a single `whereIn` query on the maintenance
     * connection (grouped in PHP), so the query count is bounded by the batch,
     * not by the number of equipment items. Results are keyed by equipment id
     * and have exactly the shape of {@see calculate()}.
     *
     * @param  Collection<int, Equipment>  $equipment
     * @return array<int, array{configured: bool, fully_configured: bool, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int, availability_percentage: float|null, availability_status: string, planned_intervals: list<array{start: string, end: string}>, downtime_intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}>
     */
    public function calculateMany(Collection $equipment, CarbonInterface $from, CarbonInterface $to): array
    {
        if ($equipment->isEmpty()) {
            return [];
        }

        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        $plannedById = $this->resolver->resolveMany($equipment, $from, $to);

        /** @var array<int, list<EquipmentDowntimePeriod>> $periodsByEquipment */
        $periodsByEquipment = [];

        if ($toUtc->greaterThan($fromUtc)) {
            $periods = EquipmentDowntimePeriod::query()
                ->whereIn('equipment_id', $equipment->map(fn (Equipment $item): int => (int) $item->id)->values())
                ->where('started_at', '<', $toUtc)
                ->where(static function ($query) use ($fromUtc): void {
                    $query->whereNull('restored_at')->orWhere('restored_at', '>', $fromUtc);
                })
                ->orderBy('started_at')
                ->get(['equipment_id', 'started_at', 'restored_at']);

            foreach ($periods as $period) {
                $periodsByEquipment[(int) $period->equipment_id][] = $period;
            }
        }

        $results = [];

        foreach ($equipment as $item) {
            $id = (int) $item->id;

            $results[$id] = $this->compose(
                $plannedById[$id],
                $this->downtimeRangesForPeriods(collect($periodsByEquipment[$id] ?? []), $fromUtc, $toUtc),
            );
        }

        return $results;
    }

    /**
     * @param  array{configured: bool, fully_configured: bool, minutes: int, intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}  $planned
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $downtimeRanges
     * @return array{configured: bool, fully_configured: bool, planned_minutes: int, downtime_within_planned_minutes: int, available_minutes: int, availability_percentage: float|null, availability_status: string, planned_intervals: list<array{start: string, end: string}>, downtime_intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    private function compose(array $planned, array $downtimeRanges): array
    {
        $plannedRanges = array_map(
            static fn (array $interval): array => [
                CarbonImmutable::parse($interval['start'])->utc(),
                CarbonImmutable::parse($interval['end'])->utc(),
            ],
            $planned['intervals'],
        );

        $withinPlanned = $this->intersect($plannedRanges, $downtimeRanges);

        $plannedMinutes = $planned['minutes'];
        $downtimeWithin = $this->minutes($withinPlanned);
        $available = max(0, $plannedMinutes - $downtimeWithin);

        [$status, $percentage] = match (true) {
            ! $planned['configured'] => [self::STATUS_NOT_CONFIGURED, null],
            ! $planned['fully_configured'] => [self::STATUS_PARTIALLY_CONFIGURED, null],
            $plannedMinutes === 0 => [self::STATUS_NO_PLANNED_TIME, null],
            default => [self::STATUS_CALCULATED, round($available / $plannedMinutes * 100, 2)],
        };

        return [
            'configured' => $planned['configured'],
            'fully_configured' => $planned['fully_configured'],
            'planned_minutes' => $plannedMinutes,
            'downtime_within_planned_minutes' => $downtimeWithin,
            'available_minutes' => $available,
            'availability_percentage' => $percentage,
            'availability_status' => $status,
            'planned_intervals' => $planned['intervals'],
            'downtime_intervals' => $this->format($downtimeRanges),
            'unconfigured_intervals' => $planned['unconfigured_intervals'],
        ];
    }

    /**
     * Clipped, merged UTC downtime for this equipment overlapping [from, to).
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function downtimeRanges(Equipment $equipment, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        if ($toUtc->lessThanOrEqualTo($fromUtc)) {
            return [];
        }

        $periods = EquipmentDowntimePeriod::query()
            ->where('equipment_id', $equipment->id)
            ->where('started_at', '<', $toUtc)
            ->where(static function ($query) use ($fromUtc): void {
                $query->whereNull('restored_at')->orWhere('restored_at', '>', $fromUtc);
            })
            ->orderBy('started_at')
            ->get(['started_at', 'restored_at']);

        return $this->downtimeRangesForPeriods($periods, $fromUtc, $toUtc);
    }

    /**
     * Clips and merges preloaded downtime periods overlapping [from, to);
     * active periods end at the earliest of now and the range end.
     *
     * @param  Collection<int, EquipmentDowntimePeriod>  $periods
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function downtimeRangesForPeriods(Collection $periods, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        if ($toUtc->lessThanOrEqualTo($fromUtc)) {
            return [];
        }

        $nowUtc = CarbonImmutable::instance(Carbon::now())->utc();

        $ranges = [];

        foreach ($periods as $period) {
            $start = CarbonImmutable::instance($period->started_at)->utc();
            $end = $period->restored_at !== null
                ? CarbonImmutable::instance($period->restored_at)->utc()
                : ($nowUtc->lessThan($toUtc) ? $nowUtc : $toUtc);

            $start = $start->greaterThan($fromUtc) ? $start : $fromUtc;
            $end = $end->lessThan($toUtc) ? $end : $toUtc;

            if ($start->lessThan($end)) {
                $ranges[] = [$start, $end];
            }
        }

        return $this->merge($ranges);
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function merge(array $ranges): array
    {
        usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($ranges as [$start, $end]) {
            $last = count($merged) - 1;

            if ($last >= 0 && $start->lessThanOrEqualTo($merged[$last][1])) {
                if ($end->greaterThan($merged[$last][1])) {
                    $merged[$last] = [$merged[$last][0], $end];
                }

                continue;
            }

            $merged[] = [$start, $end];
        }

        return $merged;
    }

    /**
     * Intersection of two merged range lists, itself merged.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $planned
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $downtime
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function intersect(array $planned, array $downtime): array
    {
        $result = [];
        $i = 0;
        $j = 0;

        while ($i < count($planned) && $j < count($downtime)) {
            $start = $planned[$i][0]->greaterThan($downtime[$j][0]) ? $planned[$i][0] : $downtime[$j][0];
            $end = $planned[$i][1]->lessThan($downtime[$j][1]) ? $planned[$i][1] : $downtime[$j][1];

            if ($start->lessThan($end)) {
                $result[] = [$start, $end];
            }

            if ($planned[$i][1]->lessThanOrEqualTo($downtime[$j][1])) {
                $i++;
            } else {
                $j++;
            }
        }

        return $this->merge($result);
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     */
    private function minutes(array $ranges): int
    {
        $seconds = 0;

        foreach ($ranges as [$start, $end]) {
            $seconds += (int) $start->diffInSeconds($end);
        }

        return (int) round($seconds / 60);
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     * @return list<array{start: string, end: string}>
     */
    private function format(array $ranges): array
    {
        return array_map(
            static fn (array $range): array => [
                'start' => $range[0]->toIso8601String(),
                'end' => $range[1]->toIso8601String(),
            ],
            $ranges,
        );
    }
}
