<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Ai\Agents\AdjustmentAgent;
use App\Ai\Tools\DeleteStyleExample;
use App\Ai\Tools\RecordStyleExample;
use App\Ai\Tools\UpdateNicheLimits;
use App\Ai\Tools\UpdateServiceDescription;
use App\Ai\Tools\UpdateToneSummary;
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
 * CONF-04 (conversational adjustment): the adjustment agent chats with
 * the user and applies ONLY the requested change through its granular
 * tools — one field per tool, style examples added via the reused
 * RecordStyleExample and removed by id via DeleteStyleExample (legacy
 * rows normalized write-side, unknown ids refused so the model re-asks).
 *
 * The agent wiring is exercised under the SDK fake — zero real API calls.
 * Fakes intercept responses, so the tools are invoked directly, exactly
 * the way the gateway would ($tool->handle(new Request($arguments))).
 */
class AdjustmentAgentTest extends TestCase
{
    use RefreshDatabase;

    private function completedUser(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    // ------------------------------------------------------------------
    // Agent wiring (fake gateway — validates Promptable, Remembers
    // Conversations and the opencode provider plumbing, no HTTP).
    // ------------------------------------------------------------------

    public function test_agent_returns_canned_response_and_remembers_the_conversation(): void
    {
        $user = $this->completedUser();

        AdjustmentAgent::fake(['Olá! Vamos ajustar os seus dados.']);

        $response = AdjustmentAgent::make(user: $user)
            ->forUser($user)
            ->prompt('oi', provider: 'opencode');

        $this->assertSame('Olá! Vamos ajustar os seus dados.', (string) $response);
        AdjustmentAgent::assertPrompted('oi');
        AdjustmentAgent::assertPromptedTimes(1);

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

    public function test_instructions_cover_the_adjustment_dialogue(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Marina pergunta sobre entrega semanal.', 'Oi Marina! Sim, entrego.');
        $exampleId = $user->agentConfig()->firstOrFail()->style_examples[0]['id'];

        $instructions = (string) (new AdjustmentAgent($user))->instructions();

        $this->assertNotSame('', trim($instructions));

        // The five tools the flow depends on, called by name.
        foreach (['UpdateServiceDescription', 'UpdateNicheLimits', 'UpdateToneSummary', 'DeleteStyleExample', 'RecordStyleExample'] as $toolName) {
            $this->assertStringContainsString($toolName, $instructions);
        }

        // Adjustment dialogue, not an interview: it asks WHAT to change.
        $this->assertStringContainsStringIgnoringCase('ajustar', $instructions);
        $this->assertStringContainsStringIgnoringCase('o que', $instructions);

        // Scope rules: apply only the request, confirm the change and
        // never complete the onboarding (the config is already complete).
        $this->assertStringContainsStringIgnoringCase('somente o pedido', $instructions);
        $this->assertStringContainsString('CompleteOnboarding', $instructions);
        $this->assertStringContainsStringIgnoringCase('nunca', $instructions);
        $this->assertStringContainsStringIgnoringCase('confirme', $instructions);

        // The agent scope boundary travels with the adjustments:
        // recorded style examples stay within the initial-contact
        // frontier, and an out-of-scope request gets the boundary
        // explained plus an in-scope alternative offered.
        $this->assertStringContainsStringIgnoringCase('contato inicial', $instructions);
        $this->assertStringContainsStringIgnoringCase('escala', $instructions);
        $this->assertStringContainsStringIgnoringCase('fronteira', $instructions);

        // Ground rules.
        $this->assertStringContainsStringIgnoringCase('português', $instructions);

        // The agent knows the current state: it can show the values on
        // request and needs the example ids to remove the right one.
        $this->assertStringContainsString('Criação de sites institucionais para pequenos negócios.', $instructions);
        $this->assertStringContainsString((string) $exampleId, $instructions);
    }

    public function test_agent_exposes_the_five_adjustment_tools_bound_to_the_user(): void
    {
        $user = $this->completedUser();

        $tools = [...(new AdjustmentAgent($user))->tools()];

        $this->assertCount(5, $tools);
        $this->assertInstanceOf(UpdateServiceDescription::class, $tools[0]);
        $this->assertInstanceOf(UpdateNicheLimits::class, $tools[1]);
        $this->assertInstanceOf(UpdateToneSummary::class, $tools[2]);
        $this->assertInstanceOf(DeleteStyleExample::class, $tools[3]);
        $this->assertInstanceOf(RecordStyleExample::class, $tools[4]);

        // The names the model calls the tools by, and the user they act for.
        $this->assertSame('UpdateServiceDescription', ToolNameResolver::resolve($tools[0]));
        $this->assertSame('UpdateNicheLimits', ToolNameResolver::resolve($tools[1]));
        $this->assertSame('UpdateToneSummary', ToolNameResolver::resolve($tools[2]));
        $this->assertSame('DeleteStyleExample', ToolNameResolver::resolve($tools[3]));
        $this->assertSame('RecordStyleExample', ToolNameResolver::resolve($tools[4]));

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
    public function test_adjustment_tools_expose_llm_ready_schemas(): void
    {
        $user = $this->completedUser();

        $tools = [
            [new UpdateServiceDescription($user), ['service_description']],
            [new UpdateNicheLimits($user), ['niches']],
            [new UpdateToneSummary($user), ['tone_summary']],
            [new DeleteStyleExample($user), ['example_id']],
            [new RecordStyleExample($user), ['scenario', 'response']],
        ];

        foreach ($tools as [$tool, $props]) {
            $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();

            // An object schema with exactly the expected props — no
            // typo'd keys, no extras for the model to hallucinate on.
            $this->assertSame('object', $schema['type']);
            $this->assertSame($props, array_keys($schema['properties']));

            // Every prop is required: an adjustment cannot be applied
            // without the exact value to write.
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

    public function test_update_service_description_tool_touches_only_the_service_description(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');

        $result = (new UpdateServiceDescription($user))->handle(new Request([
            'service_description' => 'Consultoria financeira para autônomos, com fechamento mensal.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        // Only the requested field changed.
        $this->assertSame('Consultoria financeira para autônomos, com fechamento mensal.', $config->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $config->niches);
        $this->assertSame('Consultivo, direto e sem jargão técnico.', $config->tone_summary);
        $this->assertCount(1, $config->style_examples);
        $this->assertSame('Cenário um.', $config->style_examples[0]['scenario']);

        // The completion lock stays intact (monotonic).
        $this->assertNotNull($config->config_completed_at);
        $this->assertTrue(AgentConfigService::isComplete($user));
    }

    public function test_update_niche_limits_tool_touches_only_the_niches(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');

        $result = (new UpdateNicheLimits($user))->handle(new Request([
            'niches' => 'Atende clínicas e lojas de bairro; não atende políticos.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertSame('Atende clínicas e lojas de bairro; não atende políticos.', $config->niches);
        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $config->service_description);
        $this->assertSame('Consultivo, direto e sem jargão técnico.', $config->tone_summary);
        $this->assertCount(1, $config->style_examples);
        $this->assertNotNull($config->config_completed_at);
    }

    public function test_update_tone_summary_tool_touches_only_the_tone(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');

        $result = (new UpdateToneSummary($user))->handle(new Request([
            'tone_summary' => 'Descontraído, com emojis e frases curtas.',
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        $this->assertSame('Descontraído, com emojis e frases curtas.', $config->tone_summary);
        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $config->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $config->niches);
        $this->assertCount(1, $config->style_examples);
        $this->assertNotNull($config->config_completed_at);
    }

    public function test_delete_style_example_tool_removes_only_the_requested_example(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Marina pergunta sobre entrega semanal.', 'Oi Marina! Sim, entrego.');
        AgentConfigService::recordStyleExample($user, 'Rafael pede desconto.', 'Entendo, Rafael! Posso parcelar.');

        $examples = $user->agentConfig()->firstOrFail()->style_examples;

        $result = (new DeleteStyleExample($user))->handle(new Request([
            'example_id' => $examples[0]['id'],
        ]));

        $this->assertNotSame('', trim((string) $result));

        $config = $user->agentConfig()->firstOrFail();

        // Only the requested example is gone.
        $this->assertCount(1, $config->style_examples);
        $this->assertSame('Rafael pede desconto.', $config->style_examples[0]['scenario']);
        $this->assertSame($examples[1]['id'], $config->style_examples[0]['id']);

        // The identity fields and the completion stay untouched.
        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $config->service_description);
        $this->assertSame('Consultivo, direto e sem jargão técnico.', $config->tone_summary);
        $this->assertNotNull($config->config_completed_at);
    }

    public function test_delete_style_example_tool_normalizes_legacy_rows_when_deleting(): void
    {
        $user = User::factory()->create();

        // One modern row (with its uuid) and legacy rows recorded before
        // the per-example id existed.
        $modernId = (string) Str::uuid();

        AgentConfig::factory()->completed()->forUser($user)->create([
            'style_examples' => [
                ['scenario' => 'Legado um.', 'response' => 'Resposta um.'],
                ['scenario' => 'Legado dois.', 'response' => 'Resposta dois.'],
                ['id' => $modernId, 'scenario' => 'Moderno.', 'response' => 'Resposta três.'],
            ],
        ]);

        (new DeleteStyleExample($user))->handle(new Request([
            'example_id' => $modernId,
        ]));

        $examples = $user->agentConfig()->firstOrFail()->style_examples;

        // The modern row is gone; the legacy ones survived the rewrite
        // and came back with their write-side assigned ids.
        $this->assertCount(2, $examples);
        $this->assertSame('Legado um.', $examples[0]['scenario']);
        $this->assertTrue(Str::isUuid($examples[0]['id']));
        $this->assertSame('Legado dois.', $examples[1]['scenario']);
        $this->assertTrue(Str::isUuid($examples[1]['id']));
        $this->assertNotSame($examples[0]['id'], $examples[1]['id']);
    }

    public function test_delete_style_example_tool_rejects_an_unknown_id(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Marina pergunta sobre entrega semanal.', 'Oi Marina! Sim, entrego.');

        try {
            (new DeleteStyleExample($user))->handle(new Request([
                'example_id' => (string) Str::uuid(),
            ]));

            $this->fail('Expected DeleteStyleExample to refuse an unknown example id.');
        } catch (ValidationException $exception) {
            // The vendor convention: a ValidationException from a tool is
            // surfaced to the model as the tool result so it can re-ask.
            $errors = $exception->errors();

            $this->assertArrayHasKey('example_id', $errors);
            $this->assertStringContainsStringIgnoringCase('não encontrei', implode(' ', $errors['example_id']));
        }

        // The refusal wrote nothing: the recorded example is still there.
        $this->assertCount(1, $user->agentConfig()->firstOrFail()->style_examples);
    }

    public function test_record_style_example_via_the_adjustment_tools_appends_a_uuid_example(): void
    {
        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Marina pergunta sobre entrega semanal.', 'Oi Marina! Sim, entrego.');

        // The reused recording tool, wired into the adjustment agent.
        $tools = [...(new AdjustmentAgent($user))->tools()];
        $record = $tools[4];

        $this->assertInstanceOf(RecordStyleExample::class, $record);

        $record->handle(new Request([
            'scenario' => 'Camila pede desconto na proposta.',
            'response' => 'Camila, dá para parcelar em duas vezes, ajuda?',
        ]));

        $examples = $user->agentConfig()->firstOrFail()->style_examples;

        // Appended after the existing one, each with its own uuid id.
        $this->assertCount(2, $examples);
        $this->assertSame('Marina pergunta sobre entrega semanal.', $examples[0]['scenario']);
        $this->assertSame('Camila pede desconto na proposta.', $examples[1]['scenario']);
        $this->assertSame('Camila, dá para parcelar em duas vezes, ajuda?', $examples[1]['response']);
        $this->assertTrue(Str::isUuid($examples[1]['id']));
        $this->assertNotSame($examples[0]['id'], $examples[1]['id']);
    }
}
