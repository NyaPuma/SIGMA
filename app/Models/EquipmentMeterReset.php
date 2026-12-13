<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable record of a physical meter reset, replacement or rollover.
 *
 * @property int $id
 * @property int $equipment_id
 * @property string $meter_type
 * @property int $previous_generation
 * @property int $new_generation
 * @property int|null $previous_reading_id
 * @property string $previous_raw_value
 * @property string $previous_cumulative_value
 * @property string $new_baseline_value
 * @property string $new_offset
 * @property string $reason
 * @property int|null $recorded_by
 * @property Carbon $recorded_at
 * @property string|null $notes
 */
final class EquipmentMeterReset extends Model
{
    use Auditable;

    protected $connection = 'assets';

    protected $fillable = [
        'equipment_id',
        'meter_type',
        'previous_generation',
        'new_generation',
        'previous_reading_id',
        'previous_raw_value',
        'previous_cumulative_value',
        'new_baseline_value',
        'new_offset',
        'reason',
        'recorded_by',
        'recorded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'previous_generation' => 'integer',
            'new_generation' => 'integer',
            'previous_raw_value' => 'decimal:2',
            'previous_cumulative_value' => 'decimal:2',
            'new_baseline_value' => 'decimal:2',
            'new_offset' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function meterType(): ?EquipmentMeterTypeEnum
    {
        return EquipmentMeterTypeEnum::normalize($this->meter_type);
    }

    public function reasonType(): ?EquipmentMeterResetReasonEnum
    {
        return EquipmentMeterResetReasonEnum::tryFrom($this->reason);
    }
}
