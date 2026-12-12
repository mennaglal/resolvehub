<?php

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// ---------- show ----------

it('requires authentication to view a ticket', function () {
    $ticket = Ticket::factory()->create();

    $this->getJson("/api/tickets/{$ticket->id}")->assertUnauthorized();
});

it('lets a customer view their own ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->getJson("/api/tickets/{$ticket->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $ticket->id)
        ->assertJsonPath('data.customer.id', $customer->id);
});

it('forbids a customer from viewing someone else\'s ticket', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->getJson("/api/tickets/{$ticket->id}")->assertForbidden();
});

it('lets an agent view an unassigned ticket but not another agent\'s', function () {
    $agent = User::factory()->supportAgent()->create();
    $other = User::factory()->supportAgent()->create();
    $free = Ticket::factory()->create();
    $taken = Ticket::factory()->assignedTo($other)->create();

    Sanctum::actingAs($agent);

    $this->getJson("/api/tickets/{$free->id}")->assertOk();
    $this->getJson("/api/tickets/{$taken->id}")->assertForbidden();
});

it('returns 404 when the ticket does not exist', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/tickets/999999')->assertNotFound();
});

// ---------- update ----------

it('lets a customer edit their own open ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}", [
        'subject' => 'New subject',
        'priority' => 'high',
    ])->assertOk()
        ->assertJsonPath('data.subject', 'New subject')
        ->assertJsonPath('data.priority', 'high');

    expect($ticket->fresh()->subject)->toBe('New subject');
});

it('only changes the fields that were sent', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Keep me',
        'description' => 'Old description',
    ]);

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}", ['description' => 'New description'])
        ->assertOk();

    expect($ticket->fresh())
        ->subject->toBe('Keep me')
        ->description->toBe('New description');
});

it('cannot change the status or the owner through the update endpoint', function () {
    $customer = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}", [
        'subject' => 'Allowed',
        'status' => 'closed',
        'customer_id' => $other->id,
    ])->assertOk();

    $fresh = $ticket->fresh();
    expect($fresh->status)->toBe(TicketStatus::Open)
        ->and($fresh->customer_id)->toBe($customer->id);
});

it('forbids a customer from editing a ticket that is no longer open', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => TicketStatus::InProgress,
    ]);

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}", ['subject' => 'Too late'])
        ->assertForbidden();
});

it('forbids a customer from editing someone else\'s ticket', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->patchJson("/api/tickets/{$ticket->id}", ['subject' => 'Hacked'])->assertForbidden();
});

it('forbids an agent from editing ticket content', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();

    Sanctum::actingAs($agent);

    $this->patchJson("/api/tickets/{$ticket->id}", ['subject' => 'Nope'])->assertForbidden();
});

it('lets an admin edit any ticket', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::InProgress]);

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->patchJson("/api/tickets/{$ticket->id}", ['subject' => 'Admin edit'])
        ->assertOk()
        ->assertJsonPath('data.subject', 'Admin edit');
});

it('validates update input', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $inactive = TicketCategory::factory()->inactive()->create();

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}", [
        'subject' => str_repeat('a', 256),
        'priority' => 'extreme',
        'category_id' => $inactive->id,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['subject', 'priority', 'category_id'], 'errors');
});

// ---------- delete ----------

it('lets an admin delete a ticket', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->deleteJson("/api/tickets/{$ticket->id}")
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
});

it('forbids customers and agents from deleting tickets', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);
    $this->deleteJson("/api/tickets/{$ticket->id}")->assertForbidden();

    Sanctum::actingAs($agent);
    $this->deleteJson("/api/tickets/{$ticket->id}")->assertForbidden();

    $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
});
