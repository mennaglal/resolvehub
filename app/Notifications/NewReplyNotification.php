<?php

namespace App\Notifications;

use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/** A new public reply, sent to the other side of the conversation. */
class NewReplyNotification extends TicketNotification
{
    public function __construct(public TicketComment $comment)
    {
        parent::__construct($comment->ticket);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $audience = $this->isCustomer($notifiable) ? 'customer' : 'staff';

        $this->comment->loadMissing('author');

        $message = $this->baseMessage($notifiable, __("mail.reply.{$audience}.subject", ['id' => $this->ticket->id]))
            ->line(__("mail.reply.{$audience}.intro", ['author' => $this->comment->author->name]))
            ->line('> '.Str::limit(str_replace(["\r", "\n"], ' ', $this->comment->body), 300));

        return $this->withButton($this->ticketSummary($message));
    }
}
