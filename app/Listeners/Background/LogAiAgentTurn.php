<?php

declare(strict_types=1);

namespace App\Listeners\Background;

use App\Ai\Contracts\TracksAiUsage;
use App\Services\AiUsageRecorder;
use App\Support\AiCost;
use App\Support\BackgroundLogger;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentPrompted;

/**
 * Logs one AI agent turn: provider, model, tokens (including cache and
 * reasoning) and the estimated cost. When the agent can be attributed to a
 * run-like row, the totals are also accumulated there (AiUsageRecorder).
 */
class LogAiAgentTurn
{
    public function prompted(AgentPrompted $event): void
    {
        $response = $event->response;
        $agent = $event->prompt->agent;
        $usage = $response->usage;
        $meta = $response->meta;

        $context = array_filter([
            'actor' => 'ai',
            'agent' => class_basename($agent),
            'invocation_id' => $event->invocationId,
            'provider' => $meta->provider,
            'model' => $meta->model,
            'cost_usd' => AiCost::for($meta->model, $usage),
            'usage' => [
                'input_tokens' => $usage->inputTokens,
                'output_tokens' => $usage->outputTokens,
                'cache_read_input_tokens' => $usage->cacheReadInputTokens,
                'cache_write_input_tokens' => $usage->cacheWriteInputTokens,
                'reasoning_tokens' => $usage->reasoningTokens,
            ],
        ], fn (mixed $value): bool => $value !== null);

        if ($agent instanceof TracksAiUsage) {
            $context = array_merge($context, AiUsageRecorder::contextFor($agent));
            app(AiUsageRecorder::class)->record($agent, $usage, $meta);
        }

        BackgroundLogger::event('ai.turn.completed', $context);
    }

    public function failed(AgentFailed $event): void
    {
        $agent = $event->prompt->agent;

        $context = [
            'actor' => 'ai',
            'agent' => class_basename($agent),
            'invocation_id' => $event->invocationId,
        ];

        if ($agent instanceof TracksAiUsage) {
            $context = array_merge($context, AiUsageRecorder::contextFor($agent));
        }

        BackgroundLogger::failure('ai.turn.failed', $event->exception, $context);
    }
}
