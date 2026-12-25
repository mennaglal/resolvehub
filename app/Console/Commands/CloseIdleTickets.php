<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Jobs\AutoCloseIdleTicket;
use App\Models\Ticket;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tickets:close-idle')]
#[Description('Queue the automatic closing of resolved tickets that nobody touched for a while')]
class CloseIdleTickets extends Command
{
    public function handle(): int
    {
        $days = config('tickets.auto_close_after_days');
        $queued = 0;

        Ticket::query()
            ->where('status', TicketStatus::Resolved->value)
            ->where('updated_at', '<=', now()->subDays($days))
            ->each(function (Ticket $ticket) use (&$queued) {
                AutoCloseIdleTicket::dispatch($ticket);
                $queued++;
            });

        $this->info("Queued {$queued} idle ticket(s) for closing (resolved, no activity for {$days} days).");

        return self::SUCCESS;
    }
}
