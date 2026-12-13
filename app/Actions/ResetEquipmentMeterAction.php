<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\EquipmentMeterReset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Audited physical-meter reset, replacement or counter rollover.
 *
 * A reset never changes the equipment's logical usage: it opens a new meter
 * generation whose offset keeps `cumulative = offset + raw` continuous, so
 * preventive thresholds stay valid. Existing readings and events are immutable.
 */
final readonly class ResetEquipmentMeterAction
{
    public function execute(
        Equipment $equipment,
        EquipmentMeterTypeEnum $meterType,
        string $baselineValue,
        EquipmentMeterResetReasonEnum $reason,
        User $user,
        ?string $notes = null,
    ): EquipmentMeterReset {
        return DB::connection('assets')->transaction(function () use ($equipment, $meterType, $baselineValue, $reason, $user, $notes): EquipmentMeterReset {
            $locked = Equipment::query()->lockForUpdate()->find($equipment->id);

            if (! $locked instanceof Equipment) {
                throw new RuntimeException('The equipment no longer exists.');
            }

            $baseline = $this->normalize($meterType, $baselineValue);

            $previous = EquipmentMeterReading::query()
                ->where('equipment_id', $locked->id)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $previous instanceof EquipmentMeterReading) {
                throw ValidationException::withMessages([
                    'meter_type' => __('equipment.the_meter_has_no_baseline_reading_yet'),
                ]);
            }

            $previousCumulative = $previous->cumulative_value !== null
                ? (string) $previous->cumulative_value
                : (string) $previous->value;

            // Keeps cumulative usage continuous: cumulative = offset + raw.
            if (! is_numeric($previousCumulative)) {
                throw new RuntimeException('The previous cumulative value is invalid.');
            }

            $offset = bcsub($previousCumulative, $baseline, 2);
            $newGeneration = $previous->meter_generation + 1;

            $event = EquipmentMeterReset::create([
                'equipment_id' => $locked->id,
                'meter_type' => $meterType->value,
                'previous_generation' => $previous->meter_generation,
                'new_generation' => $newGeneration,
                'previous_reading_id' => $previous->id,
                'previous_raw_value' => $previous->value,
                'previous_cumulative_value' => $previousCumulative,
                'new_baseline_value' => $baseline,
                'new_offset' => $offset,
                'reason' => $reason->value,
                'recorded_by' => $user->id,
                'recorded_at' => now(),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            // The baseline of the new physical meter, with the unchanged
            // logical usage, keeps the timeline and the latest-reading query
            // complete without touching the old rows.
            EquipmentMeterReading::create([
                'equipment_id' => $locked->id,
                'meter_type' => $meterType->value,
                'meter_generation' => $newGeneration,
                'value' => $baseline,
                'cumulative_value' => $previousCumulative,
                'recorded_at' => now(),
                'recorded_by' => $user->id,
                'notes' => $reason->label(),
            ]);

            return $event;
        });
    }

    /**
     * @return numeric-string
     */
    private function normalize(EquipmentMeterTypeEnum $meterType, string $value): string
    {
        $trimmed = trim($value);

        $pattern = $meterType === EquipmentMeterTypeEnum::Cycles
            ? '/^\d{1,12}$/'
            : '/^\d{1,12}(\.\d{1,2})?$/';

        if (preg_match($pattern, $trimmed) !== 1) {
            throw ValidationException::withMessages([
                'baseline_value' => __('validation.the_value_must_be_a_positive_number_with_the_correct_precision'),
            ]);
        }

        return number_format((float) $trimmed, 2, '.', '');
    }
}
