<?php

namespace Database\Factories;

use App\Enums\OpportunityStage;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    protected $model = Opportunity::class;

    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'stage' => OpportunityStage::New,
            'value' => fake()->optional()->randomFloat(2, 100, 50000),
            'position' => 0,
        ];
    }

    /**
     * Attach the opportunity to the given contact and its owner.
     */
    public function forContact(Contact $contact): static
    {
        return $this
            ->for($contact)
            ->state(fn () => ['user_id' => $contact->user_id]);
    }

    /**
     * Attach the opportunity to the given owner.
     */
    public function forUser(User $user): static
    {
        return $this->for($user);
    }
}
