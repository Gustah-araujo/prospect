<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Deterministic WhatsApp seller replies for local demos and E2E runs when
 * `ai.simulation_fake` is enabled. Unlike the real agent, this stand-in does
 * not infer qualification signals; FlagLeadSignal remains the signal writer.
 */
class ScriptedLeadSimulationAgent
{
    public function reply(User $user, string $message): string
    {
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();
        $service = $config->service_description ?? 'o serviço';

        $normalized = Str::of($message)->lower();

        if ($normalized->contains(['preço', 'preco', 'valor', 'custa'])) {
            return 'O valor depende do escopo do atendimento. Se fizer sentido para você, o responsável detalha tudo por aqui. Posso entender melhor o que você precisa?';
        }

        if ($normalized->contains(['não tenho interesse', 'nao tenho interesse', 'não quero', 'nao quero'])) {
            return 'Sem problema, obrigado por responder! Fico por aqui se mudar de ideia no futuro. Tenha um ótimo dia!';
        }

        if ($normalized->contains(['quero contratar', 'quero fechar', 'como começo', 'como comeco'])) {
            return 'Que ótimo! Pelo que você contou, posso pedir ao responsável para continuar o atendimento com você por aqui e alinhar os próximos passos.';
        }

        return "Entendi! Eu trabalho com {$service} Para eu te orientar melhor, me conta um pouco sobre o momento do seu negócio e o que você busca?";
    }
}
