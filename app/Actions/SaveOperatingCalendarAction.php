<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Operating\OperatingCalendar;
use App\Models\Operating\OperatingCalendarException;
use App\Models\Operating\OperatingCalendarRevision;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates operating calendars and their immutable revisions.
 *
 * A revision is a complete snapshot (weekly shifts + dated exceptions); editing
 * a calendar means creating a new revision effective from a date, never
 * rewriting the previous one, so historical planned time stays reproducible.
 */
final readonly class SaveOperatingCalendarAction
{
    /**
     * @param  list<array{weekday: mixed, start_time: mixed, end_time: mixed}>  $shifts
     * @param  list<array{date: mixed, is_closed?: mixed, intervals?: mixed, notes?: mixed}>  $exceptions
     */
    public function create(
        string $name,
        string $timezone,
        array $shifts,
        array $exceptions,
        User $user,
        ?string $description = null,
        ?string $effectiveFrom = null,
    ): OperatingCalendar {
        $this->validateTimezone($timezone);
        $normalizedShifts = $this->normalizeShifts($shifts);
        $normalizedExceptions = $this->normalizeExceptions($exceptions);
        $effective = $effectiveFrom !== null ? Carbon::parse($effectiveFrom)->toDateString() : today()->toDateString();

        return DB::connection('assets')->transaction(function () use ($name, $timezone, $description, $user, $effective, $normalizedShifts, $normalizedExceptions): OperatingCalendar {
            $calendar = OperatingCalendar::create([
                'name' => trim($name),
                'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
                'timezone' => $timezone,
                'active' => true,
                'current_revision' => 1,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->writeRevision($calendar, 1, $timezone, $effective, $user, $normalizedShifts, $normalizedExceptions);

            return $calendar->load('revisions.shifts', 'revisions.exceptions.intervals');
        });
    }

    /**
     * @param  list<array{weekday: mixed, start_time: mixed, end_time: mixed}>  $shifts
     * @param  list<array{date: mixed, is_closed?: mixed, intervals?: mixed, notes?: mixed}>  $exceptions
     */
    public function createRevision(
        OperatingCalendar $calendar,
        string $timezone,
        array $shifts,
        array $exceptions,
        User $user,
        string $effectiveFrom,
    ): OperatingCalendar {
        $this->validateTimezone($timezone);
        $normalizedShifts = $this->normalizeShifts($shifts);
        $normalizedExceptions = $this->normalizeExceptions($exceptions);
        $effective = Carbon::parse($effectiveFrom)->toDateString();

        return DB::connection('assets')->transaction(function () use ($calendar, $timezone, $user, $effective, $normalizedShifts, $normalizedExceptions): OperatingCalendar {
            $locked = OperatingCalendar::query()->lockForUpdate()->findOrFail($calendar->id);
            $revision = $locked->current_revision + 1;

            $this->writeRevision($locked, $revision, $timezone, $effective, $user, $normalizedShifts, $normalizedExceptions);

            $locked->update(['current_revision' => $revision, 'timezone' => $timezone, 'updated_by' => $user->id]);

            return $locked->load('revisions.shifts', 'revisions.exceptions.intervals');
        });
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int}>  $shifts
     * @param  array<string, array{is_closed: bool, intervals: list<array{0: string, 1: string}>, notes: string|null}>  $exceptions
     */
    private function writeRevision(
        OperatingCalendar $calendar,
        int $revision,
        string $timezone,
        string $effective,
        User $user,
        array $shifts,
        array $exceptions,
    ): OperatingCalendarRevision {
        $created = OperatingCalendarRevision::create([
            'operating_calendar_id' => $calendar->id,
            'revision' => $revision,
            'timezone' => $timezone,
            'effective_from' => $effective,
            'created_by' => $user->id,
        ]);

        foreach ($shifts as [$start, $end, $weekday]) {
            $created->shifts()->create(['weekday' => $weekday, 'start_time' => $start, 'end_time' => $end]);
        }

        foreach ($exceptions as $date => $exception) {
            /** @var OperatingCalendarException $row */
            $row = $created->exceptions()->create([
                'date' => $date,
                'is_closed' => $exception['is_closed'],
                'notes' => $exception['notes'],
            ]);

            foreach ($exception['intervals'] as [$start, $end]) {
                $row->intervals()->create(['start_time' => $start, 'end_time' => $end]);
            }
        }

        return $created;
    }

    private function validateTimezone(string $timezone): void
    {
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw ValidationException::withMessages([
                'timezone' => __('validation.the_timezone_is_not_valid'),
            ]);
        }
    }

    private function normalizeTime(mixed $value): string
    {
        $time = is_string($value) ? trim($value) : '';

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw ValidationException::withMessages([
                'shifts' => __('validation.the_operating_interval_is_not_valid'),
            ]);
        }

        return $time;
    }

    /**
     * @param  list<array{weekday: mixed, start_time: mixed, end_time: mixed}>  $shifts
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function normalizeShifts(array $shifts): array
    {
        $normalized = [];

        foreach ($shifts as $shift) {
            $weekday = is_numeric($shift['weekday'] ?? null) ? (int) $shift['weekday'] : 0;

            if ($weekday < 1 || $weekday > 7) {
                throw ValidationException::withMessages([
                    'shifts' => __('validation.the_weekday_is_not_valid'),
                ]);
            }

            $normalized[] = [
                $this->normalizeTime($shift['start_time'] ?? null),
                $this->normalizeTime($shift['end_time'] ?? null),
                $weekday,
            ];
        }

        $this->assertNoOverlap($normalized);

        return $normalized;
    }

    /**
     * Expands each weekly shift over two weeks and rejects any real-time overlap,
     * including an overnight shift overlapping the next day's early shift.
     * A shift with start == end is a deliberate full day (24 h).
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $shifts
     */
    private function assertNoOverlap(array $shifts): void
    {
        $ranges = [];

        foreach ($shifts as [$start, $end, $weekday]) {
            $startMin = $this->minutes($start);
            $endMin = $this->minutes($end);

            if ($endMin <= $startMin) {
                $endMin += 1440;
            }

            for ($week = 0; $week < 2; $week++) {
                $offset = ($weekday - 1 + $week * 7) * 1440;
                $ranges[] = [$offset + $startMin, $offset + $endMin];
            }
        }

        usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        for ($i = 1; $i < count($ranges); $i++) {
            if ($ranges[$i][0] < $ranges[$i - 1][1]) {
                throw ValidationException::withMessages([
                    'shifts' => __('validation.the_operating_intervals_overlap'),
                ]);
            }
        }
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    /**
     * @param  list<array{date: mixed, is_closed?: mixed, intervals?: mixed, notes?: mixed}>  $exceptions
     * @return array<string, array{is_closed: bool, intervals: list<array{0: string, 1: string}>, notes: string|null}>
     */
    private function normalizeExceptions(array $exceptions): array
    {
        $normalized = [];

        foreach ($exceptions as $exception) {
            $date = is_string($exception['date'] ?? null) ? Carbon::parse($exception['date'])->toDateString() : null;

            if ($date === null || isset($normalized[$date])) {
                throw ValidationException::withMessages([
                    'exceptions' => __('validation.the_exception_date_is_not_valid'),
                ]);
            }

            $isClosed = (bool) ($exception['is_closed'] ?? false);
            $intervals = [];

            if (! $isClosed) {
                $raw = is_array($exception['intervals'] ?? null) ? $exception['intervals'] : [];

                foreach ($raw as $interval) {
                    if (! is_array($interval)) {
                        continue;
                    }

                    $intervals[] = [
                        $this->normalizeTime($interval['start_time'] ?? null),
                        $this->normalizeTime($interval['end_time'] ?? null),
                    ];
                }

                if ($intervals === []) {
                    throw ValidationException::withMessages([
                        'exceptions' => __('validation.a_special_date_needs_at_least_one_interval'),
                    ]);
                }
            }

            $normalized[$date] = [
                'is_closed' => $isClosed,
                'intervals' => $intervals,
                'notes' => is_string($exception['notes'] ?? null) ? trim($exception['notes']) : null,
            ];
        }

        return $normalized;
    }
}
