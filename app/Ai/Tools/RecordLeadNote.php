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
 * Appends an entry to the lead's dossier: the agent's memory for the next turn
 * (including a follow-up days later) and the owner's visibility of how the
 * agent is handling the lead.
 */
class RecordLeadNote implements Tool
{
    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Anota uma entrada no dossiê do lead: o que aconteceu, o que ficou pendente e o que aprendeu. Use ao fim de cada turno relevante.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{body: string} $data */
        $data = $request->validate([
            'body' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        app(WhatsappConversationService::class)->recordNote(
            $this->conversation,
            (string) $data['body'],
        );

        return 'Nota registrada no dossiê do lead.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'body' => $schema->string()->required()->description(
                'Conteúdo da anotação, em português: resumo do que aconteceu, o que ficou pendente e o próximo passo.',
            ),
        ];
    }
}
