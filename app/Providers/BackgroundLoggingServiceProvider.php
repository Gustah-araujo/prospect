<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\Background\LogAiAgentTurn;
use App\Listeners\Background\LogAiToolCall;
use App\Listeners\Background\LogCommandLifecycle;
use App\Listeners\Background\LogJobLifecycle;
use App\Listeners\Background\LogScheduledTaskLifecycle;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;

/**
 * Wires the structured background-activity listeners: queued jobs, artisan
 * commands, scheduled tasks and the AI agent/tool events from laravel/ai.
 */
class BackgroundLoggingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(JobProcessing::class, [LogJobLifecycle::class, 'started']);
        Event::listen(JobProcessed::class, [LogJobLifecycle::class, 'finished']);
        Event::listen(JobFailed::class, [LogJobLifecycle::class, 'failed']);
        Event::listen(JobTimedOut::class, [LogJobLifecycle::class, 'timedOut']);

        Event::listen(CommandStarting::class, [LogCommandLifecycle::class, 'started']);
        Event::listen(CommandFinished::class, [LogCommandLifecycle::class, 'finished']);

        Event::listen(ScheduledTaskStarting::class, [LogScheduledTaskLifecycle::class, 'starting']);
        Event::listen(ScheduledTaskFinished::class, [LogScheduledTaskLifecycle::class, 'finished']);
        Event::listen(ScheduledTaskFailed::class, [LogScheduledTaskLifecycle::class, 'failed']);
        Event::listen(ScheduledTaskSkipped::class, [LogScheduledTaskLifecycle::class, 'skipped']);

        Event::listen(AgentPrompted::class, [LogAiAgentTurn::class, 'prompted']);
        Event::listen(AgentFailed::class, [LogAiAgentTurn::class, 'failed']);

        Event::listen(ToolInvoked::class, [LogAiToolCall::class, 'invoked']);
        Event::listen(ToolFailed::class, [LogAiToolCall::class, 'failed']);
    }
}
