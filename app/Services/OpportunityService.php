<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OpportunityStage;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pure business rules for opportunities — no HTTP or controller concerns.
 */
class OpportunityService
{
    /**
     * New cards are born in the "New" stage at the end of that column
     * (position = amount of cards already in it, 0-based).
     *
     * @param  array<string, mixed>  $data  Validated opportunity attributes
     */
    public static function create(User $user, array $data): Opportunity
    {
        return DB::transaction(function () use ($user, $data): Opportunity {
            $data['stage'] = OpportunityStage::New->value;
            $data['position'] = $user->opportunities()
                ->where('stage', OpportunityStage::New->value)
                ->count();

            return $user->opportunities()->create($data);
        });
    }

    /**
     * Move a card between (or inside) columns in a transaction:
     *
     * - A terminal card cannot go back to an open stage — surfaced as a
     *   ValidationException (422) so the Inertia form errors flow works.
     * - The origin column is compacted (cards below shift up) and the target
     *   column is shifted down from the requested insertion position.
     * - Entering a terminal stage stamps `closed_at`; leaving one never
     *   happens (guard above), but a non-terminal target always clears it.
     */
    public static function moveTo(Opportunity $opportunity, OpportunityStage $target, int $position): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $target, $position): Opportunity {
            if ($opportunity->stage->isTerminal() && $opportunity->stage !== $target) {
                throw ValidationException::withMessages([
                    'stage' => 'Oportunidade fechada não pode retornar ao funil.',
                ]);
            }

            $origin = $opportunity->stage;

            if ($origin !== $target) {
                Opportunity::query()
                    ->where('user_id', $opportunity->user_id)
                    ->where('stage', $origin)
                    ->whereKeyNot($opportunity->id)
                    ->where('position', '>', $opportunity->position)
                    ->decrement('position');
            }

            Opportunity::query()
                ->where('user_id', $opportunity->user_id)
                ->where('stage', $target)
                ->whereKeyNot($opportunity->id)
                ->where('position', '>=', $position)
                ->increment('position');

            $opportunity->stage = $target;
            $opportunity->position = $position;
            $opportunity->closed_at = $target->isTerminal()
                ? ($opportunity->closed_at ?? now())
                : null;
            $opportunity->save();

            return $opportunity;
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated opportunity attributes
     */
    public static function update(Opportunity $opportunity, array $data): Opportunity
    {
        $opportunity->update($data);

        return $opportunity->refresh();
    }

    /**
     * Soft delete: the board keeps the card out of the user's view.
     */
    public static function delete(Opportunity $opportunity): void
    {
        $opportunity->delete();
    }
}
