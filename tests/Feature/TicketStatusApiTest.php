<?php

use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketTransition;
use App\Models\Ticket;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function ticketAssignedTo(User $agent, TicketStatus $status = TicketStatus::Open): Ticket
{
    return Ticket::factory()->assignedTo($agent)->create(['status' => $status]);
}

it('requires authentication to change a status', function () {
    $ticket = Ticket::factory()->create();

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
        ->assertUnauthorized();
});

it('lets the assigned agent move a ticket forward', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketAssignedTo($agent);

    Sanctum::actingAs($agent);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.closed_at', null);

    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress);
});

it('sets closed_at when a ticket is closed', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketAssignedTo($agent, TicketStatus::Resolved);

    Sanctum::actingAs($agent);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'closed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'closed');

    expect($ticket->fresh()->closed_at)->not->toBeNull();
});

it('lets an admin change the status of any ticket', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
        ->assertOk();
});

it('rejects a transition that is not allowed', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketAssignedTo($agent);

    Sanctum::actingAs($agent);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'resolved'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'], 'errors');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);
});

it('does not allow reopening a closed ticket', function () {
    $admin = User::factory()->admin()->create();
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    Sanctum::actingAs($admin);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'open'])
        ->assertUnprocessable();
});

it('rejects an unknown or missing status', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = ticketAssignedTo($agent);

    Sanctum::actingAs($agent);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'banana'])
        ->assertUnprocessable();

    $this->patchJson("/api/tickets/{$ticket->id}/status", [])
        ->assertUnprocessable();
});

it('forbids a customer from changing the status', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'closed'])
        ->assertForbidden();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);
});

it('forbids an agent who is not assigned to the ticket', function () {
    $assigned = User::factory()->supportAgent()->create();
    $other = User::factory()->supportAgent()->create();
    $ticket = ticketAssignedTo($assigned);

    Sanctum::actingAs($other);

    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
        ->assertForbidden();
});

it('returns 404 for a ticket that does not exist', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->patchJson('/api/tickets/999999/status', ['status' => 'in_progress'])
        ->assertNotFound();
});

it('guards the transition rule at the model level too', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    expect(fn () => $ticket->transitionTo(TicketStatus::Open))
        ->toThrow(InvalidTicketTransition::class);
});
