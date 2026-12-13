<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Queries;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;

/**
 * MTBF / MCBF - estimated mean operating hours (or cycles) between reported
 * equipment failures.
 *
 * Method: per equipment, corrective failure snapshots are ordered by ticket
 * time; each consecutive pair yields `current cumulative - previous cumulative`
 * (exact decimal arithmetic on cumulative usage, never the raw meter value, so
 * meter generations are continuous). The mean divides the SUM of valid
 * intervals by the COUNT of intervals - not by the number of failures - and
 * never mixes two equipment items or two meter types.
 *
 * It cannot claim to be true machine uptime: it depends on manually recorded
 * readings, and tickets without a snapshot contribute no interval.
 */
final readonly class MeanTimeBetweenFailuresQuery
{
    public function __construct(
        private EquipmentMeterTypeEnum $meterType,
    ) {}

    /**
     * @return array{value: float|null, intervals: int}
     */
    public function execute(): array
    {
        /** @var array<int, string> $previous */
        $previous = [];
        $sum = '0';
        $intervals = 0;

        $rows = TicketMeterSnapshot::query()
            ->join('tickets', 'tickets.id', '=', 'ticket_meter_snapshots.ticket_id')
            ->where('ticket_meter_snapshots.meter_type', $this->meterType->value)
            // Exactly the eligibility of the coverage and per-equipment queries.
            ->whereIn('ticket_meter_snapshots.ticket_id', Ticket::query()->correctiveFailures()->select('tickets.id'))
            ->whereNotNull('tickets.opened_at')
            ->orderBy('ticket_meter_snapshots.equipment_id')
            ->orderBy('tickets.opened_at')
            ->orderBy('tickets.id')
            ->select(['ticket_meter_snapshots.equipment_id', 'ticket_meter_snapshots.cumulative_value'])
            ->cursor();

        foreach ($rows as $row) {
            $equipmentId = (int) $row->equipment_id;
            $value = (string) $row->cumulative_value;

            if (! is_numeric($value)) {
                continue;
            }

            $last = $previous[$equipmentId] ?? null;

            if ($last !== null && is_numeric($last)) {
                $difference = bcsub($value, $last, 2);

                // A non-positive difference is not an interval: skip it
                // instead of inventing usage.
                if (bccomp($difference, '0', 2) > 0) {
                    $sum = bcadd($sum, $difference, 2);
                    $intervals++;
                }
            }

            $previous[$equipmentId] = $value;
        }

        if ($intervals === 0) {
            return ['value' => null, 'intervals' => 0];
        }

        return [
            'value' => round((float) $sum / $intervals, 2),
            'intervals' => $intervals,
        ];
    }
}
