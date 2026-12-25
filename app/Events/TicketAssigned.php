<?php

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A ticket now belongs to an agent: they claimed it, or an admin assigned it. */
class TicketAssigned
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly User $agent,
        public readonly ?User $assignedBy = null,
    ) {}
}
