<?php

namespace Database\Factories;

use App\Models\Opportunity;
use App\Models\OpportunityNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpportunityNote>
 */
class OpportunityNoteFactory extends Factory
{
    protected $model = OpportunityNote::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'opportunity_id' => Opportunity::factory(),
            'author' => OpportunityNote::AUTHOR_AGENT,
            'body' => fake()->sentence(),
        ];
    }
}
