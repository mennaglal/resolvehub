<?php

namespace App\Exceptions;

use App\Enums\TicketStatus;
use DomainException;

class InvalidTicketTransition extends DomainException
{
    public function __construct(public readonly TicketStatus $from, public readonly TicketStatus $to)
    {
        parent::__construct("A ticket cannot move from [{$from->value}] to [{$to->value}].");
    }
}
