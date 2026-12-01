<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
}
