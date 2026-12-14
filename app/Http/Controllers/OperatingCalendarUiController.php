<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\Operating\OperatingCalendarRevision;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Administrative Blade pages for operating calendars.
 *
 * Mutations still go through the JSON API (OperatingCalendarController and
 * EquipmentOperatingCalendarController): these pages only render, prefilled
 * from the same models, and every route re-checks the same policy.
 */
final class OperatingCalendarUiController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', OperatingCalendar::class);

        $query = OperatingCalendar::query()->withCount('revisions');
        $search = $request->query('q');
        $active = $request->query('active');

        if (is_string($search) && trim($search) !== '') {
            $query->where('name', 'like', '%'.trim($search).'%');
        }

        if (is_string($active) && $active !== '') {
            $query->where('active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
        }

        return view('ui.operating-calendars.index', [
            'calendars' => $query->orderBy('name')->paginate(15)->withQueryString(),
            'search' => is_string($search) ? $search : '',
            'activeFilter' => is_string($active) ? $active : '',
            // Technicians can inspect calendars but not manage them.
            'canManage' => request()->user()?->can('manage', OperatingCalendar::class) ?? false,
        ]);
    }

    public function create(): View
    {
        $this->authorize('manage', OperatingCalendar::class);

        return view('ui.operating-calendars.editor', [
            'calendar' => null,
            'revision' => null,
            'initialData' => ['shifts' => [], 'exceptions' => []],
        ]);
    }

    public function show(OperatingCalendar $operatingCalendar): View
    {
        $this->authorize('view', $operatingCalendar);

        $operatingCalendar->load([
            'revisions.shifts',
            'revisions.exceptions.intervals',
            'assignments' => fn ($query) => $query->orderByDesc('effective_from'),
        ]);

        // One batched assets lookup for every equipment mentioned.
        $equipmentNames = Equipment::query()
            ->whereIn('id', $operatingCalendar->assignments->pluck('equipment_id')->unique()->values()->all())
            ->pluck('name', 'id')
            ->all();

        $currentRevision = $operatingCalendar->revisionForDate(today());

        return view('ui.operating-calendars.show', [
            'calendar' => $operatingCalendar,
            'equipmentNames' => $equipmentNames,
            'currentRevision' => $currentRevision,
            'canManage' => request()->user()?->can('manage', OperatingCalendar::class) ?? false,
        ]);
    }

    public function createRevision(OperatingCalendar $operatingCalendar): View
    {
        $this->authorize('manage', OperatingCalendar::class);

        $operatingCalendar->load(['revisions.shifts', 'revisions.exceptions.intervals']);

        /** @var OperatingCalendarRevision|null $latest */
        $latest = $operatingCalendar->revisions->last();

        return view('ui.operating-calendars.editor', [
            'calendar' => $operatingCalendar,
            'revision' => $latest,
            'initialData' => [
                'shifts' => $latest?->shifts->map(fn ($shift): array => [
                    'weekday' => $shift->weekday,
                    'start_time' => substr((string) $shift->start_time, 0, 5),
                    'end_time' => substr((string) $shift->end_time, 0, 5),
                ])->values()->all() ?? [],
                'exceptions' => $latest?->exceptions->map(fn ($exception): array => [
                    'date' => $exception->date->toDateString(),
                    'is_closed' => $exception->is_closed,
                    'notes' => $exception->notes,
                    'intervals' => $exception->intervals->map(fn ($interval): array => [
                        'start_time' => substr((string) $interval->start_time, 0, 5),
                        'end_time' => substr((string) $interval->end_time, 0, 5),
                    ])->values()->all(),
                ])->values()->all() ?? [],
            ],
        ]);
    }

    /**
     * Calendar-side assignment data is rendered from the model; this keeps the
     * current/future state explicit for the Blade row.
     */
    public static function assignmentState(EquipmentOperatingCalendarAssignment $assignment): string
    {
        $today = today()->toDateString();

        if ($assignment->effective_from->toDateString() > $today) {
            return 'future';
        }

        if ($assignment->effective_to !== null && $assignment->effective_to->toDateString() < $today) {
            return 'historical';
        }

        return 'current';
    }
}
