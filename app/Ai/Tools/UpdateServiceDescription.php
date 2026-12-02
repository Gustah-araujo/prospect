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
 * CONF-04: updates ONLY the service description of the user's agent
 * identity — the granular counterpart of the onboarding
 * {@see SaveServiceProfile}, which writes description and niches at
 * once. An adjustment never rewrites fields the user did not ask to
 * change.
 */
class UpdateServiceDescription implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Atualiza somente a descrição do serviço do usuário (profissão, o que oferece e diferenciais). Chame apenas quando o usuário pedir para mudar a descrição — os demais campos ficam exatamente como estão.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{service_description: string} $data */
        $data = $request->validate([
            'service_description' => ['required', 'string'],
        ]);

        AgentConfigService::updateServiceDescription($this->user, $data['service_description']);

        return 'Descrição do serviço atualizada com sucesso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_description' => $schema->string()->required()->description(
                'O novo texto em português da descrição do serviço: profissão, o que o usuário oferece e seus diferenciais.',
            ),
        ];
    }
}
