<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\NotificationCreated;
use App\Support\Realtime;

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
        if (! Realtime::enabled()) {
            return;
        }

        Realtime::broadcast(
            'platform',
            static function () use ($notificationId, $userId): void {
                NotificationCreated::dispatch($notificationId, $userId);
            },
            ['notification_id' => $notificationId, 'user_id' => $userId],
        );
    }
}
