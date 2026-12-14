<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use App\Models\Operating\OperatingCalendarRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OperatingCalendar */
final class OperatingCalendarResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'timezone' => $this->timezone,
            'active' => $this->active,
            'current_revision' => $this->current_revision,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'revisions_count' => $this->when(isset($this->revisions_count), fn () => (int) $this->revisions_count),
            'revisions' => $this->whenLoaded('revisions', fn () => $this->revisions->map(
                fn (OperatingCalendarRevision $revision): array => [
                    'id' => $revision->id,
                    'revision' => $revision->revision,
                    'timezone' => $revision->timezone,
                    'effective_from' => $revision->effective_from->toDateString(),
                    'created_by' => $revision->created_by,
                    'created_at' => $revision->created_at?->toIso8601String(),
                    'shifts' => $revision->shifts->map(fn ($shift): array => [
                        'weekday' => $shift->weekday,
                        'start_time' => substr((string) $shift->start_time, 0, 5),
                        'end_time' => substr((string) $shift->end_time, 0, 5),
                    ])->values(),
                    'exceptions' => $revision->exceptions->map(fn ($exception): array => [
                        'date' => $exception->date->toDateString(),
                        'is_closed' => $exception->is_closed,
                        'notes' => $exception->notes,
                        'intervals' => $exception->intervals->map(fn ($interval): array => [
                            'start_time' => substr((string) $interval->start_time, 0, 5),
                            'end_time' => substr((string) $interval->end_time, 0, 5),
                        ])->values(),
                    ])->values(),
                ]
            )),
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(
                fn (EquipmentOperatingCalendarAssignment $assignment): array => [
                    'id' => $assignment->id,
                    'equipment_id' => $assignment->equipment_id,
                    'effective_from' => $assignment->effective_from->toDateString(),
                    'effective_to' => $assignment->effective_to?->toDateString(),
                    'assigned_by' => $assignment->assigned_by,
                ]
            )),
        ];
    }
}
