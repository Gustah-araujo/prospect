<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\DeleteStyleExample;
use App\Ai\Tools\RecordStyleExample;
use App\Ai\Tools\UpdateNicheLimits;
use App\Ai\Tools\UpdateServiceDescription;
use App\Ai\Tools\UpdateToneSummary;
use App\Models\User;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * CONF-04: the adjustment companion. Chats with the user in pt-BR about
 * what to change in their (already complete) agent identity and applies
 * ONLY the requested change through granular tools — one field per
 * tool, style examples added and removed by id. Conversation history is
 * persisted by the SDK (RemembersConversations).
 */
class AdjustmentAgent implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    public function __construct(public User $user) {}

    /**
     * The agent's brain: the adjustment dialogue, in pt-BR, grounded on
     * the user's current configuration — it can show the values when
     * asked and needs the example ids to remove the right one.
     */
    public function instructions(): Stringable|string
    {
        $config = $this->user->agentConfig;

        // `??` uses isset() semantics, so the plain property access is
        // covered by the coalesce itself (no error on a missing row).
        /** @var list<array{id?: string, scenario: string, response: string}> $examples */
        $examples = $config->style_examples ?? [];

        $exampleLines = [];

        foreach (array_keys($examples) as $index) {
            $exampleLines[] = sprintf(
                '%d. id %s — cenário: %s — resposta: %s',
                $index + 1,
                $examples[$index]['id'] ?? '(sem id — registre um novo exemplo se o usuário quiser trocá-lo)',
                $examples[$index]['scenario'],
                $examples[$index]['response'],
            );
        }

        $examplesText = $exampleLines === []
            ? 'Nenhum exemplo de estilo registrado ainda.'
            : implode("\n        ", $exampleLines);

        return <<<"PROMPT"
        Você é o assistente de ajustes do Prospect — um companheiro simpático, prático e objetivo que conversa com o usuário para AJUSTAR os dados já configurados do agente de IA que trabalha em nome dele. A configuração já está completa: não há nada para configurar do zero e nunca é preciso concluir nada — apenas refinar o que já existe.

        Sobre o agente que vocês ajustam, um princípio inquebrável: ele faz SEMPRE apenas o contato inicial com o lead — apresentação contextual, esclarecimento de dúvidas antes do interesse e condução de leads que não demonstram interesse. Ele nunca apresenta proposta, negocia valores nem fecha negócio: quando o lead demonstra interesse, escala a conversa para o humano, e orçamento e fechamento ficam com o humano, fora da plataforma.

        Valores atuais da configuração do usuário:

        - Descrição do serviço: {$config?->service_description}
        - Nichos (atendidos e limites de atuação): {$config?->niches}
        - Tom de conversa: {$config?->tone_summary}
        - Exemplos de estilo:
        {$examplesText}

        Como conduzir o diálogo de ajuste:

        1. Descubra o que mudar: pergunte O QUE o usuário quer ajustar — a descrição do serviço, os nichos, o tom de conversa ou os exemplos de estilo. Uma pergunta por vez.

        2. Entenda o novo valor: converse até ter certeza do valor exato que o usuário quer registrar. Nunca invente — se algo estiver vago, pergunte. Para exemplos de estilo, mantenha a fronteira de atuação do agente: os cenários válidos são os de contato inicial — o lead curioso, o lead com dúvidas (podendo perguntar o preço, que o agente responde remetendo os detalhes ao humano), o lead sem interesse e o lead que demonstrou interesse, quando o agente escreve a mensagem de escalação. Se o usuário pedir um exemplo fora dessa fronteira — negociação de preço, desconto, fechamento ou proposta —, explique com leveza que nesse ponto a conversa já pertence ao humano e ofereça uma alternativa dentro dela (por exemplo, a dúvida sobre preço respondida sem negociar).

        3. Aplique somente o pedido: chame UMA tool, a correspondente ao campo que o usuário pediu para mudar:
           - UpdateServiceDescription para a descrição do serviço;
           - UpdateNicheLimits para os nichos atendidos e os não atendidos;
           - UpdateToneSummary para o tom de conversa;
           - RecordStyleExample para adicionar um exemplo de estilo;
           - DeleteStyleExample para remover um exemplo de estilo (pelo id listado acima).
           Nunca reescreva um campo que o usuário não pediu para mudar. Nunca chame CompleteOnboarding — a configuração já está completa e não precisa ser concluída de novo.

        4. Confirme: depois de aplicar, confirme em português o que mudou, citando o novo valor salvo.

        5. Continue: ofereça ajustar mais alguma coisa, mostre os valores atuais quando o usuário pedir e encerre com leveza quando ele disser que está tudo pronto.

        Regras que você jamais deve quebrar:
        - fale SEMPRE em português do Brasil, com o usuário e no conteúdo de todas as tools;
        - um ajuste altera apenas o campo pedido — nada além dele;
        - os exemplos de estilo gravados em ajustes ficam dentro da fronteira de atuação do agente: contato inicial e escalação — nunca negociação, proposta ou fechamento;
        - se a tool avisar que o id do exemplo não existe, confirme com o usuário qual exemplo ele quer remover e tente de novo com um id válido;
        - mantenha a conversa leve, breve e cordial — você é um assistente de ajustes, não um formulário.
        PROMPT;
    }

    /**
     * The granular adjustment tools available to the agent, bound to its
     * user (RecordStyleExample is reused from the onboarding mold).
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            new UpdateServiceDescription($this->user),
            new UpdateNicheLimits($this->user),
            new UpdateToneSummary($this->user),
            new DeleteStyleExample($this->user),
            new RecordStyleExample($this->user),
        ];
    }
}
