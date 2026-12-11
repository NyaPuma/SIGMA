<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Notification;
use App\Services\NotificationBroadcaster;

/**
 * Covers every notification persisted through Eloquent (single creates and
 * saves). Bulk `insert()` calls do not fire model events - those paths call
 * NotificationBroadcaster explicitly.
 */
final readonly class NotificationObserver
{
    public function __construct(private NotificationBroadcaster $broadcaster) {}

    public function created(Notification $notification): void
    {
        $this->broadcaster->broadcast(
            $notification->id,
            $notification->user_id,
        );
    }
}
