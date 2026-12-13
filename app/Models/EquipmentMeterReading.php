<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentMeterTypeEnum;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One cumulative meter reading of an equipment item.
 *
 * Readings are append-only through the application: there is no update or
 * delete endpoint, and a meter reset is a future audited feature.
 *
 * @property int $id
 * @property int $equipment_id
 * @property string $meter_type
 * @property int $meter_generation
 * @property string $value
 * @property string|null $cumulative_value
 * @property Carbon $recorded_at
 * @property int|null $recorded_by
 * @property string|null $notes
 */
final class EquipmentMeterReading extends Model
{
    use Auditable;

    protected $connection = 'assets';

    protected $fillable = [
        'equipment_id',
        'meter_type',
        'meter_generation',
        'value',
        'cumulative_value',
        'recorded_at',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'meter_generation' => 'integer',
            'value' => 'decimal:2',
            'cumulative_value' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /** @param Builder<EquipmentMeterReading> $query
     *  @return Builder<EquipmentMeterReading> */
    public function scopeOfType(Builder $query, EquipmentMeterTypeEnum $meterType): Builder
    {
        return $query->where('meter_type', $meterType->value);
    }
}
