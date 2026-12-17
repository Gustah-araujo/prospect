<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\WhatsappConversation;
use App\Services\WhatsappConversationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Schedules the first message to ANOTHER contact a referral pointed to (e.g.
 * the decision maker when the person who answered does not decide). The
 * contact is created/linked to the lead and its conversation is scheduled.
 */
class ScheduleMessageToContact implements Tool
{
    public function __construct(public WhatsappConversation $conversation) {}

    public function description(): Stringable|string
    {
        return 'Agenda a primeira mensagem para OUTRO contato que o lead indicou (ex.: o responsável, quando quem atende não tem poder de decisão). Cria/vincula o contato e agenda a abordagem inicial.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{name: string, phone?: string|null, note?: string|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $conversation = app(WhatsappConversationService::class)->scheduleMessageToContact(
            $this->conversation,
            (string) $data['name'],
            isset($data['phone']) ? (string) $data['phone'] : null,
            isset($data['note']) ? (string) $data['note'] : null,
        );

        if (! $conversation instanceof WhatsappConversation) {
            throw ValidationException::withMessages([
                'name' => 'Não foi possível agendar a mensagem para o novo contato (informe nome e telefone).',
            ]);
        }

        return 'Mensagem agendada para o novo contato '.$data['name'].'.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required()->description('Nome do novo contato indicado.'),
            'phone' => $schema->string()->description('Telefone do novo contato (com DDI se possível).'),
            'note' => $schema->string()->description('Anotação curta para o dossiê: por que este contato e o que tentar.'),
        ];
    }
}
