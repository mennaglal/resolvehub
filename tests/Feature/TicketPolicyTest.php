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

it('lets an agent view their own and unassigned tickets, but not another agent\'s', function () {
    $agent = User::factory()->supportAgent()->create();
    $otherAgent = User::factory()->supportAgent()->create();

    $mine = Ticket::factory()->assignedTo($agent)->create();
    $unassigned = Ticket::factory()->create();
    $someoneElses = Ticket::factory()->assignedTo($otherAgent)->create();

    expect(Gate::forUser($agent)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($agent)->allows('view', $unassigned))->toBeTrue()
        ->and(Gate::forUser($agent)->allows('view', $someoneElses))->toBeFalse();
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

it('lets only agents and admins view the queue', function () {
    $agent = User::factory()->supportAgent()->create();
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();

    expect(Gate::forUser($agent)->allows('viewQueue', Ticket::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewQueue', Ticket::class))->toBeTrue()
        ->and(Gate::forUser($customer)->allows('viewQueue', Ticket::class))->toBeFalse();
});

it('lets an agent claim only unassigned, non-closed tickets', function () {
    $agent = User::factory()->supportAgent()->create();
    $other = User::factory()->supportAgent()->create();

    $free = Ticket::factory()->create();
    $taken = Ticket::factory()->assignedTo($other)->create();
    $closed = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    expect(Gate::forUser($agent)->allows('claim', $free))->toBeTrue()
        ->and(Gate::forUser($agent)->allows('claim', $taken))->toBeFalse()
        ->and(Gate::forUser($agent)->allows('claim', $closed))->toBeFalse();
});

it('does not let customers or admins claim tickets', function () {
    $ticket = Ticket::factory()->create();

    expect(Gate::forUser(User::factory()->customer()->create())->allows('claim', $ticket))->toBeFalse()
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('claim', $ticket))->toBeFalse();
});

it('lets only admins assign tickets', function () {
    $ticket = Ticket::factory()->create();

    expect(Gate::forUser(User::factory()->admin()->create())->allows('assign', $ticket))->toBeTrue()
        ->and(Gate::forUser(User::factory()->supportAgent()->create())->allows('assign', $ticket))->toBeFalse()
        ->and(Gate::forUser(User::factory()->customer()->create())->allows('assign', $ticket))->toBeFalse();
});
