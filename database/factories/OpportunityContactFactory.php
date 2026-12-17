<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\OpportunityContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpportunityContact>
 */
class OpportunityContactFactory extends Factory
{
    protected $model = OpportunityContact::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'contact_id' => Contact::factory(),
            'role' => 'primary',
            'is_primary' => true,
        ];
    }
}
