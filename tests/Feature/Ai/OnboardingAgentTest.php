<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Ai\Agents\OnboardingAgent;
use App\Ai\Tools\CompleteOnboarding;
use App\Ai\Tools\RecordStyleExample;
use App\Ai\Tools\SaveServiceProfile;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Tests\TestCase;

/**
 * ONB-01.2 (LLM interview) / ONB-02 (style simulation): the onboarding
 * agent chats with the user and records the learned identity incrementally
 * into AgentConfig through its three tools.
 *
 * The agent wiring is exercised under the SDK fake — zero real API calls.
 * Fakes intercept responses, so the tools are invoked directly, exactly
 * the way the gateway would ($tool->handle(new Request($arguments))).
 */
class OnboardingAgentTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // Agent wiring (fake gateway — validates Promptable, Remembers
    // Conversations and the opencode provider plumbing, no HTTP).
    // ------------------------------------------------------------------

    public function test_agent_returns_canned_response_and_remembers_the_conversation(): void
    {
        $user = User::factory()->create();

        OnboardingAgent::fake(['Olá! Vamos configurar seu assistente.']);

        $response = OnboardingAgent::make(user: $user)
            ->forUser($user)
            ->prompt('oi', provider: 'opencode');

        $this->assertSame('Olá! Vamos configurar seu assistente.', (string) $response);
        OnboardingAgent::assertPrompted('oi');
        OnboardingAgent::assertPromptedTimes(1);

        // RemembersConversations: the turn lands in a stored conversation.
        $this->assertNotNull($response->conversationId);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $response->conversationId,
            'role' => 'user',
            'content' => 'oi',
        ]);
    }

    // ------------------------------------------------------------------
    // The agent's brain.
    // ------------------------------------------------------------------

    public function test_instructions_cover_the_full_onboarding_flow(): void
    {
        $user = User::factory()->create();

        $instructions = (string) (new OnboardingAgent($user))->instructions();

        $this->assertNotSame('', trim($instructions));

        // The three tools the flow depends on, called by name.
        foreach (['SaveServiceProfile', 'RecordStyleExample', 'CompleteOnboarding'] as $toolName) {
            $this->assertStringContainsString($toolName, $instructions);
        }

        // Interview about profession, service, differentials and niche limits.
        $this->assertStringContainsStringIgnoringCase('entrevista', $instructions);
        $this->assertStringContainsStringIgnoringCase('profissão', $instructions);
        $this->assertStringContainsStringIgnoringCase('nichos', $instructions);

        // Simulation with an enacted lead persona.
        $this->assertStringContainsStringIgnoringCase('persona', $instructions);
        $this->assertStringContainsStringIgnoringCase('cenário', $instructions);

        // The rehearsal spans the FOUR post-template archetypes, one
        // per scenario: the lead already answered the initial template
        // message, and the user's reply is the agent's first FREE
        // message (ONB-02 scope upgrade).
        $this->assertStringContainsStringIgnoringCase('quatro cenários', $instructions);
        $this->assertStringContainsStringIgnoringCase('template', $instructions);
        $this->assertStringContainsStringIgnoringCase('curioso', $instructions);
        $this->assertStringContainsStringIgnoringCase('dúvidas', $instructions);
        $this->assertStringContainsStringIgnoringCase('não demonstra interesse', $instructions);
        $this->assertStringContainsStringIgnoringCase('demonstrou interesse', $instructions);

        // The agent scope is an unbreakable principle: initial contact
        // only, escalation to the human when the lead shows interest,
        // and no price negotiation by the agent.
        $this->assertStringContainsStringIgnoringCase('contato inicial', $instructions);
        $this->assertStringContainsStringIgnoringCase('escala', $instructions);
        $this->assertStringContainsStringIgnoringCase('negocia', $instructions);

        // Post-interest scenarios are explicitly prohibited, with the
        // rationale: by then the conversation belongs to the human.
        $this->assertStringContainsStringIgnoringCase('pós-interesse', $instructions);

        // Ground rules.
        $this->assertStringContainsStringIgnoringCase('português', $instructions);
        $this->assertStringContainsStringIgnoringCase('uma pergunta por vez', $instructions);
    }

    public function test_agent_exposes_the_three_recording_tools_bound_to_the_user(): void
    {
        $user = User::factory()->create();

        $tools = [...(new OnboardingAgent($user))->tools()];

        $this->assertCount(3, $tools);
        $this->assertInstanceOf(SaveServiceProfile::class, $tools[0]);
        $this->assertInstanceOf(RecordStyleExample::class, $tools[1]);
        $this->assertInstanceOf(CompleteOnboarding::class, $tools[2]);

        // The names the model calls the tools by, and the user they act for.
        $this->assertSame('SaveServiceProfile', ToolNameResolver::resolve($tools[0]));
        $this->assertSame('RecordStyleExample', ToolNameResolver::resolve($tools[1]));
        $this->assertSame('CompleteOnboarding', ToolNameResolver::resolve($tools[2]));

        foreach ($tools as $tool) {
            $this->assertSame($user->id, $tool->user->id);
            $this->assertNotSame('', trim((string) $tool->description()));
        }
    }

    /**
     * The SDK introspects schema() only on the real LLM call path (the
     * gateway wraps the returned props in an ObjectSchema to build the
     * tool definition) — the fake gateway never exercises it, so a
     * typo'd prop name or a missing required() would break the live
     * agent invisibly. Build each schema exactly the way the gateway
     * does and pin it.
     */
    public function test_onboarding_tools_expose_llm_ready_schemas(): void
    {
        $user = User::factory()->create();

        $tools = [
            [new SaveServiceProfile($user), ['service_description', 'niches']],
            [new RecordStyleExample($user), ['scenario', 'response']],
            [new CompleteOnboarding($user), ['tone_summary']],
        ];

        foreach ($tools as [$tool, $props]) {
            $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();

            // An object schema with exactly the expected props — no
            // typo'd keys, no extras for the model to hallucinate on.
            $this->assertSame('object', $schema['type']);
            $this->assertSame($props, array_keys($schema['properties']));

            // Every prop is required: the interview cannot skip one.
            $this->assertSame($props, $schema['required']);

            foreach ($props as $prop) {
                $this->assertSame('string', $schema['properties'][$prop]['type']);
                $this->assertNotSame('', trim((string) $schema['properties'][$prop]['description']));
            }
        }
    }

    // ------------------------------------------------------------------
    // Tools — invoked directly, as the gateway would.
    // ------------------------------------------------------------------

    public function test_save_service_profile_tool_persists_identity_fields(): void
    {
        $user = User::factory()->create();

        $result = (new SaveServiceProfile($user))->handle(new Request([
            'service_description' => 'Designer de marcas para pequenos negócios, com identidade visual completa e entrega rápida.',
            'niches' => 'Atende food trucks e lojas de bairro; não atende empresas de tecnologia nem partidos políticos.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        // Identity persisted, but the config stays incomplete while the
        // tone summary is still missing (monotonic gate not opened early).
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'service_description' => 'Designer de marcas para pequenos negócios, com identidade visual completa e entrega rápida.',
            'niches' => 'Atende food trucks e lojas de bairro; não atende empresas de tecnologia nem partidos políticos.',
            'config_completed_at' => null,
        ]);
    }

    public function test_record_style_example_tool_appends_scenario_and_response_pairs(): void
    {
        $user = User::factory()->create();
        AgentConfig::factory()->forUser($user)->create();

        $tool = new RecordStyleExample($user);

        $tool->handle(new Request([
            'scenario' => 'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro: "Como funciona esse atendimento?"',
            'response' => 'Oi, Bruno! Te explico rapidamente: eu crio as campanhas das suas redes sociais — quer que eu te conte como funciona?',
        ]));

        $tool->handle(new Request([
            'scenario' => 'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, sem interesse declarado: "Como vocês trabalham? E quanto custa?"',
            'response' => 'Oi, Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.',
        ]));

        $examples = $user->agentConfig()->firstOrFail()->style_examples;

        // The scenario/response pairs, in order.
        $this->assertSame(
            'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro: "Como funciona esse atendimento?"',
            $examples[0]['scenario'],
        );
        $this->assertSame(
            'Oi, Bruno! Te explico rapidamente: eu crio as campanhas das suas redes sociais — quer que eu te conte como funciona?',
            $examples[0]['response'],
        );
        $this->assertSame(
            'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, sem interesse declarado: "Como vocês trabalham? E quanto custa?"',
            $examples[1]['scenario'],
        );
        $this->assertSame(
            'Oi, Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.',
            $examples[1]['response'],
        );

        // Each example carries its own stable id (uuid), distinct per row.
        $this->assertTrue(Str::isUuid($examples[0]['id']));
        $this->assertTrue(Str::isUuid($examples[1]['id']));
        $this->assertNotSame($examples[0]['id'], $examples[1]['id']);
    }

    public function test_complete_onboarding_tool_rejects_completion_with_missing_identity(): void
    {
        $user = User::factory()->create();

        AgentConfig::factory()->forUser($user)->create([
            'service_description' => 'Consultor financeiro para autônomos.',
            'niches' => null,
        ]);

        try {
            (new CompleteOnboarding($user))->handle(new Request([
                'tone_summary' => 'Direto, cordial e objetivo.',
            ]));

            $this->fail('Expected CompleteOnboarding to reject the completion while niches is missing.');
        } catch (ValidationException $exception) {
            // The vendor convention: a ValidationException from a tool is
            // surfaced to the model as the tool result so it can re-ask.
            $errors = $exception->errors();

            $this->assertArrayNotHasKey('service_description', $errors);
            $this->assertArrayHasKey('niches', $errors);
            $this->assertStringContainsStringIgnoringCase('nichos', implode(' ', $errors['niches']));
            $this->assertStringContainsString('SaveServiceProfile', implode(' ', $errors['niches']));
        }

        $this->assertFalse(AgentConfigService::isComplete($user));
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'config_completed_at' => null,
        ]);
    }

    /**
     * The first identity branch of the completion gate: a blank service
     * description refuses with the single steering message that points
     * the model back to the interview (SaveServiceProfile), even when
     * the niches and the three style examples are already in place.
     */
    public function test_complete_onboarding_tool_rejects_completion_without_a_service_description(): void
    {
        $user = User::factory()->create();

        AgentConfig::factory()->forUser($user)->create([
            'service_description' => null,
            'niches' => 'Atende food trucks e lojas de bairro.',
            'style_examples' => [
                ['id' => (string) Str::uuid(), 'scenario' => 'Cenário um.', 'response' => 'Resposta um.'],
                ['id' => (string) Str::uuid(), 'scenario' => 'Cenário dois.', 'response' => 'Resposta dois.'],
                ['id' => (string) Str::uuid(), 'scenario' => 'Cenário três.', 'response' => 'Resposta três.'],
            ],
        ]);

        try {
            (new CompleteOnboarding($user))->handle(new Request([
                'tone_summary' => 'Direto, cordial e objetivo.',
            ]));

            $this->fail('Expected CompleteOnboarding to reject the completion while service_description is missing.');
        } catch (ValidationException $exception) {
            // Niches and the three examples are already recorded, so the
            // blank service description is the ONLY rule that fires.
            $errors = $exception->errors();

            $this->assertSame(['service_description'], array_keys($errors));
            $this->assertStringContainsStringIgnoringCase('descrição do serviço', implode(' ', $errors['service_description']));
            $this->assertStringContainsString('SaveServiceProfile', implode(' ', $errors['service_description']));
        }

        // The refusal wrote nothing: still pending, no tone summary.
        $this->assertFalse(AgentConfigService::isComplete($user));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertNull($config->tone_summary);
        $this->assertNull($config->config_completed_at);
    }

    public function test_complete_onboarding_tool_rejects_completion_with_fewer_than_three_style_examples(): void
    {
        $user = User::factory()->create();

        // The interview finished the identity (ONB-01.2)...
        (new SaveServiceProfile($user))->handle(new Request([
            'service_description' => 'Consultor financeiro para autônomos e MEIs.',
            'niches' => 'Atende autônomos de beleza e food service; não atende condomínios.',
        ]));

        // ...but only two of the three required rehearsals were recorded.
        $style = new RecordStyleExample($user);

        $style->handle(new Request([
            'scenario' => 'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro.',
            'response' => 'Oi, Bruno! Te explico rapidamente — quer que eu te conte como funciona?',
        ]));

        $style->handle(new Request([
            'scenario' => 'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, incluindo "quanto custa?".',
            'response' => 'Oi, Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.',
        ]));

        try {
            (new CompleteOnboarding($user))->handle(new Request([
                'tone_summary' => 'Cordial, direto e sem jargões técnicos.',
            ]));

            $this->fail('Expected CompleteOnboarding to reject the completion with fewer than three style examples.');
        } catch (ValidationException $exception) {
            // Only the style-example rule fired: the identity fields are
            // fine, the simulation is what fell short.
            $errors = $exception->errors();

            $this->assertArrayNotHasKey('service_description', $errors);
            $this->assertArrayNotHasKey('niches', $errors);
            $this->assertArrayHasKey('style_examples', $errors);
            $this->assertStringContainsStringIgnoringCase('três', implode(' ', $errors['style_examples']));
            $this->assertStringContainsString('RecordStyleExample', implode(' ', $errors['style_examples']));
        }

        // The refusal wrote nothing: still pending, no tone summary.
        $this->assertFalse(AgentConfigService::isComplete($user));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertNull($config->tone_summary);
        $this->assertNull($config->config_completed_at);
        $this->assertCount(2, $config->style_examples);
    }

    public function test_complete_onboarding_tool_unlocks_on_the_third_style_example(): void
    {
        $user = User::factory()->create();

        (new SaveServiceProfile($user))->handle(new Request([
            'service_description' => 'Consultor financeiro para autônomos e MEIs.',
            'niches' => 'Atende autônomos de beleza e food service; não atende condomínios.',
        ]));

        $style = new RecordStyleExample($user);

        $style->handle(new Request([
            'scenario' => 'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro.',
            'response' => 'Oi, Bruno! Te explico rapidamente — quer que eu te conte como funciona?',
        ]));

        $style->handle(new Request([
            'scenario' => 'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, incluindo "quanto custa?".',
            'response' => 'Oi, Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.',
        ]));

        // Blocked with two examples (the tool gate from the test above).
        try {
            (new CompleteOnboarding($user))->handle(new Request([
                'tone_summary' => 'Cordial, direto e sem jargões técnicos.',
            ]));

            $this->fail('Expected CompleteOnboarding to reject the completion with two style examples.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('style_examples', $exception->errors());
        }

        // The third recorded rehearsal opens the gate.
        $style->handle(new Request([
            'scenario' => 'Rafael, dono de uma academia, respondeu à mensagem inicial cético, sem interesse: "Já contratei um serviço parecido e não vi resultado."',
            'response' => 'Entendo, Rafael! Te mostro os resultados do primeiro mês e você decide.',
        ]));

        $result = (new CompleteOnboarding($user))->handle(new Request([
            'tone_summary' => 'Cordial, direto e sem jargões técnicos.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertSame('Cordial, direto e sem jargões técnicos.', $config->tone_summary);
        $this->assertCount(3, $config->style_examples);
        $this->assertNotNull($config->config_completed_at);
        $this->assertTrue(AgentConfigService::isComplete($user));
    }

    public function test_complete_onboarding_tool_completes_the_config_when_identity_is_present(): void
    {
        $user = User::factory()->create();

        // The agent flow fills service + niches first (ONB-01.2)...
        (new SaveServiceProfile($user))->handle(new Request([
            'service_description' => 'Consultor financeiro para autônomos e MEIs.',
            'niches' => 'Atende autônomos de beleza e food service; não atende condomínios.',
        ]));

        // ...then rehearses the tone across the three required
        // scenarios (ONB-02) before finishing.
        $style = new RecordStyleExample($user);

        $style->handle(new Request([
            'scenario' => 'Bruno, dono de uma confeitaria, respondeu à mensagem inicial curioso, sem interesse claro.',
            'response' => 'Oi, Bruno! Te explico rapidamente — quer que eu te conte como funciona?',
        ]));

        $style->handle(new Request([
            'scenario' => 'Marina, dona de uma floricultura, respondeu à mensagem inicial com dúvidas, incluindo "quanto custa?".',
            'response' => 'Oi, Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.',
        ]));

        $style->handle(new Request([
            'scenario' => 'Camila, dona de uma loja de roupas, respondeu à mensagem inicial demonstrando interesse: "Me interessou! Como seguimos?"',
            'response' => 'Camila, que ótimo! Vou pedir ao dono para te chamar no WhatsApp e ele segue com você.',
        ]));

        // ...then closes with the observed tone (ONB-02).
        $result = (new CompleteOnboarding($user))->handle(new Request([
            'tone_summary' => 'Cordial, direto e sem jargões técnicos.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertSame('Cordial, direto e sem jargões técnicos.', $config->tone_summary);
        $this->assertNotNull($config->config_completed_at);
        $this->assertTrue(AgentConfigService::isComplete($user));
    }
}
