<?php

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketReminderNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    config(['tickets.overdue_after_hours' => 24, 'tickets.remind_every_hours' => 24]);
});

/** A ticket whose last activity was $hours hours ago. */
function ticketQuietFor(int $hours, array $attributes = []): Ticket
{
    $ticket = Ticket::factory()->create($attributes);
    $ticket->forceFill(['updated_at' => now()->subHours($hours)])->saveQuietly(['touch' => false]);

    return $ticket;
}

it('reminds the owning agent about an assigned ticket nobody touched for too long', function () {
    $agent = User::factory()->supportAgent()->create();
    $otherAgent = User::factory()->supportAgent()->create();
    ticketQuietFor(25, ['assigned_to' => $agent->id, 'status' => 'in_progress']);

    $this->artisan('tickets:remind-overdue')
        ->expectsOutputToContain('Sent reminders for 1 overdue ticket(s)')
        ->assertSuccessful();

    Notification::assertSentTo($agent, TicketReminderNotification::class);
    Notification::assertNotSentTo($otherAgent, TicketReminderNotification::class);
    Notification::assertCount(1);
});

it('reminds all staff about an unassigned ticket nobody has taken', function () {
    $agents = User::factory()->supportAgent()->count(2)->create();
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();
    ticketQuietFor(30, ['customer_id' => $customer->id]);

    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    foreach ([...$agents, $admin] as $person) {
        Notification::assertSentTo($person, TicketReminderNotification::class);
    }
    Notification::assertNotSentTo($customer, TicketReminderNotification::class);
});

it('does not remind about a ticket with recent activity', function () {
    ticketQuietFor(23, ['assigned_to' => User::factory()->supportAgent()->create()->id]);
    User::factory()->admin()->create();

    $this->artisan('tickets:remind-overdue')->expectsOutputToContain('Sent reminders for 0')->assertSuccessful();

    Notification::assertNothingSent();
});

it('a fresh comment resets the clock', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketQuietFor(48, ['assigned_to' => $agent->id]);

    TicketComment::factory()->for($ticket)->create();

    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    Notification::assertNothingSent();
});

it('never reminds about resolved or closed tickets', function () {
    $agent = User::factory()->supportAgent()->create();
    ticketQuietFor(100, ['assigned_to' => $agent->id, 'status' => 'resolved']);
    ticketQuietFor(100, ['assigned_to' => $agent->id, 'status' => 'closed']);

    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    Notification::assertNothingSent();
});

it('reminds only once per window, so the hourly run does not spam', function () {
    $this->freezeTime();
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketQuietFor(30, ['assigned_to' => $agent->id]);

    $this->artisan('tickets:remind-overdue')->assertSuccessful();
    expect($ticket->fresh()->last_reminded_at->timestamp)->toBe(now()->timestamp);

    // The scheduler runs again every hour for the next 23 hours: silence.
    foreach (range(1, 23) as $hour) {
        $this->travel(1)->hours();
        $this->artisan('tickets:remind-overdue')->assertSuccessful();
    }

    Notification::assertCount(1);

    // 24 hours after the first reminder, the ticket is still untouched: remind again.
    $this->travel(1)->hours();
    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    Notification::assertCount(2);
});

it('does not count the reminder itself as activity', function () {
    $this->freezeTime();
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketQuietFor(30, ['assigned_to' => $agent->id]);
    $before = $ticket->fresh()->updated_at;

    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    // If sending a reminder bumped updated_at, the ticket would look "active" again.
    expect($ticket->fresh()->updated_at->timestamp)->toBe($before->timestamp);
});

it('respects the configured threshold', function () {
    config(['tickets.overdue_after_hours' => 72]);
    $agent = User::factory()->supportAgent()->create();
    ticketQuietFor(48, ['assigned_to' => $agent->id]);

    $this->artisan('tickets:remind-overdue')->assertSuccessful();

    Notification::assertNothingSent();
});
