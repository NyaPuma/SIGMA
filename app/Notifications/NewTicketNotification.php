<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class NewTicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Ticket $ticket,
    ) {}

    /**
     * Defines the notification channels (mail).
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // "mail" only: the framework `database` channel writes a UUID `id` and does not
        // fill `user_id`/`title`, and this project's `notifications` table belongs to the
        // internal panel (auto-increment + required columns) — the INSERT always failed.
        // The panel is written by hand by `NotificationCreatorService` for the events the
        // application shows (closure, priority override, budget, low stock); this was never
        // one of them, so nothing changes for panel viewers.
        return ['mail'];
    }

    /**
     * Mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $ticketUrl = url("/ui/tickets/{$this->ticket->id}");

        return (new MailMessage)
            ->subject(__('notifications.subject_new_ticket', ['id' => $this->ticket->id]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable instanceof User ? $notifiable->name : '']))
            ->line(__('notifications.new_ticket_line', ['title' => $this->ticket->title]))
            ->line(__('notifications.priority_line', ['priority' => ucfirst((string) $this->ticket->priority)]))
            ->action(__('notifications.action_view_ticket'), $ticketUrl)
            ->line(__('notifications.follow_up_line'))
            ->salutation(__('notifications.salutation'));
    }
}
