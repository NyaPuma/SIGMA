<?php

declare(strict_types=1);

namespace App\Enums;

enum EquipmentMeterTypeEnum: string
{
    case UsageHours = 'usage_hours';
    case Cycles = 'cycles';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::UsageHours => __('common.usage_hours'),
            self::Cycles => __('common.cycles'),
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::UsageHours => 'h',
            self::Cycles => '',
        };
    }

    /**
     * Cycles are whole counts; operating hours accept two decimal places.
     */
    public function decimals(): int
    {
        return match ($this) {
            self::UsageHours => 2,
            self::Cycles => 0,
        };
    }

    public static function normalize(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        return is_string($value) ? self::tryFrom(strtolower(trim($value))) : null;
    }
}
