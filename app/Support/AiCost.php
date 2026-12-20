<?php

declare(strict_types=1);

namespace App\Support;

use Laravel\Ai\Responses\Data\TextUsage;

/**
 * Estimated USD cost of one agent turn. Rates are per 1M tokens and live in
 * `config/ai.php` (`pricing`), keyed by model, with a `default` fallback.
 *
 * Cached input tokens are billed at their own rate and are a subset of the
 * reported input total, so the uncached remainder is charged separately to
 * avoid double counting.
 */
final class AiCost
{
    private const TOKENS_PER_RATE_UNIT = 1_000_000;

    public static function for(?string $model, TextUsage $usage): float
    {
        $rates = self::rates($model);

        $cost = $usage->uncachedInputTokens() * $rates['input']
            + ($usage->cacheReadInputTokens ?? 0) * $rates['cache_read']
            + ($usage->cacheWriteInputTokens ?? 0) * $rates['cache_write']
            + $usage->outputTokens * $rates['output'];

        return round($cost / self::TOKENS_PER_RATE_UNIT, 8);
    }

    /**
     * @return array{input: float, output: float, cache_read: float, cache_write: float}
     */
    private static function rates(?string $model): array
    {
        $pricing = config('ai.pricing');

        $rates = is_array($pricing) ? ($pricing[$model] ?? $pricing['default'] ?? null) : null;

        if (! is_array($rates)) {
            return ['input' => 0.0, 'output' => 0.0, 'cache_read' => 0.0, 'cache_write' => 0.0];
        }

        return [
            'input' => self::rate($rates, 'input'),
            'output' => self::rate($rates, 'output'),
            'cache_read' => self::rate($rates, 'cache_read'),
            'cache_write' => self::rate($rates, 'cache_write'),
        ];
    }

    /**
     * @param  array<mixed, mixed>  $rates
     */
    private static function rate(array $rates, string $key): float
    {
        $value = $rates[$key] ?? 0.0;

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
