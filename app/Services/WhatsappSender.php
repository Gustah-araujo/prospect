<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendWhatsappMessageJob;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;

/**
 * Queues and delivers outbound WhatsApp messages.
 *
 * `queue()` persists the message as `queued` and dispatches a
 * `SendWhatsappMessageJob` with a small human-like delay. `deliver()` (run by
 * that job) sends it through the Evolution API with the typing delay — the
 * Evolution shows "composing" during that time — and marks it `sent`.
 *
 * The destination is the configured phone override when present, otherwise
 * the conversation's own `target_jid`; both are normalized to plain digits
 * (the Evolution `sendText` contract). When the override changes the
 * destination, the new `target_jid` is persisted so the inbound webhook can
 * still resolve the conversation by it.
 */
class WhatsappSender
{
    public function __construct(private EvolutionClient $client) {}

    /**
     * Persist the outbound message as `queued` and dispatch its delivery.
     */
    public function queue(WhatsappConversation $conversation, string $text): WhatsappMessage
    {
        $message = $conversation->messages()->create([
            'message_key' => 'queued-'.Str::uuid(),
            'from_me' => true,
            'body' => $text,
            'status' => 'queued',
            'message_timestamp' => now(),
        ]);

        SendWhatsappMessageJob::dispatch($message)
            ->delay(now()->addSeconds($this->sendDelaySeconds()));

        return $message;
    }

    /**
     * Send a queued message through the Evolution API (with the typing delay)
     * and mark it `sent`. An `EvolutionException` bubbles to the job, which
     * marks the message `failed`.
     */
    public function deliver(WhatsappMessage $message): void
    {
        $conversation = $message->conversation;

        $override = config('whatsapp.phone_override');
        $raw = is_string($override) && $override !== '' ? $override : $conversation->target_jid;

        $number = PhoneNumber::normalize($raw);

        if ($number === null) {
            throw new EvolutionException('O número de destino do WhatsApp é inválido.');
        }

        if (PhoneNumber::normalize($conversation->target_jid) !== $number) {
            $conversation->forceFill(['target_jid' => $number])->save();
        }

        $response = $this->client->sendText(
            $conversation->whatsappNumber->instance_name,
            $number,
            $message->body,
            $this->typingDelayMs($message->body),
        );

        $message->forceFill([
            'message_key' => $this->uniqueKey($this->messageKey($response), $message),
            'status' => 'sent',
            'message_timestamp' => now(),
        ])->save();
    }

    /**
     * Queue delay in seconds: a small random window so the send never looks
     * instant. Defaults to 1–3s.
     */
    private function sendDelaySeconds(): int
    {
        $min = max(0, $this->intConfig('whatsapp.send_delay_min_seconds', 1));
        $max = max($min, $this->intConfig('whatsapp.send_delay_max_seconds', 3));

        return $min === $max ? $min : mt_rand($min, $max);
    }

    /**
     * Read an integer config value defensively (`config()` is mixed).
     */
    private function intConfig(string $key, int $default): int
    {
        $value = config($key);

        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * Typing delay in ms: scales with the message length (chars/second),
     * clamped to the configured window and jittered ±20%. This is the
     * Evolution `delay` — it shows "composing" before sending.
     */
    private function typingDelayMs(string $text): int
    {
        $min = max(500, $this->intConfig('whatsapp.typing_min_seconds', 2) * 1000);
        $max = max($min, $this->intConfig('whatsapp.typing_max_seconds', 8) * 1000);
        $cps = max(1, $this->intConfig('whatsapp.typing_chars_per_second', 30));

        $byLength = (int) round(mb_strlen($text) / $cps * 1000);
        $base = max($min, min($max, $byLength));

        $jitter = (int) round($base * (mt_rand(-20, 20) / 100));

        return max(500, min($max, $base + $jitter));
    }

    /**
     * The Evolution message id, with a deterministic fallback so the unique
     * `message_key` column is always filled even when the API omits the key.
     *
     * @param  array<string, mixed>  $response
     */
    private function messageKey(array $response): string
    {
        $key = $response['key'] ?? null;
        $id = is_array($key) ? ($key['id'] ?? null) : null;

        if (is_string($id) && $id !== '') {
            return $id;
        }

        return 'outbound-'.Str::uuid();
    }

    /**
     * Keep the temporary `queued-` key when the Evolution key is already taken
     * (e.g. a retried delivery), so the unique index never fails.
     */
    private function uniqueKey(string $key, WhatsappMessage $message): string
    {
        $taken = WhatsappMessage::query()
            ->where('message_key', $key)
            ->whereKeyNot($message->id)
            ->exists();

        return $taken ? $message->message_key : $key;
    }
}
