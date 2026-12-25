<?php

namespace App\Listeners;

use App\Events\CommentAdded;
use App\Notifications\NewReplyNotification;

/**
 * Who hears about a new comment:
 *  - an internal note: nobody (it is a private note between staff, and we never
 *    risk an internal remark reaching a customer's inbox);
 *  - a customer's reply: the agent who owns the ticket;
 *  - a staff reply: the customer, plus the owning agent when somebody else wrote it.
 */
class NotifyAboutNewComment
{
    public function handle(CommentAdded $event): void
    {
        $comment = $event->comment;

        if ($comment->is_internal) {
            return;
        }

        $ticket = $comment->ticket;
        $author = $comment->author()->first();
        $agent = $ticket->assignedAgent()->first();

        $recipients = collect();

        if ($author->id === $ticket->customer_id) {
            $recipients->push($agent);
        } else {
            $recipients->push($ticket->customer()->first());

            if ($agent && $agent->id !== $author->id) {
                $recipients->push($agent);
            }
        }

        foreach ($recipients->filter() as $recipient) {
            $recipient->notify(new NewReplyNotification($comment));
        }
    }
}
