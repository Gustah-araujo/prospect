<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\WhatsappConversation;
use App\Services\WhatsappConversationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Marks the lead as not interested and closes the conversation: the service
 * rejects the lead as lost (cycle + reason) and closes the conversation as
 * rejected.
 */
class MarkRejected implements Tool
{
    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Marca o lead como sem interesse e encerra a conversa. Chame quando o lead demonstrar desinteresse ou pedir para não continuar.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{reason: string} $data */
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        app(WhatsappConversationService::class)->reject(
            $this->conversation->opportunity,
            $data['reason'],
        );

        return 'Lead marcado como sem interesse. A conversa foi encerrada.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->required()->description(
                'Motivo curto, em português, do desinteresse demonstrado pelo lead.',
            ),
        ];
    }
}
