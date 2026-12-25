<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** New ticket: a confirmation for the customer, a heads-up for the staff. */
class TicketCreatedNotification extends TicketNotification
{
    public function toMail(User $notifiable): MailMessage
    {
        $audience = $this->isCustomer($notifiable) ? 'customer' : 'staff';
        $ticket = $this->ticket;

        $message = $this->baseMessage($notifiable, __("mail.created.{$audience}.subject", [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
        ]))->line(__("mail.created.{$audience}.intro", [
            'customer' => $ticket->customer->name,
            'category' => $ticket->category->nameFor() ?? '-',
            'priority' => $this->priorityLabel($ticket->priority->value),
        ]));

        return $this->withButton($this->ticketSummary($message));
    }
}
