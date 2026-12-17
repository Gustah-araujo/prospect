<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\WhatsappConversation;
use App\Services\WhatsappSender;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Sends one outbound WhatsApp text message for the conversation. The agent
 * may call it at most once per turn: the first successful send sets the
 * in-memory guard and a second call is rejected (the LLM sees the error and
 * stops).
 */
class SendWhatsappMessage implements Tool
{
    private bool $sent = false;

    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Envia uma mensagem de texto ao lead pelo WhatsApp. Chame no máximo uma vez por turno; use o texto do usuário como base, no tom do agente.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($this->sent) {
            throw ValidationException::withMessages([
                'text' => 'Você já enviou uma mensagem neste turno. Envie no máximo uma por turno.',
            ]);
        }

        /** @var array{text: string} $data */
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
        ]);

        $message = app(WhatsappSender::class)->queue($this->conversation, $data['text']);

        $this->sent = true;

        return 'Mensagem enfileirada para envio: '.$message->body;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'text' => $schema->string()->required()->description(
                'Texto da mensagem a enviar ao lead, em português do Brasil, curto e cordial.',
            ),
        ];
    }
}
