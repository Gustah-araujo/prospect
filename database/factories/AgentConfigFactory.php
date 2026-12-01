<?php

namespace Database\Factories;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentConfig>
 */
class AgentConfigFactory extends Factory
{
    protected $model = AgentConfig::class;

    /**
     * Default state: onboarding identity not filled yet (incomplete config).
     */
    public function definition(): array
    {
        return [
            'service_description' => null,
            'niches' => null,
            'tone_summary' => null,
        ];
    }

    /**
     * Completed onboarding identity: the three required fields filled and
     * the completion timestamp set.
     */
    public function completed(): static
    {
        return $this->state([
            'service_description' => 'Criação de sites institucionais para pequenos negócios.',
            'niches' => 'Clínicas, restaurantes e escritórios de advocacia.',
            'tone_summary' => 'Consultivo, direto e sem jargão técnico.',
            'config_completed_at' => now(),
        ]);
    }

    /**
     * Attach the config to the given owner.
     */
    public function forUser(User $user): static
    {
        return $this->for($user);
    }
}
