<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Queries;

use App\Models\Ticket;

/**
 * MTTR - Mean Time to Repair.
 *
 * Definition: the average of the technician-reported repair effort
 * (`tickets.minutes_spent`) over valid completed corrective interventions.
 * It is repair effort, not machine downtime and not ticket lead time.
 *
 * Eligibility: closed status, equipment associated, not preventive, not
 * cancelled/rejected (different statuses), not soft-deleted, and
 * `minutes_spent` recorded (never substituted with zero).
 */
final readonly class MeanRepairTimeQuery
{
    public function __construct(
        private int $closedStatusId,
    ) {}

    /**
     * @return array{minutes: float|null, samples: int}
     */
    public function execute(): array
    {
        $row = Ticket::query()
            ->whereNull('tickets.deleted_at')
            ->where('tickets.status_id', $this->closedStatusId)
            ->whereNotNull('tickets.minutes_spent')
            ->whereNotNull('tickets.equipment_id')
            ->where(function ($query): void {
                $query->whereNull('tickets.source')->orWhere('tickets.source', '!=', 'preventive');
            })
            ->selectRaw('AVG(tickets.minutes_spent) as avg_minutes, COUNT(tickets.minutes_spent) as samples')
            ->first();

        $average = $row !== null ? $row->getAttribute('avg_minutes') : null;
        $samples = $row !== null ? $row->getAttribute('samples') : null;

        return [
            'minutes' => is_numeric($average) ? round((float) $average, 2) : null,
            'samples' => is_numeric($samples) ? (int) $samples : 0,
        ];
    }
}
