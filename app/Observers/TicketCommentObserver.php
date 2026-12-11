<?php

declare(strict_types=1);

namespace App\Observers;

use App\Events\TicketActivityBroadcast;
use App\Models\TicketComment;
use App\Support\Realtime;

/**
 * Announces a new comment on the ticket's private channel (after commit).
 */
final readonly class TicketCommentObserver
{
    public function created(TicketComment $comment): void
    {
        $ticketId = $comment->ticket_id;
        $commentId = $comment->id;

        Realtime::broadcast(
            'maintenance',
            static function () use ($ticketId, $commentId): void {
                TicketActivityBroadcast::dispatch(
                    $ticketId,
                    TicketActivityBroadcast::ACTIVITY_COMMENT,
                    commentId: $commentId,
                );
            },
            ['ticket_id' => $ticketId, 'comment_id' => $commentId],
        );
    }
}
