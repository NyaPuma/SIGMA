<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Small realtime helpers shared by the broadcasters.
 */
final class Realtime
{
    /**
     * Whether a broadcast driver is configured.
     *
     * `env()` maps the literal "null" to PHP null, so both forms are checked.
     */
    public static function enabled(): bool
    {
        $broadcaster = config('broadcasting.default');

        return ! ($broadcaster === null || $broadcaster === '' || $broadcaster === 'null');
    }
}
