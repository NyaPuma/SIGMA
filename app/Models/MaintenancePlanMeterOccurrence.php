<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentMeterTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One generated usage-based maintenance occurrence (a reached meter threshold).
 *
 * Append-only: the due threshold of an occurrence is never rewritten.
 *
 * @property int $id
 * @property int $maintenance_plan_id
 * @property string $meter_type
 * @property string $due_value
 * @property string $triggered_value
 * @property string|null $triggered_cumulative_value
 * @property int|null $meter_generation
 * @property int|null $triggering_reading_id
 * @property int|null $ticket_id
 * @property Carbon $generated_at
 */
final class MaintenancePlanMeterOccurrence extends Model
{
    protected $connection = 'maintenance';

    protected $fillable = [
        'maintenance_plan_id',
        'meter_type',
        'due_value',
        'triggered_value',
        'triggered_cumulative_value',
        'meter_generation',
        'triggering_reading_id',
        'ticket_id',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'due_value' => 'decimal:2',
            'triggered_value' => 'decimal:2',
            'triggered_cumulative_value' => 'decimal:2',
            'meter_generation' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MaintenancePlan, $this> */
    public function maintenancePlan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class);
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
}
