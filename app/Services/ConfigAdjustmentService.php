<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\AdjustmentAgent;
use App\Ai\Agents\ScriptedAdjustmentAgent;
use App\Models\AgentConfig;
use App\Models\User;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\PaginatesConversations;
use Laravel\Ai\Storage\StoredMessage;

/**
 * CONF-04 chat pipeline: drives the adjustment agent through the SDK's
 * normal conversational pipeline (RemembersConversations persists both
 * sides of every turn) and keeps the AgentConfig pointing at the stored
 * ADJUSTMENT conversation — separate from the onboarding one, so each
 * surface keeps its own transcript.
 */
class ConfigAdjustmentService
{
    /**
     * The fixed message the start CTA sends to open the conversation.
     * The scripted fake treats it as a turn-opener (it answers with the
     * adjustment question instead of reading it as data), and the
     * server-side double-start guard makes re-sending it a no-op.
     */
    public const START_MESSAGE = 'Vamos ajustar os meus dados de configurações';

    /**
     * The empty-state CTA: open the conversation with the fixed start
     * message. A conversation that already exists means the chat is
     * already open — the call is a no-op and the redirect just
     * re-renders the transcript as-is (double-start guard).
     */
    public function start(User $user): void
    {
        $conversationId = AgentConfig::query()
            ->where('user_id', $user->id)
            ->value('adjustment_conversation_id');

        if (is_string($conversationId)) {
            return;
        }

        $this->chatTurn($user, self::START_MESSAGE);
    }

    /**
     * Run one chat turn for the user: continue their stored adjustment
     * conversation (or start one) through the real agent pipeline and
     * persist the conversation id so the next turn — and the next
     * login — resumes the same transcript.
     *
     * The config row always exists here: the routes are guarded to
     * complete configs, and completeness requires the row.
     *
     * When `ai.onboarding_fake` is on, a per-request fake is registered
     * so the turn still flows through the SDK (conversation storage,
     * middleware, response envelope) while the reply itself comes from
     * the deterministic ScriptedAdjustmentAgent — zero LLM calls.
     */
    public function chatTurn(User $user, string $message): void
    {
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        if (config('ai.onboarding_fake')) {
            AdjustmentAgent::fake(
                fn (): string => (new ScriptedAdjustmentAgent)->reply($user, $message),
            );
        }

        $response = (new AdjustmentAgent($user))
            ->continueOrStart($config->adjustment_conversation_id, as: $user)
            ->prompt($message, provider: 'opencode');

        if ($response->conversationId !== null && $response->conversationId !== $config->adjustment_conversation_id) {
            $config->forceFill(['adjustment_conversation_id' => $response->conversationId])->save();
        }
    }

    /**
     * The stored adjustment transcript, oldest first, in the simple
     * shape the chat page consumes.
     *
     * @return list<array{id: string, role: string, content: string, created_at: string|null}>
     */
    public function messagesFor(User $user): array
    {
        // Fresh query (see ScriptedAdjustmentAgent::reply for why the
        // relation property is avoided): the row is re-resolved on
        // every render of the chat page.
        $conversationId = AgentConfig::query()
            ->where('user_id', $user->id)
            ->value('adjustment_conversation_id');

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
