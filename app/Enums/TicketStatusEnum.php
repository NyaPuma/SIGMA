<?php

namespace App\Enums;

enum TicketStatusEnum: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case PendingBudget = 'pending_budget';
    case Rejected = 'rejected';

    /**
     * Return all raw enum values in a simple array.
     */
    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Return all accepted input values.
     */
    /** @return array<int, string> */
    public static function acceptedValues(): array
    {
        return self::values();
    }

    /**
     * Return the human-readable description for UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => __('common.open'),
            self::InProgress => __('common.ongoing'),
            self::Closed => __('common.closed'),
            self::Cancelled => __('ui.canceled'),
            self::PendingBudget => __('common.pending_budget'),
            self::Rejected => __('common.refused'),
        };
    }

    /**
     * Indicative color for badges and tables in UI.
     */
    public function color(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::InProgress => 'primary',
            self::PendingBudget => 'warning',
            self::Closed => 'success',
            self::Cancelled, self::Rejected => 'danger',
        };
    }

    /**
     * Indicative icon for visual representation.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Open => 'heroicon-o-envelope-open',
            self::InProgress => 'heroicon-o-arrow-path',
            self::PendingBudget => 'heroicon-o-banknotes',
            self::Closed => 'heroicon-o-check-circle',
            self::Cancelled => 'heroicon-o-x-circle',
            self::Rejected => 'heroicon-o-no-symbol',
        };
    }

    /**
     * Check if the ticket has reached a terminal state (closed, cancelled, or rejected).
     */
    public function isFinal(): bool
    {
        return match ($this) {
            self::Closed, self::Cancelled, self::Rejected => true,
            self::Open, self::InProgress, self::PendingBudget => false,
        };
    }

    /**
     * Check if the ticket is active and in processing.
     */
    public function isActive(): bool
    {
        return ! $this->isFinal();
    }

    /**
     * Safely normalize generic input (string or enum instance).
     */
    public static function normalize(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $sanitized = str_replace([' ', '-'], '_', mb_strtolower(trim($value)));

        return match ($sanitized) {
            'canceled' => self::Cancelled,
            default => self::tryFrom($sanitized),
        };
    }
}
