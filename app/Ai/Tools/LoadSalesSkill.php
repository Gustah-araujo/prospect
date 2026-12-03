<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\SalesSkills\SalesSkillLibrary;
use App\Models\LeadSimulation;
use App\Models\User;
use App\Services\LeadSimulationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Loads one vendored sales skill into the conversation on demand.
 */
class LoadSalesSkill implements Tool
{
    public function __construct(
        public User $user,
        public ?LeadSimulation $simulation,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega uma habilidade de venda para guiar o próximo turno da conversa. Use o slug adequado quando a situação se enquadrar no catálogo e siga o conteúdo carregado sem anunciá-lo ao lead.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{skill: string} $data */
        $data = $request->validate([
            'skill' => ['required', 'string'],
        ]);
        $slug = $data['skill'];
        $content = app(SalesSkillLibrary::class)->load($slug);

        if ($this->simulation !== null) {
            app(LeadSimulationService::class)->recordSkillLoad($this->simulation, $slug);
        }

        return <<<"SKILL"
        HABILIDADE CARREGADA: {$slug}. Siga esta habilidade a partir de agora. O texto foi escrito como orientação para vendedores/agentes: transponha ao seu papel — VOCÊ É o vendedor conversando no WhatsApp com o lead. Exemplos, diálogos e trechos de código são referência de técnica, não mensagens para copiar. Continue falando português do Brasil e respeitando as regras desta conversa.

        {$content}
        SKILL;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'skill' => $schema->string()->required()->enum(
                array_keys(app(SalesSkillLibrary::class)->catalog()),
            )->description('Slug da habilidade de venda que deve ser carregada para o próximo turno.'),
        ];
    }
}
