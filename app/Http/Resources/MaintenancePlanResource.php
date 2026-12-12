<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanOccurrence;
use App\Models\Part;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenancePlan */
final class MaintenancePlanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $intervalType = MaintenancePlanIntervalTypeEnum::normalize((string) $this->interval_type);

        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'equipment' => $this->whenLoaded('equipment', fn () => new EquipmentResource($this->equipment)),
            'name' => $this->name,
            'interval_type' => $this->interval_type,
            'interval_type_label' => $intervalType?->label(),
            'interval_value' => $this->interval_value,
            'description' => $this->description,
            'active' => $this->active,
            'next_due_date' => $this->next_due_date?->toDateString(),
            'last_generated_at' => $this->last_generated_at?->toIso8601String(),
            'auto_scheduling_supported' => $this->supportsAutomaticScheduling(),
            'is_overdue' => $this->isOverdue(),
            'occurrences' => $this->whenLoaded('occurrences', fn () => $this->occurrences->map(
                fn (MaintenancePlanOccurrence $occurrence): array => [
                    'id' => $occurrence->id,
                    'due_date' => $occurrence->due_date->toDateString(),
                    'ticket_id' => $occurrence->ticket_id,
                    'generated_at' => $occurrence->generated_at->toIso8601String(),
                ]
            )),
            'parts' => $this->whenLoaded('parts', fn () => $this->parts->map(fn (Part $part): array => [
                'id' => $part->id,
                'sku' => $part->sku,
                'name' => $part->name,
                'expected_quantity' => $part->pivot->getAttribute('expected_quantity'),
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
