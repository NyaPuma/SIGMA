<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\NotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publishes persisted notifications to their owner's private channel.
 *
 * Notifications live on `platform` while the business rows they describe live
 * on other module connections. The broadcast is registered on the platform
 * connection's afterCommit so a rolled-back transaction never announces a
 * notification that does not exist. Laravel shares one transaction manager
 * across connections, so the callback rides the open business transaction and
 * runs immediately when there is none.
 */
final class NotificationBroadcaster
{
    public function broadcast(int $notificationId, int $userId): void
    {
        if ($userId <= 0 || $notificationId <= 0) {
            return;
        }

        // No broadcaster configured: do not queue a job nobody will send (and
        // which, on a sync queue, would reset the requester context mid-job).
        // env() maps the literal "null" to PHP null, so both forms are checked.
        $broadcaster = config('broadcasting.default');
        if ($broadcaster === null || $broadcaster === '' || $broadcaster === 'null') {
            return;
        }

        DB::connection('platform')->afterCommit(static function () use ($notificationId, $userId): void {
            try {
                NotificationCreated::dispatch($notificationId, $userId);
            } catch (Throwable $e) {
                // The notification row is already persisted: a socket or queue
                // failure must never surface as an error to the writer.
                Log::warning('Failed to broadcast notification', [
                    'notification_id' => $notificationId,
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
