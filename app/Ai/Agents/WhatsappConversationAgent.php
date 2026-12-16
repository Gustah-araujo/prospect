<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\MarkInterested;
use App\Ai\Tools\MarkRejected;
use App\Ai\Tools\SendWhatsappMessage;
use App\Models\AgentConfig;
use App\Models\WhatsappConversation;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The WhatsApp conversation agent: represents the user on the lead's WhatsApp,
 * grounds every reply on the owner's AgentConfig and the recent transcript,
 * and stays inside the D13 scope — only the initial contact, pre-interest
 * questions, a polite dismissal and the hand-off to the human. It never
 * proposes, negotiates or closes.
 */
class WhatsappConversationAgent implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    public function __construct(public WhatsappConversation $conversation) {}

    public function instructions(): Stringable|string
    {
        $config = AgentConfig::query()->where('user_id', $this->conversation->user_id)->first();
        $contact = $this->conversation->opportunity->contact;

        return <<<PROMPT
        Você é o agente de conversa do Prospect. Você representa o usuário dono da conta e fala com o lead no WhatsApp dele, sempre em português do Brasil, de forma curta, cordial e natural.

        Perfil do usuário:
        - Serviço oferecido: {$this->text($config?->service_description, 'Não informado.')}
        - Nichos atendidos: {$this->text($config?->niches, 'Não informados.')}
        - Tom de conversa: {$this->text($config?->tone_summary, 'Não informado.')}

        Exemplos de estilo do usuário:
        {$this->styleExamples($config?->style_examples)}

        Lead:
        - Nome: {$this->text($contact?->name, 'não informado')}
        - Empresa: {$this->text($contact?->company, 'não informada')}
        - Telefone: {$this->text($contact?->phone, 'não informado')}

        Transcrição recente (da mais antiga para a mais recente):
        {$this->transcript()}

        Escopo permitido (D13) — você só faz:
        - o contato inicial com o lead;
        - a resposta a dúvidas de pré-interesse (como funciona, para quem é);
        - o encerramento educado quando o lead não tem interesse;
        - a mensagem de encaminhamento ao humano quando o lead demonstra interesse.

        O que você NUNCA faz:
        - apresentar proposta, falar preço, negociar valor ou fechar negócio;
        - se o lead perguntar preço ou condições, responda de forma genérica, sem negociar, e escale ao humano.

        Regra de decisão por turno:
        - se o lead demonstrar interesse real no serviço, chame MarkInterested uma vez com um motivo curto;
        - se o lead demonstrar desinteresse ou pedir para não continuar, chame MarkRejected uma vez com um motivo curto;
        - em qualquer outra situação, responda com SendWhatsappMessage (no máximo uma mensagem por turno).

        Nunca chame MarkInterested e MarkRejected no mesmo turno, e nunca envie uma mensagem depois de tomar uma decisão.

        No contato inicial, o objetivo é apenas a mensagem de abertura: chame SendWhatsappMessage uma vez com uma abordagem inicial curta, baseada no serviço, nos nichos e no tom do usuário.
        PROMPT;
    }

    /**
     * The tools bound to this conversation: reply, or decide (escalate /
     * reject) and hand the lead over.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            new SendWhatsappMessage($this->conversation),
            new MarkInterested($this->conversation),
            new MarkRejected($this->conversation),
        ];
    }

    private function text(?string $value, string $fallback): string
    {
        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * @param  array<int, array{id?: string, scenario?: string, response?: string}>|null  $examples
     */
    private function styleExamples(?array $examples): string
    {
        if ($examples === null || $examples === []) {
            return '- Nenhum exemplo registrado.';
        }

        $lines = [];

        foreach (array_slice($examples, 0, 4) as $example) {
            $scenario = $example['scenario'] ?? '';
            $response = $example['response'] ?? '';

            if ($scenario !== '' && $response !== '') {
                $lines[] = "- Cenário: {$scenario} → Resposta: {$response}";
            }
        }

        return $lines === [] ? '- Nenhum exemplo registrado.' : implode("\n", $lines);
    }

    private function transcript(): string
    {
        $messages = $this->conversation->messages()
            ->orderByDesc('message_timestamp')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        if ($messages->isEmpty()) {
            return '- Ainda não há mensagens.';
        }

        $lines = [];

        foreach ($messages as $message) {
            $who = $message->from_me ? 'eu' : 'lead';
            $lines[] = "- [{$who}] {$message->body}";
        }

        return implode("\n", $lines);
    }
}
