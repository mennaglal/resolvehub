<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// ---------- queue ----------

it('shows agents only unassigned, non-closed tickets', function () {
    $agent = User::factory()->supportAgent()->create();
    $other = User::factory()->supportAgent()->create();

    $free = Ticket::factory()->count(2)->create();
    Ticket::factory()->assignedTo($other)->create();
    Ticket::factory()->create(['status' => TicketStatus::Closed]);

    Sanctum::actingAs($agent);

    $response = $this->getJson('/api/tickets/queue')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe($free->pluck('id')->sort()->values()->all());
});

it('orders the queue by priority first, then oldest first', function () {
    $agent = User::factory()->supportAgent()->create();

    $lowOld = Ticket::factory()->create(['priority' => TicketPriority::Low, 'created_at' => now()->subDays(5)]);
    $urgentNew = Ticket::factory()->create(['priority' => TicketPriority::Urgent, 'created_at' => now()->subDay()]);
    $urgentOld = Ticket::factory()->create(['priority' => TicketPriority::Urgent, 'created_at' => now()->subDays(3)]);
    $medium = Ticket::factory()->create(['priority' => TicketPriority::Medium, 'created_at' => now()->subDays(2)]);

    Sanctum::actingAs($agent);

    $ids = collect($this->getJson('/api/tickets/queue')->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$urgentOld->id, $urgentNew->id, $medium->id, $lowOld->id]);
});

it('lets an admin see the queue too', function () {
    Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/tickets/queue')->assertOk()->assertJsonPath('meta.total', 1);
});

it('forbids customers from the queue and requires authentication', function () {
    $this->getJson('/api/tickets/queue')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->getJson('/api/tickets/queue')->assertForbidden();
});

// ---------- claim ----------

it('lets an agent claim an unassigned ticket', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs($agent);

    $this->postJson("/api/tickets/{$ticket->id}/claim")
        ->assertOk()
        ->assertJsonPath('data.assigned_agent.id', $agent->id);

    expect($ticket->fresh()->assigned_to)->toBe($agent->id);
});

it('removes a claimed ticket from the queue', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs($agent);

    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertOk();

    $this->getJson('/api/tickets/queue')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/tickets')->assertJsonPath('meta.total', 1);
});

it('refuses a second agent when the ticket was already claimed', function () {
    $first = User::factory()->supportAgent()->create();
    $second = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs($first);
    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertOk();

    Sanctum::actingAs($second);
    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertForbidden();

    expect($ticket->fresh()->assigned_to)->toBe($first->id);
});

it('forbids customers and admins from claiming', function () {
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->customer()->create());
    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertForbidden();
});

it('lets only one of two competing claims win (atomic update)', function () {
    $first = User::factory()->supportAgent()->create();
    $second = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    // Two stale copies of the same unassigned ticket, as in a real race.
    $copyA = Ticket::find($ticket->id);
    $copyB = Ticket::find($ticket->id);

    expect($copyA->claimBy($first))->toBeTrue()
        ->and($copyB->claimBy($second))->toBeFalse()
        ->and($ticket->fresh()->assigned_to)->toBe($first->id);
});

it('answers 409 when the ticket is taken between the check and the update', function () {
    $agent = User::factory()->supportAgent()->create();
    $rival = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    // Simulate a race: after the ticket is loaded,
    // but before the claim operation executes, a rival wins it.

    Ticket::retrieved(function (Ticket $loaded) use ($ticket, $rival) {
        static $done = false;
        if (! $done && $loaded->id === $ticket->id) {
            $done = true;
            Ticket::whereKey($ticket->id)->update(['assigned_to' => $rival->id]);
        }
    });

    Sanctum::actingAs($agent);

    $this->postJson("/api/tickets/{$ticket->id}/claim")->assertStatus(409);

    expect($ticket->fresh()->assigned_to)->toBe($rival->id);
});

// ---------- assign ----------

it('lets an admin assign a ticket to an agent', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])
        ->assertOk()
        ->assertJsonPath('data.assigned_agent.id', $agent->id);
});

it('lets an admin reassign a ticket to another agent', function () {
    $first = User::factory()->supportAgent()->create();
    $second = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($first)->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $second->id])->assertOk();

    expect($ticket->fresh()->assigned_to)->toBe($second->id);
});

it('only accepts support agents as assignees', function () {
    $customer = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs($admin);

    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $customer->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['agent_id'], 'errors');

    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $admin->id])
        ->assertUnprocessable();

    $this->postJson("/api/tickets/{$ticket->id}/assign", [])
        ->assertUnprocessable();
});

it('refuses to assign a closed ticket', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ticket'], 'errors');
});

it('forbids agents and customers from assigning', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create();

    Sanctum::actingAs($agent);
    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])->assertForbidden();

    Sanctum::actingAs(User::factory()->customer()->create());
    $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $agent->id])->assertForbidden();
});
