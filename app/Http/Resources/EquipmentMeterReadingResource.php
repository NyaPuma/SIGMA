<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\EquipmentMeterReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EquipmentMeterReading */
final class EquipmentMeterReadingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $meterType = EquipmentMeterTypeEnum::normalize($this->meter_type);

        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'meter_type' => $this->meter_type,
            'meter_type_label' => $meterType?->label(),
            'unit' => $meterType?->unit(),
            'value' => $this->value,
            'meter_generation' => $this->meter_generation,
            'cumulative_value' => $this->cumulative_value,
            'recorded_at' => $this->recorded_at->toIso8601String(),
            'recorded_by' => $this->recorded_by,
            // Filled by the controller from one batched core lookup.
            'recorded_by_name' => $this->when(
                $this->getAttribute('recorded_by_name') !== null,
                fn () => $this->getAttribute('recorded_by_name')
            ),
            'notes' => $this->notes,
        ];
    }
}
