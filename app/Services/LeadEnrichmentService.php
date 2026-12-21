<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\LeadEnrichmentAgent;
use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Jobs\EnrichLeadJob;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orchestration of the lead enrichment agent: a FIFO queue of runs, one
 * global slot at a time. `enqueue*` appends a `pending` run for the next
 * cold lead (one per call), `dispatchNext` starts the oldest pending run
 * when the slot is free, and the job drains the queue when it finishes.
 * Retries are decided here too, by re-enqueueing a lead whose previous
 * runs failed, up to the configured attempt budget.
 */
class LeadEnrichmentService
{
    public const START_MESSAGE = 'Investigue este lead e decida, com parcimônia, se ele faz sentido para o usuário.';

    /**
     * Queue the next cold lead (one run per call), scoped to one owner when
     * given. The run is created `pending`; the scheduler/drain decides when
     * it starts. Returns null when no eligible lead exists.
     */
    public function enqueueNext(?User $user = null): ?LeadEnrichmentRun
    {
        return DB::transaction(function () use ($user): ?LeadEnrichmentRun {
            $this->failStaleRuns();

            $lead = $this->nextLead($user);

            if (! $lead instanceof Opportunity) {
                return null;
            }

            return $this->createPendingRun($lead);
        });
    }

    /**
     * Queue one specific lead (the card "Enriquecer" action). Same
     * eligibility rules as the global queue; a lead that already waits or
     * runs is never queued twice.
     */
    public function enqueueFor(Opportunity $lead): ?LeadEnrichmentRun
    {
        return DB::transaction(function () use ($lead): ?LeadEnrichmentRun {
            $this->failStaleRuns();

            if (! $this->isEnrichable($lead)) {
                return null;
            }

            return $this->createPendingRun($lead);
        });
    }

    /**
     * Start the oldest pending run when the global slot is free. A pending
     * run whose lead is no longer cold is cancelled and the next one is
     * tried. Returns the started run, or null when busy/idle.
     */
    public function dispatchNext(): ?LeadEnrichmentRun
    {
        $run = DB::transaction(function (): ?LeadEnrichmentRun {
            $this->failStaleRuns();

            if (LeadEnrichmentRun::query()->active()->exists()) {
                return null;
            }

            $pending = LeadEnrichmentRun::query()
                ->pending()
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            foreach ($pending as $candidate) {
                if (! $this->isStillCold($candidate)) {
                    $candidate->forceFill([
                        'status' => LeadEnrichmentRunStatus::Cancelled->value,
                        'finished_at' => now(),
                        'error' => 'Lead não está mais elegível para enriquecimento.',
                    ])->save();

                    continue;
                }

                $candidate->forceFill([
                    'status' => LeadEnrichmentRunStatus::Running->value,
                    'started_at' => now(),
                ])->save();

                return $candidate;
            }

            return null;
        });

        // Dispatched OUTSIDE the transaction: on the sync queue the job
        // re-reads the run, which must already be committed as `running`.
        if ($run instanceof LeadEnrichmentRun) {
            EnrichLeadJob::dispatch($run);
        }

        return $run;
    }

    /**
     * Run one enrichment turn against the run's stored conversation.
     */
    public function run(LeadEnrichmentRun $run): void
    {
        $run = LeadEnrichmentRun::query()->whereKey($run->id)->first();

        if (! $run instanceof LeadEnrichmentRun || $run->status !== LeadEnrichmentRunStatus::Running) {
            return;
        }

        $response = (new LeadEnrichmentAgent($run))
            ->continueOrStart($run->conversation_id, as: $run->user)
            ->prompt(self::START_MESSAGE, provider: 'opencode');

        if ($response->conversationId !== null && $response->conversationId !== $run->conversation_id) {
            $run->forceFill(['conversation_id' => $response->conversationId])->save();
        }

        $run->refresh();

        if ($run->findings === null) {
            // The turn produced an answer but no enrichment: fail loudly so
            // the scheduler can retry instead of silently burning the lead.
            $run->forceFill([
                'status' => LeadEnrichmentRunStatus::Failed,
                'finished_at' => now(),
                'error' => 'O agente não concluiu o enriquecimento.',
            ])->save();

            return;
        }

        $this->ensureTransition($run);

        $run->forceFill([
            'status' => $this->statusFor($run),
            'finished_at' => now(),
            'error' => null,
        ])->save();
    }

    /**
     * The agent is instructed to call TransitionLead after SaveEnrichment, but
     * a weaker model may stop right after saving the dossier. When the lead is
     * still cold, apply the recorded verdict so a completed investigation is
     * never left stuck in "nao_enriquecido" with no decision.
     */
    private function ensureTransition(LeadEnrichmentRun $run): void
    {
        $lead = Opportunity::query()->whereKey($run->opportunity_id)->first();

        if (! $lead instanceof Opportunity) {
            return;
        }

        if ($lead->lead_status !== LeadCycleStatus::NotEnriched) {
            return;
        }

        $findings = $run->findings;
        $verdict = $findings['verdict'] ?? null;

        $target = match ($verdict) {
            'faz_sentido' => LeadCycleStatus::Qualified,
            'nao_faz_sentido' => LeadCycleStatus::Rejected,
            default => null,
        };

        if (! $target instanceof LeadCycleStatus) {
            return;
        }

        $summary = isset($findings['summary']) && is_string($findings['summary'])
            ? trim($findings['summary'])
            : '';

        $reason = $summary !== ''
            ? mb_substr($summary, 0, 1000)
            : 'Decisão aplicada a partir do veredito do enriquecimento.';

        $position = Opportunity::query()
            ->where('user_id', $lead->user_id)
            ->where('lead_status', $target->value)
            ->count();

        LeadCycleService::transition($lead, $target, $position);

        $lead->forceFill(['lead_reason' => $reason])->save();
    }

