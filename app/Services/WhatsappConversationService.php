<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Agents\WhatsappConversationAgent;
use App\Enums\WhatsappConversationStatus;
use App\Models\WhatsappConversation;
use Throwable;

/**
 * Drives the WhatsApp conversation lifecycle. `start` runs the opening agent
 * turn for a queued conversation: the agent (real, or the scripted fake when
 * `whatsapp.fake` is on) sends the opening message and the conversation moves
 * to `active`. A turn that produces no outbound message — or that throws —
 * marks the conversation `failed` with a pt-BR reason.
 */
class WhatsappConversationService
{
    public const START_MESSAGE = 'Envie a mensagem de abordagem inicial para este lead.';

    public function start(WhatsappConversation $conversation): void
    {
        $conversation->refresh();

        if ($conversation->status !== WhatsappConversationStatus::Queued) {
            return;
        }

        $outboundBefore = $conversation->messages()->where('from_me', true)->count();

        try {
            $agent = (bool) config('whatsapp.fake')
                ? new ScriptedWhatsappAgent($conversation)
                : new WhatsappConversationAgent($conversation);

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
}
