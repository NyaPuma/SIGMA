# Real-time notifications with Laravel Reverb - implementation plan

Status: milestones 1-4 implemented (personal notification badge/list + fallback +
Docker; live ticket status; live ticket activity; staff dashboard refresh). Presence
and chat remain planned and need a product decision. See "Implementation status" below.
Scope owner: next development phase after the post-merge stabilization.
Product source: `docs/product-backlog.md` (reacting browser notifications with Echo/WebSockets).

## Implementation status (2026-12-11)

Implemented in the first vertical slice:

- **Dependencies:** `laravel/reverb` (PHP), `laravel-echo` and `pusher-js` (browser).
- **Configuration:** `config/broadcasting.php`, `config/reverb.php`, `config/realtime.php`
  (browser-facing host/port/scheme, never the secret), `routes/channels.php`, and the
  `/broadcasting/auth` route registered with `web` + the project's `CustomAuthMiddleware`.
- **Authentication:** the broadcasting endpoint uses the same middleware as the rest of
  the app. `CustomAuthMiddleware` now also sets the request user resolver, because
  `$request->user()` is null on routes without the framework `auth` middleware.
- **Channel:** `App.Models.User.{id}` (private), authorizing only the matching user.
- **Event:** `App\Events\NotificationCreated` (`ShouldBroadcast`, private channel,
  payload allowlist = `notification_id` only).
- **Writers covered:** every Eloquent notification write via `NotificationObserver`, and
  the bulk `insert()` path in `NotificationCreatorService` (export jobs, admin bulk
  notifications and low-stock alerts all flow through one of these).
- **Transaction safety:** broadcasts are registered with
  `DB::connection('platform')->afterCommit(...)`; a rollback never broadcasts.
- **API:** `GET /notifications` now returns the authoritative `unread_count` next to the
  unchanged paginated list.
- **Frontend:** `resources/js/realtime/echo.js` (single initialization), badge and modal
  refresh in `resources/js/components/notifications-modal.js`, 60 s HTTP fallback while
  the socket is unavailable, and no behaviour change when Reverb is not configured.
- **Docker:** a dedicated `reverb` service built from the application image, separate
  from Octane; `setup.sh`/`setup.bat` generate or preserve the Reverb credentials.

Implemented in the second slice (ticket status):

- **Event:** `App\Events\TicketStatusBroadcast` (`ShouldBroadcast`, queued) with the
  allowlist `ticket_id`, `status`, `updated_at` (broadcast as `ticket.status`).
- **Trigger:** `App\Listeners\BroadcastTicketStatus` listens to `TicketStatusChanged`
  (dispatched by `TicketObserver` for every `status_id` change), so every transition
  path is covered once.
- **Channel:** `tickets.{ticketId}` (private) authorized by `TicketPolicy::view`.
- **Transaction safety:** registered on the `maintenance` connection's `afterCommit`.
- **Frontend:** `resources/js/realtime/ticket-channel.js` subscribes on the ticket
  detail page, re-fetches `GET /tickets/{id}` on a status event, and polls it every
  60 s only while a configured socket is unusable.

Implemented in the third slice (ticket activity):

- **Event:** `App\Events\TicketActivityBroadcast` (`ShouldBroadcast`, queued), broadcast
  as `ticket.activity`, allowlist `ticket_id`, `activity` (`comment`|`assignment`) plus
  `comment_id` or `assigned_to` when present.
- **Triggers:** `TicketCommentObserver::created` and `TicketObserver::updated` on an
  `assigned_to` change, both through `App\Support\Realtime::broadcast()` (afterCommit on
  the `maintenance` connection, failures only logged).
- **Frontend:** the ticket page re-fetches the ticket and its comments on an activity
  event; payload shape is validated and nothing from the socket is rendered.

Implemented in the fourth slice (dashboard refresh):

- **Event:** `App\Events\DashboardUpdated` (`ShouldBroadcast`, queued), broadcast as
  `dashboard.updated`, payload allowlist: `reason` (`ticket`|`stock`) only.
- **Trigger:** `TicketObserver` on ticket create/update/delete/restore through
  `App\Support\Realtime::broadcast()` (afterCommit, failures only logged).
- **Channel:** `dashboard.staff` (private), authorized for administrators and
  technicians - the roles that see the dashboard metrics.
- **Frontend:** `resources/js/realtime/dashboard-channel.js` subscribes on the dashboard
  and re-runs its existing loaders (debounced), with 60 s polling while a configured
  socket is unusable.

Planned, not implemented: presence/chat (needs a product decision; chat was explicitly
out of scope for Phase 14) and production reverse-proxy documentation beyond the notes
above.

## Goal

Push live updates to the browser (notification badge, ticket status, dashboard
refresh) over authenticated private WebSocket channels, while the database stays the
source of truth and the UI keeps working when the socket is unavailable.

## Current state (verified)

- `app/Events` has three plain events (`TicketCreated`, `TicketStatusChanged`,
  `TicketStatusUpdated`); none implements `ShouldBroadcast`.
- No `config/broadcasting.php`, no `routes/channels.php`, no Echo/Reverb packages
  (`composer.json`/`package.json`).
- Panel notifications are rows written by `NotificationCreatorService` (after commit)
  and rendered by `resources/js/components/notifications-modal.js` by polling/reload.
