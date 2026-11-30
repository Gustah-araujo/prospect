<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Opportunity;
use App\Models\User;

/**
 * Defense-in-depth: controller routes resolve models THROUGH the owner's
 * relation (cross-user UUID → 404), so these checks are a second line of
 * defense (same strategy as ContactPolicy).
 */
class OpportunityPolicy
{
    public function view(User $user, Opportunity $opportunity): bool
    {
        return $opportunity->user_id === $user->id;
    }

    public function update(User $user, Opportunity $opportunity): bool
    {
        return $opportunity->user_id === $user->id;
    }

    public function delete(User $user, Opportunity $opportunity): bool
    {
        return $opportunity->user_id === $user->id;
    }
}
