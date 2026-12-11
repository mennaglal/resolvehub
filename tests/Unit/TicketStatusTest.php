<?php

use App\Enums\TicketStatus;

it('defines the allowed transitions for each status', function (TicketStatus $from, array $allowed) {
    expect($from->allowedTransitions())->toBe($allowed);
})->with([
    'open' => [TicketStatus::Open, [TicketStatus::InProgress, TicketStatus::Closed]],
    'in progress' => [TicketStatus::InProgress, [TicketStatus::Open, TicketStatus::Resolved, TicketStatus::Closed]],
    'resolved' => [TicketStatus::Resolved, [TicketStatus::InProgress, TicketStatus::Closed]],
    'closed' => [TicketStatus::Closed, []],
]);

it('checks a single transition', function () {
    expect(TicketStatus::Open->canTransitionTo(TicketStatus::Resolved))->toBeFalse()
        ->and(TicketStatus::Open->canTransitionTo(TicketStatus::InProgress))->toBeTrue()
        ->and(TicketStatus::Closed->canTransitionTo(TicketStatus::Open))->toBeFalse()
        ->and(TicketStatus::Closed->isFinal())->toBeTrue()
        ->and(TicketStatus::Open->isFinal())->toBeFalse();
});
