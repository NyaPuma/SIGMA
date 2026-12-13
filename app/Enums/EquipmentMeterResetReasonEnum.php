<?php

declare(strict_types=1);

namespace App\Enums;

enum EquipmentMeterResetReasonEnum: string
{
    case Replacement = 'replacement';
    case HardwareReset = 'hardware_reset';
    case CounterRollover = 'counter_rollover';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Replacement => __('equipment.meter_reason_replacement'),
            self::HardwareReset => __('equipment.meter_reason_hardware_reset'),
            self::CounterRollover => __('equipment.meter_reason_counter_rollover'),
        };
    }
}
