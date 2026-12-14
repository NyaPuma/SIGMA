<?php

declare(strict_types=1);

namespace App\Models\Operating;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Dated override of the weekly pattern: a closure or special operating hours.
 *
 * @property Carbon $date
 * @property bool $is_closed
 */
final class OperatingCalendarException extends Model
{
    protected $connection = 'assets';

    protected $fillable = ['revision_id', 'date', 'is_closed', 'notes'];

    protected function casts(): array
    {
        return ['date' => 'date', 'is_closed' => 'boolean'];
    }

    /** @return BelongsTo<OperatingCalendarRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(OperatingCalendarRevision::class, 'revision_id');
    }

    /** @return HasMany<OperatingCalendarExceptionInterval, $this> */
    public function intervals(): HasMany
    {
        return $this->hasMany(OperatingCalendarExceptionInterval::class, 'exception_id')->orderBy('start_time');
    }
}
