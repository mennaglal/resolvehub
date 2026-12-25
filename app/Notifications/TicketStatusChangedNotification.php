<?php

namespace App\Notifications;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class TicketStatusChangedNotification extends TicketNotification
{
    public function __construct(
        Ticket $ticket,
        public TicketStatus $from,
        public TicketStatus $to,
        public bool $automatic = false,
    ) {
        parent::__construct($ticket);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = $this->baseMessage($notifiable, __('mail.status.subject', [
            'id' => $this->ticket->id,
            'status' => $this->statusLabel($this->to->value),
        ]))->line(__('mail.status.intro', [
            'id' => $this->ticket->id,
            'from' => $this->statusLabel($this->from->value),
            'to' => $this->statusLabel($this->to->value),
        ]));

        if ($this->automatic && $this->to === TicketStatus::Closed) {
            $message->line(__('mail.status.auto_closed', ['days' => config('tickets.auto_close_after_days')]));
        }

        return $this->withButton($this->ticketSummary($message));
    }
}
