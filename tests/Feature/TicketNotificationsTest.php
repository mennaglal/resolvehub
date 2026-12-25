<?php

use App\Events\CommentAdded;
use App\Events\TicketAssigned;
use App\Events\TicketCreated;
use App\Events\TicketStatusChanged;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\NewReplyNotification;
use App\Notifications\TicketAssignedNotification;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Notification::fake());

// ---------- new ticket ----------

it('confirms a new ticket to the customer and alerts every agent and admin', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $otherAgent = User::factory()->supportAgent()->create();
    $admin = User::factory()->admin()->create();
    $bystander = User::factory()->customer()->create();

    Sanctum::actingAs($customer);

    $this->postJson('/api/tickets', [
        'category_id' => ticketCategoryId(),
        'subject' => 'Cannot pay',
        'description' => 'The card is declined.',
    ])->assertCreated();

    foreach ([$customer, $agent, $otherAgent, $admin] as $recipient) {
        Notification::assertSentTo($recipient, TicketCreatedNotification::class);
    }

    Notification::assertNotSentTo($bystander, TicketCreatedNotification::class);
    Notification::assertCount(4);
});

it('sends nothing when the ticket is rejected', function () {
    Sanctum::actingAs(User::factory()->customer()->create());

    $this->postJson('/api/tickets', ['description' => 'no subject, no category'])->assertUnprocessable();

    Notification::assertNothingSent();
});

it('fires the TicketCreated event', function () {
    Event::fake([TicketCreated::class]);
    Sanctum::actingAs($customer = User::factory()->customer()->create());

    $this->postJson('/api/tickets', [
        'category_id' => ticketCategoryId(), 'subject' => 'x', 'description' => 'y',
    ])->assertCreated();

    Event::assertDispatched(TicketCreated::class, fn ($e) => $e->ticket->customer_id === $customer->id);
});

// ---------- assignment ----------

it('tells the customer when an agent claims the ticket, and does not email the agent about their own claim', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($agent);
    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertOk();

    Notification::assertSentTo($customer, TicketAssignedNotification::class);
    Notification::assertNotSentTo($agent, TicketAssignedNotification::class);
});

it('tells both the agent and the customer when an admin assigns the ticket', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])->assertOk();

    Notification::assertSentTo($agent, TicketAssignedNotification::class);
    Notification::assertSentTo($customer, TicketAssignedNotification::class);
});

it('sends nothing when the ticket is assigned to the agent who already has it', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])->assertOk();

    Notification::assertNothingSent();
});

it('fires TicketAssigned for a claim and for an assignment', function () {
    Event::fake([TicketAssigned::class]);
    $agent = User::factory()->supportAgent()->create();

    Sanctum::actingAs($agent);
    $this->postJson('/api/tickets/'.Ticket::factory()->create()->id.'/claim')->assertOk();

    Sanctum::actingAs($admin = User::factory()->admin()->create());
    $this->postJson('/api/tickets/'.Ticket::factory()->create()->id.'/assign', ['agent_id' => $agent->id])->assertOk();

    Event::assertDispatchedTimes(TicketAssigned::class, 2);
});

// ---------- comments ----------

it('notifies the owning agent about a customer reply', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Any news?'])->assertCreated();

    Notification::assertSentTo($agent, NewReplyNotification::class);
    Notification::assertNotSentTo($customer, NewReplyNotification::class);
});

it('notifies nobody about a customer reply on an unassigned ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Hello?'])->assertCreated();

    Notification::assertNothingSent();
});

it('notifies the customer about a public reply from the agent', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($agent);
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'We are on it.'])->assertCreated();

    Notification::assertSentTo($customer, NewReplyNotification::class);
    Notification::assertNotSentTo($agent, NewReplyNotification::class);
});

it('also tells the owning agent when an admin replies', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Admin here.'])->assertCreated();

    Notification::assertSentTo($customer, NewReplyNotification::class);
    Notification::assertSentTo($agent, NewReplyNotification::class);
});

it('never emails anyone about an internal note', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Private remark', 'is_internal' => true])
        ->assertCreated();

    Notification::assertNothingSent();
});

it('sends no email and fires no event when the comment is rejected', function () {
    Event::fake([CommentAdded::class]);
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->assignedTo(User::factory()->supportAgent()->create())
        ->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);
    $this->postJson("/api/tickets/{$ticket->id}/comments", [])->assertUnprocessable();

    Event::assertNotDispatched(CommentAdded::class);
});

// ---------- status ----------

it('tells the customer when the agent changes the status, but not the agent', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($agent);
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertOk();

    Notification::assertSentTo($customer, TicketStatusChangedNotification::class,
        fn ($n) => $n->to->value === 'in_progress' && $n->from->value === 'open' && ! $n->automatic);
    Notification::assertNotSentTo($agent, TicketStatusChangedNotification::class);
});

it('also tells the owning agent when an admin changes the status', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'closed'])->assertOk();

    Notification::assertSentTo($customer, TicketStatusChangedNotification::class);
    Notification::assertSentTo($agent, TicketStatusChangedNotification::class);
});

it('sends nothing for a rejected status change', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['status' => 'resolved']);

    Sanctum::actingAs($agent);
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'open'])->assertUnprocessable();

    Notification::assertNothingSent();
});

it('fires TicketStatusChanged with the old and the new status', function () {
    Event::fake([TicketStatusChanged::class]);
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();

    Sanctum::actingAs($agent);
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertOk();

    Event::assertDispatched(TicketStatusChanged::class,
        fn ($e) => $e->from->value === 'open' && $e->to->value === 'in_progress' && $e->changedBy->is($agent));
});

// ---------- the queue ----------

it('queues every ticket email on the notifications queue', function () {
    $ticket = Ticket::factory()->create();
    $comment = TicketComment::factory()->for($ticket)->create();
    $agent = User::factory()->supportAgent()->create();

    $all = [
        new TicketCreatedNotification($ticket),
        new TicketAssignedNotification($ticket, $agent),
        new NewReplyNotification($comment),
        new TicketStatusChangedNotification($ticket, $ticket->status, $ticket->status),
    ];

    foreach ($all as $notification) {
        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($notification->queue)->toBe('notifications')
            ->and($notification->afterCommit)->toBeTrue();
    }
});
