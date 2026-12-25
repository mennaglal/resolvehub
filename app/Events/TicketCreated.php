<?php

namespace App\Events;

use App\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/** A customer opened a new ticket. */
class TicketCreated
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket) {}
}
