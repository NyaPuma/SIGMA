<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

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

    /**
     * Broadcasts only after the given connection's surrounding transaction commits.
     *
     * Laravel shares one transaction manager across connections, so the callback
     * rides whichever business transaction is open and runs immediately when
     * there is none. A broadcast failure is logged, never surfaced to the writer.
     *
     * @param  callable(): void  $dispatch
     * @param  array<string, mixed>  $context
     */
    public static function broadcast(string $connection, callable $dispatch, array $context = []): void
    {
        if (! self::enabled()) {
            return;
        }

        DB::connection($connection)->afterCommit(static function () use ($dispatch, $context): void {
            try {
                $dispatch();
            } catch (Throwable $e) {
                Log::warning('Failed to broadcast realtime event', $context + [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
