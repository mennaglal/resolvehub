<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function scheduled(string $command): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains($event->command, $command));
}

it('schedules the overdue reminders every hour', function () {
    $event = scheduled('tickets:remind-overdue');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

it('schedules the auto-close every day at 02:00', function () {
    $event = scheduled('tickets:close-idle');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 2 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

it('is due at the right moments', function () {
    $this->travelTo(now()->setTime(2, 0));
    expect(scheduled('tickets:close-idle')->isDue(app()))->toBeTrue();

    $this->travelTo(now()->setTime(2, 30));
    expect(scheduled('tickets:close-idle')->isDue(app()))->toBeFalse();

    $this->travelTo(now()->setTime(2, 30));
    expect(scheduled('tickets:remind-overdue')->isDue(app()))->toBeFalse();

    $this->travelTo(now()->setTime(5, 0));
    expect(scheduled('tickets:remind-overdue')->isDue(app()))->toBeTrue();
});

it('shows both tasks in schedule:list', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('tickets:remind-overdue')
        ->expectsOutputToContain('tickets:close-idle')
        ->assertSuccessful();
});
