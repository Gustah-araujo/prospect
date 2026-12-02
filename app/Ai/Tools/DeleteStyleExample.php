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
 * CONF-04: removes one style example by its id (the ids are listed in
 * the adjustment agent's instructions with the current values). Legacy
 * rows without an id are normalized inside the delete itself; an
 * unknown id refuses with a ValidationException — the SDK tool
 * convention surfaces it to the model as the tool result, so it can
 * re-ask which example the user wants removed instead of failing the
 * run.
 */
class DeleteStyleExample implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Remove um exemplo de estilo pelo id dele, conforme listado na configuração atual. Chame apenas quando o usuário pedir para remover um exemplo — os demais exemplos e campos ficam exatamente como estão.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{example_id: string} $data */
        $data = $request->validate([
            'example_id' => ['required', 'string'],
        ]);

        AgentConfigService::deleteStyleExample($this->user, $data['example_id']);

        return 'Exemplo de estilo removido com sucesso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'example_id' => $schema->string()->required()->description(
                'O id (uuid) do exemplo de estilo a remover, exatamente como listado na configuração atual do usuário.',
            ),
        ];
    }
}
