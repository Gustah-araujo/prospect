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
 * State table (first matching row wins; "blank" = null/empty string):
 *
 * | # | Config condition                          | Writes                                             | Reply (pt-BR)                                        |
 * |---|-------------------------------------------|----------------------------------------------------|------------------------------------------------------|
 * | 1 | tone_summary filled                       | none                                               | Farewell — onboarding already complete               |
 * | 2 | service_description AND niches filled     | recordStyleExample(persona, message) + tone_summary | Farewell "Onboarding concluído! ..." (config completes) |
 * | 3 | service_description filled, niches blank  | niches (canned summary quoting the message)        | Presents the lead persona scenario, asks for a reply  |
 * | 4 | service_description blank, message is a    | none                                               | Acknowledges + asks the profession/service           |
 * |   | canned greeting (see GREETINGS) or the     |                                                    |                                                      |
 * |   | fixed start message (see isStartMessage)  |                                                    |                                                      |
 * | 5 | service_description blank, message is      | service_description (canned summary quoting         | Confirms the save + asks niches/limits               |
 * |   | substantive                                | the message)                                       |                                                      |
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

    /** Canned tone summary recorded on the persona-reply turn. */
    private const TONE_SUMMARY = 'Cordial, direto e sem jargões técnicos.';

    /**
     * The one lead persona scenario (ONB-02): presented on the niches
     * turn and recorded as the style-example scenario on the reply turn.
     */
    private const PERSONA_SCENARIO = 'Marina, dona de uma floricultura, chega pelo WhatsApp: "Oi! Vi que você atende empresas — você entrega buquês semanais para escritórios?"';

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
            return 'Seu onboarding já está concluído! Se quiser refazer a entrevista, use o botão "Refazer onboarding" em Configurações. E se quiser apenas conversar, estou por aqui!';
        }

        if (filled($service) && filled($niches)) {
            return $this->recordStyleAndComplete($user, $message);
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
     * State 3: the message IS the niches answer; the persona follows.
     */
    private function saveNichesAndPresentPersona(User $user, string $message): string
    {
        AgentConfigService::applyOnboardingData($user, [
            'niches' => "Nichos informados no onboarding: {$message}",
        ]);

        return 'Anotado! Vamos treinar o seu tom de conversa com uma simulação rápida. Imagine este lead real: '.self::PERSONA_SCENARIO.' Como você responderia a essa mensagem?';
    }

    /**
     * State 2: the message IS the user's reply to the persona — record
     * it as a style example, save the tone and complete the config.
     */
    private function recordStyleAndComplete(User $user, string $message): string
    {
        AgentConfigService::recordStyleExample($user, self::PERSONA_SCENARIO, $message);

        AgentConfigService::applyOnboardingData($user, [
            'tone_summary' => self::TONE_SUMMARY,
        ]);

        return 'Onboarding concluído! Registrei o seu jeito de responder e o tom de conversa já está salvo nas Configurações. Seu agente sabe quem você é, para quem atende e como conversar — comemore! 🎉';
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
}
