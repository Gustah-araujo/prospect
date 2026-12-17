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
 * Schedules a follow-up with the same contact: the conversation pauses as
 * `waiting_follow_up` and a delayed job runs the agent turn later.
 */
class ScheduleFollowUp implements Tool
{
    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Agenda um follow-up com o mesmo contato para daqui a N dias. Use quando o lead não recusou de vez, mas também não demonstrou interesse agora.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{days: int, note?: string|null} $data */
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:90'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        app(WhatsappConversationService::class)->scheduleFollowUp(
            $this->conversation,
            (int) $data['days'],
            isset($data['note']) ? (string) $data['note'] : null,
        );

        return 'Follow-up agendado para daqui a '.$data['days'].' dia(s).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->required()->description(
                'Em quantos dias o follow-up deve acontecer (1 a 90).',
            ),
            'note' => $schema->string()->description(
                'Anotação curta para o dossiê: o que ficou pendente e o que tentar no follow-up.',
            ),
        ];
    }
}
