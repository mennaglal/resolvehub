<?php

namespace App\Listeners;

use App\Events\TicketStatusChanged;
use App\Notifications\TicketStatusChangedNotification;

/** Status change: tell the customer, and the owning agent when somebody else changed it. */
class NotifyAboutStatusChange
{
    public function handle(TicketStatusChanged $event): void
    {
        $ticket = $event->ticket;

        $notification = new TicketStatusChangedNotification(
            $ticket, $event->from, $event->to, $event->wasAutomatic(),
        );

        $ticket->customer()->first()?->notify($notification);

        $agent = $ticket->assignedAgent()->first();

        if ($agent && $agent->id !== $event->changedBy?->id) {
            $agent->notify(clone $notification);
        }
    }
}
