<?php

declare(strict_types=1);

namespace App\Listeners\Background;

use App\Support\BackgroundLogger;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;

/**
 * Logs the scheduler runs (the periodic `lead-enrichment:schedule` and any
 * other scheduled task) with runtime, so a stalled or failing cron is visible.
 */
class LogScheduledTaskLifecycle
{
    public function starting(ScheduledTaskStarting $event): void
    {
        BackgroundLogger::event('schedule.started', [
            'command' => $event->task->command,
            'status' => 'started',
        ]);
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        BackgroundLogger::event('schedule.finished', [
            'command' => $event->task->command,
            'runtime_ms' => round($event->runtime * 1000, 2),
            'status' => 'success',
        ]);
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        BackgroundLogger::failure('schedule.failed', $event->exception, [
            'command' => $event->task->command,
            'runtime_ms' => $event->runtime !== null ? round($event->runtime * 1000, 2) : null,
        ]);
    }

    public function skipped(ScheduledTaskSkipped $event): void
    {
        BackgroundLogger::event('schedule.skipped', [
            'command' => $event->task->command,
            'status' => 'skipped',
        ]);
    }
}
