<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** Assignment: tells the agent it is theirs now, and the customer who is on it. */
class TicketAssignedNotification extends TicketNotification
{
    public function __construct(Ticket $ticket, public User $agent, public ?User $assignedBy = null)
    {
        parent::__construct($ticket);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $audience = $this->isCustomer($notifiable) ? 'customer' : 'agent';
        $ticket = $this->ticket;

        $message = $this->baseMessage($notifiable, __("mail.assigned.{$audience}.subject", ['id' => $ticket->id]))
            ->line(__("mail.assigned.{$audience}.intro", [
                'agent' => $this->agent->name,
                'by' => $this->assignedBy?->name ?? __('mail.the_system'),
            ]));

        return $this->withButton($this->ticketSummary($message));
    }
}
