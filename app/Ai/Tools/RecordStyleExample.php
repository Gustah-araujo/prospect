<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * ONB-02: records each style example (simulated lead scenario + how the
 * user actually answered) the agent collects during the simulation.
 */
class RecordStyleExample implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Registra um exemplo de estilo de atendimento: o cenário simulado (a persona do lead, o contexto e a dúvida) e a resposta que o usuário deu a esse lead. Chame imediatamente após cada resposta do usuário em um cenário de simulação.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{scenario: string, response: string} */
        $data = $request->validate([
            'scenario' => ['required', 'string'],
            'response' => ['required', 'string'],
        ]);

        AgentConfigService::recordStyleExample(
            $this->user,
            $data['scenario'],
            $data['response'],
        );

        return 'Exemplo de estilo registrado.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scenario' => $schema->string()->required()->description(
                'Descrição curta em português do cenário simulado: o nome da persona, o contexto e a dúvida ou reação do lead.',
            ),
            'response' => $schema->string()->required()->description(
                'A resposta que o usuário deu ao lead no cenário, exatamente como ele respondeu.',
            ),
        ];
    }
}