- Queue workers already process jobs; email notifications are separate.
- Laravel 13 compatibility verified on Packagist: `laravel/reverb` v1.15 requires
  `illuminate/* ^12.0|^13.0`, `php ^8.2`.

## Dependencies to add (when the milestone starts)

- PHP: `laravel/reverb` (`composer require laravel/reverb`).
- JS: `laravel-echo`, `pusher-js` (`npm install --save-dev laravel-echo pusher-js`).
- No other infrastructure: Reverb replaces an external Pusher service.

## Architecture

```
Browser (Echo, private channels)
   │  WSS
Reverb server (php artisan reverb:start)
   ▲
   │ broadcast events (queue worker)
Laravel app ── business write ──> module DB (source of truth)
                  │ after commit
                  └─> Broadcast event ─> queue ─> Reverb ─> browser
```

- **Write path:** the business transaction commits first. The broadcast event is
  dispatched with `->afterCommit()` so a rollback never pushes an update.
- **Read path:** on receipt, the browser updates the badge or refreshes the relevant
  panel with the existing HTTP endpoint; the socket is a hint, never the data source.
- **Persistence:** notifications remain in the `notifications` table on `platform`;
  email notifications and queue processing are untouched.

## Channels and authorization (`routes/channels.php`)

| Channel | Who may join | Purpose |
|---|---|---|
| `private-App.Models.User.{id}` | the authenticated user whose id matches (web session or API token user) | badge count and personal notifications |
| `private-tickets.{ticketId}` | the ticket reporter, the assigned technician, or admin/technician per `TicketPolicy::view` | live status of one ticket |
| `private-dashboard.{userId}` | that user only | dashboard refresh trigger |

Every channel callback returns `true`/`false` (or an ability check via
`$user->can('view', $ticket)`), never a bare id. Channel authorization uses
`Broadcast::channel()` and the same Policies as HTTP. Guests get no private channels.

## Events to broadcast

- `TicketStatusChanged` / `TicketStatusUpdated` (existing): mark
  `ShouldBroadcast` **or** add a thin `TicketStatusBroadcast` event whose
  `broadcastWith()` returns only:
  `['ticket_id' => int, 'status' => 'closed', 'updated_at' => ISO8601]`.
  Choose the thin event: existing events carry models and are used by listeners that
  should not know about broadcasting.
- `NotificationCreated` (new): fired when `NotificationCreatorService` writes a row.
  `broadcastWith()` returns `['unread_count' => int, 'type' => 'ticket_created']` -
  never the notification message, title, user name or ticket subject.
- `DashboardUpdated` (new, optional): `['reason' => 'ticket_changed']`.

Rules:
- Never broadcast ticket titles, descriptions, comments, reporter names, emails,
  budgets or any user-identifying data. Ids and enum values only.
- `broadcastOn()` returns `new PrivateChannel(...)` - never `Channel(...)` for data.
- Broadcast events are queued (`ShouldBroadcast`), so a slow socket never blocks the
  request; the queue connection is the existing one.

## Frontend

- New `resources/js/realtime/echo.js`: creates Echo only when
  `window.SGM_REVERB` is present; subscribes after the authenticated layout renders.
- Badge: `notifications-modal.js` subscribes to the user channel and updates the
  unread counter from `unread_count` (no HTML injection of server payloads).
- Ticket detail: `ticket-detail` page subscribes to `tickets.{id}` and re-fetches the
  ticket on a status event.
- Analytics/dashboard: subscribe to the dashboard channel and re-fetch on trigger.
- **Fallback:** if Echo fails to connect (no WSS, timeout, 5xx auth), keep a 60 s
  polling interval of the existing endpoints and reconnect with exponential backoff
  (Pusher's built-in retry). The feature must be purely additive: every page works
  with WebSockets disabled.

## Configuration and deployment

- `.env`: `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`,
  `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`,
  `REVERB_SERVER_HOST/PORT`.
- `compose.yaml`: add a `reverb` service running
  `php artisan reverb:start --host=0.0.0.0 --port=8080`, exposed only to the app and
  the reverse proxy; app containers get `REVERB_HOST=reverb`.
- Production behind TLS: terminate TLS at the reverse proxy and proxy `/app` and
  `/apps` to Reverb; set `REVERB_SCHEME=https` and the public host.
- Octane/FrankenPHP: Reverb runs as its own process/container, not inside Octane.
- Credentials come from the deployment secret store; never commit the app secret.

## Testing plan

- PHP: channel authorization allowed/denied (user, technician, admin, other user,
  guest); event payload contains only the allowlisted keys; event is not dispatched
  when the transaction rolls back (afterCommit); `Broadcast::fake()` assertions for
  channel names.
- Feature: notification creation still writes the DB row and queues email.
- JS: a small unit test for the badge reducer; manual browser check with Reverb
  running and with it stopped (fallback).
- No test may require a live WebSocket server in CI; use fakes, and one optional
  docker-based smoke check.

## Milestones

1. Install and configure Reverb locally; `routes/channels.php` with authorization tests.
2. Broadcast `NotificationCreated` with the unread count; badge updates in the panel.
3. Broadcast thin ticket status events; ticket detail refresh.
4. Dashboard refresh trigger.
5. Reconnection/fallback and offline behaviour.
6. Docker/production wiring, docs and a smoke test.

## Out of scope

- Chat or collaborative editing.
- Broadcasting any ticket/user content.
- Making the UI depend on a live socket.
