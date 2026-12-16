<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\LeadMarkedPotential;
use App\Notifications\LeadMarkedPotentialEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lead cycle business rules (LEAD-01+): turning contacts into
 * pre-qualification leads and moving them through the agents' pipeline.
 * Static, repo-style service — no HTTP or controller concerns.
 */
class LeadCycleService
{
    /**
     * Hand the contact to the agents by creating its pre-qualification
     * lead (LEAD-01).
     *
     * A contact can hold at most one ACTIVE lead (nao_enriquecido or
     * enriquecido): when one already exists, nothing happens and null is
     * returned — no duplicates. Unchecking the flag never destroys an
     * existing lead (that is handled by the caller not calling this).
     *
     * The lead is titled after the contact, born in the "new" stage at the
     * END of the user's nao_enriquecido column, and stays out of the
     * funnel board (`scopeForBoard` excludes pre-qualification leads).
     */
    public static function createLeadFromContact(User $user, Contact $contact): ?Opportunity
    {
        return DB::transaction(function () use ($user, $contact): ?Opportunity {
            if ($contact->hasActiveLead()) {
                return null;
            }

            $position = $user->opportunities()
                ->where('lead_status', LeadCycleStatus::NotEnriched->value)
                ->count();

            return $contact->opportunities()->create([
                'user_id' => $user->id,
                'title' => $contact->name,
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::NotEnriched,
                'is_potential' => false,
                'position' => $position,
            ]);
        });
    }

    /**
     * Move a lead through the pre-qualification cycle (LEAD-03), in a
     * transaction, mirroring OpportunityService::moveTo mechanics on the
     * `lead_status` "columns":
     *
     * - Terminal leads (qualificado/reprovado) are frozen — a move attempt
     *   surfaces as a ValidationException (422) on the `cycle_status` key
     *   so the Inertia form errors flow works. The same guard rejects
     *   records that are not leads at all (plain funnel cards), which
     *   would otherwise be silently pulled into the cycle.
     * - Qualifying is the PROMOTION: the lead is compacted out of its
     *   origin column and appended at the END of the user's funnel "new"
     *   column (same append expression as OpportunityService::create),
     *   leaving `closed_at` untouched — qualifying is not a funnel
     *   terminal. The card lives from then on in the funnel board
     *   (scopeForBoard); it also stays visible, read-only, in the leads
     *   board's "qualificado" column so the decision remains auditable.
     * - Any other target compacts the origin column and shifts the target
     *   column around the requested insertion position. `reprovado` lands
     *   and stays: terminal in the leads view only.
     */
    public static function transition(Opportunity $lead, LeadCycleStatus $target, int $position): Opportunity
    {
        return DB::transaction(function () use ($lead, $target, $position): Opportunity {
            $current = $lead->lead_status;

            if ($current === null) {
                throw ValidationException::withMessages([
                    'cycle_status' => 'Somente leads podem ser movidos no ciclo.',
                ]);
            }

            if ($current->isTerminal()) {
                throw ValidationException::withMessages([
                    'cycle_status' => 'Lead qualificado ou reprovado não pode ser movido.',
                ]);
            }

            $origin = $current;

            // Origin-column compaction: leads below the moved one shift up.
            Opportunity::query()
                ->where('user_id', $lead->user_id)
                ->where('lead_status', $origin->value)
                ->whereKeyNot($lead->id)
                ->where('position', '>', $lead->position)
                ->decrement('position');

            if ($target === LeadCycleStatus::Qualified) {
                // Promotion: appended at the END of the funnel "new" column.
                $lead->lead_status = LeadCycleStatus::Qualified;
                $lead->stage = OpportunityStage::New;
                $lead->position = Opportunity::query()
                    ->where('user_id', $lead->user_id)
                    ->where('stage', OpportunityStage::New->value)
                    ->count();
                $lead->save();

                return $lead;
            }

            // Target-column shift: leads at/after the insertion point move
            // down.
            Opportunity::query()
                ->where('user_id', $lead->user_id)
                ->where('lead_status', $target->value)
                ->whereKeyNot($lead->id)
                ->where('position', '>=', $position)
                ->increment('position');

            $lead->lead_status = $target;
            $lead->position = $position;
            $lead->save();

            return $lead;
        });
    }

    /**
     * Flag a qualified funnel card as Potencial (LEAD-04): sets
     * `is_potential` and notifies the owner — the sync in-app bell
     * (database row) plus the queued e-mail twin (NOTIF-01) — all in one
     * transaction, so nothing lights up for a flag that failed to persist.
     * The database channel is sync on purpose (instant badge, no worker in
     * dev/E2E); the e-mail is queued (ShouldQueue, Phase-1 lesson: never
     * sync in the request).
     */
    public static function markPotential(Opportunity $opportunity, bool $sendEmail = true): void
    {
        DB::transaction(function () use ($opportunity, $sendEmail): void {
            $opportunity->forceFill(['is_potential' => true])->save();

            // Both notification payloads carry the contact name — load it
            // (soft-deleted contacts simply leave the name out).
            $opportunity->loadMissing('user', 'contact');

            $owner = $opportunity->user;

            // user_id is a non-null FK: every opportunity has its owner.
            assert($owner instanceof User);

            $owner->notify(new LeadMarkedPotential($opportunity));

            // The WhatsApp escalation sends its own, more specific e-mail
            // (WhatsappInterestEmail) instead of this generic one.
            if ($sendEmail) {
                $owner->notify(new LeadMarkedPotentialEmail($opportunity));
            }
        });
    }

    /**
     * Reject a qualified funnel card as lost (WA-06): force the terminal
     * `lost` stage, the `reprovado` cycle status, the close timestamp and the
     * agent's reason. Deliberately does NOT go through `transition`, which
     * refuses terminal leads (a qualified card is terminal in the cycle).
     */
    public static function rejectAsLost(Opportunity $lead, string $reason): void
    {
        $lead->stage = OpportunityStage::Lost;
        $lead->lead_status = LeadCycleStatus::Rejected;
        $lead->closed_at = now();
        $lead->lead_reason = $reason;
        $lead->save();
    }

    /**
     * Revert the Potencial flag (LEAD-04): a quiet flag-only change — no
     * notification is created for an unmark.
     */
    public static function unmarkPotential(Opportunity $opportunity): void
    {
        $opportunity->forceFill(['is_potential' => false])->save();
    }
}
