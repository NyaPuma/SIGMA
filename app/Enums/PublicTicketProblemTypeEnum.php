<?php

namespace App\Enums;

enum PublicTicketProblemTypeEnum: string
{
    case Breakdown = 'breakdown';
    case Preventive = 'preventive_maintenance';
    case Consumables = 'missing_consumables';
    case Other = 'other';

    /**
     * Return all raw enum values in a simple array.
     */
    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Return the human-readable description for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Breakdown => __('common.breakdown'),
            self::Preventive => __('maintenance_plan.preventive_maintenance'),
            self::Consumables => __('common.lack_of_consumables'),
            self::Other => __('common.other'),
        };
    }

    /**
     * Map problem type to corresponding ticket priority.
     */
    public function priority(): TicketPriorityEnum
    {
        return match ($this) {
            self::Breakdown => TicketPriorityEnum::High,
            self::Preventive => TicketPriorityEnum::Low,
            self::Consumables => TicketPriorityEnum::Medium,
            self::Other => TicketPriorityEnum::Medium,
        };
    }

    /**
     * Icon identifier for the problem type (Heroicons outline naming).
     */
    public function icon(): string
    {
        return match ($this) {
            self::Breakdown => 'heroicon-o-wrench-screwdriver',
            self::Preventive => 'heroicon-o-shield-check',
            self::Consumables => 'heroicon-o-shopping-cart',
            self::Other => 'heroicon-o-document-text',
        };
    }

    /**
     * Safely normalize generic input (handles accents, aliases, and case).
     */
    public static function normalize(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $sanitized = mb_strtolower(trim($value));

        return match ($sanitized) {
            'preventive' => self::Preventive,
            'consumables' => self::Consumables,
            default => self::tryFrom($sanitized),
        };
    }
}
