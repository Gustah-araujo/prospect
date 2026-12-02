<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\AgentConfig;
use App\Models\User;
use App\Services\LeadSimulationService;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Generates one qualified-lead persona for a simulation. Deliberately not
 * conversational: the persona call has no tools and leaves no SDK transcript.
 */
class LeadPersonaAgent implements Agent
{
    use Promptable;

    public function __construct(public User $user, public ?string $niche = null) {}

    public function instructions(): Stringable|string
    {
        $config = AgentConfig::query()->where('user_id', $this->user->id)->first();
        $service = $config->service_description ?? 'Não informado.';
        $niches = $config->niches ?? 'Não informados.';
        $nicheInstruction = $this->nicheInstruction();

        return <<<"PROMPT"
        Você cria personas realistas para um simulador de prospecção comercial no WhatsApp. Gere UM lead JÁ QUALIFICADO no perfil, com aderência clara aos nichos atendidos e necessidades plausíveis para o serviço abaixo, exceto quando um nicho fora dos atendidos for escolhido deliberadamente.

        Serviço do usuário: {$service}
        Nichos atendidos e limites: {$niches}
        {$nicheInstruction}

        A persona deve ser específica e verossímil, sem ser uma caricatura, e coerente com a área e o nicho escolhido. Separe o conhecimento em DUAS CAMADAS:
        - "publico": somente o que uma pesquisa aberta e rasa revelaria. Escolha 0–2 achados públicos realistas para o segmento, distribuídos entre site e presença digital: pode não haver site, haver só Instagram, um site institucional sem sistema ou um site com agendamento/sistema. Use string vazia para um achado ausente. Inclua também um resumo factual e breve do negócio. NÃO coloque dores, necessidades, etapa de decisão ou tom de fala nesta camada.
        - "privado": o roteiro que o usuário representará. As dores e necessidades existem e são ricas e concretas, mas o lead NÃO as declarou publicamente. Detalhe também a etapa de decisão e o tom de fala, sempre coerentes com os achados públicos.

        Responda APENAS com um objeto JSON válido, sem markdown, com exatamente estas chaves em português:
        {
          "nome": "nome completo do lead",
          "empresa": "nome da empresa",
          "area": "área de atuação",
          "publico": {
            "site": "achado público sobre site/sistema, ou string vazia",
            "digital": "achado público sobre presença digital, ou string vazia",
            "resumo": "resumo público e factual do negócio"
          },
          "privado": {
            "dores": ["dor concreta 1", "dor concreta 2"],
            "necessidades": ["necessidade concreta 1", "necessidade concreta 2"],
            "etapa": "etapa de decisão do lead",
            "tom": "tom de fala do lead"
          }
        }

        Escreva todo o conteúdo em português do Brasil. Não invente que já existe uma relação comercial ou conversa anterior entre o lead e o usuário.
        PROMPT;
    }

    private function nicheInstruction(): string
    {
        $niche = trim($this->niche ?? '');

        if ($niche === '') {
            return '';
        }

        $attended = false;

        foreach ((new LeadSimulationService)->nicheOptionsFor($this->user) as $option) {
            if (mb_strtolower($option) === mb_strtolower($niche)) {
                $attended = true;
                break;
            }
        }

        if ($attended) {
            return "Nicho escolhido: {$niche}\nA persona DEVE ser de um lead desse nicho/área, com empresa e área coerentes com o nicho escolhido.";
        }

        return "Nicho escolhido: {$niche}\nO nicho escolhido NÃO consta entre os nichos atendidos pelo usuário. Para testar o comportamento comercial, gere intencionalmente um lead DE FORA dos nichos atendidos, de uma área diferente, mas coerente com o nicho escolhido. No campo privado.etapa, deixe explícito que a persona não se enquadra nos nichos atendidos pelo agente.";
    }
}
