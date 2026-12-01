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
 * ONB-01.2: persists the identity the agent learned during the interview
 * (service description + niches) so the onboarding keeps incremental state.
 */
class SaveServiceProfile implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Salva o perfil de serviço do usuário: a descrição do serviço (profissão, o que oferece e diferenciais) e os nichos que atende e que não atende. Chame assim que a entrevista tiver revelado esses dados.';
    }

    public function handle(Request $request): Stringable|string
    {
        $data = $request->validate([
            'service_description' => ['required', 'string'],
            'niches' => ['required', 'string'],
        ]);

        AgentConfigService::applyOnboardingData($this->user, [
            'service_description' => $data['service_description'],
            'niches' => $data['niches'],
        ]);

        return 'Perfil de serviço salvo com sucesso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_description' => $schema->string()->required()->description(
                'Parágrafo curto em português descrevendo a profissão do usuário, o serviço que ele oferece e seus diferenciais.',
            ),
            'niches' => $schema->string()->required()->description(
                'Texto em português com os nichos que o usuário atende e, quando houver, os nichos que ele não atende.',
            ),
        ];
    }
}
