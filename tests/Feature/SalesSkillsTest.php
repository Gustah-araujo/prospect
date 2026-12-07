<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\LeadSimulationAgent;
use App\Ai\SalesSkills\SalesSkillLibrary;
use App\Ai\Tools\FlagLeadSignal;
use App\Ai\Tools\LoadSalesSkill;
use App\Models\AgentConfig;
use App\Models\LeadSimulation;
use App\Models\LeadSimulationSkillLoad;
use App\Models\User;
use App\Services\LeadSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class SalesSkillsTest extends TestCase
{
    use RefreshDatabase;

    private const SKILLS = [
        'active-listening',
        'building-rapport',
        'discovery',
        'asking-effective-questions',
        'qualifying-leads',
        'objection-handling',
        'closing',
        'storytelling',
        'micro-commitment-stacking',
        'social-proof-injection',
        'competitor-mention-handling',
        'pricing-discussion-logic',
        'disqualification-messaging',
        'handoff-detection',
    ];

    public function test_all_sales_skills_are_vendored_with_valid_frontmatter(): void
    {
        foreach (self::SKILLS as $slug) {
            $path = base_path("resources/ai/sales-skills/{$slug}/SKILL.md");

            $this->assertFileExists($path);
            $content = file_get_contents($path);
            $this->assertIsString($content);
            $this->assertSame(1, preg_match('/\A---\R(?<frontmatter>.*?)\R---\R/s', $content, $matches), $slug);
            $this->assertMatchesRegularExpression('/^name:\s*\S.+$/m', $matches['frontmatter'], $slug);
            $this->assertMatchesRegularExpression('/^description:\s*\S.+$/m', $matches['frontmatter'], $slug);
        }

        $this->assertFileExists(base_path('resources/ai/sales-skills/README.md'));
    }

    public function test_catalog_reads_all_names_and_descriptions_from_the_vendored_frontmatter(): void
    {
        $catalog = (new SalesSkillLibrary)->catalog();

        $this->assertSame(self::SKILLS, array_keys($catalog));

        foreach (self::SKILLS as $slug) {
            $content = file_get_contents(base_path("resources/ai/sales-skills/{$slug}/SKILL.md"));
            $this->assertIsString($content);
            $this->assertSame(1, preg_match('/^name:\s*(.+)$/m', $content, $name));
            $this->assertSame(1, preg_match('/^description:\s*(.+)$/m', $content, $description));
            $this->assertSame(trim($name[1]), $catalog[$slug]['name']);
            $this->assertSame(trim($description[1]), $catalog[$slug]['description']);
        }
    }

    public function test_library_loads_the_complete_skill_content_and_rejects_unknown_slugs(): void
    {
        $library = new SalesSkillLibrary;
        $content = $library->load('active-listening');

        $this->assertStringContainsString('# Active Listening in Sales', $content);
        $this->assertSame(
            file_get_contents(base_path('resources/ai/sales-skills/active-listening/SKILL.md')),
            $content,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown sales skill [not-a-skill].');
        $library->load('not-a-skill');
    }

    public function test_when_to_use_catalog_covers_every_sales_skill_in_brazilian_portuguese(): void
    {
        $whenToUse = (new SalesSkillLibrary)->whenToUse();

        $this->assertSame(self::SKILLS, array_keys($whenToUse));

        foreach ($whenToUse as $description) {
            $this->assertNotSame('', trim($description));
        }

        $this->assertStringContainsString('objeção', $whenToUse['objection-handling']);
        $this->assertStringContainsString('responsável humano', $whenToUse['handoff-detection']);
    }

    public function test_load_sales_skill_tool_exposes_the_catalog_and_returns_content_without_a_simulation(): void
    {
        $user = $this->completedUser();
        $tool = new LoadSalesSkill($user, null);
        $schema = (new ObjectSchema(
            $tool->schema(new JsonSchemaTypeFactory),
        ))->toSchema();

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['skill'], array_keys($schema['properties']));
        $this->assertSame(['skill'], $schema['required']);
        $this->assertSame(self::SKILLS, $schema['properties']['skill']['enum']);
        $this->assertStringContainsString('Carrega uma habilidade de venda', (string) $tool->description());

        $result = $tool->handle(new Request(['skill' => 'objection-handling']));

        $this->assertStringContainsString('HABILIDADE CARREGADA: objection-handling.', $result);
        $this->assertStringContainsString('VOCÊ É o vendedor conversando no WhatsApp com o lead.', $result);
        $this->assertStringContainsString('# Objection Handling in Sales', $result);
        $this->assertStringContainsString('Continue falando português do Brasil', $result);
        $this->assertDatabaseCount('lead_simulation_skill_loads', 0);
    }

    public function test_load_sales_skill_tool_records_the_load_and_still_returns_the_skill_content(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $result = (new LoadSalesSkill($user, $simulation))
            ->handle(new Request(['skill' => 'discovery']));

        $this->assertDatabaseHas('lead_simulation_skill_loads', [
            'simulation_id' => $simulation->id,
            'slug' => 'discovery',
        ]);
        $this->assertStringContainsString('HABILIDADE CARREGADA: discovery.', $result);
        $this->assertStringContainsString('# Discovery in Sales', $result);
    }

    public function test_load_sales_skill_tool_rejects_an_unknown_slug(): void
    {
        $user = $this->completedUser();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown sales skill [not-a-skill].');

        (new LoadSalesSkill($user, null))->handle(new Request(['skill' => 'not-a-skill']));
    }

    public function test_skill_loads_are_recorded_and_listed_per_conversation_newest_first(): void
    {
        $service = new LeadSimulationService;
        $user = $this->completedUser();
        $first = $this->simulationFor($user);
        $second = $this->simulationFor($user);

        $service->recordSkillLoad($first, 'discovery');
        $oldest = LeadSimulationSkillLoad::query()->sole();
        $this->travel(1)->minutes();
        $service->recordSkillLoad($first, 'asking-effective-questions');
        $service->recordSkillLoad($second, 'closing');

        $skills = $service->skillsFor($first);

        $this->assertCount(2, $skills);
        $this->assertSame(['id', 'slug', 'loaded_at'], array_keys($skills[0]));
        $this->assertSame('asking-effective-questions', $skills[0]['slug']);
        $this->assertSame('discovery', $skills[1]['slug']);
        $this->assertTrue(Str::isUuid($skills[0]['id']));
        $this->assertIsString($skills[0]['loaded_at']);
        $this->assertSame($oldest->created_at?->toISOString(), $skills[1]['loaded_at']);
        $this->assertCount(1, $service->skillsFor($second));
        $this->assertCount(2, $first->skillLoads);
        $this->assertTrue($oldest->simulation->is($first));
        $this->assertDatabaseCount('lead_simulation_skill_loads', 3);
    }

    public function test_record_skill_load_rejects_an_unknown_slug(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown sales skill [not-a-skill].');

        (new LeadSimulationService)->recordSkillLoad($simulation, 'not-a-skill');
    }

    public function test_agent_instructions_include_the_skill_catalog_and_loading_rules_without_regressions(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $agent = new LeadSimulationAgent($user, null, $simulation);
        $instructions = (string) $agent->instructions();
        $whenToUse = (new SalesSkillLibrary)->whenToUse();

        $this->assertStringContainsString('HABILIDADES DE VENDA DISPONÍVEIS', $instructions);
        $this->assertStringContainsString('chame a tool LoadSalesSkill', $instructions);
        $this->assertStringContainsString('a carga não precisa ser anunciada ao lead', $instructions);

        foreach (self::SKILLS as $slug) {
            $this->assertStringContainsString("- {$slug}: {$whenToUse[$slug]}", $instructions);
        }

        $this->assertStringContainsString(
            'Carregue a habilidade ANTES de responder quando o momento aparecer (ex.: objeção → objection-handling; sinal de compra → closing; menção a concorrente → competitor-mention-handling); pode carregar mais de uma.',
            $instructions,
        );
        $this->assertStringContainsString(
            'A habilidade carregada define a estratégia do turno: siga-a mesmo que conflite com seu instinto; o texto em inglês é guia interno — a conversa continua em português do Brasil.',
            $instructions,
        );
        $this->assertStringContainsString(
            'Não cite as habilidades nem a biblioteca ao lead; elas são seu repertório interno.',
            $instructions,
        );
        $this->assertStringContainsString(
            'Habilidades de abertura: building-rapport e micro-commitment-stacking se aplicam desde o primeiro turno após a mensagem inicial.',
            $instructions,
        );
        $this->assertStringContainsString(
            'No PRIMEIRO turno da conversa, carregue building-rapport e micro-commitment-stacking; deixe discovery e asking-effective-questions para depois que a primeira ideia for apresentada.',
            $instructions,
        );
        $this->assertStringContainsString(
            'A pergunta de descoberta do primeiro turno é LEVE: uma pergunta curta e aberta, sem listar alternativas.',
            $instructions,
        );
        $this->assertStringContainsString('excesso de perguntas de situação parece interrogatório', $instructions);

        $this->assertStringContainsString('NUNCA presuma necessidade', $instructions);
        $this->assertStringContainsString('NUNCA repita o nome do lead.', $instructions);
        $this->assertStringContainsString('closing NÃO significa pedir a venda', $instructions);
        $this->assertStringContainsString('handoff-detection só se aplica a gatilhos explícitos', $instructions);
        $this->assertStringContainsString('pricing-discussion-logic serve para contextualizar sem citar valores', $instructions);
        $this->assertStringContainsString('no máximo 2 parágrafos curtos', $instructions);
        $this->assertStringContainsString('Primeiro contato obrigatório', $instructions);
        $this->assertStringContainsString((new LeadSimulationService)->outreachMessage($user, null), $instructions);
    }

    public function test_agent_registers_load_sales_skill_alongside_flag_lead_signal(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $tools = [...(new LeadSimulationAgent($user, null, $simulation))->tools()];

        $this->assertCount(2, $tools);
        $this->assertInstanceOf(FlagLeadSignal::class, $tools[0]);
        $this->assertInstanceOf(LoadSalesSkill::class, $tools[1]);
        $this->assertTrue($tools[1]->user->is($user));
        $this->assertTrue($tools[1]->simulation?->is($simulation));
    }

    public function test_agent_can_load_a_sales_skill_and_persist_its_result_in_the_conversation(): void
    {
        config(['ai.simulation_fake' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        LeadSimulationAgent::fake([
            new ToolCall('call-skill-1', 'LoadSalesSkill', ['skill' => 'objection-handling']),
            'Entendo a preocupação. O que pesou mais para você nessa decisão?',
        ]);

        (new LeadSimulationService)->chatTurn($simulation, 'Acho caro e já uso outra solução.');

        $simulation->refresh();
        $message = ConversationMessage::query()
            ->where('conversation_id', $simulation->conversation_id)
            ->where('role', 'assistant')
            ->latest('created_at')
            ->firstOrFail();
        $results = $message->tool_results;

        $this->assertSame('Entendo a preocupação. O que pesou mais para você nessa decisão?', $message->content);
        $this->assertCount(1, $results);
        $this->assertSame('LoadSalesSkill', $results[0]['name']);
        $this->assertSame(['skill' => 'objection-handling'], $results[0]['arguments']);
        $this->assertStringContainsString('HABILIDADE CARREGADA: objection-handling.', $results[0]['result']);
        $this->assertStringContainsString('# Objection Handling in Sales', $results[0]['result']);
        $this->assertDatabaseHas('lead_simulation_skill_loads', [
            'simulation_id' => $simulation->id,
            'slug' => 'objection-handling',
        ]);
        LeadSimulationAgent::assertPrompted('Acho caro e já uso outra solução.');
    }

    private function completedUser(): User
    {
        $user = User::factory()->create();
        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    private function simulationFor(User $user): LeadSimulation
    {
        return (new LeadSimulationService)->createFor($user);
    }
}
