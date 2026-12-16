<?php

namespace Database\Factories;

use App\Enums\WhatsappIntegration;
use App\Enums\WhatsappNumberStatus;
use App\Models\User;
use App\Models\WhatsappNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappNumber>
 */
class WhatsappNumberFactory extends Factory
{
    protected $model = WhatsappNumber::class;

    /**
     * Default state: instância criada, aguardando o escaneamento do QR code.
     */
    public function definition(): array
    {
        return [
            'label' => 'WhatsApp pessoal',
            'instance_name' => 'prospect-'.fake()->unique()->numberBetween(1, 100000).'-'.fake()->uuid(),
            'integration' => WhatsappIntegration::Baileys,
            'status' => WhatsappNumberStatus::Pending,
            'remote_number' => null,
            'connected_at' => null,
        ];
    }

    /**
     * Instância conectada: número real descoberto e timestamp de conexão.
     */
    public function connected(): static
    {
        return $this->state([
            'status' => WhatsappNumberStatus::Connected,
            'remote_number' => fake()->numerify('55###########'),
            'connected_at' => now(),
        ]);
    }

    /**
     * Attach the number to the given owner.
     */
    public function forUser(User $user): static
    {
        return $this->for($user);
    }
}