    /**
     * A `pending` run for the lead, counting this as the next attempt.
     */
    private function createPendingRun(Opportunity $lead): LeadEnrichmentRun
    {
        return LeadEnrichmentRun::query()->create([
            'user_id' => $lead->user_id,
            'opportunity_id' => $lead->id,
            'contact_id' => $lead->contact_id,
            'status' => LeadEnrichmentRunStatus::Pending,
            'attempts' => $this->attemptsFor($lead),
            'started_at' => null,
            'finished_at' => null,
        ]);
    }

    /**
     * Whether the lead still satisfies every enrichment rule (cold, live
     * contact, owner config completed, retry budget, daily cap) and is not
     * already waiting/running.
     */
    private function isEnrichable(Opportunity $lead): bool
    {
        return $this->enrichableQuery()
            ->whereKey($lead->id)
            ->exists();
    }

    /**
     * Dispatch-time guard: the lead must still be cold with a live contact.
     * Deliberately does not reuse `enrichableQuery` — the run itself is
     * pending, which that query excludes.
     */
    private function isStillCold(LeadEnrichmentRun $run): bool
    {
        $lead = Opportunity::query()->whereKey($run->opportunity_id)->first();

        return $lead instanceof Opportunity
            && $lead->lead_status === LeadCycleStatus::NotEnriched
            && $lead->contact()->exists();
    }

    /**
     * Cold leads eligible for (re)enrichment: owned by a user with a
     * completed agent config, with a live contact, under the retry budget
     * and the daily cap, and never one that already waits or runs.
     *
     * @return Builder<Opportunity>
     */
    private function enrichableQuery(?User $user = null): Builder
    {
        $query = Opportunity::query()
            ->where('lead_status', LeadCycleStatus::NotEnriched->value)
            ->whereHas('contact')
            ->whereHas('user.agentConfig', fn (Builder $config) => $config
                ->whereNotNull('config_completed_at'))
            // One run per lead at a time: a lead already queued or running is
            // never claimed again.
            ->whereNotIn('id', function ($runs): void {
                $runs->select('opportunity_id')
                    ->from('lead_enrichment_runs')
                    ->whereIn('status', [
                        LeadEnrichmentRunStatus::Pending->value,
                        LeadEnrichmentRunStatus::Running->value,
                    ]);
            })
            // Retry budget: a lead already attempted `max_attempts` times is
            // left alone until a human intervenes.
            ->whereRaw(
                '(select count(*) from lead_enrichment_runs '
                .'where lead_enrichment_runs.opportunity_id = opportunities.id '
                .'and lead_enrichment_runs.status = ?) < ?',
                [LeadEnrichmentRunStatus::Failed->value, $this->maxAttempts()],
            );

        if ($user !== null) {
            $query->where('user_id', $user->id);
        }

        $cap = config('lead_enrichment.daily_cap_per_user');

        if (is_int($cap)) {
            $query->whereRaw(
                '(select count(*) from lead_enrichment_runs '
                .'where lead_enrichment_runs.user_id = opportunities.user_id '
                .'and lead_enrichment_runs.created_at >= ?) < ?',
                [Carbon::today(), $cap],
            );
        }

        return $query;
    }

    /**
     * The oldest cold lead that still has retry budget. When `$user` is
     * given the search is scoped to that owner (the Agents screen button).
     */
    private function nextLead(?User $user = null): ?Opportunity
    {
        return $this->enrichableQuery($user)
            ->orderBy('position')
            ->orderBy('id')
            ->first();
    }

    /**
     * Close runs whose job died mid-turn so the global slot is freed.
     */
    private function failStaleRuns(): void
    {
        LeadEnrichmentRun::query()
            ->active()
            ->where('started_at', '<', now()->subMinutes($this->staleMinutes()))
            ->update([
                'status' => LeadEnrichmentRunStatus::Failed->value,
                'finished_at' => now(),
                'error' => 'Tempo limite do enriquecimento excedido.',
            ]);
    }

    /**
     * Failed attempts + this new one, capped by the retry budget.
     *
     * @return int<1, max>
     */
    private function attemptsFor(Opportunity $lead): int
    {
        $failed = LeadEnrichmentRun::query()
            ->where('opportunity_id', $lead->id)
            ->where('status', LeadEnrichmentRunStatus::Failed->value)
            ->count();

        return $failed + 1;
    }

    /**
     * Mirror the lead cycle outcome onto the run status.
     *
     * @return LeadEnrichmentRunStatus::Enriched|LeadEnrichmentRunStatus::Qualified|LeadEnrichmentRunStatus::Rejected
     */
    private function statusFor(LeadEnrichmentRun $run): LeadEnrichmentRunStatus
    {
        // Read a FRESH copy: tools may have cached the pre-transition lead on
        // the run instance passed to the agent.
        // `value()` still applies the model cast, so accept both shapes.
        $value = Opportunity::query()->whereKey($run->opportunity_id)->value('lead_status');

        if ($value instanceof LeadCycleStatus) {
            $leadStatus = $value;
        } else {
            $leadStatus = is_string($value) ? LeadCycleStatus::tryFrom($value) : null;
        }

        return match ($leadStatus) {
            LeadCycleStatus::Qualified => LeadEnrichmentRunStatus::Qualified,
            LeadCycleStatus::Rejected => LeadEnrichmentRunStatus::Rejected,
            default => LeadEnrichmentRunStatus::Enriched,
        };
    }

    /**
     * @return int<1, max>
     */
    private function maxAttempts(): int
    {
        $value = config('lead_enrichment.max_attempts', 3);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 3;
    }

    private function staleMinutes(): int
    {
        $value = config('lead_enrichment.stale_minutes', 6);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 6;
    }
}
