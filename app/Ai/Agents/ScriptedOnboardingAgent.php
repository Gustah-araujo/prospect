<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\OnboardingService;
use Illuminate\Support\Str;

/**
 * ONB-02/E2E: the deterministic stand-in for {@see OnboardingAgent} used
 * when `ai.onboarding_fake` is on (`AI_ONBOARDING_FAKE=true` in the local
 * `.env`, so the served app answers Cypress without an LLM).
 *
 * NOT an SDK Agent — a plain state machine. It is registered per request
 * by OnboardingService as the fake gateway response, so the turn still
 * runs through the normal pipeline (RemembersConversations stores both
 * sides of every exchange) while the reply itself is canned pt-BR that
 * only derives from the user's AgentConfig and their last message.
 * Deterministic ACROSS HTTP requests: each request re-resolves the
 * state from the persisted config, never from in-memory state.
 *
 * State table (first matching row wins; "blank" = null/empty string;
 * "recorded" = count of the stored style examples):
 *
 * | # | Config condition                             | Writes                                             | Reply (pt-BR)                                             |
 * |---|----------------------------------------------|----------------------------------------------------|-----------------------------------------------------------|
 * | 1 | tone_summary filled                          | none                                               | Farewell — onboarding already complete                    |
 * | 2 | service AND niches filled,                  | recordStyleExample(scenario[N], message)           | Cycle N+1: acknowledges + presents persona N+1, or the    |
 * |   | recorded < persona count (cycle N+1)         |                                                    | farewell "Onboarding concluído! ..." on the fourth record |
 * |   |                                              | + tone_summary on the fourth                        | (config completes)                                        |
 * | 3 | service filled, niches blank                | niches (canned summary quoting the message)        | Presents the first lead archetype, asks for a reply         |
 * | 4 | service blank, message is a canned greeting   | none                                               | Acknowledges + asks the profession/service                 |
 * |   | (see GREETINGS) or the fixed start message   |                                                    |                                                           |
 * |   | (see isStartMessage)                         |                                                    |                                                           |
 * | 5 | service blank, message is substantive       | service_description (canned summary quoting         | Confirms the save + asks niches/limits                    |
 * |   |                                              | the message)                                       |                                                           |
 *
 * The simulation runs four scenario cycles (persona presented → the
 * user replies → the reply recorded), one per post-template archetype
 * of the agent's initial-contact scope: the curious lead, the
 * doubting lead (price included, never negotiated), the uninterested
 * lead and the interested lead whose reply is the escalation to the
 * human. The fourth recorded example also saves the canned tone
 * summary and completes the config — above the CompleteOnboarding
 * floor of three examples, which stays as the tool gate.
 *
 * The machine interprets the message literally: a non-greeting message in
 * state 4/5 IS taken as the answer to the pending question, quoted
 * verbatim into the canned summary. Real understanding is the LLM
 * agent's job (OnboardingAgent) — this class only rehearses the flow.
 */
class ScriptedOnboardingAgent
{
    /**
     * Turn-openers the machine answers with a question instead of
     * treating the message as data (normalized: trimmed, lowercased,
     * punctuation stripped before matching).
     *
     * @var list<string>
     */
    private const GREETINGS = [
        'oi', 'ola', 'olá', 'opa', 'e ai', 'eai', 'hey', 'hello', 'hi',
        'bom dia', 'boa tarde', 'boa noite', 'tudo bem', 'tudo bom',
    ];

    /** Canned tone summary recorded on the third persona-reply turn. */
    private const TONE_SUMMARY = 'Cordial, direto e sem jargões técnicos.';

    /**
     * The four post-template lead archetypes the simulation cycles
     * through (ONB-02 scope): every scenario is framed as "the lead
     * already answered the initial template message", so the user's
     * reply is the agent's first FREE message in the conversation.
     * Order is the archetype order: curious, doubting (price
     * included), uninterested, interested (the escalation reply).
     * Index N is presented when the config holds N recorded
     * examples, and the user's reply to it is recorded as example
     * N+1.
     *
     * @var list<string>
     */
    private const PERSONA_SCENARIOS = [
        'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro: "Oi! Vi a sua mensagem. Como funciona esse atendimento?"',
        'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, sem interesse declarado: "Boa tarde! Como vocês trabalham? E quanto custa?"',
        'Rafael, dono de uma academia, respondeu à mensagem inicial cético, sem interesse: "Já contratei um serviço parecido e não vi resultado. Por que com você seria diferente?"',
        'Camila, dona de uma loja de roupas, respondeu à mensagem inicial demonstrando interesse: "Me interessou! Como seguimos?"',
    ];

    /**
     * Derive this turn's reply from the user's persisted config state.
     */
    public function reply(User $user, string $message): string
    {
        // Fresh query, NOT $user->agentConfig: within one process (a
        // PHPUnit turn sequence or a queued run) the Eloquent relation
        // caches the row it first loaded, and the state must always
        // reflect the previous turn's writes.
        $config = AgentConfig::query()->where('user_id', $user->id)->first();

        $tone = $config?->tone_summary;
        $service = $config?->service_description;
        $niches = $config?->niches;

        if (filled($tone)) {
            return 'Seu onboarding já está concluído! Se quiser ajustar os seus dados, use o chat "Ajustar configurações" a partir de Configurações. E se quiser apenas conversar, estou por aqui!';
        }

        if (filled($service) && filled($niches)) {
            return $this->runScenarioCycle($user, $message);
        }

        if (filled($service)) {
            return $this->saveNichesAndPresentPersona($user, $message);
        }

        if ($this->isGreeting($message) || $this->isStartMessage($message)) {
            return 'Olá! Que ótimo ter você por aqui. Vamos configurar o seu agente em uma conversa curta e tranquila. Para começar: qual é a sua profissão e o serviço que você oferece?';
        }

        return $this->saveServiceAndAskNiches($user, $message);
    }

