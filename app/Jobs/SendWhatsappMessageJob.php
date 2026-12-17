<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WhatsappMessage;
use App\Services\WhatsappSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Delivers one queued outbound WhatsApp message. Dispatched by
 * `WhatsappSender::queue()` with a small delay; the sender applies the typing
 * delay (the Evolution shows "composing") before the actual send.
 *
 * A failed delivery marks only the message `failed` — the conversation stays
 * as it was, so the next inbound message can still start a new turn.
 */
class SendWhatsappMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 2;

    public function __construct(public WhatsappMessage $message) {}

    public function handle(WhatsappSender $sender): void
    {
        try {
            $sender->deliver($this->message);
        } catch (Throwable $exception) {
            report($exception);

            WhatsappMessage::query()->whereKey($this->message->id)->update([
                'status' => 'failed',
            ]);
        }
    }
}
