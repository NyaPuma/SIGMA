<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketStatusBroadcast;
use App\Events\TicketStatusChanged;
use App\Support\Realtime;

/**
 * Announces a committed ticket status transition on the ticket's private channel.
 *
 * TicketStatusChanged is dispatched by TicketObserver for every status_id change,
 * so this single listener covers every transition path. The broadcast rides the
 * maintenance connection's afterCommit: a rolled-back transition never announces.
 */
final class BroadcastTicketStatus
{
    public function handle(TicketStatusChanged $event): void
    {
        $rawId = $event->ticket->getKey();
        $ticketId = is_numeric($rawId) ? (int) $rawId : 0;

        if ($ticketId <= 0) {
            return;
        }

        $status = $event->newStatus->value;
        $updatedAt = $event->changedAt->toIso8601String();

        if (! Realtime::enabled()) {
            return;
        }

        Realtime::broadcast(
            'maintenance',
            static function () use ($ticketId, $status, $updatedAt): void {
                TicketStatusBroadcast::dispatch($ticketId, $status, $updatedAt);
            },
            ['ticket_id' => $ticketId, 'status' => $status],
        );
    }
}
