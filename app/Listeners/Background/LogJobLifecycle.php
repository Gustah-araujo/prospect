<?php

declare(strict_types=1);

namespace App\Listeners\Background;

use App\Support\BackgroundLogger;
use App\Support\JobContext;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;

/**
 * Logs the lifecycle of every queued job: start, finish, failure and timeout.
 * Job identity and the run it belongs to are read from the serialized payload
 * (see JobContext), so no job class had to change.
 */
class LogJobLifecycle
{
    public function started(JobProcessing $event): void
    {
        $context = JobContext::fromJob($event->job);
        $context['connection'] = $event->connectionName;
        $context['attempt'] = $event->job->attempts();
        $context['status'] = 'started';

        BackgroundLogger::shareContext(array_filter($context, fn (mixed $value): bool => $value !== null));
        BackgroundLogger::event('job.started', $context);
    }

    public function finished(JobProcessed $event): void
    {
        $context = JobContext::fromJob($event->job);
        $context['duration_ms'] = $event->duration !== null ? round($event->duration, 2) : null;
        $context['status'] = 'success';

        BackgroundLogger::event('job.finished', $context);
        BackgroundLogger::flushContext();
    }

    public function failed(JobFailed $event): void
    {
        BackgroundLogger::failure('job.failed', $event->exception, JobContext::fromJob($event->job));
        BackgroundLogger::flushContext();
    }

    public function timedOut(JobTimedOut $event): void
    {
        $context = JobContext::fromJob($event->job);
        $context['timeout'] = $event->timeout;

        BackgroundLogger::error('job.timed_out', $context);
        BackgroundLogger::flushContext();
    }
}
