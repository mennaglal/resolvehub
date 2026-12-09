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
            return $ticket->assigned_to === $user->id;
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
}
