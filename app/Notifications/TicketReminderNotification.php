<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** Scheduled reminder: this ticket has had no activity for too long. */
class TicketReminderNotification extends TicketNotification
{
    public function toMail(User $notifiable): MailMessage
    {
        // Nobody owns it yet: it is a queue reminder for all staff. Otherwise it is
        // a personal reminder for the agent who owns it.
        $audience = $this->ticket->assigned_to === null ? 'queue' : 'agent';

        $message = $this->baseMessage($notifiable, __("mail.reminder.{$audience}.subject", ['id' => $this->ticket->id]))
            ->line(__("mail.reminder.{$audience}.intro", ['hours' => config('tickets.overdue_after_hours')]));

        return $this->withButton($this->ticketSummary($message));
    }
}
