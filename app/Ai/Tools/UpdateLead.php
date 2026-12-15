<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Contact;
use App\Models\User;
use App\Services\ContactService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Updates an existing contact/lead of the user (identified by UUID, e-mail
 * or phone). Only the provided fields change — a partial update, never a
 * duplicate creation. Scoped to the owner's contacts only.
 */
class UpdateLead implements Tool
{
    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Atualiza os dados de um lead/contato já cadastrado do usuário (nome, e-mail, telefone, empresa e/ou notas). Identifique o contato pelo UUID, e-mail ou telefone; apenas os campos informados são alterados e nenhum lead novo é criado.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{contact: string, name?: string|null, email?: string|null, phone?: string|null, company?: string|null, notes?: string|null} $data */
        $data = $request->validate([
            'contact' => ['required', 'string', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $identifier = trim($data['contact']);
        $updates = Arr::except($data, ['contact']);

        if ($updates === []) {
            throw ValidationException::withMessages([
                'contact' => 'Informe ao menos um campo para atualizar (name, email, phone, company ou notes).',
            ]);
        }

        $contact = $this->findContact($identifier);
        ContactService::update($contact, $updates);

        return "Lead atualizado: {$contact->refresh()->name}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'contact' => $schema->string()->required()->description(
                'Identificador do lead/contato: UUID, e-mail ou telefone cadastrado.',
            ),
            'name' => $schema->string()->nullable()->description('Novo nome do contato/negócio.'),
            'email' => $schema->string()->nullable()->description('Novo e-mail do contato.'),
            'phone' => $schema->string()->nullable()->description('Novo telefone do contato.'),
            'company' => $schema->string()->nullable()->description('Nova empresa do contato.'),
            'notes' => $schema->string()->nullable()->description('Novas notas do contato (substituem as atuais).'),
        ];
    }

    private function findContact(string $identifier): Contact
    {
        if (Str::isUuid($identifier)) {
            $contact = $this->user->contacts()->whereKey($identifier)->first();

            if ($contact instanceof Contact) {
                return $contact;
            }
        }

        $contact = $this->user->contacts()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])
            ->first();

        if ($contact instanceof Contact) {
            return $contact;
        }

        $matches = $this->user->contacts()
            ->where(fn ($query) => $query
                ->where('phone', $identifier)
                ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($identifier)]))
            ->get();

        if ($matches->count() === 1) {
            $contact = $matches->first();

            if ($contact instanceof Contact) {
                return $contact;
            }
        }

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'contact' => 'Mais de um lead corresponde a esse contato; informe o UUID do contato.',
            ]);
        }

        throw ValidationException::withMessages([
            'contact' => "Nenhum lead/contato encontrado para: {$identifier}.",
        ]);
    }
}
