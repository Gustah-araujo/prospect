<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\AiRunType;

/**
 * Where an AI turn's usage should be accumulated: the run-like row that owns
 * the turn, its owner and the provider conversation id when there is one.
 */
final readonly class AiUsageTarget
{
    public function __construct(
        public AiRunType $runType,
        public string $runId,
        public int $userId,
        public ?string $conversationId = null,
    ) {}
}
