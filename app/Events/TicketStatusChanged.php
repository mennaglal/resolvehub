<?php

namespace App\Events;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** The status changed. `$changedBy` is null when the system did it (auto-close). */
class TicketStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly TicketStatus $from,
        public readonly TicketStatus $to,
        public readonly ?User $changedBy = null,
    ) {}

    public function wasAutomatic(): bool
    {
        return $this->changedBy === null;
    }
}
