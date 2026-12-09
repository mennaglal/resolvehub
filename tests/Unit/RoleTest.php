<?php

use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\User;

it('exposes the three supported roles', function () {
    expect(array_column(Role::cases(), 'value'))
        ->toBe(['customer', 'support_agent', 'admin']);
});

it('exposes the ticket statuses and priorities', function () {
    expect(array_column(TicketStatus::cases(), 'value'))
        ->toBe(['open', 'in_progress', 'resolved', 'closed'])
        ->and(array_column(TicketPriority::cases(), 'value'))
        ->toBe(['low', 'medium', 'high', 'urgent']);
});

it('answers role questions from the role enum', function () {
    $user = new User;
    $user->role = Role::SupportAgent;

    expect($user->isSupportAgent())->toBeTrue()
        ->and($user->isAdmin())->toBeFalse()
        ->and($user->isCustomer())->toBeFalse();
});

it('does not allow mass-assigning the role', function () {
    $user = new User(['name' => 'Eve', 'role' => 'admin']);

    expect($user->role)->toBeNull();
});
