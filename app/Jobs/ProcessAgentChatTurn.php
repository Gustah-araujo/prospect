<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\ChatPendingService;
use App\Services\ConfigAdjustmentService;
use App\Services\OnboardingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use InvalidArgumentException;
use Throwable;

/**
 * One queued chat turn (onboarding or adjustment): the LLM call runs
 * OUT of the request — the controller only opens the pending window
 * and dispatches, the page polls until this job clears it.
 *
 * The pending window closes in a `finally` (success or failure): a
 * worker that dies mid-turn is also unblocked by the render-side
 * stale window (see ChatPendingService). A failure is reported
 * first — never silent (the 402 lesson) — and the job then dies
 * clean: the user-facing failure arrives through the polling, not
 * from this side.
 */
class ProcessAgentChatTurn implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Above the provider's own 120s budget (OPENCODE_TIMEOUT): the
     * worker may reap the job, but only after the turn had its full
     * chance. The dev worker runs with --timeout=0 (see the composer
     * dev script) so it does not cut a real turn short either.
     */
    public int $timeout = 130;

    public function __construct(
        public User $user,
        public string $message,
        public string $mode,
    ) {}

    /**
     * Resolve the chat that owns the turn and run it through the
     * service's normal pipeline (SDK conversation storage included —
     * the scripted fake runs here exactly as it ran in the request).
     */
    public function handle(OnboardingService $onboarding, ConfigAdjustmentService $adjustment): void
    {
        try {
            match ($this->mode) {
                'onboarding' => $onboarding->chatTurn($this->user, $this->message),
                'adjustment' => $adjustment->chatTurn($this->user, $this->message),
                default => throw new InvalidArgumentException("Unknown chat mode [{$this->mode}]."),
            };
        } catch (Throwable $e) {
            report($e);
        } finally {
            ChatPendingService::clear($this->user);
        }
    }
}
