<?php

use App\Jobs\AutoCloseIdleTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/*
| What happens to an email when the mail server is down: it is retried with growing
| pauses (backoff) and, after the last attempt, it is parked in `failed_jobs` where
| a human can inspect it and retry it later.
|
| Here the queue is the real `database` queue (jobs table) and the mailer points to a
| port where nothing listens, so every attempt fails for real. We run the worker
| ourselves, one job at a time, and move the clock forward between attempts.
*/

beforeEach(function () {
    config([
        'queue.default' => 'database',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => 1, // nothing listens here: "connection refused", instantly
    ]);

    Mail::purge();
});

function runWorkerOnce(): void
{
    Artisan::call('queue:work', ['--once' => true, '--queue' => 'notifications,default']);
}

it('retries a failing email with growing pauses, then parks it in failed_jobs', function () {
    Log::spy();
    $this->freezeTime();

    $ticket = Ticket::factory()->create();
    $ticket->customer->notify(new TicketCreatedNotification($ticket));

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('queue'))->toBe('notifications');

    // Attempts 1, 2 and 3 fail; each time the job goes back to the queue, available
    // again only after 10, then 60, then 300 seconds.
    foreach ([10, 60, 300] as $attempt => $pause) {
        runWorkerOnce();

        expect(DB::table('failed_jobs')->count())->toBe(0)
            ->and(DB::table('jobs')->count())->toBe(1)
            ->and((int) DB::table('jobs')->value('attempts'))->toBe($attempt + 1)
            ->and((int) DB::table('jobs')->value('available_at'))->toBe(now()->addSeconds($pause)->timestamp);

        $this->travel($pause + 1)->seconds();
    }

    // Attempt 4 is the last one: no more retries, the job moves to failed_jobs.
    runWorkerOnce();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    $failed = DB::table('failed_jobs')->first();
    expect($failed->queue)->toBe('notifications')
        ->and($failed->exception)->toContain('Connection');

    // Both "it failed" hooks fired: the notification's own and the global listener.
    Log::shouldHaveReceived('error')->with('Ticket email permanently failed.', Mockery::type('array'))->once();
    Log::shouldHaveReceived('error')->with('Queued job failed.', Mockery::type('array'))->once();
});

it('can retry a failed email once the mail server is back', function () {
    $ticket = Ticket::factory()->create();
    $ticket->customer->notify(new TicketCreatedNotification($ticket));

    foreach ([10, 60, 300, 0] as $pause) {
        runWorkerOnce();
        $this->travel($pause + 1)->seconds();
    }

    expect(DB::table('failed_jobs')->count())->toBe(1);

    // The mail server is back (a mailer that works)...
    config(['mail.default' => 'array']);
    Mail::purge();

    // ...so `queue:retry all` puts the failed job back in the queue,
    Artisan::call('queue:retry', ['id' => ['all']]);

    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);

    // ...and this time the worker delivers it.
    runWorkerOnce();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('gives every email its own job, so one failure never repeats the others', function () {
    $ticket = Ticket::factory()->create();
    $staff = User::factory()->supportAgent()->count(3)->create();

    Notification::send($staff, new TicketCreatedNotification($ticket));

    expect(DB::table('jobs')->count())->toBe(3);
});

it('declares its retry policy on the notification and on the job', function () {
    $ticket = Ticket::factory()->create();
    $email = new TicketCreatedNotification($ticket);
    $close = new AutoCloseIdleTicket($ticket);

    expect($email->tries)->toBe(4)
        ->and($email->backoff())->toBe([10, 60, 300])
        ->and($email->timeout)->toBeLessThan(config('queue.connections.redis.retry_after'))
        ->and($close->tries)->toBe(3)
        ->and($close->backoff())->toBe([30, 120]);
});

it('runs the queued jobs after the database commit', function () {
    expect(config('queue.connections.redis.after_commit'))->toBeTrue()
        ->and(config('queue.connections.database.after_commit'))->toBeTrue();
});
