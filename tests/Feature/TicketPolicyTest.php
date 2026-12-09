<?php

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('allows customer to view their own ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    expect(Gate::forUser($customer)->allows('view', $ticket))->toBeTrue();
});

it('prevents customer from viewing another customer ticket', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create();

    expect(Gate::forUser($customer)->allows('view', $ticket))->toBeFalse();
});

it('allows an agent to view only tickets assigned to them', function () {
    $agent = User::factory()->supportAgent()->create();
    $mine = Ticket::factory()->assignedTo($agent)->create();
    $unassigned = Ticket::factory()->create();

    expect(Gate::forUser($agent)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($agent)->allows('view', $unassigned))->toBeFalse();
});

it('allows an admin to view, update and delete any ticket', function () {
    $admin = User::factory()->admin()->create();
    $ticket = Ticket::factory()->create();

    expect(Gate::forUser($admin)->allows('view', $ticket))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $ticket))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $ticket))->toBeTrue();
});

it('only lets customers create tickets (and admins), not agents', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();

    expect(Gate::forUser($customer)->allows('create', Ticket::class))->toBeTrue()
        ->and(Gate::forUser($agent)->allows('create', Ticket::class))->toBeFalse();
});

it('lets a customer update only their own open tickets', function () {
    $customer = User::factory()->customer()->create();
    $open = Ticket::factory()->create(['customer_id' => $customer->id]);
    $closed = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => TicketStatus::Closed,
    ]);

    expect(Gate::forUser($customer)->allows('update', $open))->toBeTrue()
        ->and(Gate::forUser($customer)->allows('update', $closed))->toBeFalse();
});

it('lets only the assigned agent or an admin change the status', function () {
    $agent = User::factory()->supportAgent()->create();
    $otherAgent = User::factory()->supportAgent()->create();
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    expect(Gate::forUser($agent)->allows('changeStatus', $ticket))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('changeStatus', $ticket))->toBeTrue()
        ->and(Gate::forUser($otherAgent)->allows('changeStatus', $ticket))->toBeFalse()
        ->and(Gate::forUser($customer)->allows('changeStatus', $ticket))->toBeFalse();
});
