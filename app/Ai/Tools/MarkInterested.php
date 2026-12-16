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
 * Marks the lead as interested and hands the conversation to the human: the
 * service flags the lead as Potencial (notification) and closes the
 * conversation as escalated.
 */
class MarkInterested implements Tool
{
    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Marca o lead como interessado e escala a conversa para o atendimento humano. Chame quando o lead demonstrar interesse real no serviço.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{reason: string} $data */
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        app(WhatsappConversationService::class)->escalate(
            $this->conversation->opportunity,
            $data['reason'],
        );

        return 'Lead marcado como interessado. A conversa foi escalada para o atendimento humano.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->required()->description(
                'Motivo curto, em português, do interesse demonstrado pelo lead.',
            ),
        ];
    }
}
