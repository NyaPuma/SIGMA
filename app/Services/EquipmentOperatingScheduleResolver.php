<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendarException;
use App\Models\Operating\OperatingCalendarRevision;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Resolves the planned operating intervals of one equipment item in a range.
 *
 * Method: the range is walked one local date at a time in the calendar's IANA
 * timezone. For each date the effective assignment and calendar revision are
 * resolved (latest effective_from wins), then the dated exception overrides the
 * weekly pattern (closure, special hours, otherwise the weekday shifts).
 * Overnight shifts start on their weekday and end the next local day. Local
 * wall-clock times are converted to UTC through the timezone database, so DST
 * is applied by PHP: a nonexistent local time moves forward past the gap and
 * an ambiguous one resolves to its first occurrence. Intervals are half-open
 * [start, end), clipped to the request range, merged and summed, so adjacent
 * shifts never double-count a boundary.
 */
final readonly class EquipmentOperatingScheduleResolver
{
    public const MAX_DAYS = 400;

    /**
     * @return array{configured: bool, fully_configured: bool, minutes: int, intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    public function resolve(Equipment $equipment, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        if ($toUtc->lessThanOrEqualTo($fromUtc)) {
            return $this->result(false, [], [], $fromUtc, $toUtc);
        }

        if ($fromUtc->diffInDays($toUtc) > self::MAX_DAYS) {
            throw new InvalidArgumentException('The requested range is too large to resolve.');
        }

        $assignments = EquipmentOperatingCalendarAssignment::query()
            ->where('equipment_id', $equipment->id)
            ->whereDate('effective_from', '<=', $toUtc->addDay()->toDateString())
            ->where(function ($query) use ($fromUtc): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $fromUtc->subDay()->toDateString());
            })
            ->orderBy('effective_from')
            ->get();

        if ($assignments->isEmpty()) {
            return $this->result(false, [], [], $fromUtc, $toUtc);
        }

        $revisions = $this->loadRevisions($assignments);

        return $this->resolveWith($assignments, $revisions, $fromUtc, $toUtc);
    }

    /**
     * Batch variant of {@see resolve()} for many equipment items: the same
     * semantics, but assignments and revisions are loaded with a constant
     * number of queries for the whole batch (grouped in PHP by equipment and
     * calendar), so there is no per-equipment query. Results are keyed by
     * equipment id.
     *
     * @param  Collection<int, Equipment>  $equipment
     * @return array<int, array{configured: bool, fully_configured: bool, minutes: int, intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}>
     */
    public function resolveMany(Collection $equipment, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        $ids = $equipment->map(fn (Equipment $item): int => (int) $item->id)->values();

        if ($toUtc->lessThanOrEqualTo($fromUtc)) {
            return $ids->mapWithKeys(fn (int $id): array => [$id => $this->result(false, [], [], $fromUtc, $toUtc)])->all();
        }

        if ($fromUtc->diffInDays($toUtc) > self::MAX_DAYS) {
            throw new InvalidArgumentException('The requested range is too large to resolve.');
        }

        if ($ids->isEmpty()) {
            return [];
        }

        $assignments = EquipmentOperatingCalendarAssignment::query()
            ->whereIn('equipment_id', $ids)
            ->whereDate('effective_from', '<=', $toUtc->addDay()->toDateString())
            ->where(function ($query) use ($fromUtc): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $fromUtc->subDay()->toDateString());
            })
            ->orderBy('effective_from')
            ->get();

        if ($assignments->isEmpty()) {
            return $ids->mapWithKeys(fn (int $id): array => [$id => $this->result(false, [], [], $fromUtc, $toUtc)])->all();
        }

        $revisions = $this->loadRevisions($assignments);

        $results = [];

        foreach ($ids as $id) {
            $forEquipment = $assignments
                ->filter(fn (EquipmentOperatingCalendarAssignment $assignment): bool => (int) $assignment->equipment_id === $id)
                ->values();

            if ($forEquipment->isEmpty()) {
                $results[$id] = $this->result(false, [], [], $fromUtc, $toUtc);

                continue;
            }

            $calendarIds = $forEquipment->pluck('operating_calendar_id')->unique()->values();

            $results[$id] = $this->resolveWith(
                $forEquipment,
                $revisions->whereIn('operating_calendar_id', $calendarIds)->values(),
                $fromUtc,
                $toUtc,
            );
        }

        return $results;
    }

    /**
     * The shared date walk behind {@see resolve()} and {@see resolveMany()},
     * over preloaded assignments and revisions of one equipment item.
     *
     * @param  Collection<int, EquipmentOperatingCalendarAssignment>  $assignments
     * @param  Collection<int, OperatingCalendarRevision>  $revisions
     * @return array{configured: bool, fully_configured: bool, minutes: int, intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    private function resolveWith(Collection $assignments, Collection $revisions, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        if ($revisions->isEmpty()) {
            return $this->result(false, [], [], $fromUtc, $toUtc);
        }

        $intervals = [];
        $configuredSpans = [];
        $configured = false;

        // Walk local dates in the first applicable timezone; each date is resolved
        // independently so a revision or assignment change mid-range is honoured.
        $timezone = $revisions->first()->timezone;
        $cursor = $fromUtc->setTimezone($timezone)->startOfDay();
        $lastLocal = $toUtc->setTimezone($timezone)->endOfDay();

        while ($cursor->lessThanOrEqualTo($lastLocal) && $fromUtc->diffInDays($cursor) <= self::MAX_DAYS + 1) {
            $date = $cursor->toDateString();

            $assignment = $this->assignmentOn($assignments, $date);
            $revision = $assignment !== null ? $this->revisionOn($revisions, $assignment->operating_calendar_id, $date) : null;

            if ($revision !== null) {
                $configured = true;
                $timezone = $revision->timezone;

                // The whole local day is covered by a calendar, even when it has
                // no operating interval: that is "configured, zero minutes",
                // never "unconfigured".
                $localStart = $cursor->setTimezone($timezone)->startOfDay();
                $configuredSpans[] = [$localStart->utc(), $localStart->addDay()->utc()];

                foreach ($this->localIntervalsForDate($revision, $date) as [$start, $end]) {
                    [$startUtc, $endUtc] = $this->toUtc($start, $end, $timezone, $date);

                    $startUtc = $startUtc->greaterThan($fromUtc) ? $startUtc : $fromUtc;
                    $endUtc = $endUtc->lessThan($toUtc) ? $endUtc : $toUtc;

                    if ($startUtc->lessThan($endUtc)) {
                        $intervals[] = ['start' => $startUtc, 'end' => $endUtc];
                    }
                }
            }

            $cursor = $cursor->setTimezone($timezone)->addDay()->startOfDay();
        }

        return $this->result($configured, $intervals, $configuredSpans, $fromUtc, $toUtc);
    }

    /**
     * @param  Collection<int, EquipmentOperatingCalendarAssignment>  $assignments
     * @return Collection<int, OperatingCalendarRevision>
     */
    private function loadRevisions(Collection $assignments): Collection
    {
        return OperatingCalendarRevision::query()
            ->whereIn('operating_calendar_id', $assignments->pluck('operating_calendar_id')->unique()->values())
            ->with(['shifts', 'exceptions.intervals'])
            ->orderBy('operating_calendar_id')
            ->orderBy('effective_from')
            ->get();
    }

    /**
     * @param  Collection<int, EquipmentOperatingCalendarAssignment>  $assignments
     */
    private function assignmentOn(Collection $assignments, string $date): ?EquipmentOperatingCalendarAssignment
    {
        return $assignments
            ->filter(fn (EquipmentOperatingCalendarAssignment $assignment): bool => $assignment->effective_from->toDateString() <= $date
                && ($assignment->effective_to === null || $assignment->effective_to->toDateString() >= $date))
            ->sortByDesc(fn (EquipmentOperatingCalendarAssignment $assignment): string => $assignment->effective_from->toDateString())
            ->first();
    }

    /**
     * @param  Collection<int, OperatingCalendarRevision>  $revisions
     */
    private function revisionOn(Collection $revisions, int $calendarId, string $date): ?OperatingCalendarRevision
    {
        $calendarId = (int) $calendarId;

        return $revisions
            ->filter(fn (OperatingCalendarRevision $revision): bool => (int) $revision->operating_calendar_id === $calendarId
                && $revision->effective_from->toDateString() <= $date)
            ->sortByDesc(fn (OperatingCalendarRevision $revision): string => $revision->effective_from->toDateString())
            ->first();
    }

    /**
     * Local wall-clock intervals [start, end) for one date; end may be "24:00"
     * for an interval that runs to the next day.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function localIntervalsForDate(OperatingCalendarRevision $revision, string $date): array
    {
        /** @var OperatingCalendarException|null $exception */
        $exception = $revision->exceptions->first(
            fn (OperatingCalendarException $candidate): bool => $candidate->date->toDateString() === $date
        );

        if ($exception instanceof OperatingCalendarException) {
            if ($exception->is_closed) {
                return [];
            }

            return $exception->intervals
                ->map(fn ($interval): array => [substr((string) $interval->start_time, 0, 5), substr((string) $interval->end_time, 0, 5)])
                ->values()
                ->all();
        }

        $weekday = (int) CarbonImmutable::parse($date)->isoWeekday();

        return array_values($revision->shifts
            ->where('weekday', $weekday)
            ->map(fn ($shift): array => [substr((string) $shift->start_time, 0, 5), substr((string) $shift->end_time, 0, 5)])
            ->all());
    }

    /**
     * Converts a local [start, end) interval to UTC; end <= start crosses midnight.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function toUtc(string $start, string $end, string $timezone, string $date): array
    {
        $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$start}", $timezone);
        if (! $startAt instanceof CarbonImmutable) {
            $startAt = CarbonImmutable::parse("{$date} {$start}", $timezone);
        }

        $endDate = $end <= $start ? CarbonImmutable::parse($date)->addDay()->toDateString() : $date;
        $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$endDate} {$end}", $timezone);
        if (! $endAt instanceof CarbonImmutable) {
            $endAt = CarbonImmutable::parse("{$endDate} {$end}", $timezone);
        }

        return [$startAt->setTimezone(new DateTimeZone('UTC')), $endAt->setTimezone(new DateTimeZone('UTC'))];
    }

    /**
     * Builds the public result: planned minutes plus explicit coverage.
     *
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $intervals
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $configuredSpans
     * @return array{configured: bool, fully_configured: bool, minutes: int, intervals: list<array{start: string, end: string}>, unconfigured_intervals: list<array{start: string, end: string}>}
     */
    private function result(bool $configured, array $intervals, array $configuredSpans, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        $summary = $this->summarise($intervals);
        // Coverage comes from the configured days, not from the shifts.
        $gaps = $this->gaps($fromUtc, $toUtc, $this->mergeSpans($configuredSpans));

        return [
            'configured' => $configured,
            // A range with any uncovered time is not fully configured.
            'fully_configured' => $configured && $gaps === [],
            'minutes' => $summary['minutes'],
            'intervals' => $summary['intervals'],
            'unconfigured_intervals' => $gaps,
        ];
    }

    /**
     * Merges [start, end) spans, dropping the overlaps.
     *
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $spans
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function mergeSpans(array $spans): array
    {
        usort($spans, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($spans as [$start, $end]) {
            $last = count($merged) - 1;

            if ($last >= 0 && $start->lessThanOrEqualTo($merged[$last][1])) {
                if ($end->greaterThan($merged[$last][1])) {
                    // Full reassignment keeps both keys typed.
                    $merged[$last] = [$merged[$last][0], $end];
                }

                continue;
            }

            $merged[] = [$start, $end];
        }

        return $merged;
    }

    /**
     * The parts of [from, to) not covered by the merged operating ranges.
     *
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     * @return list<array{start: string, end: string}>
     */
    private function gaps(CarbonImmutable $from, CarbonImmutable $to, array $ranges): array
    {
        $gaps = [];
        $cursor = $from;

        foreach ($ranges as [$start, $end]) {
            if ($start->greaterThan($cursor)) {
                $gaps[] = ['start' => $cursor->toIso8601String(), 'end' => $start->toIso8601String()];
            }

            if ($end->greaterThan($cursor)) {
                $cursor = $end;
            }
        }

        if ($cursor->lessThan($to)) {
            $gaps[] = ['start' => $cursor->toIso8601String(), 'end' => $to->toIso8601String()];
        }

        return $gaps;
    }

    /**
     * Sorts, merges overlapping/adjacent half-open intervals and sums minutes.
     *
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $intervals
     * @return array{minutes: int, intervals: list<array{start: string, end: string}>, ranges: list<array{0: CarbonImmutable, 1: CarbonImmutable}>}
     */
    private function summarise(array $intervals): array
    {
        usort($intervals, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $first = $intervals[0] ?? null;

        if ($first === null) {
            return ['minutes' => 0, 'intervals' => [], 'ranges' => []];
        }

        $currentStart = $first['start'];
        $currentEnd = $first['end'];
        $ranges = [];

        foreach (array_slice($intervals, 1) as $interval) {
            if ($interval['start']->lessThanOrEqualTo($currentEnd)) {
                if ($interval['end']->greaterThan($currentEnd)) {
                    $currentEnd = $interval['end'];
                }

                continue;
            }

            $ranges[] = [$currentStart, $currentEnd];
            $currentStart = $interval['start'];
            $currentEnd = $interval['end'];
        }

        $ranges[] = [$currentStart, $currentEnd];

        $minutes = 0;
        $output = [];

        foreach ($ranges as [$start, $end]) {
            $minutes += (int) round($start->diffInMinutes($end));
            $output[] = ['start' => $start->toIso8601String(), 'end' => $end->toIso8601String()];
        }

        return ['minutes' => $minutes, 'intervals' => $output, 'ranges' => $ranges];
    }
}
