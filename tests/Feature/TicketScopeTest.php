<?php

use App\Models\Ticket;
use App\Models\User;

it('returns only tickets owned by the given customer', function () {
    $customer = User::factory()->create();
    $anotherCustomer = User::factory()->create();

    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
    ]);

    Ticket::factory()->create([
        'customer_id' => $anotherCustomer->id,
    ]);

    $tickets = Ticket::ownedBy($customer)->get();

    expect($tickets)->toHaveCount(1)
        ->and($tickets->first()->id)->toBe($ticket->id);
});

it('returns only tickets assigned to the given agent', function () {
    $agent = User::factory()->create();
    $anotherAgent = User::factory()->create();

    $ticket = Ticket::factory()->create([
        'assigned_to' => $agent->id,
    ]);

    Ticket::factory()->create([
        'assigned_to' => $anotherAgent->id,
    ]);

    $tickets = Ticket::assignedTo($agent)->get();

    expect($tickets)->toHaveCount(1)
        ->and($tickets->first()->id)->toBe($ticket->id);
});

it('does not return unassigned tickets for an agent', function () {
    $agent = User::factory()->create();

    Ticket::factory()->create([
        'assigned_to' => null,
    ]);

    $tickets = Ticket::assignedTo($agent)->get();

    expect($tickets)->toBeEmpty();
});
