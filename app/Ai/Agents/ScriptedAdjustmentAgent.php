<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\ConfigAdjustmentService;
use Illuminate\Support\Str;

/**
 * CONF-04/E2E: the deterministic stand-in for {@see AdjustmentAgent} used
 * when `ai.onboarding_fake` is on (`AI_ONBOARDING_FAKE=true` in the local
 * `.env`, so the served app answers Cypress without an LLM).
 *
 * NOT an SDK Agent — a plain state machine. It is registered per request
 * by ConfigAdjustmentService as the fake gateway response, so the turn
 * still runs through the normal pipeline (RemembersConversations stores
 * both sides of every exchange) while the reply itself is canned pt-BR
 * that only derives from the user's AgentConfig and their last message.
 * Deterministic ACROSS HTTP requests: each request re-resolves the
 * state from the persisted config, never from in-memory state.
 *
 * State table (first matching row wins; keyword matching is
 * case-insensitive on the raw message):
 *
 * | # | Message                             | Writes                                          | Reply (pt-BR)                          |
 * |---|-------------------------------------|-------------------------------------------------|----------------------------------------|
 * | 1 | the fixed start message              | none                                            | Asks O QUE o usuário quer ajustar       |
 * | 2 | mentions removing a style example    | deleteStyleExample(first example with an id)    | Confirms the removal                   |
 * |   |                                     |                                                 | (or: nothing removable to remove)      |
 * | 3 | mentions the tone                    | updateToneSummary (canned, quoting the message)| Confirms + offers to keep adjusting     |
 * | 4 | anything else                        | none                                            | Asks O QUE o usuário quer ajustar        |
 *
 * The machine interprets the message literally: a tone request IS the
 * tone content, quoted verbatim into the canned summary — the same
 * convention as the onboarding fake. Real understanding is the LLM
 * agent's job (AdjustmentAgent) — this class only rehearses the flow
 * the E2E suite drives (a tone change and an example removal).
 */
class ScriptedAdjustmentAgent
{
    private const OPENER = 'Olá! Vamos ajustar os dados do seu agente. O que você quer mudar — a descrição do serviço, os nichos que você atende, o tom de conversa ou os exemplos de estilo?';

    private const GENERIC = 'Claro! Posso ajustar a descrição do seu serviço, os nichos que você atende, o tom de conversa ou os exemplos de estilo. O que você quer mudar?';

    /**
     * Derive this turn's reply from the user's persisted config state.
     */
    public function reply(User $user, string $message): string
    {
        // The fixed start CTA message is a turn-opener the machine
        // answers with the adjustment question, never read as data.
        if (Str::lower(trim($message)) === Str::lower(ConfigAdjustmentService::START_MESSAGE)) {
            return self::OPENER;
        }

        $normalized = Str::lower($message);

        if (str_contains($normalized, 'remov') && str_contains($normalized, 'exempl')) {
            return $this->removeExample($user);
        }

        if (str_contains($normalized, 'tom')) {
            return $this->adjustTone($user, $message);
        }

        return self::GENERIC;
    }

    /**
     * State 2: delete the FIRST recorded example deterministically — the
     * first one that carries an id (legacy rows without one are left
     * for the write-side normalization to handle on a future write).
     */
    private function removeExample(User $user): string
    {
        // Fresh query, NOT $user->agentConfig: within one process the
        // Eloquent relation caches the row it first loaded, and the
        // state must always reflect the previous turn's writes.
        // (`??` uses isset() semantics, so a missing row is covered.)
        /** @var list<array{id?: string, scenario: string, response: string}> $examples */
        $examples = $this->configFor($user)->style_examples ?? [];

        foreach ($examples as $example) {
            if (isset($example['id']) && $example['id'] !== '') {
                AgentConfigService::deleteStyleExample($user, $example['id']);

                return "Feito! Removi o exemplo de estilo \"{$example['scenario']}\" das Configurações. Quer ajustar mais alguma coisa?";
            }
        }

        return 'Não encontrei um exemplo de estilo que dê para remover na sua configuração. Quer ajustar mais alguma coisa — a descrição do serviço, os nichos ou o tom de conversa?';
    }

    /**
     * State 3: the message IS the tone the user wants — recorded as a
     * canned summary quoting it, exactly like the onboarding fake
     * quotes the interview answers.
     */
    private function adjustTone(User $user, string $message): string
    {
        AgentConfigService::updateToneSummary($user, "Tom ajustado na conversa: {$message}");

        return 'Pronto! Atualizei o seu tom de conversa nas Configurações. Quer ajustar mais alguma coisa — a descrição do serviço, os nichos ou os exemplos de estilo?';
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
