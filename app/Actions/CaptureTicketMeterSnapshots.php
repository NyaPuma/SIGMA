<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\EquipmentMeterTypeEnum;
use App\Models\EquipmentMeterReading;
use App\Models\Ticket;
use App\Models\TicketMeterSnapshot;

/**
 * Captures the latest available meter observation for a corrective ticket.
 *
 * Read-only towards the meter subsystem: it never creates readings. When no
 * reading exists the ticket is still valid and stays an insufficient-data
 * observation for MTBF. Preventive tickets are never captured.
 */
final class CaptureTicketMeterSnapshots
{
    public function execute(Ticket $ticket): void
    {
        $equipmentId = $ticket->equipment_id;

        if ($equipmentId === null) {
            return;
        }

        if ($ticket->source === 'preventive') {
            return;
        }

        foreach (EquipmentMeterTypeEnum::cases() as $meterType) {
            $reading = EquipmentMeterReading::query()
                ->where('equipment_id', $equipmentId)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            if (! $reading instanceof EquipmentMeterReading) {
                continue;
            }

            // firstOrCreate keeps the snapshot immutable: a retried creation
            // can never overwrite the original observation.
            TicketMeterSnapshot::firstOrCreate(
                ['ticket_id' => $ticket->id, 'meter_type' => $meterType->value],
                [
                    'equipment_id' => $equipmentId,
                    'raw_value' => $reading->value,
                    'cumulative_value' => $reading->cumulative_value ?? $reading->value,
                    'meter_generation' => $reading->meter_generation,
                    'meter_reading_id' => $reading->id,
                    'meter_reading_recorded_at' => $reading->recorded_at,
                    'captured_at' => now(),
                ]
            );
        }
    }
}
