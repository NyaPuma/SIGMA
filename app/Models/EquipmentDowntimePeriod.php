<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One continuous period during which an equipment item was unavailable.
 *
 * Ticket lifecycle timestamps stay independent: `started_at`/`restored_at`
 * are the actual physical occurrence times, and `created_at`/`updated_at` are
 * when the record was registered.
 *
 * @property int $id
 * @property int $equipment_id
 * @property int $ticket_id
 * @property Carbon $started_at
 * @property Carbon|null $restored_at
 * @property int|null $started_by
 * @property int|null $restored_by
 * @property string|null $start_notes
 * @property string|null $restore_notes
 * @property int|null $active_equipment_id
 */
final class EquipmentDowntimePeriod extends Model
{
    use Auditable;

    protected $connection = 'maintenance';

    protected $fillable = [
        'equipment_id',
        'ticket_id',
        'started_at',
        'restored_at',
        'started_by',
        'restored_by',
        'start_notes',
        'restore_notes',
        'active_equipment_id',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'restored_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return HasMany<EquipmentDowntimeEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(EquipmentDowntimeEvent::class, 'downtime_period_id')->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->restored_at === null;
    }

    /**
     * Elapsed downtime in minutes; null for an active period.
     */
    public function durationMinutes(): ?int
    {
        return $this->restored_at !== null
            ? (int) round($this->started_at->diffInMinutes($this->restored_at))
            : null;
    }
}
