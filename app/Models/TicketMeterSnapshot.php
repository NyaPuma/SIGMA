<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentMeterTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable meter observation captured when a corrective ticket was created.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $equipment_id
 * @property string $meter_type
 * @property string $raw_value
 * @property string $cumulative_value
 * @property int $meter_generation
 * @property int|null $meter_reading_id
 * @property Carbon|null $meter_reading_recorded_at
 * @property Carbon $captured_at
 */
final class TicketMeterSnapshot extends Model
{
    protected $connection = 'maintenance';

    protected $fillable = [
        'ticket_id',
        'equipment_id',
        'meter_type',
        'raw_value',
        'cumulative_value',
        'meter_generation',
        'meter_reading_id',
        'meter_reading_recorded_at',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_value' => 'decimal:2',
            'cumulative_value' => 'decimal:2',
            'meter_generation' => 'integer',
            'meter_reading_recorded_at' => 'datetime',
            'captured_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function meterType(): ?EquipmentMeterTypeEnum
    {
        return EquipmentMeterTypeEnum::normalize($this->meter_type);
    }

    /**
     * How old the source reading was when the ticket captured it.
     */
    public function sourceAgeMinutes(): ?int
    {
        $minutes = $this->meter_reading_recorded_at?->diffInMinutes($this->captured_at);

        return $minutes !== null ? (int) round($minutes) : null;
    }
}
