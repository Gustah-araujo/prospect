<?php

declare(strict_types=1);

namespace App\Listeners\Background;

use App\Support\BackgroundLogger;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;

/**
 * Logs artisan commands (manual or scheduled) as background activity, with the
 * exit code so failures stand out in the structured stream.
 */
class LogCommandLifecycle
{
    public function started(CommandStarting $event): void
    {
        BackgroundLogger::event('command.started', [
            'command' => $event->command,
            'status' => 'started',
        ]);
    }

    public function finished(CommandFinished $event): void
    {
        $context = [
            'command' => $event->command,
            'exit_code' => $event->exitCode,
            'status' => $event->exitCode === 0 ? 'success' : 'failed',
        ];

        if ($event->exitCode === 0) {
            BackgroundLogger::event('command.finished', $context);

            return;
        }

        BackgroundLogger::error('command.finished', $context);
    }
}
