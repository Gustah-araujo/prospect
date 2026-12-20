<?php

declare(strict_types=1);

namespace App\Ai\Contracts;

use App\Ai\AiUsageTarget;

/**
 * Implemented by agents whose turns can be attributed to a run-like row, so
 * the AI usage listener can persist tokens and cost per run.
 */
interface TracksAiUsage
{
    public function aiUsageTarget(): AiUsageTarget;
}
