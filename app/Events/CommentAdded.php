<?php

namespace App\Events;

use App\Models\TicketComment;
use Illuminate\Foundation\Events\Dispatchable;

/** A comment (public reply or internal note) was posted on a ticket. */
class CommentAdded
{
    use Dispatchable;

    public function __construct(public readonly TicketComment $comment) {}
}
