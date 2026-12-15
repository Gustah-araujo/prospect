<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Services\ProspectRunService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * One queued turn of the prospecting agent. The first turn starts the flow;
 * delayed dispatches (5 minutes later) resume the same conversation to check
 * the scraper job again.
 */
class RunProspectAgentTurn implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 130;

    public function __construct(public ProspectRun $run) {}

    public function handle(ProspectRunService $service): void
    {
        try {
            $run = $this->run->fresh();

            if (! $run instanceof ProspectRun || $run->status->isTerminal()) {
                return;
            }

            $message = $run->conversation_id === null
                ? ProspectRunService::START_MESSAGE
                : ProspectRunService::RESUME_MESSAGE;

            $service->runTurn($run, $message);
        } catch (Throwable $exception) {
            report($exception);

            ProspectRun::query()->whereKey($this->run->id)->update([
                'status' => ProspectRunStatus::Failed->value,
                'error' => $exception->getMessage(),
                'next_check_at' => null,
            ]);
        }
    }
}
