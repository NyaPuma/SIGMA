<?php

declare(strict_types=1);

namespace App\Models\Operating;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One operating interval of a special operating date.
 */
final class OperatingCalendarExceptionInterval extends Model
{
    protected $connection = 'assets';

    protected $fillable = ['exception_id', 'start_time', 'end_time'];

    /** @return BelongsTo<OperatingCalendarException, $this> */
    public function exception(): BelongsTo
    {
        return $this->belongsTo(OperatingCalendarException::class, 'exception_id');
    }
}
