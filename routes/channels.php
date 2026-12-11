<?php

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast channels
|--------------------------------------------------------------------------
|
| Personal notifications use one private channel per user. The project
| authenticates through CustomAuthMiddleware (the `api` guard), so the
| channel explicitly resolves that guard instead of the default one.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/*
 * One ticket's live status. Authorization reuses the HTTP policy, so only the
 * reporter, the assigned technician and the roles allowed by TicketPolicy can
 * subscribe.
 */
Broadcast::channel('tickets.{ticketId}', function (User $user, string $ticketId): bool {
    $ticket = Ticket::query()->find((int) $ticketId);

    return $ticket !== null && $user->can('view', $ticket);
});
