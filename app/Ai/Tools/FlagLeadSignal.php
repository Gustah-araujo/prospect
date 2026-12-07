<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\LeadSignal;
use App\Models\LeadSimulation;
use App\Services\LeadSimulationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Records the qualification signal observed in the simulated lead's replies.
 */
class FlagLeadSignal implements Tool
{
    public function __construct(public LeadSimulation $simulation) {}

    public function description(): Stringable|string
    {
        return 'Registra um sinal de qualificação observado no lead da simulação: interesse, qualificado ou nao_interessado, com um trecho curto da conversa que justifique a escolha.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{signal: string, excerpt?: string|null} $data */
        $data = $request->validate([
            'signal' => ['required', 'string', Rule::enum(LeadSignal::class)],
            'excerpt' => ['nullable', 'string'],
        ]);

        app(LeadSimulationService::class)->recordSignal(
            $this->simulation,
            $data['signal'],
            $data['excerpt'] ?? null,
        );

        return "Sinal de lead registrado: {$data['signal']}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'signal' => $schema->string()->required()->enum(LeadSignal::class)->description(
                'Sinal observado: interesse para curiosidade genuína, qualificado para intenção clara de avançar e aderência aos nichos, ou nao_interessado para rejeição.',
            ),
            'excerpt' => $schema->string()->nullable()->description(
                'Trecho curto da conversa, em português, que evidencia o sinal registrado.',
            ),
        ];
    }
}
