<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\WhatsappConversationStatus;
use App\Models\WhatsappConversation;
use App\Services\WhatsappConversationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * One queued response turn of a WhatsApp conversation. The service owns the
 * turn lock (released in its `finally` on success and failure); this job only
 * guards against an unexpected throw while resolving the conversation or the
 * service itself, reporting it and marking the conversation `failed`.
 */
class ProcessWhatsappTurnJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 130;

    public int $tries = 1;

    public function __construct(public WhatsappConversation $conversation) {}

    public function handle(WhatsappConversationService $service): void
    {
        try {
            $service->runTurn($this->conversation);
        } catch (Throwable $exception) {
            report($exception);

            WhatsappConversation::query()->whereKey($this->conversation->id)->update([
                'status' => WhatsappConversationStatus::Failed->value,
                'finished_at' => now(),
                'summary' => mb_substr($exception->getMessage(), 0, 1000),
            ]);
        }
    }
}
