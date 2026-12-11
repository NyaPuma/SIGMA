<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketStatusBroadcast;
use App\Events\TicketStatusChanged;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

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

        DB::connection('maintenance')->afterCommit(static function () use ($ticketId, $status, $updatedAt): void {
            try {
                TicketStatusBroadcast::dispatch($ticketId, $status, $updatedAt);
            } catch (Throwable $e) {
                // The transition is already persisted: a socket or queue failure
                // must never surface as an error to the writer.
                Log::warning('Failed to broadcast ticket status', [
                    'ticket_id' => $ticketId,
                    'status' => $status,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
