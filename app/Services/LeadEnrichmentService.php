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
 * Orchestration of the lead enrichment agent: claims the next cold lead
 * (one global run at a time), drives its single agent turn and records the
 * outcome. Retries are decided here, by re-claiming a lead whose previous
 * runs failed, up to the configured attempt budget.
 */
class LeadEnrichmentService
{
    public const START_MESSAGE = 'Investigue este lead e decida, com parcimônia, se ele faz sentido para o usuário.';

    /**
     * Claim and dispatch the next cold lead, or null when a run is already
     * active / no eligible lead exists.
     */
    public function scheduleNext(): ?LeadEnrichmentRun
    {
        $run = DB::transaction(fn (): ?LeadEnrichmentRun => $this->claimNext());

        if ($run instanceof LeadEnrichmentRun) {
            EnrichLeadJob::dispatch($run);
        }

        return $run;
    }

    /**
     * Same as scheduleNext, scoped to one owner: the Agents screen button
     * dispatches the user's own next cold lead instead of a global one.
     */
    public function scheduleNextFor(User $user): ?LeadEnrichmentRun
    {
        $run = DB::transaction(fn (): ?LeadEnrichmentRun => $this->claimNext($user));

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
     * Atomically claim the next eligible lead, marking the run as running.
     * When `$user` is given the search is scoped to that owner (the Agents
     * screen button dispatches the user's own next cold lead).
     */
    private function claimNext(?User $user = null): ?LeadEnrichmentRun
    {
        $this->failStaleRuns();

        if (LeadEnrichmentRun::query()->active()->exists()) {
            return null;
        }

        $lead = $this->nextLead($user);

        if (! $lead instanceof Opportunity) {
            return null;
        }

        return LeadEnrichmentRun::query()->create([
            'user_id' => $lead->user_id,
            'opportunity_id' => $lead->id,
            'contact_id' => $lead->contact_id,
            'status' => LeadEnrichmentRunStatus::Running,
            'attempts' => $this->attemptsFor($lead),
            'started_at' => now(),
        ]);
    }

    /**
     * The oldest cold lead that still has retry budget, belongs to a user with
     * a completed agent config, and is not soft-deleted. When `$user` is given
     * the search is scoped to that owner (the Agents screen button).
     */
    private function nextLead(?User $user = null): ?Opportunity
    {
        $query = Opportunity::query()
            ->where('lead_status', LeadCycleStatus::NotEnriched->value)
            ->whereHas('contact')
            ->whereHas('user.agentConfig', fn (Builder $config) => $config
                ->whereNotNull('config_completed_at'));

        if ($user !== null) {
            $query->where('user_id', $user->id);
        }

        $query
            // Retry budget: a lead already attempted `max_attempts` times is
            // left alone until a human intervenes.
            ->whereRaw(
                '(select count(*) from lead_enrichment_runs '
                .'where lead_enrichment_runs.opportunity_id = opportunities.id '
                .'and lead_enrichment_runs.status = ?) < ?',
                [LeadEnrichmentRunStatus::Failed->value, $this->maxAttempts()],
            )
            ->orderBy('position')
            ->orderBy('id');

        $cap = config('lead_enrichment.daily_cap_per_user');

        if (is_int($cap)) {
            $query->whereRaw(
                '(select count(*) from lead_enrichment_runs '
                .'where lead_enrichment_runs.user_id = opportunities.user_id '
                .'and lead_enrichment_runs.created_at >= ?) < ?',
                [Carbon::today(), $cap],
            );
        }

        return $query->first();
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
