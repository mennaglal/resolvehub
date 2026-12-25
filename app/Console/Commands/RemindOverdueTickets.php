<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketReminderNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('tickets:remind-overdue')]
#[Description('Email a reminder about open tickets that had no activity for too long')]
class RemindOverdueTickets extends Command
{
    public function handle(): int
    {
        $overdueSince = now()->subHours(config('tickets.overdue_after_hours'));
        $remindedBefore = now()->subHours(config('tickets.remind_every_hours'));

        $staff = null;
        $reminded = 0;

        Ticket::query()
            ->active()
            ->where('updated_at', '<=', $overdueSince)
            // Not reminded yet, or last reminded long enough ago.
            ->where(fn ($query) => $query
                ->whereNull('last_reminded_at')
                ->orWhere('last_reminded_at', '<=', $remindedBefore))
            ->with('assignedAgent')
            ->each(function (Ticket $ticket) use (&$staff, &$reminded) {
                // Assigned: remind the owner. Unassigned: remind everyone who could take it.
                $recipients = $ticket->assignedAgent
                    ? collect([$ticket->assignedAgent])
                    : ($staff ??= User::staff()->get());

                Notification::send($recipients, new TicketReminderNotification($ticket));

                // A reminder is not "activity": saving without timestamps keeps updated_at
                // untouched. Otherwise the reminder itself would make the ticket look
                // active again and reset the idle clock that triggered it.
                Ticket::withoutTimestamps(
                    fn () => $ticket->forceFill(['last_reminded_at' => now()])->saveQuietly()
                );

                $reminded++;
            });

        $this->info("Sent reminders for {$reminded} overdue ticket(s).");

        return self::SUCCESS;
    }
}
