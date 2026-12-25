<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base class of every ticket email.
 *
 * Each subclass is a QUEUED notification: calling notify() only writes a small job
 * to Redis, a worker sends the email later, and each recipient is a separate job.
 * That last part matters: if the mail server is down for one recipient, only that
 * one job is retried, nobody else receives a duplicate.
 */
abstract class TicketNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Total attempts (the first try + 3 retries) before the job lands in failed_jobs. */
    public int $tries = 4;

    /** Seconds one attempt may run. Must stay below `retry_after` in config/queue.php. */
    public int $timeout = 30;

    /** If the ticket was deleted while the job waited, drop the job instead of failing it. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Ticket $ticket)
    {
        $this->onQueue(config('tickets.notifications_queue'));

        // Never send before the database transaction that caused the email has
        // committed, otherwise the worker could look for a row that is not there yet.
        $this->afterCommit();
    }

    /**
     * Seconds to wait before retry 1, 2 and 3: a short pause, then longer ones, to
     * give a struggling mail server time to recover instead of hammering it.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Called by Laravel after the last attempt failed (the job is then in failed_jobs). */
    public function failed(Throwable $e): void
    {
        Log::error('Ticket email permanently failed.', [
            'notification' => static::class,
            'ticket_id' => $this->ticket->getKey(),
            'error' => $e->getMessage(),
        ]);
    }

    /** True when the recipient is the customer who owns the ticket (not staff). */
    protected function isCustomer(User $notifiable): bool
    {
        return $notifiable->id === $this->ticket->customer_id;
    }

    /**
     * The skeleton every email shares: translated subject, greeting, ticket summary,
     * "View ticket" button and signature. Called while Laravel has already switched
     * to the recipient's language (see User::preferredLocale()).
     */
    protected function baseMessage(User $notifiable, string $subject): MailMessage
    {
        // loadMissing is an explicit eager load. It also protects against the lazy
        // loading guard when the ticket was just restored from the queue.
        $this->ticket->loadMissing('category.translations', 'customer', 'assignedAgent');

        return (new MailMessage)
            ->subject($subject)
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->salutation(__('mail.salutation'));
    }

    /** The two lines that identify the ticket, shown under the intro. */
    protected function ticketSummary(MailMessage $message): MailMessage
    {
        return $message
            ->line(__('mail.ticket_line', ['id' => $this->ticket->id, 'subject' => $this->ticket->subject]))
            ->line(__('mail.status_line', [
                'status' => $this->statusLabel($this->ticket->status->value),
                'priority' => $this->priorityLabel($this->ticket->priority->value),
            ]));
    }

    protected function withButton(MailMessage $message): MailMessage
    {
        return $message->action(
            __('mail.view_ticket'),
            rtrim(config('tickets.frontend_url'), '/').'/tickets/'.$this->ticket->id,
        );
    }

    protected function statusLabel(string $status): string
    {
        return __("mail.statuses.{$status}");
    }

    protected function priorityLabel(string $priority): string
    {
        return __("mail.priorities.{$priority}");
    }
}
