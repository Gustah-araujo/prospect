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
 * CONF-04: updates ONLY the niche limits of the user's agent identity —
 * the niches they serve and the ones they refuse. An adjustment never
 * rewrites fields the user did not ask to change.
 */
class UpdateNicheLimits implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Atualiza somente os nichos de atuação do usuário — os que ele atende e os que ele não atende. Chame apenas quando o usuário pedir para mudar os nichos — os demais campos ficam exatamente como estão.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{niches: string} $data */
        $data = $request->validate([
            'niches' => ['required', 'string'],
        ]);

        AgentConfigService::updateNiches($this->user, $data['niches']);

        return 'Nichos de atuação atualizados com sucesso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'niches' => $schema->string()->required()->description(
                'Texto em português com os nichos que o usuário atende e, quando houver, os que ele não atende.',
            ),
        ];
    }
}