    /**
     * State 5: the message IS the service description.
     */
    private function saveServiceAndAskNiches(User $user, string $message): string
    {
        AgentConfigService::applyOnboardingData($user, [
            'service_description' => "Serviço informado no onboarding: {$message}",
        ]);

        return 'Perfeito, registrei o seu serviço! Agora me conta: quais nichos você atende — e, principalmente, quais você NÃO atende?';
    }

    /**
     * State 3: the message IS the niches answer; the first archetype
     * of the four-cycle simulation follows.
     */
    private function saveNichesAndPresentPersona(User $user, string $message): string
    {
        AgentConfigService::applyOnboardingData($user, [
            'niches' => "Nichos informados no onboarding: {$message}",
        ]);

        return 'Anotado! Vamos treinar o seu tom de conversa com uma simulação rápida — quatro cenários, um por vez. Em todos eles o agente já enviou a mensagem inicial padrão e o lead respondeu: a resposta que você escrever é a primeira mensagem livre do agente na conversa. Primeiro lead: '.self::PERSONA_SCENARIOS[0].' Como você responderia a essa mensagem?';
    }

    /**
     * State 2: the message IS the user's reply to the persona presented
     * on the previous turn — recorded as the next style example. The
     * fourth recorded example also saves the canned tone and completes
     * the config (above the three-example floor of the
     * CompleteOnboarding gate); before that, the next persona of the
     * cycle is presented.
     */
    private function runScenarioCycle(User $user, string $message): string
    {
        $recorded = count($this->configFor($user)->style_examples ?? []);

        // Which persona the user is replying to: index = examples
        // recorded so far (0 → Bruno was the one presented). The min()
        // only guards a legacy row count beyond the last persona.
        $scenario = self::PERSONA_SCENARIOS[min($recorded, count(self::PERSONA_SCENARIOS) - 1)];

        AgentConfigService::recordStyleExample($user, $scenario, $message);

        // Re-resolve: the record above changed the count, and the
        // Eloquent relation cache would lie within one process.
        // (`??` uses isset() semantics, so a missing row is covered.)
        $nowRecorded = count($this->configFor($user)->style_examples ?? []);

        // All four archetypes rehearsed — the config completes and
        // the agent says goodbye (the CompleteOnboarding floor of
        // three examples is already behind at this point).
        if ($nowRecorded >= count(self::PERSONA_SCENARIOS)) {
            AgentConfigService::applyOnboardingData($user, [
                'tone_summary' => self::TONE_SUMMARY,
            ]);

            return 'Onboarding concluído! Registrei o seu jeito de responder nos quatro cenários de simulação e o tom de conversa já está salvo nas Configurações. Seu agente sabe quem você é, para quem atende e como conversar — comemore! 🎉';
        }

        $remaining = count(self::PERSONA_SCENARIOS) - $nowRecorded;
        $missingLabel = $remaining === 1 ? 'falta 1 cenário' : "faltam {$remaining} cenários";
        $next = self::PERSONA_SCENARIOS[min($nowRecorded, count(self::PERSONA_SCENARIOS) - 1)];

        return match ($nowRecorded) {
            1 => "Boa! Primeira resposta registrada — {$missingLabel}. Agora um lead com dúvidas antes de qualquer interesse (podendo perguntar o preço): {$next} Como você responderia a essa mensagem?",
            2 => "Perfeito! Segunda resposta no ponteiro — {$missingLabel}. Agora um lead cético, sem interesse por enquanto: {$next} Como você responderia a essa mensagem?",
            default => "Ótimo! Terceira resposta registrada — {$missingLabel}. Falta a mensagem mais importante que o agente escreve: um lead que demonstrou interesse. {$next} Como você responderia a essa mensagem?",
        };
    }

    /**
     * Whether the message is the canned greeting (normalized comparison).
     */
    private function isGreeting(string $message): bool
    {
        $normalized = (string) Str::of($message)
            ->lower()
            ->trim()
            ->replace(['.', ',', '!', '?', ';', ':'], '');

        return in_array($normalized, self::GREETINGS, true);
    }

    /**
     * Whether the message is the fixed start CTA message
     * ({@see OnboardingService::START_MESSAGE}): a turn-opener the
     * machine answers with the opening question, never read as data —
     * otherwise the CTA would corrupt the service answer (state 5).
     * Trimmed + lowercased comparison: the service sends it verbatim,
     * a user typing it manually matches too.
     */
    private function isStartMessage(string $message): bool
    {
        return Str::lower(trim($message)) === Str::lower(OnboardingService::START_MESSAGE);
    }

    /**
     * The user's config row, fresh from the database (see reply() for
     * why the relation property is never used here).
     */
    private function configFor(User $user): ?AgentConfig
    {
        return AgentConfig::query()->where('user_id', $user->id)->first();
    }
}
