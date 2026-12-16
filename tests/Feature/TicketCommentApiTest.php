<?php

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

// ---------- reading the thread ----------

it('requires authentication to read comments', function () {
    $ticket = Ticket::factory()->create();

    $this->getJson("/api/tickets/{$ticket->id}/comments")->assertUnauthorized();
});

it('hides internal notes from the customer but shows them to staff', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    TicketComment::factory()->for($ticket)->by($customer)->create(['body' => 'My printer is broken']);
    TicketComment::factory()->for($ticket)->by($agent)->create(['body' => 'We are looking into it']);
    TicketComment::factory()->for($ticket)->by($agent)->internal()->create(['body' => 'Customer is on a warranty plan, escalate']);

    Sanctum::actingAs($customer);
    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonMissing(['body' => 'Customer is on a warranty plan, escalate']);

    Sanctum::actingAs($agent);
    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.2.is_internal', true);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson("/api/tickets/{$ticket->id}/comments")->assertOk()->assertJsonCount(3, 'data');
});

it('lists comments oldest first', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    TicketComment::factory()->for($ticket)->create(['body' => 'first', 'created_at' => now()->subHour()]);
    TicketComment::factory()->for($ticket)->create(['body' => 'second', 'created_at' => now()]);

    Sanctum::actingAs($customer);

    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertJsonPath('data.0.body', 'first')
        ->assertJsonPath('data.1.body', 'second');
});

it('forbids reading the thread of a ticket the user cannot see', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->getJson("/api/tickets/{$ticket->id}/comments")->assertForbidden();
});

// ---------- posting ----------

it('lets a customer comment on their own ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Any news?'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Any news?')
        ->assertJsonPath('data.is_internal', false)
        ->assertJsonPath('data.author.id', $customer->id)
        ->assertJsonPath('data.attachments', []);

    $this->assertDatabaseHas('ticket_comments', [
        'ticket_id' => $ticket->id,
        'user_id' => $customer->id,
        'is_internal' => false,
    ]);
});

it('lets the assigned agent write a public reply and an internal note', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();

    Sanctum::actingAs($agent);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Hello!'])
        ->assertCreated()
        ->assertJsonPath('data.is_internal', false);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Note to self', 'is_internal' => true])
        ->assertCreated()
        ->assertJsonPath('data.is_internal', true);
});

it('rejects a customer who tries to post an internal note', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'sneaky', 'is_internal' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_internal', 'errors');

    $this->assertDatabaseCount('ticket_comments', 0);
});

it('still accepts a customer sending is_internal as false', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'hi', 'is_internal' => false])
        ->assertCreated()
        ->assertJsonPath('data.is_internal', false);
});

it('requires a comment body', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body', 'errors');
});

it('forbids commenting on someone else\'s ticket', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'hello'])->assertForbidden();
});

it('forbids an agent from commenting before they claim the ticket', function () {
    $agent = User::factory()->supportAgent()->create();
    $unassigned = Ticket::factory()->create();
    $someoneElses = Ticket::factory()->assignedTo(User::factory()->supportAgent()->create())->create();

    Sanctum::actingAs($agent);

    $this->postJson("/api/tickets/{$unassigned->id}/comments", ['body' => 'hi'])->assertForbidden();
    $this->postJson("/api/tickets/{$someoneElses->id}/comments", ['body' => 'hi'])->assertForbidden();
});

it('forbids commenting on a closed ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id, 'status' => 'closed']);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'one more thing'])->assertForbidden();
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'admin too'])->assertForbidden();
});

it('cannot forge the author or the ticket through the payload', function () {
    $customer = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $otherTicket = Ticket::factory()->create(['customer_id' => $other->id]);

    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", [
        'body' => 'hi', 'user_id' => $other->id, 'ticket_id' => $otherTicket->id,
    ])->assertCreated();

    $this->assertDatabaseHas('ticket_comments', ['ticket_id' => $ticket->id, 'user_id' => $customer->id]);
    $this->assertDatabaseMissing('ticket_comments', ['ticket_id' => $otherTicket->id]);
});

// ---------- N+1 ----------

it('does not run more queries when the thread grows (no N+1)', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();

    $countQueries = function () use ($ticket) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/tickets/{$ticket->id}/comments")->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    // Each comment has its own author and one attachment.
    $addComments = function (int $n) use ($ticket) {
        TicketComment::factory()->count($n)->for($ticket)->create()->each(
            fn (TicketComment $comment) => $comment
                ->addMedia(UploadedFile::fake()->create('note.pdf', 10, 'application/pdf'))
                ->withCustomProperties(['ticket_id' => $ticket->id])
                ->toMediaCollection('attachments')
        );
    };

    Sanctum::actingAs($agent);

    $addComments(2);
    $withTwo = $countQueries();

    $addComments(8);
    $withTen = $countQueries();

    expect($withTen)->toBe($withTwo);
});
