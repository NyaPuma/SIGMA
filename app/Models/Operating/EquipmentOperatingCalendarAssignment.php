<?php

declare(strict_types=1);

namespace App\Models\Operating;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Effective-dated assignment of a calendar to one equipment item.
 *
 * @property int $equipment_id
 * @property int $operating_calendar_id
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 */
final class EquipmentOperatingCalendarAssignment extends Model
{
    protected $connection = 'assets';

    protected $fillable = ['equipment_id', 'operating_calendar_id', 'effective_from', 'effective_to', 'assigned_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date'];
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /** @return BelongsTo<OperatingCalendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(OperatingCalendar::class, 'operating_calendar_id');
    }
}
