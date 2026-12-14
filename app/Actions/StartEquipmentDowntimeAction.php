<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\TicketStatusEnum;
use App\Models\EquipmentDowntimeEvent;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Registers that an equipment item became unavailable.
 *
 * The actual failure time is recorded separately from the system time, and a
 * second active period for the same equipment is impossible: the unique
 * `active_equipment_id` column is enforced by the database and checked under
 * the ticket row lock.
 */
final readonly class StartEquipmentDowntimeAction
{
    public function execute(Ticket $ticket, ?string $startedAt, User $user, ?string $notes = null): EquipmentDowntimePeriod
    {
        $start = $startedAt !== null && trim($startedAt) !== '' ? Carbon::parse($startedAt) : now();

        if ($start->isFuture()) {
            throw ValidationException::withMessages([
                'started_at' => __('downtime.invalid_timestamp'),
            ]);
        }

        if ($ticket->source === 'preventive') {
            throw ValidationException::withMessages([
                'ticket' => __('downtime.downtime_not_applicable'),
            ]);
        }

        $equipmentId = $ticket->equipment_id;

        if ($equipmentId === null) {
            throw ValidationException::withMessages([
                'ticket' => __('downtime.downtime_not_applicable'),
            ]);
        }

        return DB::connection('maintenance')->transaction(function () use ($ticket, $start, $user, $notes, $equipmentId): EquipmentDowntimePeriod {
            $locked = Ticket::query()->lockForUpdate()->find($ticket->id);

            if (! $locked instanceof Ticket) {
                throw new RuntimeException('The ticket no longer exists.');
            }

            $status = $locked->status?->name;

            if (in_array($status, [TicketStatusEnum::Cancelled->value, TicketStatusEnum::Rejected->value], true)) {
                throw ValidationException::withMessages([
                    'ticket' => __('downtime.downtime_not_applicable'),
                ]);
            }

            $active = EquipmentDowntimePeriod::query()
                ->where('active_equipment_id', $equipmentId)
                ->lockForUpdate()
                ->first();

            if ($active instanceof EquipmentDowntimePeriod) {
                throw ValidationException::withMessages([
                    'started_at' => __('downtime.active_downtime_exists'),
                ]);
            }

            try {
                $period = EquipmentDowntimePeriod::create([
                    'equipment_id' => $equipmentId,
                    'ticket_id' => $locked->id,
                    'started_at' => $start,
                    'started_by' => $user->id,
                    'start_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                    'active_equipment_id' => $equipmentId,
                ]);
            } catch (QueryException) {
                // Concurrent request won the unique active slot.
                throw ValidationException::withMessages([
                    'started_at' => __('downtime.active_downtime_exists'),
                ]);
            }

            $period->events()->create([
                'event_type' => EquipmentDowntimeEvent::TYPE_STARTED,
                'occurred_at' => $start,
                'recorded_at' => now(),
                'actor_id' => $user->id,
                'notes' => $period->start_notes,
            ]);

            return $period;
        });
    }
}
