<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\EquipmentMeterReset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EquipmentMeterReset */
final class EquipmentMeterResetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'meter_type' => $this->meter_type,
            'reason' => $this->reason,
            'reason_label' => $this->reasonType()?->label(),
            'previous_generation' => $this->previous_generation,
            'new_generation' => $this->new_generation,
            'previous_reading_id' => $this->previous_reading_id,
            'previous_raw_value' => $this->previous_raw_value,
            'previous_cumulative_value' => $this->previous_cumulative_value,
            'new_baseline_value' => $this->new_baseline_value,
            'new_offset' => $this->new_offset,
            'recorded_by' => $this->recorded_by,
            'recorded_by_name' => $this->when(
                $this->getAttribute('recorded_by_name') !== null,
                fn () => $this->getAttribute('recorded_by_name')
            ),
            'recorded_at' => $this->recorded_at->toIso8601String(),
            'notes' => $this->notes,
        ];
    }
}
