<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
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
     *   terminal. From there on the card lives in the funnel board
     *   (scopeForBoard) and leaves the leads board.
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
}
