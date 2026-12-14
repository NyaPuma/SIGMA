<?php

declare(strict_types=1);

namespace App\Models\Operating;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Immutable snapshot of a calendar's pattern, effective from a local date.
 *
 * @property int $id
 * @property int $operating_calendar_id
 * @property int $revision
 * @property string $timezone
 * @property Carbon $effective_from
 */
final class OperatingCalendarRevision extends Model
{
    protected $connection = 'assets';

    protected $fillable = ['operating_calendar_id', 'revision', 'timezone', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'revision' => 'integer'];
    }

    /** @return BelongsTo<OperatingCalendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(OperatingCalendar::class, 'operating_calendar_id');
    }

    /** @return HasMany<OperatingCalendarShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(OperatingCalendarShift::class, 'revision_id')->orderBy('weekday')->orderBy('start_time');
    }

    /** @return HasMany<OperatingCalendarException, $this> */
    public function exceptions(): HasMany
    {
        return $this->hasMany(OperatingCalendarException::class, 'revision_id')->orderBy('date');
    }
}
