<?php

declare(strict_types=1);

namespace App\Listeners\Background;

use App\Ai\Contracts\TracksAiUsage;
use App\Services\AiUsageRecorder;
use App\Support\BackgroundLogger;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;

/**
 * Logs each agent tool call: tool name, duration and outcome. Arguments are
 * deliberately omitted (they may carry leads' phones/e-mails and personal
 * data); only the tool identity and timing are recorded.
 */
class LogAiToolCall
{
    public function invoked(ToolInvoked $event): void
    {
        $context = [
            'actor' => 'ai',
            'tool' => class_basename($event->tool),
            'duration_ms' => round($event->time, 2),
            'invocation_id' => $event->invocationId,
            'tool_invocation_id' => $event->toolInvocationId,
            'status' => 'success',
        ];

        if ($event->agent instanceof TracksAiUsage) {
            $context = array_merge($context, AiUsageRecorder::contextFor($event->agent));
        }

        BackgroundLogger::event('ai.tool.called', $context);
    }

    public function failed(ToolFailed $event): void
    {
        $context = [
            'actor' => 'ai',
            'tool' => class_basename($event->tool),
            'duration_ms' => round($event->time, 2),
            'invocation_id' => $event->invocationId,
            'tool_invocation_id' => $event->toolInvocationId,
        ];

        if ($event->agent instanceof TracksAiUsage) {
            $context = array_merge($context, AiUsageRecorder::contextFor($event->agent));
        }

        BackgroundLogger::failure('ai.tool.failed', $event->exception, $context);
    }
}
