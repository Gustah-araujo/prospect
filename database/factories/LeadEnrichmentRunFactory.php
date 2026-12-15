<?php

namespace Database\Factories;

use App\Enums\LeadEnrichmentRunStatus;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadEnrichmentRun>
 */
class LeadEnrichmentRunFactory extends Factory
{
    protected $model = LeadEnrichmentRun::class;

    public function definition(): array
    {
        return [
            'status' => LeadEnrichmentRunStatus::Running,
            'attempts' => 1,
            'started_at' => now(),
        ];
    }

    /**
     * Attach the run to the given lead, mirroring its owner and contact.
     */
    public function forOpportunity(Opportunity $opportunity): static
    {
        return $this->for($opportunity)->state(fn () => [
            'user_id' => $opportunity->user_id,
            'contact_id' => $opportunity->contact_id,
        ]);
    }
}
