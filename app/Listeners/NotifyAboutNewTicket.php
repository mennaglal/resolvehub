<?php

namespace App\Listeners;

use App\Events\TicketCreated;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use Illuminate\Support\Facades\Notification;

/** New ticket: confirm to the customer, alert every agent and admin. */
class NotifyAboutNewTicket
{
    public function handle(TicketCreated $event): void
    {
        $ticket = $event->ticket;

        $recipients = User::staff()->get()
            ->push($ticket->customer()->first());

        // One queued notification per recipient (see TicketNotification).
        Notification::send($recipients->filter()->unique('id'), new TicketCreatedNotification($ticket));
    }
}
