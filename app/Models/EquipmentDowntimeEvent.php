<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only downtime transition (started/restored).
 *
 * @property int $id
 * @property int $downtime_period_id
 * @property string $event_type
 * @property Carbon $occurred_at
 * @property Carbon $recorded_at
 * @property int|null $actor_id
 * @property string|null $notes
 */
final class EquipmentDowntimeEvent extends Model
{
    public const TYPE_STARTED = 'started';

    public const TYPE_RESTORED = 'restored';

    protected $connection = 'maintenance';

    protected $fillable = [
        'downtime_period_id',
        'event_type',
        'occurred_at',
        'recorded_at',
        'actor_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EquipmentDowntimePeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(EquipmentDowntimePeriod::class, 'downtime_period_id');
    }
}
