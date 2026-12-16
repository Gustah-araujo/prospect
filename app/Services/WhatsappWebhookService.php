<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\ProcessWhatsappTurnJob;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappNumber;
use App\Support\PhoneNumber;
use Carbon\Carbon;

/**
 * Handles one Evolution `messages.upsert` webhook payload: resolves the
 * instance's WhatsApp number and the active conversation by normalized target
 * JID, dedups by the Evolution message key, persists the inbound message and
 * dispatches the queued agent turn.
 *
 * Everything that can be ignored is ignored with no effect (unknown instance,
 * group/status JID, own messages, duplicates) so the Evolution retry storm
 * never produces a second turn. Fail-closed by the controller's token check.
 */
class WhatsappWebhookService
{
    /**
     * Evolution media message fields mapped to the marker stored as the body
     * and the normalized media type persisted alongside it.
     *
     * @var array<string, array{body: string, type: string}>
     */
    private const MEDIA_MARKERS = [
        'imageMessage' => ['body' => '<imagem>', 'type' => 'image'],
        'audioMessage' => ['body' => '<áudio>', 'type' => 'audio'],
        'videoMessage' => ['body' => '<vídeo>', 'type' => 'video'],
        'documentMessage' => ['body' => '<documento>', 'type' => 'document'],
        'stickerMessage' => ['body' => '<sticker>', 'type' => 'sticker'],
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        if (! $this->isInboundUpsert($payload)) {
            return;
        }

        /** @var array<string, mixed> $data */
        $data = $payload['data'];

        /** @var array<string, mixed> $key */
        $key = $data['key'];

        $number = $this->resolveNumber($payload['instance'] ?? null);

        if (! $number instanceof WhatsappNumber) {
            return;
        }

        $conversation = $this->resolveConversation($number, $key['remoteJid'] ?? null);

        if (! $conversation instanceof WhatsappConversation) {
            return;
        }

        $messageKey = $key['id'] ?? null;

        if (! is_string($messageKey) || $messageKey === '') {
            return;
        }

        if (WhatsappMessage::query()->where('message_key', $messageKey)->exists()) {
            return;
        }

        [$body, $mediaType] = $this->extractBody(is_array($data['message'] ?? null) ? $data['message'] : []);

        $timestamp = $data['messageTimestamp'] ?? null;

        $conversation->messages()->create([
            'message_key' => $messageKey,
            'from_me' => false,
            'body' => $body,
            'media_type' => $mediaType,
            'message_timestamp' => is_numeric($timestamp)
                ? Carbon::createFromTimestamp($timestamp)
                : now(),
        ]);

        ProcessWhatsappTurnJob::dispatch($conversation);
    }

    /**
     * A lead-originated `messages.upsert` event: the right event, a data/key
     * array and not one of the account's own messages.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isInboundUpsert(array $payload): bool
    {
        if (($payload['event'] ?? null) !== 'messages.upsert') {
            return false;
        }

        if (! is_array($payload['data'] ?? null) || ! is_array($payload['data']['key'] ?? null)) {
            return false;
        }

        return ($payload['data']['key']['fromMe'] ?? false) !== true;
    }

    /**
     * The WhatsApp number behind the Evolution instance, or null when the
     * instance is unknown (ignored on purpose — no effect, still 200).
     */
    private function resolveNumber(mixed $instance): ?WhatsappNumber
    {
        if (! is_string($instance) || $instance === '') {
            return null;
        }

        return WhatsappNumber::query()->where('instance_name', $instance)->first();
    }

    /**
     * The most recently updated active conversation for this number and
     * normalized target JID, or null when the JID is a group/broadcast or no
     * conversation matches.
     */
    private function resolveConversation(WhatsappNumber $number, mixed $remoteJid): ?WhatsappConversation
    {
        if (! $this->isLeadJid($remoteJid)) {
            return null;
        }

        $digits = PhoneNumber::normalize(is_string($remoteJid) ? $remoteJid : null);

        if ($digits === null) {
            return null;
        }

        return WhatsappConversation::query()
            ->where('whatsapp_number_id', $number->id)
            ->where('target_jid', $digits)
            ->active()
            ->orderByDesc('updated_at')
            ->first();
    }

    /**
     * A lead JID: a non-empty string that is neither a group (`@g.us`) nor the
     * status broadcast.
     */
    private function isLeadJid(mixed $remoteJid): bool
    {
        if (! is_string($remoteJid) || $remoteJid === '') {
            return false;
        }

        return ! str_contains($remoteJid, '@g.us')
            && ! str_contains($remoteJid, 'status@broadcast');
    }

    /**
     * The inbound body and its media type: the conversation text, the extended
     * text, or a media marker. Plain text keeps `media_type` null.
     *
     * @param  array<string, mixed>  $message
     * @return array{0: string, 1: string|null}
     */
    private function extractBody(array $message): array
    {
        $text = $this->textBody($message);

        if ($text !== null) {
            return [$text, null];
        }

        return $this->mediaBody($message);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function textBody(array $message): ?string
    {
        $conversation = $message['conversation'] ?? null;

        if (is_string($conversation) && trim($conversation) !== '') {
            return $conversation;
        }

        $extended = $message['extendedTextMessage'] ?? null;
        $extendedText = is_array($extended) ? ($extended['text'] ?? null) : null;

        return is_string($extendedText) && trim($extendedText) !== '' ? $extendedText : null;
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{0: string, 1: string|null}
     */
    private function mediaBody(array $message): array
    {
        foreach (self::MEDIA_MARKERS as $field => $marker) {
            if (array_key_exists($field, $message)) {
                return [$marker['body'], $marker['type']];
            }
        }

        return ['', null];
    }
}
