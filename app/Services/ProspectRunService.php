<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\ProspectAgent;
use App\Enums\ProspectRunStatus;
use App\Jobs\RunProspectAgentTurn;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orchestration of prospecting runs: creates the run, drives one agent turn
 * (resuming its stored conversation) and schedules the delayed re-checks
 * that wait for the scraper job to finish.
 */
class ProspectRunService
{
    public const START_MESSAGE = 'Inicie a prospecção: encontre a localização da cidade, crie o job no scraper e verifique o status.';

    public const RESUME_MESSAGE = 'Retome a prospecção: consulte o job do scraper e siga o roteiro conforme o status.';

    public const CHECK_DELAY_MINUTES = 1;

    /**
     * @param  list<string>  $keywords
     * @param  array<string, mixed>  $params
     */
    public function start(User $user, string $city, array $keywords, array $params = []): ProspectRun
    {
        $run = ProspectRun::query()->create([
            'user_id' => $user->id,
            'city' => trim($city),
            'keywords' => $keywords,
            'params' => $params,
            'status' => ProspectRunStatus::Running,
        ]);

        RunProspectAgentTurn::dispatch($run);

        return $run;
    }

    /**
     * Runs one agent turn against the run's stored conversation, persists
     * the conversation id and guarantees an awaiting run has a check queued.
     */
    public function runTurn(ProspectRun $run, string $message): void
    {
        $response = (new ProspectAgent($run))
            ->continueOrStart($run->conversation_id, as: $run->user)
            ->prompt($message, provider: 'opencode');

        if ($response->conversationId !== null && $response->conversationId !== $run->conversation_id) {
            $run->forceFill(['conversation_id' => $response->conversationId])->save();
        }

        $run->refresh();

        // A turn that ends without ever creating a scraper job cannot make
        // progress on its own (e.g. the agent could not reach the scraper):
        // fail loudly with the agent's answer instead of stalling as running.
        if (! $run->status->isTerminal() && $run->scraper_job_id === null) {
            $answer = trim((string) $response);

            $run->forceFill([
                'status' => ProspectRunStatus::Failed,
                'error' => $answer !== '' ? mb_substr($answer, 0, 1000) : 'O agente não iniciou o job do scraper.',
                'next_check_at' => null,
            ])->save();

            return;
        }

        $this->scheduleFallbackCheck($run);
    }

    /**
     * Schedules a delayed check 5 minutes from now. Returns the scheduled
     * time, or null when the run cannot/needs not be scheduled (terminal,
     * no scraper job yet, or a future check already queued).
     */
    public function scheduleCheck(ProspectRun $run): ?Carbon
    {
        $next = DB::transaction(function () use ($run): ?Carbon {
            $fresh = ProspectRun::query()->whereKey($run->id)->lockForUpdate()->first();

            if (! $fresh instanceof ProspectRun || $fresh->status->isTerminal()) {
                return null;
            }

            if ($fresh->scraper_job_id === null) {
                return null;
            }

            if ($fresh->next_check_at !== null && $fresh->next_check_at->isFuture()) {
                return null;
            }

            $nextCheck = now()->addMinutes(self::CHECK_DELAY_MINUTES);
            $fresh->forceFill([
                'status' => ProspectRunStatus::AwaitingScrape,
                'next_check_at' => $nextCheck,
            ])->save();

            return $nextCheck;
        });

        if ($next !== null) {
            $run->refresh();
            RunProspectAgentTurn::dispatch($run)->delay($next);
        }

        return $next;
    }

    /**
     * Safety net: if the agent started/polled a job but ended its turn
     * without scheduling the next check, the orchestrator schedules it.
     * A `next_check_at` in the past is a stale value the turn consumed (or
     * never replaced) — without this, the run stays awaiting the scraper
     * forever with no further check queued.
     */
    private function scheduleFallbackCheck(ProspectRun $run): void
    {
        $run->refresh();

        if ($run->status->isTerminal() || $run->scraper_job_id === null) {
            return;
        }

        if ($run->next_check_at === null || ! $run->next_check_at->isFuture()) {
            $this->scheduleCheck($run);
        }
    }
}
