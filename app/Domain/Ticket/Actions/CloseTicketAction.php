<?php

namespace App\Domain\Ticket\Actions;

use App\Domain\Ticket\Concerns\LocksTicketRow;
use App\Enums\TicketStatusEnum;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Ticket;
use App\Services\TicketStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CloseTicketAction
{
    use LocksTicketRow;

    public function __construct(
        private TicketStatusService $statusService,
    ) {}

    public function execute(
        Ticket $ticket,
        ?float $cost = null,
        ?string $report = null,
        ?int $minutesSpent = null
    ): bool {
        $closedStatusId = $this->statusService->getByName(TicketStatusEnum::Closed);

        return DB::connection('maintenance')->transaction(function () use ($ticket, $closedStatusId, $cost, $report, $minutesSpent): bool {
            // `closed_at` is only kept when the row really has one: the copy the caller
            // passed may predate a concurrent reopen that just cleared it.
            $this->lockTicketRow($ticket);

            $this->rejectActiveDowntime($ticket);

            if ($ticket->status_id === $closedStatusId) {
                return true;
            }

            $attributes = [
                'status_id' => $closedStatusId,
                'closed_at' => $ticket->closed_at ?? now(),
                // resolved_at is the completion stamp the calendar ranges filter on
                // (ScheduledEventsQuery and CalendarService); closing is when the work ended, so
                // the two belong together. A row that already has one keeps its own value.
                'resolved_at' => $ticket->resolved_at ?? now(),
            ];

            if ($cost !== null) {
                $attributes['actual_cost'] = $cost;
            }

            if ($report !== null) {
                $attributes['technical_report'] = $report;
            }

            if ($minutesSpent !== null) {
                $attributes['minutes_spent'] = $minutesSpent;
            }

            $updated = $ticket->update($attributes);

            return $updated;
        });
    }

    /**
     * Closing is not a service restoration: an active downtime must be
     * restored explicitly first, or the operational state would be inconsistent.
     */
    private function rejectActiveDowntime(Ticket $ticket): void
    {
        if ($ticket->equipment_id === null) {
            return;
        }

        $active = EquipmentDowntimePeriod::query()
            ->where('active_equipment_id', $ticket->equipment_id)
            ->lockForUpdate()
            ->exists();

        if ($active) {
            throw ValidationException::withMessages([
                'downtime' => __('downtime.restore_service_first'),
            ]);
        }
    }
}
