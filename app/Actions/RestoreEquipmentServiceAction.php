<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\EquipmentDowntimeEvent;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Explicitly registers that an equipment item returned to operation.
 *
 * Never triggered by closing the ticket: the restoration is its own event.
 */
final readonly class RestoreEquipmentServiceAction
{
    public function execute(Ticket $ticket, ?string $restoredAt, User $user, ?string $notes = null): EquipmentDowntimePeriod
    {
        $restore = $restoredAt !== null && trim($restoredAt) !== '' ? Carbon::parse($restoredAt) : now();

        if ($restore->isFuture()) {
            throw ValidationException::withMessages([
                'restored_at' => __('downtime.invalid_timestamp'),
            ]);
        }

        $equipmentId = $ticket->equipment_id;

        return DB::connection('maintenance')->transaction(function () use ($ticket, $restore, $user, $notes, $equipmentId): EquipmentDowntimePeriod {
            $period = $equipmentId !== null
                ? EquipmentDowntimePeriod::query()
                    ->where('active_equipment_id', $equipmentId)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $period instanceof EquipmentDowntimePeriod) {
                // Duplicate submissions land here: nothing is restored twice.
                throw ValidationException::withMessages([
                    'restored_at' => __('downtime.no_active_downtime'),
                ]);
            }

            if ($period->ticket_id !== $ticket->id) {
                throw ValidationException::withMessages([
                    'restored_at' => __('downtime.no_active_downtime'),
                ]);
            }

            if ($restore->lt($period->started_at)) {
                throw ValidationException::withMessages([
                    'restored_at' => __('downtime.restoration_before_start'),
                ]);
            }

            $period->update([
                'restored_at' => $restore,
                'restored_by' => $user->id,
                'restore_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'active_equipment_id' => null,
            ]);

            $period->events()->create([
                'event_type' => EquipmentDowntimeEvent::TYPE_RESTORED,
                'occurred_at' => $restore,
                'recorded_at' => now(),
                'actor_id' => $user->id,
                'notes' => $period->restore_notes,
            ]);

            return $period;
        });
    }
}
