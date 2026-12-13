<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Queries;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;

/**
 * How much of the corrective history can actually be measured.
 *
 * The eligible population is exactly the one of the failure queries
 * (`Ticket::correctiveFailures()`): equipment associated, not preventive,
 * not cancelled/rejected, not soft-deleted. Tickets without a meter snapshot
 * are insufficient-data observations, not errors.
 *
 * Staleness is judged at capture time: a snapshot is stale when its source
 * reading was already older than the threshold when it was captured
 * (`meter_reading_recorded_at < captured_at - threshold`), never because the
 * dashboard is viewed later. Default threshold: 168 h (7 days).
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
        $corrective = Ticket::query()->correctiveFailures();
        $total = $corrective->count();

        $snapshots = TicketMeterSnapshot::query()
            ->where('meter_type', EquipmentMeterTypeEnum::UsageHours->value)
            ->whereIn('ticket_id', (clone $corrective)->select('tickets.id'));

        $withSnapshot = (clone $snapshots)->count();

        $stale = 0;
        $oldestAgeMinutes = null;
        $thresholdMinutes = $this->staleThresholdHours * 60;

        foreach ((clone $snapshots)
            ->whereNotNull('meter_reading_recorded_at')
            ->select(['meter_reading_recorded_at', 'captured_at'])
            ->cursor() as $snapshot) {
            $recordedAt = $snapshot->meter_reading_recorded_at;
            $capturedAt = $snapshot->captured_at;

            if ($recordedAt === null) {
                continue;
            }

            // Age of the source reading when the failure was captured.
            $ageMinutes = (int) round(abs($recordedAt->diffInMinutes($capturedAt)));

            if ($ageMinutes > $thresholdMinutes) {
                $stale++;
            }

            if ($oldestAgeMinutes === null || $ageMinutes > $oldestAgeMinutes) {
                $oldestAgeMinutes = $ageMinutes;
            }
        }

        return [
            'corrective_with_equipment' => $total,
            'with_usage_snapshot' => $withSnapshot,
            'without_reading' => max($total - $withSnapshot, 0),
            'stale_snapshots' => $stale,
            'oldest_source_age_hours' => $oldestAgeMinutes !== null ? (int) round($oldestAgeMinutes / 60) : null,
            'stale_threshold_hours' => $this->staleThresholdHours,
        ];
    }
}
