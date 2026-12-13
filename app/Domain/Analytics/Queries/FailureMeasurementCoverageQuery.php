<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Queries;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;

/**
 * How much of the corrective history can actually be measured.
 *
 * A ticket without a meter snapshot is not an error - it is an
 * insufficient-data observation. Staleness is reported, never hidden: a
 * snapshot is "stale" when its source reading was older than the configured
 * threshold at capture time (default 168 h / 7 days, because a week-old
 * manual reading cannot pin an exact failure-time meter value).
 */
final readonly class FailureMeasurementCoverageQuery
{
    public function __construct(
        private int $staleThresholdHours = 168,
    ) {}

    /**
     * @return array{corrective_with_equipment: int, with_usage_snapshot: int, without_reading: int, stale_snapshots: int, oldest_source_age_hours: int|null, stale_threshold_hours: int}
     */
    public function execute(): array
    {
        $corrective = Ticket::query()
            ->whereNull('tickets.deleted_at')
            ->whereNotNull('tickets.equipment_id')
            ->where(function ($query): void {
                $query->whereNull('tickets.source')->orWhere('tickets.source', '!=', 'preventive');
            });

        $total = $corrective->count();

        $snapshots = TicketMeterSnapshot::query()
            ->where('meter_type', EquipmentMeterTypeEnum::UsageHours->value)
            ->whereIn('ticket_id', (clone $corrective)->select('tickets.id'));

        $withSnapshot = (clone $snapshots)->count();

        $threshold = now()->subHours($this->staleThresholdHours);
        $stale = (clone $snapshots)->whereNotNull('meter_reading_recorded_at')->where('meter_reading_recorded_at', '<', $threshold)->count();

        $oldestAge = null;

        foreach ((clone $snapshots)->whereNotNull('meter_reading_recorded_at')->select(['meter_reading_recorded_at', 'captured_at'])->cursor() as $snapshot) {
            $age = $snapshot->meter_reading_recorded_at?->diffInMinutes($snapshot->captured_at);

            if ($age !== null && ($oldestAge === null || $age > $oldestAge)) {
                $oldestAge = $age;
            }
        }

        return [
            'corrective_with_equipment' => $total,
            'with_usage_snapshot' => $withSnapshot,
            'without_reading' => max($total - $withSnapshot, 0),
            'stale_snapshots' => $stale,
            'oldest_source_age_hours' => $oldestAge !== null ? (int) round($oldestAge / 60) : null,
            'stale_threshold_hours' => $this->staleThresholdHours,
        ];
    }
}
