<?php

declare(strict_types=1);

namespace App\Models\Operating;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recurring weekly operating interval in local wall-clock time.
 *
 * @property int $weekday ISO-8601 (1 = Monday .. 7 = Sunday)
 * @property string $start_time
 * @property string $end_time
 */
final class OperatingCalendarShift extends Model
{
    protected $connection = 'assets';

    protected $fillable = ['revision_id', 'weekday', 'start_time', 'end_time'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /** @return BelongsTo<OperatingCalendarRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(OperatingCalendarRevision::class, 'revision_id');
    }
}
