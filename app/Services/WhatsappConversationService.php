<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Agents\WhatsappConversationAgent;
use App\Enums\WhatsappConversationStatus;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappInterestEmail;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Drives the WhatsApp conversation lifecycle. `start` runs the opening agent
 * turn for a queued conversation; `runTurn` runs one response turn for an
 * active one, under the `pending_since` lock. The agent (real, or the scripted
 * fake when `whatsapp.fake` is on) either replies, escalates the lead as
 * Potencial (`escalate`) or rejects it as lost (`reject`). A turn that throws
 * releases its lock in `finally` and bubbles to the job, which marks the
 * conversation `failed`.
 */
class WhatsappConversationService
{
    public const START_MESSAGE = 'Envie a mensagem de abordagem inicial para este lead.';

    /** A turn lock older than this is stale: the worker died mid-turn. */
    public const STALE_AFTER_MINUTES = ChatPendingService::STALE_AFTER_MINUTES;

    public function start(WhatsappConversation $conversation): void
    {
        $conversation->refresh();

        if ($conversation->status !== WhatsappConversationStatus::Queued) {
            return;
        }

        $outboundBefore = $conversation->messages()->where('from_me', true)->count();

        try {
            $agent = $this->agent($conversation);

            $response = $agent
                ->continueOrStart($conversation->conversation_id, as: $conversation->user)
                ->prompt(self::START_MESSAGE, provider: 'opencode');

            $conversation->refresh();

            $updates = ['started_at' => now()];

            $conversationId = $response->conversationId;

            if (is_string($conversationId) && $conversationId !== '' && $conversationId !== $conversation->conversation_id) {
                $updates['conversation_id'] = $conversationId;
            }

            if ($conversation->status === WhatsappConversationStatus::Queued) {
                $updates['status'] = WhatsappConversationStatus::Active->value;
            }

            $conversation->forceFill($updates)->save();
            $conversation->refresh();

            if ($conversation->messages()->where('from_me', true)->count() === $outboundBefore) {
                $conversation->forceFill([
                    'status' => WhatsappConversationStatus::Failed->value,
                    'finished_at' => now(),
                    'summary' => 'O agente não enviou nenhuma mensagem para o lead.',
                ])->save();
            }
        } catch (Throwable $exception) {
            report($exception);

            $conversation->forceFill([
                'status' => WhatsappConversationStatus::Failed->value,
                'finished_at' => now(),
                'summary' => mb_substr($exception->getMessage(), 0, 1000),
            ])->save();
        }
    }

    /**
     * One response turn: lock, run the agent on the latest inbound message and
     * count it. A terminal conversation (or one already locked by a live turn)
     * does nothing; the lock is always released, including on failure.
     */
    public function runTurn(WhatsappConversation $conversation): void
    {
        if (! $this->beginTurn($conversation)) {
            return;
        }

        try {
            $conversation->refresh();

            if ($conversation->status !== WhatsappConversationStatus::Active) {
                return;
            }

            $inbound = $conversation->messages()
                ->where('from_me', false)
                ->orderByDesc('message_timestamp')
                ->first();

            if (! $inbound instanceof WhatsappMessage) {
                return;
            }

            $response = $this->agent($conversation)
                ->continueOrStart($conversation->conversation_id, as: $conversation->user)
                ->prompt($inbound->body, provider: 'opencode');

            $conversation->refresh();

            $updates = [
                'turn_count' => $conversation->turn_count + 1,
                'summary' => mb_substr((string) $response, 0, 1000),
            ];

            $conversationId = $response->conversationId;

            if (is_string($conversationId) && $conversationId !== '' && $conversationId !== $conversation->conversation_id) {
                $updates['conversation_id'] = $conversationId;
            }

            $conversation->forceFill($updates)->save();
        } finally {
            $this->clearTurn($conversation);
        }
    }

    /**
     * Hand the lead to the human: flag it as Potencial (notification),
     * queue the interest e-mail (NOTIF-02) and close the conversation as
     * escalated with the agent's reason. The in-app database notification
     * comes from `markPotential` and stays intact.
     */
    public function escalate(Opportunity $opportunity, string $reason): void
    {
        // The in-app database notification comes from `markPotential`; the
        // generic Potencial e-mail is suppressed here because this path sends
        // the more specific WhatsappInterestEmail below.
        LeadCycleService::markPotential($opportunity, sendEmail: false);

        $opportunity->loadMissing('user');

        $owner = $opportunity->user;

        // user_id is a non-null FK: every opportunity has its owner.
        assert($owner instanceof User);

        $owner->notify(new WhatsappInterestEmail($opportunity));

        $conversation = $opportunity->whatsappConversation;

        if ($conversation instanceof WhatsappConversation) {
            $conversation->forceFill([
                'status' => WhatsappConversationStatus::Escalated->value,
                'decision_reason' => $reason,
                'decided_at' => now(),
                'finished_at' => now(),
            ])->save();
        }
    }

    /**
     * Close the lead as lost: reject it in the cycle (reason included) and
     * close the conversation as rejected.
     */
    public function reject(Opportunity $opportunity, string $reason): void
    {
        LeadCycleService::rejectAsLost($opportunity, $reason);

        $conversation = $opportunity->whatsappConversation;

        if ($conversation instanceof WhatsappConversation) {
            $conversation->forceFill([
                'status' => WhatsappConversationStatus::Rejected->value,
                'decision_reason' => $reason,
                'decided_at' => now(),
                'finished_at' => now(),
            ])->save();
        }
    }

    /**
     * Open the turn lock, or report that a live turn already holds it. A stale
     * lock (dead worker) is taken over.
     */
    private function beginTurn(WhatsappConversation $conversation): bool
    {
        return DB::transaction(function () use ($conversation): bool {
            $current = WhatsappConversation::query()
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $current->pending_since !== null
                && $current->pending_since->gt(now()->subMinutes(self::STALE_AFTER_MINUTES))
            ) {
                return false;
            }

            $current->forceFill(['pending_since' => now()])->save();
            $conversation->forceFill(['pending_since' => $current->pending_since]);

            return true;
        });
    }

    private function clearTurn(WhatsappConversation $conversation): void
    {
        WhatsappConversation::query()->whereKey($conversation->id)->update(['pending_since' => null]);
        $conversation->forceFill(['pending_since' => null]);
    }

    /**
     * The real agent, or the deterministic scripted stand-in used by the
     * PHPUnit/Cypress fakes (`AI_WHATSAPP_FAKE`).
     */
    private function agent(WhatsappConversation $conversation): ScriptedWhatsappAgent|WhatsappConversationAgent
    {
        return (bool) config('whatsapp.fake')
            ? new ScriptedWhatsappAgent($conversation)
            : new WhatsappConversationAgent($conversation);
    }
}
