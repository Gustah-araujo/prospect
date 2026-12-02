<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\LeadSimulation;
use App\Models\User;
use App\Services\ChatPendingService;
use App\Services\ConfigAdjustmentService;
use App\Services\LeadSimulationService;
use App\Services\OnboardingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use InvalidArgumentException;
use Throwable;

/**
 * One queued agent turn. Onboarding/adjustment keep their shared chat window;
 * simulation and simulation-persona operate on the injected LeadSimulation and
 * close that conversation's own window in `finally` on success or failure.
 */
class ProcessAgentChatTurn implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Above the provider's own 120s budget, so the turn gets its full chance. */
    public int $timeout = 130;

    /**
     * The first three arguments remain compatible with onboarding/adjustment.
     * Simulation modes pass their row fourth; persona turns use an empty message.
     */
    public function __construct(
        public User $user,
        public string $message,
        public string $mode,
        public ?LeadSimulation $simulation = null,
        public ?string $niche = null,
    ) {}

    public function handle(
        OnboardingService $onboarding,
        ConfigAdjustmentService $adjustment,
        LeadSimulationService $simulation,
    ): void {
        try {
            match ($this->mode) {
                'onboarding' => $onboarding->chatTurn($this->user, $this->message),
                'adjustment' => $adjustment->chatTurn($this->user, $this->message),
                'simulation' => $simulation->chatTurn($this->simulationModel(), $this->message),
                'simulation-persona' => $simulation->runPersonaTurn($this->simulationModel(), $this->niche),
                default => throw new InvalidArgumentException("Unknown chat mode [{$this->mode}]."),
            };
        } catch (Throwable $e) {
            report($e);
        } finally {
            if ($this->isSimulationMode()) {
                if ($this->simulation !== null) {
                    $simulation->clearPending($this->simulation);
                }
            } else {
                ChatPendingService::clear($this->user);
            }
        }
    }

    private function simulationModel(): LeadSimulation
    {
        if ($this->simulation === null) {
            throw new InvalidArgumentException("Chat mode [{$this->mode}] requires a lead simulation.");
        }

        return $this->simulation;
    }

    private function isSimulationMode(): bool
    {
        return in_array($this->mode, ['simulation', 'simulation-persona'], true);
    }
}
