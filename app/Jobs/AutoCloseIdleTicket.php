<?php

namespace App\Jobs;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Closes ONE idle resolved ticket.
 *
 * The scheduled command only decides which tickets look idle and dispatches one of
 * these per ticket. The job then re-checks, because by the time a worker picks it
 * up (seconds or minutes later) the customer may have replied. Closing a ticket
 * that just received a reply would be the bug this check prevents.
 */
class AutoCloseIdleTicket implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Ticket $ticket) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Only one job per ticket may wait in the queue, even if the command runs twice. */
    public function uniqueId(): string
    {
        return (string) $this->ticket->getKey();
    }

    public function handle(): void
    {
        // Fresh copy from the database: the one serialized with the job may be stale.
        $ticket = $this->ticket->fresh();

        if ($ticket === null || ! $this->stillIdle($ticket)) {
            return;
        }

        // No user: the status-change email tells the customer it was automatic.
        $ticket->transitionTo(TicketStatus::Closed);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Could not auto-close an idle ticket.', [
            'ticket_id' => $this->ticket->getKey(),
            'error' => $e->getMessage(),
        ]);
    }

    private function stillIdle(Ticket $ticket): bool
    {
        return $ticket->status === TicketStatus::Resolved
            && $ticket->updated_at->lte(now()->subDays(config('tickets.auto_close_after_days')));
    }
}
