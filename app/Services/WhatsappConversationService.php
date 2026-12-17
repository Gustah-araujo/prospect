<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Agents\WhatsappConversationAgent;
use App\Enums\WhatsappConversationStatus;
use App\Enums\WhatsappScheduledMessageKind;
use App\Enums\WhatsappScheduledMessageStatus;
use App\Jobs\ProcessWhatsappScheduledMessageJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\OpportunityContact;
use App\Models\OpportunityNote;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappScheduledMessage;
use App\Notifications\WhatsappInterestEmail;
use App\Support\PhoneNumber;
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
    public function escalate(WhatsappConversation $conversation, string $reason): void
    {
        $opportunity = $conversation->opportunity;

        // The in-app database notification comes from `markPotential`; the
        // generic Potencial e-mail is suppressed here because this path sends
        // the more specific WhatsappInterestEmail below.
        LeadCycleService::markPotential($opportunity, sendEmail: false);

        $opportunity->loadMissing('user');

        $owner = $opportunity->user;

        // user_id is a non-null FK: every opportunity has its owner.
        assert($owner instanceof User);

        $owner->notify(new WhatsappInterestEmail($opportunity));

        $conversation->forceFill([
            'status' => WhatsappConversationStatus::Escalated->value,
            'decision_reason' => $reason,
            'decided_at' => now(),
            'finished_at' => now(),
        ])->save();
    }

    /**
     * Close the lead as lost: reject it in the cycle (reason included) and
     * close the conversation as rejected.
     */
    public function reject(WhatsappConversation $conversation, string $reason): void
    {
        LeadCycleService::rejectAsLost($conversation->opportunity, $reason);

        $conversation->forceFill([
            'status' => WhatsappConversationStatus::Rejected->value,
            'decision_reason' => $reason,
            'decided_at' => now(),
            'finished_at' => now(),
        ])->save();
    }

    /**
     * Schedule a follow-up with the same contact: the conversation pauses as
     * `waiting_follow_up` and a delayed job runs the agent turn at `run_at`.
     */
    public function scheduleFollowUp(WhatsappConversation $conversation, int $days, ?string $note = null): WhatsappScheduledMessage
    {
        $opportunity = $conversation->opportunity;
        $runAt = now()->addDays(max(1, $days));

        if (is_string($note) && trim($note) !== '') {
            $this->recordNote($conversation, trim($note));
        }

        $scheduled = WhatsappScheduledMessage::query()->create([
            'user_id' => $opportunity->user_id,
            'opportunity_id' => $opportunity->id,
            'contact_id' => $conversation->contact_id,
            'whatsapp_conversation_id' => $conversation->id,
            'kind' => WhatsappScheduledMessageKind::FollowUp,
            'prompt' => 'Faça um follow-up com este lead: retome o assunto com naturalidade, '
                .'considerando o que já aconteceu e o dossiê.',
            'run_at' => $runAt,
            'status' => WhatsappScheduledMessageStatus::Scheduled,
        ]);

        $conversation->forceFill(['status' => WhatsappConversationStatus::WaitingFollowUp->value])->save();

        ProcessWhatsappScheduledMessageJob::dispatch($scheduled)->delay($runAt);

        return $scheduled;
    }

    /**
     * Schedule the first message to another contact a referral pointed to:
     * links the contact to the lead (pivot) and creates its conversation,
     * whose opening turn runs at the scheduled time.
     */
    public function scheduleMessageToContact(
        WhatsappConversation $conversation,
        string $name,
        ?string $phone,
        ?string $note = null,
    ): ?WhatsappConversation {
        $opportunity = $conversation->opportunity;
        $contact = $this->resolveContact($opportunity, $name, $phone);

        if (! $contact instanceof Contact) {
            return null;
        }

        OpportunityContact::query()->firstOrCreate(
            ['opportunity_id' => $opportunity->id, 'contact_id' => $contact->id],
            ['role' => 'referral', 'is_primary' => false],
        );

        if (is_string($note) && trim($note) !== '') {
            $this->recordNote(
                $conversation,
                trim($note).' Novo contato: '.$contact->name.($contact->phone ? ' ('.$contact->phone.')' : '').'.',
            );
        }

        $target = $this->destinationFor($contact);

        if ($target === null) {
            return null;
        }

        $newConversation = WhatsappConversation::query()->create([
            'user_id' => $opportunity->user_id,
            'opportunity_id' => $opportunity->id,
            'contact_id' => $contact->id,
            'whatsapp_number_id' => $conversation->whatsapp_number_id,
            'status' => WhatsappConversationStatus::Queued,
            'target_jid' => $target,
        ]);

        $runAt = now()->addMinute();

        $scheduled = WhatsappScheduledMessage::query()->create([
            'user_id' => $opportunity->user_id,
            'opportunity_id' => $opportunity->id,
            'contact_id' => $contact->id,
            'whatsapp_conversation_id' => $newConversation->id,
            'kind' => WhatsappScheduledMessageKind::NewContact,
            'prompt' => self::START_MESSAGE,
            'run_at' => $runAt,
            'status' => WhatsappScheduledMessageStatus::Scheduled,
        ]);

        ProcessWhatsappScheduledMessageJob::dispatch($scheduled)->delay($runAt);

        return $newConversation;
    }

    /**
     * Append an entry to the lead's dossier (the agent's memory + the owner's
     * visibility).
     */
    public function recordNote(WhatsappConversation $conversation, string $body): OpportunityNote
    {
        return OpportunityNote::query()->create([
            'user_id' => $conversation->user_id,
            'opportunity_id' => $conversation->opportunity_id,
            'author' => OpportunityNote::AUTHOR_AGENT,
            'body' => $body,
        ]);
    }

    /**
     * Run the agent turn of a scheduled message (a follow-up). The conversation
     * becomes active again for the turn; the agent may reply or schedule
     * another follow-up.
     */
    public function runScheduledTurn(WhatsappConversation $conversation, string $prompt): void
    {
        if (! $this->beginTurn($conversation)) {
            return;
        }

        try {
            $conversation->refresh();

            if (! $conversation->status->isActive()) {
                return;
            }

            if ($conversation->status === WhatsappConversationStatus::WaitingFollowUp) {
                $conversation->forceFill(['status' => WhatsappConversationStatus::Active->value])->save();
            }

            $response = $this->agent($conversation)
                ->continueOrStart($conversation->conversation_id, as: $conversation->user)
                ->prompt($prompt, provider: 'opencode');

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
     * The contact a referral pointed to: reuse the owner's contact with the
     * same phone, otherwise create it.
     */
    private function resolveContact(Opportunity $opportunity, string $name, ?string $phone): ?Contact
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        $normalized = PhoneNumber::normalize($phone);

        if ($normalized !== null) {
            $existing = Contact::query()
                ->where('user_id', $opportunity->user_id)
                ->where('phone', 'like', '%'.$normalized)
                ->first();

            if ($existing instanceof Contact) {
                return $existing;
            }
        }

        return Contact::query()->create([
            'user_id' => $opportunity->user_id,
            'name' => $name,
            'phone' => $normalized,
        ]);
    }

    /**
     * The destination for a contact: the global override when set, otherwise
     * the contact's phone, normalized.
     */
    private function destinationFor(Contact $contact): ?string
    {
        $override = config('whatsapp.phone_override');
        $raw = is_string($override) && $override !== '' ? $override : $contact->phone;

        return PhoneNumber::normalize($raw);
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
