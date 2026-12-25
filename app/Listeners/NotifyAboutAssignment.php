<?php

namespace App\Listeners;

use App\Events\TicketAssigned;
use App\Notifications\TicketAssignedNotification;

/** Assignment: tell the customer, and the agent unless they just took it themselves. */
class NotifyAboutAssignment
{
    public function handle(TicketAssigned $event): void
    {
        $notification = new TicketAssignedNotification($event->ticket, $event->agent, $event->assignedBy);

        $event->ticket->customer()->first()?->notify($notification);

        if ($event->assignedBy?->id !== $event->agent->id) {
            $event->agent->notify(clone $notification);
        }
    }
}
