<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns an operating calendar to an equipment item from an effective date.
 *
 * The previous assignment is closed the day before (never deleted) and a later
 * future assignment bounds the new one, so assignments never overlap. The
 * equipment row is locked so concurrent assignments serialize.
 */
final readonly class AssignOperatingCalendarAction
{
    public function execute(Equipment $equipment, OperatingCalendar $calendar, string $effectiveFrom, User $user): EquipmentOperatingCalendarAssignment
    {
        $date = Carbon::parse($effectiveFrom)->toDateString();

        if (! $calendar->active || $calendar->trashed()) {
            throw ValidationException::withMessages([
                'operating_calendar_id' => __('validation.the_operating_calendar_is_not_available'),
            ]);
        }

        return DB::connection('assets')->transaction(function () use ($equipment, $calendar, $date, $user): EquipmentOperatingCalendarAssignment {
            Equipment::query()->lockForUpdate()->findOrFail($equipment->id);

            $existing = EquipmentOperatingCalendarAssignment::query()
                ->where('equipment_id', $equipment->id)
                ->whereDate('effective_from', $date)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'effective_from' => __('validation.there_is_already_an_assignment_on_that_date'),
                ]);
            }

            $previous = EquipmentOperatingCalendarAssignment::query()
                ->where('equipment_id', $equipment->id)
                ->whereDate('effective_from', '<', $date)
                ->where(function ($query) use ($date): void {
                    $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                })
                ->orderByDesc('effective_from')
                ->lockForUpdate()
                ->first();

            $next = EquipmentOperatingCalendarAssignment::query()
                ->where('equipment_id', $equipment->id)
                ->whereDate('effective_from', '>', $date)
                ->orderBy('effective_from')
                ->lockForUpdate()
                ->first();

            if ($previous !== null) {
                $previous->update(['effective_to' => Carbon::parse($date)->subDay()->toDateString()]);
            }

            return EquipmentOperatingCalendarAssignment::create([
                'equipment_id' => $equipment->id,
                'operating_calendar_id' => $calendar->id,
                'effective_from' => $date,
                'effective_to' => $next !== null ? Carbon::parse($next->effective_from)->subDay()->toDateString() : null,
                'assigned_by' => $user->id,
            ]);
        });
    }
}
