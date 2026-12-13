<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Records a cumulative meter reading for one equipment item.
 *
 * The equipment row is locked so concurrent submissions for the same machine
 * are serialized, and a reading lower than the latest one for that meter type
 * is rejected (counter resets are a future audited feature, not a silent
 * write). Timestamps are server-generated.
 */
final readonly class RecordEquipmentMeterReadingAction
{
    public function execute(
        Equipment $equipment,
        EquipmentMeterTypeEnum $meterType,
        string $value,
        User $user,
        ?string $notes = null,
    ): EquipmentMeterReading {
        return DB::connection('assets')->transaction(function () use ($equipment, $meterType, $value, $user, $notes): EquipmentMeterReading {
            $locked = Equipment::query()->lockForUpdate()->find($equipment->id);

            if (! $locked instanceof Equipment) {
                throw new RuntimeException('The equipment no longer exists.');
            }

            $normalized = $this->normalize($meterType, $value);

            $previous = EquipmentMeterReading::query()
                ->where('equipment_id', $locked->id)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $generation = $previous instanceof EquipmentMeterReading ? $previous->meter_generation : 1;
            $previousValue = $previous instanceof EquipmentMeterReading ? (string) $previous->value : null;
            $previousCumulative = $previous instanceof EquipmentMeterReading && $previous->cumulative_value !== null
                ? (string) $previous->cumulative_value
                : ($previousValue ?? '0.00');

            // Raw values are monotonic *within* a generation; a replaced meter
            // starts a new generation with its own baseline.
            if ($previousValue !== null
                && is_numeric($previousValue)
                && bccomp($normalized, $previousValue, $meterType->decimals()) < 0) {
                throw ValidationException::withMessages([
                    'value' => __('equipment.the_reading_cannot_be_lower_than_the_previous_one'),
                ]);
            }

            // Logical usage never resets: cumulative = generation offset + raw.
            $offset = is_numeric($previousValue) && is_numeric($previousCumulative)
                ? bcsub($previousCumulative, $previousValue, 2)
                : '0.00';
            $cumulative = bcadd($offset, $normalized, 2);

            return EquipmentMeterReading::create([
                'equipment_id' => $locked->id,
                'meter_type' => $meterType->value,
                'meter_generation' => $generation,
                'value' => $normalized,
                'cumulative_value' => $cumulative,
                'recorded_at' => now(),
                'recorded_by' => $user->id,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);
        });
    }

    /**
     * Normalizes to the precision of the meter: two decimals for hours, whole
     * numbers for cycles.
     *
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
                'value' => __('validation.the_value_must_be_a_positive_number_with_the_correct_precision'),
            ]);
        }

        return number_format((float) $trimmed, 2, '.', '');
    }
}
