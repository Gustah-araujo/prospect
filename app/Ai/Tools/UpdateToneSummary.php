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
 * CONF-04: updates ONLY the tone summary of the user's agent identity.
 * An adjustment never rewrites fields the user did not ask to change.
 */
class UpdateToneSummary implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Atualiza somente o tom de conversa do agente do usuário. Chame apenas quando o usuário pedir para mudar o tom — os demais campos ficam exatamente como estão.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{tone_summary: string} $data */
        $data = $request->validate([
            'tone_summary' => ['required', 'string'],
        ]);

        AgentConfigService::updateToneSummary($this->user, $data['tone_summary']);

        return 'Tom de conversa atualizado com sucesso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tone_summary' => $schema->string()->required()->description(
                'O novo resumo em português do tom de conversa que o agente deve usar com os leads: formalidade, objetividade, proximidade, uso de emojis etc.',
            ),
        ];
    }
}
