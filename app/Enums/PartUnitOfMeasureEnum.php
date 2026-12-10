<?php

declare(strict_types=1);

namespace App\Enums;

enum PartUnitOfMeasureEnum: string
{
    case Unit = 'unit';
    case Meter = 'meter';
    case Liter = 'liter';
    case Kg = 'kg';
    case Pair = 'pair';
    case Set = 'set';
    case Roll = 'roll';
    case Other = 'other';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Unit => __('common.unit'),
            self::Meter => __('common.subway'),
            self::Liter => __('common.liter'),
            self::Kg => __('common.kilogram_kg'),
            self::Pair => __('common.pair'),
            self::Set => __('common.kit_set'),
            self::Roll => __('common.roll'),
            self::Other => __('common.other'),
        };
    }

    public static function normalize(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_string($value)) {
            return self::tryFrom(strtolower(trim($value)));
        }

        return null;
    }
}
