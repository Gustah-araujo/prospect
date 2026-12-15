<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Services\ContactService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Persists the enrichment dossier on the run and, when the investigation
 * confirmed contact data, updates the underlying contact in place (never
 * creating a duplicate lead).
 */
class SaveEnrichment implements Tool
{
    public function __construct(public LeadEnrichmentRun $run) {}

    public function description(): Stringable|string
    {
        return 'Registra o dossiê de enriquecimento do lead em investigação: resumo, veredito de aderência ao perfil do usuário, fit score, porte, dores, sinais e fontes. Opcionalmente atualiza e-mail/telefone/empresa/notas do contato. Chame antes de TransitionLead.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{summary: string, verdict: string, fit_score?: int|null, company_size?: string|null, pains?: list<string>, signals?: list<string>, sources?: list<string>, contact?: array{email?: string|null, phone?: string|null, company?: string|null, notes?: string|null}} $data */
        $data = $request->validate([
            'summary' => ['required', 'string', 'max:4000'],
            'verdict' => ['required', 'string', 'in:faz_sentido,nao_faz_sentido'],
            'fit_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'company_size' => ['nullable', 'string', 'max:255'],
            'pains' => ['nullable', 'array', 'max:10'],
            'pains.*' => ['string', 'max:500'],
            'signals' => ['nullable', 'array', 'max:10'],
            'signals.*' => ['string', 'max:500'],
            'sources' => ['nullable', 'array', 'max:10'],
            'sources.*' => ['string', 'max:2000'],
            'contact' => ['nullable', 'array'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.phone' => ['nullable', 'string', 'max:255'],
            'contact.company' => ['nullable', 'string', 'max:255'],
            'contact.notes' => ['nullable', 'string', 'max:8000'],
        ]);

        $this->run->forceFill([
            'findings' => [
                'summary' => $data['summary'],
                'verdict' => $data['verdict'],
                'fit_score' => $data['fit_score'] ?? null,
                'company_size' => $data['company_size'] ?? null,
                'pains' => $data['pains'] ?? [],
                'signals' => $data['signals'] ?? [],
                'sources' => $data['sources'] ?? [],
            ],
        ])->save();

        $this->updateContact($data['contact'] ?? []);

        $score = $data['fit_score'] ?? null;
        $scoreLine = $score === null ? '' : " (fit {$score})";

        return 'Enriquecimento registrado: '.$this->verdictLabel($data['verdict']).'.'.$scoreLine;
    }

    /**
     * @param  array{email?: string|null, phone?: string|null, company?: string|null, notes?: string|null}  $contact
     */
    private function updateContact(array $contact): void
    {
        $updates = [];

        foreach (['email', 'phone', 'company', 'notes'] as $field) {
            if (array_key_exists($field, $contact)) {
                $updates[$field] = $contact[$field];
            }
        }

        if ($updates === []) {
            return;
        }

        $model = Contact::query()->whereKey($this->run->contact_id)->first();

        if (! $model instanceof Contact) {
            return;
        }

        ContactService::update($model, $updates);
    }

    private function verdictLabel(string $verdict): string
    {
        return $verdict === 'faz_sentido' ? 'faz sentido' : 'não faz sentido';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'summary' => $schema->string()->required()->description(
                'Resumo curto em português do que a investigação revelou sobre o negócio.',
            ),
            'verdict' => $schema->string()->required()->enum(['faz_sentido', 'nao_faz_sentido'])->description(
                'Aderência ao perfil do usuário: faz_sentido para um lead que vale perseguir, nao_faz_sentido para um que deve ser descartado.',
            ),
            'fit_score' => $schema->integer()->nullable()->min(0)->max(100)->description(
                'Confiança na aderência, de 0 a 100.',
            ),
            'company_size' => $schema->string()->nullable()->description(
                'Porte percebido (ex.: micro, pequeno, rede regional, grande rede).',
            ),
            'pains' => $schema->array()->nullable()->items($schema->string())->description(
                'Dores ou necessidades identificadas nos achados.',
            ),
            'signals' => $schema->array()->nullable()->items($schema->string())->description(
                'Sinais objetivos coletados (site, reviews, presença digital etc.).',
            ),
            'sources' => $schema->array()->nullable()->items($schema->string())->description(
                'URLs e fontes usadas na investigação.',
            ),
            'contact' => $schema->object([
                'email' => $schema->string()->nullable()->description('E-mail confirmado.'),
                'phone' => $schema->string()->nullable()->description('Telefone confirmado.'),
                'company' => $schema->string()->nullable()->description('Empresa confirmada.'),
                'notes' => $schema->string()->nullable()->description('Notas a registrar no contato (substituem as atuais).'),
            ])->nullable()->description(
                'Dados de contato confirmados; apenas os campos enviados são atualizados.',
            ),
        ];
    }
}
