<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        // Every authenticated role may list tickets;
        // the controller scopes the query per role.
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return $ticket->customer_id === $user->id;
        }

        if ($user->isSupportAgent()) {
            // An agent may read tickets assigned to them, and unassigned ones
            // (they need to read a ticket before deciding to claim it).
            return $ticket->assigned_to === null
                || $ticket->assigned_to === $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isCustomer() || $user->isAdmin();
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return $ticket->customer_id === $user->id
                && $ticket->status === TicketStatus::Open;
        }

        return false;
    }

    /**
     * Write to a ticket's thread: post a comment or upload an attachment.
     *
     * Reading is wider (see view()): an agent may read an unassigned ticket, but
     * must claim it before writing. A closed ticket is final, so it takes nothing new.
     */
    public function comment(User $user, Ticket $ticket): bool
    {
        if ($ticket->status === TicketStatus::Closed) {
            return false;
        }

        return match (true) {
            $user->isAdmin() => true,
            $user->isCustomer() => $ticket->customer_id === $user->id,
            $user->isSupportAgent() => $ticket->assigned_to === $user->id,
            default => false,
        };
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin();
    }

    public function changeStatus(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin()
            || (
                $user->isSupportAgent()
                && $ticket->assigned_to === $user->id
            );
    }

    /** The queue of unassigned tickets is for the support team. */
    public function viewQueue(User $user): bool
    {
        return $user->isSupportAgent() || $user->isAdmin();
    }

    /** An agent may take a ticket nobody has taken yet. */
    public function claim(User $user, Ticket $ticket): bool
    {
        return $user->isSupportAgent()
            && $ticket->assigned_to === null
            && $ticket->status !== TicketStatus::Closed;
    }

    /** Only admins assign (or reassign) tickets to agents. */
    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin();
    }
}
