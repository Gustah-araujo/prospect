<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\OnboardingAgent;
use App\Ai\Agents\ScriptedOnboardingAgent;
use App\Models\AgentConfig;
use App\Models\User;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\PaginatesConversations;
use Laravel\Ai\Storage\StoredMessage;

/**
 * ONB-01 chat pipeline: drives the onboarding agent through the SDK's
 * normal conversational pipeline (RemembersConversations persists both
 * sides of every turn) and keeps the AgentConfig pointing at the stored
 * conversation so the chat survives logout, skip and redo.
 */
class OnboardingService
{
    /**
     * The fixed message the start CTA sends to open the conversation.
     * The scripted fake treats it as a turn-opener (it answers with
     * the opening question instead of reading it as data), and the
     * server-side double-start guard makes re-sending it a no-op.
     */
    public const START_MESSAGE = 'Vamos começar o onboarding';

    /**
     * ONB-01 (empty state CTA): open the conversation with the fixed
     * start message. A conversation that already exists means the chat
     * is already open — the call is a no-op and the redirect just
     * re-renders the transcript as-is (double-start guard).
     */
    public function start(User $user): void
    {
        $conversationId = AgentConfig::query()
            ->where('user_id', $user->id)
            ->value('onboarding_conversation_id');

        if (is_string($conversationId)) {
            return;
        }

        $this->chatTurn($user, self::START_MESSAGE);
    }

    /**
     * Run one chat turn for the user: continue their stored conversation
     * (or start one) through the real agent pipeline and persist the
     * conversation id so the next turn — and the next login — resumes
     * the same transcript (ONB-01.5 retomada).
     *
     * When `ai.onboarding_fake` is on, a per-request fake is registered
     * so the turn still flows through the SDK (conversation storage,
     * middleware, response envelope) while the reply itself comes from
     * the deterministic ScriptedOnboardingAgent — zero LLM calls.
     */
    public function chatTurn(User $user, string $message): void
    {
        // Pending users have no row yet — create the (empty) one so the
        // scripted state machine and the id write always have a row.
        $config = AgentConfigService::applyOnboardingData($user, []);

        if (config('ai.onboarding_fake')) {
            OnboardingAgent::fake(
                fn (): string => (new ScriptedOnboardingAgent)->reply($user, $message),
            );
        }

        $response = (new OnboardingAgent($user))
            ->continueOrStart($config->onboarding_conversation_id, as: $user)
            ->prompt($message, provider: 'opencode');

        if ($response->conversationId !== null && $response->conversationId !== $config->onboarding_conversation_id) {
            $config->forceFill(['onboarding_conversation_id' => $response->conversationId])->save();
        }
    }

    /**
     * ONB-03 (refazer): only drop the conversation pointer — the next
     * turn starts a fresh transcript. The learned identity and the
     * completion timestamp are NOT deleted; they are only overwritten
     * by the completion tool of a future redo.
     */
    public function restart(User $user): void
    {
        AgentConfig::query()
            ->where('user_id', $user->id)
            ->update(['onboarding_conversation_id' => null]);
    }

    /**
     * The stored transcript, oldest first, in the simple shape the chat
     * page consumes.
     *
     * @return list<array{id: string, role: string, content: string, created_at: string|null}>
     */
    public function messagesFor(User $user): array
    {
        // Fresh query (see ScriptedOnboardingAgent::reply for why the
        // relation property is avoided): the row is re-resolved on
        // every render of the chat page.
        $conversationId = AgentConfig::query()
            ->where('user_id', $user->id)
            ->value('onboarding_conversation_id');

        if (! is_string($conversationId)) {
            return [];
        }

        // The container binding (AiServiceProvider) maps the contract to
        // DatabaseConversationStore, which also paginates conversations.
        /** @var ConversationStore&PaginatesConversations $store */
        $store = app(ConversationStore::class);

        // Newest-first page → reverse to the chat order (oldest first).
        $stored = array_reverse(
            $store->paginateConversationMessages($conversationId, perPage: 200)->items(),
        );

        return array_values(array_map(
            fn (StoredMessage $message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'created_at' => $message->createdAt?->toISOString(),
            ],
            $stored,
        ));
    }
}
