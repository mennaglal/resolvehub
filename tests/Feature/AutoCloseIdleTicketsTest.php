<?php

use App\Enums\TicketStatus;
use App\Jobs\AutoCloseIdleTicket;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/** A ticket whose last activity was $days days ago. */
function ticketIdleFor(int $days, string $status = 'resolved', array $attributes = []): Ticket
{
    $ticket = Ticket::factory()->create(['status' => $status, ...$attributes]);
    $ticket->forceFill(['updated_at' => now()->subDays($days)])->saveQuietly(['touch' => false]);

    return $ticket;
}

// ---------- the scheduled command: which tickets are picked ----------

it('queues a closing job for every resolved ticket idle for the configured time', function () {
    Queue::fake();
    config(['tickets.auto_close_after_days' => 3]);

    $idle = ticketIdleFor(4);
    $exactly = ticketIdleFor(3);
    $recent = ticketIdleFor(2);

    $this->artisan('tickets:close-idle')
        ->expectsOutputToContain('Queued 2 idle ticket(s)')
        ->assertSuccessful();

    Queue::assertPushed(AutoCloseIdleTicket::class, 2);
    Queue::assertPushed(AutoCloseIdleTicket::class, fn ($job) => $job->ticket->is($idle));
    Queue::assertPushed(AutoCloseIdleTicket::class, fn ($job) => $job->ticket->is($exactly));
    Queue::assertNotPushed(AutoCloseIdleTicket::class, fn ($job) => $job->ticket->is($recent));
});

it('only ever touches resolved tickets', function () {
    Queue::fake();

    ticketIdleFor(30, 'open');
    ticketIdleFor(30, 'in_progress');
    ticketIdleFor(30, 'closed');

    $this->artisan('tickets:close-idle')->expectsOutputToContain('Queued 0')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('respects the configured number of days', function () {
    Queue::fake();
    config(['tickets.auto_close_after_days' => 10]);

    ticketIdleFor(9);
    ticketIdleFor(11);

    $this->artisan('tickets:close-idle')->assertSuccessful();

    Queue::assertPushed(AutoCloseIdleTicket::class, 1);
});

it('does not queue the same ticket twice while its job is waiting (unique job)', function () {
    $ticket = ticketIdleFor(5);

    expect(new AutoCloseIdleTicket($ticket))->toBeInstanceOf(ShouldBeUnique::class)
        ->and((new AutoCloseIdleTicket($ticket))->uniqueId())->toBe((string) $ticket->id);
});

it('counts a comment as activity, so a ticket with a fresh comment is not idle', function () {
    Queue::fake();

    $ticket = ticketIdleFor(5);
    TicketComment::factory()->for($ticket)->create(); // the customer answers today

    $this->artisan('tickets:close-idle')->assertSuccessful();

    Queue::assertNothingPushed();
});

// ---------- the job: what happens to one ticket ----------

it('closes an idle resolved ticket and tells the customer it was automatic', function () {
    Notification::fake();
    $this->freezeTime();

    $customer = User::factory()->customer()->create();
    $ticket = ticketIdleFor(4, 'resolved', ['customer_id' => $customer->id]);

    AutoCloseIdleTicket::dispatchSync($ticket);

    expect($ticket->fresh())
        ->status->toBe(TicketStatus::Closed)
        ->closed_at->not->toBeNull();

    Notification::assertSentTo($customer, TicketStatusChangedNotification::class,
        fn ($n) => $n->automatic && $n->from === TicketStatus::Resolved && $n->to === TicketStatus::Closed);
});

it('also tells the owning agent, because nobody closed it on purpose', function () {
    Notification::fake();
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketIdleFor(4, 'resolved', ['assigned_to' => $agent->id]);

    AutoCloseIdleTicket::dispatchSync($ticket);

    Notification::assertSentTo($agent, TicketStatusChangedNotification::class);
});

it('does NOT close the ticket if the customer replied while the job was waiting', function () {
    Notification::fake();

    $ticket = ticketIdleFor(4);                    // idle when the command queued the job...
    $job = new AutoCloseIdleTicket($ticket);

    TicketComment::factory()->for($ticket)->create(); // ...but the customer writes back before it runs

    $job->handle();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved);
    Notification::assertNothingSent();
});

it('does NOT close a ticket that was reopened while the job was waiting', function () {
    Notification::fake();

    $ticket = ticketIdleFor(4);
    $job = new AutoCloseIdleTicket($ticket);

    $ticket->forceFill(['status' => 'in_progress'])->saveQuietly(['touch' => false]);

    $job->handle();

    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress);
});

it('skips quietly when the ticket was deleted while the job was waiting', function () {
    $ticket = ticketIdleFor(4);
    $job = new AutoCloseIdleTicket($ticket);

    $ticket->delete();

    $job->handle();

    expect(Ticket::count())->toBe(0);
});

it('runs end to end through the queue: command, then job, then closed', function () {
    Notification::fake();
    $ticket = ticketIdleFor(4);

    // QUEUE_CONNECTION=sync in tests: the dispatched jobs run immediately.
    $this->artisan('tickets:close-idle')->assertSuccessful();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);
});
