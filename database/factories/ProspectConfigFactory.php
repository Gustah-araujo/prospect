<?php

namespace Database\Factories;

use App\Models\ProspectConfig;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProspectConfig>
 */
class ProspectConfigFactory extends Factory
{
    protected $model = ProspectConfig::class;

    public function definition(): array
    {
        return [
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas', 'restaurantes'],
            'params' => [
                'depth' => 5,
                'email' => true,
                'fast_mode' => false,
                'extra_reviews' => false,
                'max_time' => 600,
                'lang' => 'pt',
            ],
        ];
    }

    /**
     * Attach the config to the given owner.
     */
    public function forUser(User $user): static
    {
        return $this->for($user);
    }
}
