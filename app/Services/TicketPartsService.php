<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\DashboardUpdated;
use App\Events\TicketActivityBroadcast;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Realtime;

/**
 * Ticket-facing parts workflow: reads the consumption summary and announces
 * successful stock operations. Stock mechanics stay in StockMovementService.
 */
final class TicketPartsService
{
    public function __construct(
        private readonly StockMovementService $stock,
    ) {}

    /**
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function summary(Ticket $ticket): array
    {
        return $this->stock->summaryForTicket((int) $ticket->id);
    }

    /**
     * @param  array<int, array{part_id: mixed, quantity: mixed}>  $items
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function consume(Ticket $ticket, array $items, User $user, string $idempotencyKey): array
    {
        return $this->stock->consumeForTicket(
            (int) $ticket->id,
            $ticket->equipment_id !== null ? (int) $ticket->equipment_id : null,
            $items,
            $user,
            $idempotencyKey,
            fn () => $this->announce((int) $ticket->id),
        );
    }

    /**
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function returnPart(Ticket $ticket, int $partId, int $quantity, User $user, string $idempotencyKey): array
    {
        return $this->stock->returnForTicket(
            (int) $ticket->id,
            $ticket->equipment_id !== null ? (int) $ticket->equipment_id : null,
            $partId,
            $quantity,
            $user,
            $idempotencyKey,
            fn () => $this->announce((int) $ticket->id),
        );
    }

    /**
     * Realtime hints after the inventory transaction committed: only ids and
     * fixed activity names travel, never part names, prices or quantities.
     */
    private function announce(int $ticketId): void
    {
        Realtime::broadcast(
            'inventory',
            static function () use ($ticketId): void {
                TicketActivityBroadcast::dispatch($ticketId, TicketActivityBroadcast::ACTIVITY_PARTS);
            },
            ['ticket_id' => $ticketId, 'activity' => TicketActivityBroadcast::ACTIVITY_PARTS],
        );

        Realtime::broadcast(
            'inventory',
            static function (): void {
                DashboardUpdated::dispatch(DashboardUpdated::REASON_STOCK);
            },
            ['reason' => DashboardUpdated::REASON_STOCK],
        );
    }
}
