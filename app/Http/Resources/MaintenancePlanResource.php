<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Models\MaintenancePlan;
use App\Models\MaintenancePlanMeterOccurrence;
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
            'meter_type' => $this->meterType()?->value,
            'next_due_value' => $this->next_due_value,
            'awaiting_baseline' => $this->isAwaitingBaseline(),
            // Computed by the controller with one batched assets query.
            'current_meter_value' => $this->when(
                $this->getAttribute('current_meter_value') !== null,
                fn () => $this->getAttribute('current_meter_value')
            ),
            'remaining_value' => $this->when(
                $this->getAttribute('remaining_value') !== null,
                fn () => $this->getAttribute('remaining_value')
            ),
            'is_meter_overdue' => $this->when(
                $this->getAttribute('is_meter_overdue') !== null,
                fn () => (bool) $this->getAttribute('is_meter_overdue')
            ),
            'meter_occurrences' => $this->whenLoaded('meterOccurrences', fn () => $this->meterOccurrences->map(
                fn (MaintenancePlanMeterOccurrence $occurrence): array => [
                    'id' => $occurrence->id,
                    'meter_type' => $occurrence->meter_type,
                    'due_value' => $occurrence->due_value,
                    'triggered_value' => $occurrence->triggered_value,
                    'ticket_id' => $occurrence->ticket_id,
                    'generated_at' => $occurrence->generated_at->toIso8601String(),
                ]
            )),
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
