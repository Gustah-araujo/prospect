<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LeadSimulation;
use App\Models\User;

class LeadSimulationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, LeadSimulation $simulation): bool
    {
        return $simulation->user_id === $user->id;
    }

    public function update(User $user, LeadSimulation $simulation): bool
    {
        return $simulation->user_id === $user->id;
    }

    public function delete(User $user, LeadSimulation $simulation): bool
    {
        return $simulation->user_id === $user->id;
    }
}
