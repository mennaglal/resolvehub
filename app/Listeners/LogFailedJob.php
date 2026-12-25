<?php

namespace App\Listeners;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;

/**
 * Runs when a queued job has used all its attempts. The job is also stored in the
 * failed_jobs table (inspect: queue:failed, retry: queue:retry {id|all}); this
 * line makes the failure show up in the log and in Telescope too.
 */
class LogFailedJob
{
    public function handle(JobFailed $event): void
    {
        Log::error('Queued job failed.', [
            'job' => $event->job->resolveName(),
            'queue' => $event->job->getQueue(),
            'attempts' => $event->job->attempts(),
            'error' => $event->exception->getMessage(),
        ]);
    }
}
