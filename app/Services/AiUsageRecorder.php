<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\AiUsageTarget;
use App\Ai\Contracts\TracksAiUsage;
use App\Enums\AiRunType;
use App\Models\LeadEnrichmentRun;
use App\Models\LeadSimulation;
use App\Models\ProspectRun;
use App\Models\WhatsappConversation;
use App\Support\AiCost;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;

/**
 * Accumulates the tokens and estimated cost of one AI turn onto the run-like
 * row that owns it. The log keeps the per-turn detail; these columns make the
 * totals queryable (per user, run, day, model) without an external store.
 */
class AiUsageRecorder
{
    public function record(TracksAiUsage $agent, TextUsage $usage, ?Meta $meta): void
    {
        $target = $agent->aiUsageTarget();
        $model = $this->modelFor($target->runType);

        /** @var class-string<Model> $model */
        $updates = [
            'tokens_in' => self::raw('tokens_in + '.$usage->inputTokens),
            'tokens_out' => self::raw('tokens_out + '.$usage->outputTokens),
            'cache_read_tokens' => self::raw('cache_read_tokens + '.($usage->cacheReadInputTokens ?? 0)),
            'cache_write_tokens' => self::raw('cache_write_tokens + '.($usage->cacheWriteInputTokens ?? 0)),
            'reasoning_tokens' => self::raw('reasoning_tokens + '.($usage->reasoningTokens ?? 0)),
            'cost_usd' => self::raw('cost_usd + '.number_format(AiCost::for($meta?->model, $usage), 8, '.', '')),
            'last_turn_at' => now(),
        ];

        // WhatsApp conversations already count turns in
        // WhatsappConversationService; counting here too would double them.
        if ($target->runType !== AiRunType::WhatsappConversation) {
            $updates['turn_count'] = self::raw('turn_count + 1');
        }

        $model::query()->whereKey($target->runId)->update($updates);
    }

    /**
     * Build a SQL increment expression. The column is a fixed literal and the
     * amount is always an int/number_format output, so the concatenation is safe.
     */
    private static function raw(string $expression): Expression
    {
        /** @phpstan-ignore argument.type */
        return DB::raw($expression);
    }

    /**
     * @return class-string<Model>
     */
    private function modelFor(AiRunType $type): string
    {
        return match ($type) {
            AiRunType::ProspectRun => ProspectRun::class,
            AiRunType::LeadEnrichmentRun => LeadEnrichmentRun::class,
            AiRunType::WhatsappConversation => WhatsappConversation::class,
            AiRunType::LeadSimulation => LeadSimulation::class,
        };
    }

    /**
     * The context fields the AI listeners share with the background log.
     *
     * @return array<string, mixed>
     */
    public static function contextFor(TracksAiUsage $agent): array
    {
        return self::targetContext($agent->aiUsageTarget());
    }

    /**
     * @return array<string, mixed>
     */
    public static function targetContext(AiUsageTarget $target): array
    {
        return array_filter([
            'run_type' => $target->runType->value,
            'run_id' => $target->runId,
            'user_id' => $target->userId,
            'conversation_id' => $target->conversationId,
        ], fn (mixed $value): bool => $value !== null);
    }
}
