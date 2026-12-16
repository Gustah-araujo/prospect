<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;

/**
 * Sends one outbound WhatsApp message for a conversation through the
 * Evolution API and persists it as a `WhatsappMessage` (`from_me = true`).
 *
 * The destination is the configured phone override when present, otherwise
 * the conversation's own `target_jid`; both are normalized to plain digits
 * (the Evolution `sendText` contract). When the override changes the
 * destination, the new `target_jid` is persisted so the inbound webhook can
 * still resolve the conversation by it.
 *
 * An `EvolutionException` bubbles to the caller (the conversation job), which
 * marks the conversation as failed — a failed send is never persisted as sent.
 */
class WhatsappSender
{
    public function __construct(private EvolutionClient $client) {}

    public function send(WhatsappConversation $conversation, string $text): WhatsappMessage
    {
        $override = config('whatsapp.phone_override');
        $raw = is_string($override) && $override !== '' ? $override : $conversation->target_jid;

        $number = PhoneNumber::normalize($raw);

        if ($number === null) {
            throw new EvolutionException('O número de destino do WhatsApp é inválido.');
        }

        if (PhoneNumber::normalize($conversation->target_jid) !== $number) {
            $conversation->forceFill(['target_jid' => $number])->save();
        }

        $delayMs = $this->replyDelayMs();

        /** @var array<string, mixed> $response */
        $response = $this->client->sendText(
            $conversation->whatsappNumber->instance_name,
            $number,
            $text,
            $delayMs,
        );

        return $conversation->messages()->create([
            'message_key' => $this->messageKey($response),
            'from_me' => true,
            'body' => $text,
            'status' => 'sent',
            'message_timestamp' => now(),
        ]);
    }

    /**
     * The Evolution humanized-delay (ms) configured for replies. Null when
     * the config is absent, so the payload keeps the T1 shape.
     */
    private function replyDelayMs(): ?int
    {
        $seconds = config('whatsapp.reply_delay_seconds');

        if (! is_numeric($seconds)) {
            return null;
        }

        return (int) $seconds * 1000;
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

        return 'outbound-'.((string) Str::uuid());
    }
}
