<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\WhatsappScheduledMessageKind;
use App\Enums\WhatsappScheduledMessageStatus;
use App\Models\WhatsappConversation;
use App\Models\WhatsappScheduledMessage;
use App\Services\WhatsappConversationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Runs a message the agent scheduled for later: a follow-up with the same
 * contact (an agent turn with the dossier as memory) or the opening turn with
 * another contact a referral pointed to.
 */
class ProcessWhatsappScheduledMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 130;

    public int $tries = 1;

    public function __construct(public WhatsappScheduledMessage $scheduled) {}

    public function handle(WhatsappConversationService $service): void
    {
        $scheduled = $this->scheduled->fresh();

        if (! $scheduled instanceof WhatsappScheduledMessage
            || $scheduled->status !== WhatsappScheduledMessageStatus::Scheduled) {
            return;
        }

        $conversation = $scheduled->conversation;

        if (! $conversation instanceof WhatsappConversation) {
            $scheduled->forceFill([
                'status' => WhatsappScheduledMessageStatus::Failed->value,
                'error' => 'A conversa agendada não existe mais.',
            ])->save();

            return;
        }

        try {
            if ($scheduled->kind === WhatsappScheduledMessageKind::NewContact) {
                $service->start($conversation);
            } else {
                $service->runScheduledTurn($conversation, $scheduled->prompt);
            }

            $scheduled->forceFill([
                'status' => WhatsappScheduledMessageStatus::Sent->value,
                'sent_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            report($exception);

            $scheduled->forceFill([
                'status' => WhatsappScheduledMessageStatus::Failed->value,
                'error' => mb_substr($exception->getMessage(), 0, 1000),
            ])->save();
        }
    }
}
