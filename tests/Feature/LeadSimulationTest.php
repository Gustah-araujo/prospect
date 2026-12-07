<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\LeadPersonaAgent;
use App\Ai\Agents\LeadSimulationAgent;
use App\Ai\Tools\FlagLeadSignal;
use App\Ai\Tools\LoadSalesSkill;
use App\Enums\LeadSignal;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\AgentConfig;
use App\Models\LeadSimulation;
use App\Models\LeadSimulationSignal;
use App\Models\User;
use App\Services\LeadSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\TestCase;

/**
 * Testing-only lead simulator v2: each stored simulation owns an LLM-generated
 * qualified-lead persona, an outreach conversation, its pending window and its
 * qualification signals. The commercial agent speaks first through the fixed
 * Meta-style template; later messages are free-form.
 */
class LeadSimulationTest extends TestCase
{
    use RefreshDatabase;

    private function completedUser(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /** @param array<string, mixed>|null $persona */
    private function simulationFor(User $user, ?array $persona = null): LeadSimulation
    {
        $simulation = (new LeadSimulationService)->createFor($user);

        if ($persona !== null) {
            $simulation->forceFill(['persona' => $persona])->save();
        }

        return $simulation;
    }

    public function test_simulation_routes_answer_404_when_testing_routes_are_disabled(): void
    {
        config(['testing_routes.enabled' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $this->actingAs($user)->get(route('testing.lead-sim.index'))->assertNotFound();
        $this->actingAs($user)->post(route('testing.lead-sim.store'))->assertNotFound();
        $this->actingAs($user)->get(route('testing.lead-sim.show', $simulation))->assertNotFound();
        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $simulation), ['message' => 'Olá'])
            ->assertNotFound();
        $this->actingAs($user)->delete(route('testing.lead-sim.destroy', $simulation))->assertNotFound();
    }

    public function test_simulation_routes_are_forbidden_while_the_agent_config_is_incomplete(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = User::factory()->create();
        AgentConfig::factory()->forUser($user)->create();
        $simulation = $this->simulationFor($user);

        $this->actingAs($user)->get(route('testing.lead-sim.index'))->assertForbidden();
        $this->actingAs($user)->post(route('testing.lead-sim.store'))->assertForbidden();
        $this->actingAs($user)->get(route('testing.lead-sim.show', $simulation))->assertForbidden();
        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $simulation), ['message' => 'Olá'])
            ->assertForbidden();
        $this->actingAs($user)->delete(route('testing.lead-sim.destroy', $simulation))->assertForbidden();
    }

    public function test_simulation_index_smoke_renders_the_expected_empty_props(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = $this->completedUser();
        $user->agentConfig()->update(['niches' => null]);

        $this->actingAs($user)
            ->get(route('testing.lead-sim.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Testing/LeadSimulator', false)
                ->where('simulations', [])
                ->where('simulation', null)
                ->where('messages', [])
                ->where('chatPending', false)
                ->where('signals', [])
                ->where('skills', [])
                ->where('nicheOptions', []));
    }

    public function test_store_creates_an_empty_simulation_dispatches_the_persona_job_and_opens_pending(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();

        $response = $this->actingAs($user)->post(route('testing.lead-sim.store'));

        $simulation = LeadSimulation::query()->sole();
        $response->assertRedirect(route('testing.lead-sim.show', $simulation));

        $this->assertTrue($simulation->user->is($user));
        $this->assertNull($simulation->persona);
        $this->assertNull($simulation->conversation_id);
        $this->assertNotNull($simulation->pending_since);
        $this->assertNull($user->agentConfig()->firstOrFail()->chat_pending_since);
        $this->assertDatabaseCount('agent_conversation_messages', 0);

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === ''
            && $job->mode === 'simulation-persona'
            && $job->simulation?->is($simulation));
    }

    public function test_persona_job_stores_the_fake_persona_and_the_filled_outreach_as_the_first_visible_message(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => true,
        ]);

        $user = User::factory()->create(['name' => 'Rafael Souza']);
        AgentConfig::factory()->completed()->forUser($user)->create();

        $this->actingAs($user)
            ->post(route('testing.lead-sim.store'))
            ->assertRedirect();

        $simulation = LeadSimulation::query()->sole();
        $simulation->refresh();

        $this->assertSame('Marina Duarte', $simulation->persona['nome']);
        $this->assertSame('Clínica Vida', $simulation->persona['empresa']);
        $this->assertSame(['site', 'digital', 'resumo'], array_keys($simulation->persona['publico']));
        $this->assertSame(['dores', 'necessidades', 'etapa', 'tom'], array_keys($simulation->persona['privado']));
        $this->assertSame('Site institucional simples, sem agendamento online.', $simulation->persona['publico']['site']);
        $this->assertSame('Agenda com horários ociosos', $simulation->persona['privado']['dores'][0]);
        $this->assertNotNull($simulation->conversation_id);
        $this->assertNull($simulation->pending_since);

        $expected = 'Olá, Marina! Tudo bem? Aqui é Rafael. Criação de sites institucionais para pequenos negócios — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?';
        $messages = (new LeadSimulationService)->messagesFor($simulation);

        $this->assertCount(1, $messages);
        $this->assertSame('assistant', $messages[0]['role']);
        $this->assertSame($expected, $messages[0]['content']);
        $this->assertStringNotContainsString('…', $messages[0]['content']);
        $this->assertStringContainsString('Criação de sites institucionais para pequenos negócios', $messages[0]['content']);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $simulation->conversation_id,
            'role' => 'assistant',
            'content' => $expected,
        ]);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $simulation->conversation_id,
            'role' => 'user',
            'content' => LeadSimulationService::OUTREACH_SEED,
        ]);
        $this->assertDatabaseCount('agent_conversation_messages', 2);
        LeadSimulationAgent::assertPrompted(LeadSimulationService::OUTREACH_SEED);
        LeadPersonaAgent::assertNeverPrompted();
    }

    public function test_outreach_truncates_a_long_service_description_at_a_word_boundary_without_ellipsis_or_dangling_connectors(): void
    {
        $user = User::factory()->create(['name' => 'Rafael Souza']);
        AgentConfig::factory()->completed()->forUser($user)->create([
            'service_description' => 'Desenvolvimento de sistemas personalizados para empresas que precisam organizar atendimento, vendas, estoque, financeiro e relatórios gerenciais com fornecedores e parceiros com soluções adicionais.',
        ]);

        $outreach = (new LeadSimulationService)->outreachMessage($user, ['nome' => 'Marina Duarte']);

        $this->assertSame(
            'Olá, Marina! Tudo bem? Aqui é Rafael. Desenvolvimento de sistemas personalizados para empresas que precisam organizar atendimento, vendas, estoque, financeiro e relatórios gerenciais — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?',
            $outreach,
        );
        $this->assertStringNotContainsString('…', $outreach);
        $this->assertStringContainsString('Desenvolvimento de sistemas personalizados', $outreach);
        $this->assertStringNotContainsString('gerenciais com.', $outreach);
    }

    public function test_persona_agent_extracts_json_from_markdown_without_persisting_its_own_conversation(): void
    {
        config(['ai.simulation_fake' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $raw = <<<'RAW'
        A persona solicitada está abaixo.
        ```json
        {
          "nome": "Bruno Almeida",
          "empresa": "Restaurante Sabor da Serra",
          "area": "Alimentação",
          "publico": {
            "site": "Site institucional com cardápio, sem reservas online.",
            "digital": "Instagram ativo com fotos dos pratos.",
            "resumo": "Restaurante familiar que atende na região da serra."
          },
          "privado": {
            "dores": ["Movimento fraco nos dias úteis"],
            "necessidades": ["Atrair reservas", "Divulgar o cardápio"],
            "etapa": "Avaliando opções de divulgação.",
            "tom": "Objetivo, com pouco tempo e cordial."
          }
        }
        ```
        RAW;

        LeadPersonaAgent::fake([$raw]);
        LeadSimulationAgent::fake(['Mensagem inicial']);

        (new LeadSimulationService)->runPersonaTurn($simulation);

        $simulation->refresh();

        $this->assertSame([
            'nome' => 'Bruno Almeida',
            'empresa' => 'Restaurante Sabor da Serra',
            'area' => 'Alimentação',
            'publico' => [
                'site' => 'Site institucional com cardápio, sem reservas online.',
                'digital' => 'Instagram ativo com fotos dos pratos.',
                'resumo' => 'Restaurante familiar que atende na região da serra.',
            ],
            'privado' => [
                'dores' => ['Movimento fraco nos dias úteis'],
                'necessidades' => ['Atrair reservas', 'Divulgar o cardápio'],
                'etapa' => 'Avaliando opções de divulgação.',
                'tom' => 'Objetivo, com pouco tempo e cordial.',
            ],
        ], $simulation->persona);
        $this->assertNotInstanceOf(Conversational::class, new LeadPersonaAgent($user));
        $this->assertDatabaseCount('agent_conversation_messages', 2);
        LeadPersonaAgent::assertPromptedTimes(1);
        LeadSimulationAgent::assertPrompted(LeadSimulationService::OUTREACH_SEED);
    }

    public function test_persona_parser_returns_safe_layered_defaults_for_an_unparseable_response(): void
    {
        config(['ai.simulation_fake' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $raw = 'Não foi possível estruturar a persona em JSON.';

        LeadPersonaAgent::fake([$raw]);
        LeadSimulationAgent::fake(['Mensagem inicial']);

        (new LeadSimulationService)->runPersonaTurn($simulation);

        $simulation->refresh();

        $this->assertSame([
            'nome' => 'Lead qualificado',
            'empresa' => 'Empresa não informada',
            'area' => 'Área não informada',
            'publico' => ['site' => '', 'digital' => '', 'resumo' => ''],
            'privado' => ['dores' => [], 'necessidades' => [], 'etapa' => '', 'tom' => ''],
        ], $simulation->persona);
    }

    public function test_chat_turns_keep_two_conversations_of_the_same_user_independent(): void
    {
        config(['ai.simulation_fake' => true]);

        $service = new LeadSimulationService;
        $user = $this->completedUser();
        $first = $service->createFor($user);
        $second = $service->createFor($user);

        $service->runPersonaTurn($first);
        $service->runPersonaTurn($second);

        $firstId = $first->fresh()->conversation_id;
        $secondId = $second->fresh()->conversation_id;

        $this->assertNotNull($firstId);
        $this->assertNotNull($secondId);
        $this->assertNotSame($firstId, $secondId);

        $service->chatTurn($first, 'Como funciona o atendimento?');

        $this->assertSame($firstId, $first->fresh()->conversation_id);
        $this->assertSame($secondId, $second->fresh()->conversation_id);
        $this->assertCount(3, $service->messagesFor($first->fresh()));
        $this->assertCount(1, $service->messagesFor($second->fresh()));
        $this->assertDatabaseMissing('agent_conversation_messages', [
            'conversation_id' => $secondId,
            'content' => 'Como funciona o atendimento?',
        ]);
    }

    public function test_message_requires_a_non_empty_string_of_at_most_2000_characters(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $route = route('testing.lead-sim.message', $simulation);

        $this->actingAs($user)
            ->post($route)
            ->assertInvalid(['message' => 'Escreva uma mensagem para o assistente.']);

        $this->actingAs($user)
            ->post($route, ['message' => ['not-a-string']])
            ->assertInvalid(['message' => 'A mensagem deve ser um texto.']);

        $this->actingAs($user)
            ->post($route, ['message' => str_repeat('a', 2001)])
            ->assertInvalid(['message' => 'A mensagem não pode ter mais de 2000 caracteres.']);

        Queue::assertNotPushed(ProcessAgentChatTurn::class);
        $this->assertNull($simulation->fresh()->pending_since);
    }

    public function test_message_dispatches_the_job_for_its_conversation_and_opens_only_its_pending_window(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $simulation), ['message' => 'Como funciona o serviço?'])
            ->assertRedirect(route('testing.lead-sim.show', $simulation));

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === 'Como funciona o serviço?'
            && $job->mode === 'simulation'
            && $job->simulation?->is($simulation));

        $this->assertNotNull($simulation->fresh()->pending_since);
        $this->assertNull($user->agentConfig()->firstOrFail()->chat_pending_since);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_pending_is_scoped_to_each_conversation(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();
        $first = $this->simulationFor($user);
        $second = $this->simulationFor($user);

        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $first), ['message' => 'Olá'])
            ->assertRedirect(route('testing.lead-sim.show', $first));

        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $first), ['message' => 'Ainda estou aqui'])
            ->assertInvalid(['message' => 'Aguarde o agente responder.']);

        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $second), ['message' => 'Outra conversa'])
            ->assertRedirect(route('testing.lead-sim.show', $second));

        Queue::assertPushed(ProcessAgentChatTurn::class, 2);
        $this->assertNotNull($first->fresh()->pending_since);
        $this->assertNotNull($second->fresh()->pending_since);
    }

    public function test_a_stale_simulation_window_self_heals_on_render(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $simulation->forceFill([
            'pending_since' => now()->subMinutes(LeadSimulationService::STALE_AFTER_MINUTES + 1),
        ])->save();

        $this->actingAs($user)
            ->get(route('testing.lead-sim.show', $simulation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('chatPending', false));

        $this->assertNull($simulation->fresh()->pending_since);
    }

    public function test_destroy_removes_the_simulation_and_its_signals(): void
    {
        config(['testing_routes.enabled' => true]);

        $service = new LeadSimulationService;
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $service->recordSignal($simulation, LeadSignal::Interesse->value, 'Quero saber mais.');
        $service->recordSignal($simulation, LeadSignal::Qualificado->value);

        $this->actingAs($user)
            ->delete(route('testing.lead-sim.destroy', $simulation))
            ->assertRedirect(route('testing.lead-sim.index'));

        $this->assertDatabaseMissing('lead_simulations', ['id' => $simulation->id]);
        $this->assertDatabaseCount('lead_simulation_signals', 0);
    }

    public function test_a_simulation_owned_by_another_user_is_not_found(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();
        $other = $this->completedUser();
        $foreign = $this->simulationFor($other);

        $this->actingAs($user)->get(route('testing.lead-sim.show', $foreign))->assertNotFound();
        $this->actingAs($user)
            ->post(route('testing.lead-sim.message', $foreign), ['message' => 'Olá'])
            ->assertNotFound();
        $this->actingAs($user)->delete(route('testing.lead-sim.destroy', $foreign))->assertNotFound();

        $this->assertDatabaseHas('lead_simulations', ['id' => $foreign->id]);
        Queue::assertNotPushed(ProcessAgentChatTurn::class);
    }

    public function test_signals_are_recorded_and_listed_per_conversation_newest_first(): void
    {
        $service = new LeadSimulationService;
        $user = $this->completedUser();
        $first = $this->simulationFor($user);
        $second = $this->simulationFor($user);

        $service->recordSignal($first, LeadSignal::Interesse->value, 'Quero entender como funciona.');
        $this->travel(1)->minutes();
        $service->recordSignal($first, LeadSignal::Qualificado->value);
        $service->recordSignal($second, LeadSignal::NaoInteressado->value, 'Não tenho interesse.');

        $signals = $service->signalsFor($first);

        $this->assertCount(2, $signals);
        $this->assertSame(LeadSignal::Qualificado->value, $signals[0]['signal']);
        $this->assertNull($signals[0]['excerpt']);
        $this->assertSame(LeadSignal::Interesse->value, $signals[1]['signal']);
        $this->assertSame('Quero entender como funciona.', $signals[1]['excerpt']);
        $this->assertTrue(Str::isUuid($signals[0]['id']));
        $this->assertIsString($signals[0]['created_at']);
        $this->assertCount(1, $service->signalsFor($second));

        $stored = LeadSimulationSignal::query()
            ->where('simulation_id', $first->id)
            ->oldest('created_at')
            ->firstOrFail();

        $this->assertSame(LeadSignal::Interesse, $stored->signal);
        $this->assertTrue($stored->user->is($user));
        $this->assertTrue($stored->simulation->is($first));
        $this->assertDatabaseCount('lead_simulation_signals', 3);
    }

    public function test_flag_lead_signal_tool_persists_the_signal_with_its_simulation_id(): void
    {
        config(['ai.simulation_fake' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user, [
            'nome' => 'Marina Duarte',
            'empresa' => 'Clínica Vida',
            'area' => 'Saúde',
            'publico' => [
                'site' => 'Site institucional.',
                'digital' => 'Instagram ativo.',
                'resumo' => 'Clínica de atendimento particular.',
            ],
            'privado' => [
                'dores' => ['Agenda ociosa'],
                'necessidades' => ['Atrair pacientes'],
                'etapa' => 'Avaliando opções.',
                'tom' => 'Direta e cordial.',
            ],
        ]);

        LeadSimulationAgent::fake([
            new ToolCall('call-signal-1', 'FlagLeadSignal', [
                'signal' => LeadSignal::Qualificado->value,
                'excerpt' => 'Quero contratar para a minha clínica.',
            ]),
            'Perfeito! O responsável vai continuar o atendimento com você.',
        ]);

        (new LeadSimulationService)->chatTurn($simulation, 'Quero contratar para a minha clínica.');

        $this->assertDatabaseHas('lead_simulation_signals', [
            'user_id' => $user->id,
            'simulation_id' => $simulation->id,
            'signal' => LeadSignal::Qualificado->value,
            'excerpt' => 'Quero contratar para a minha clínica.',
        ]);
        LeadSimulationAgent::assertPrompted('Quero contratar para a minha clínica.');
    }

    public function test_agent_uses_only_public_lead_research_and_binds_the_signal_tool_to_the_conversation(): void
    {
        $user = User::factory()->create(['name' => 'Rafael Souza']);
        AgentConfig::factory()->completed()->forUser($user)->create([
            'style_examples' => [[
                'id' => (string) Str::uuid(),
                'scenario' => 'Lead curioso.',
                'response' => 'Oi! Posso te explicar rapidinho como funciona.',
            ]],
        ]);
        $persona = [
            'nome' => 'Marina Duarte',
            'empresa' => 'Clínica Vida',
            'area' => 'Saúde e bem-estar',
            'publico' => [
                'site' => 'Site institucional simples, sem agendamento online.',
                'digital' => 'Instagram ativo com fotos dos tratamentos.',
                'resumo' => 'Clínica que atende pacientes particulares na região.',
            ],
            'privado' => [
                'dores' => ['Agenda com horários ociosos'],
                'necessidades' => ['Atrair pacientes', 'Divulgar tratamentos'],
                'etapa' => 'Já comparou sistemas prontos.',
                'tom' => 'Direto e desconfiado de promessas genéricas.',
            ],
        ];
        $simulation = $this->simulationFor($user, $persona);

        $agent = new LeadSimulationAgent($user, $persona, $simulation);
        $instructions = (string) $agent->instructions();

        $this->assertStringContainsString('Criação de sites institucionais para pequenos negócios.', $instructions);
        $this->assertStringContainsString('Clínicas, restaurantes e escritórios de advocacia.', $instructions);
        $this->assertStringContainsString('Consultivo, direto e sem jargão técnico.', $instructions);
        $this->assertStringContainsString('Oi! Posso te explicar rapidinho como funciona.', $instructions);
        $this->assertStringContainsString('Marina Duarte', $instructions);
        $this->assertStringContainsString('Clínica Vida', $instructions);
        $this->assertStringContainsString('Saúde e bem-estar', $instructions);
        $this->assertStringContainsString('publico', $instructions);
        $this->assertStringContainsString('Site institucional simples, sem agendamento online.', $instructions);
        $this->assertStringContainsString('Instagram ativo com fotos dos tratamentos.', $instructions);
        $this->assertStringContainsString('Clínica que atende pacientes particulares na região.', $instructions);
        $this->assertStringNotContainsString('Agenda com horários ociosos', $instructions);
        $this->assertStringNotContainsString('Atrair pacientes', $instructions);
        $this->assertStringNotContainsString('Já comparou sistemas prontos.', $instructions);
        $this->assertStringNotContainsString('Direto e desconfiado de promessas genéricas.', $instructions);
        $this->assertStringContainsString('NUNCA presuma necessidade', $instructions);
        $this->assertStringContainsString('pesquisou em fontes abertas', $instructions);
        $this->assertStringContainsString('PROIBIDO dizer', $instructions);
        $this->assertStringContainsString('NUNCA repita o nome do lead.', $instructions);
        $this->assertStringContainsString('(usado apenas na primeira mensagem, que já o inclui)', $instructions);
        $this->assertStringContainsString('no máximo 2 parágrafos curtos', $instructions);
        $this->assertStringContainsString('Como apresentar ideias de trabalho', $instructions);
        $this->assertStringContainsString('uma ideia por mensagem', $instructions);
        $this->assertStringContainsString('Poderíamos desenvolver um sistema que faça X', $instructions);
        $this->assertStringContainsString('Poderíamos fazer uma campanha de captação de leads para aquecer o lead e converter em uma campanha posterior', $instructions);
        $this->assertStringContainsString('interesse real', $instructions);
        $this->assertStringContainsString('ideia de trabalho tiver sido apresentada e bem recebida', $instructions);
        $this->assertStringContainsString('intenção explícita de avançar', $instructions);
        $this->assertStringContainsString('perguntas sobre preço NÃO escalam', $instructions);
        $this->assertStringContainsString('closing NÃO significa pedir a venda', $instructions);
        $this->assertStringContainsString('handoff-detection só se aplica a gatilhos explícitos', $instructions);
        $this->assertStringContainsString('pricing-discussion-logic serve para contextualizar sem citar valores', $instructions);
        $this->assertStringContainsString('NUNCA pergunte', $instructions);
        $this->assertStringContainsString('EXATAMENTE', $instructions);
        $this->assertStringContainsString(
            'Olá, Marina! Tudo bem? Aqui é Rafael. Criação de sites institucionais para pequenos negócios — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?',
            $instructions,
        );

        $tools = [...$agent->tools()];

        $this->assertCount(2, $tools);
        $this->assertInstanceOf(FlagLeadSignal::class, $tools[0]);
        $this->assertTrue($tools[0]->simulation->is($simulation));
        $this->assertInstanceOf(LoadSalesSkill::class, $tools[1]);
    }

    public function test_agent_instructions_forbid_repeating_the_lead_name_after_the_first_message(): void
    {
        $user = $this->completedUser();
        $persona = ['nome' => 'Marina Duarte'];
        $simulation = $this->simulationFor($user, $persona);

        $instructions = (string) (new LeadSimulationAgent($user, $persona, $simulation))->instructions();

        $this->assertStringContainsString(
            'Nome: Marina Duarte (usado apenas na primeira mensagem, que já o inclui)',
            $instructions,
        );
        $this->assertStringContainsString('NUNCA repita o nome do lead.', $instructions);
        $this->assertStringContainsString('nem para chamar, nem no meio, nem no fim', $instructions);
        $this->assertStringContainsString(
            'A saudação com o nome é exclusiva desta primeira mensagem',
            $instructions,
        );
        $this->assertStringContainsString(
            'nunca use o nome do lead em mensagens após a primeira',
            $instructions,
        );
        $this->assertStringContainsString('Olá, Marina!', $instructions);
    }

    public function test_agent_instructions_handle_a_missing_lead_name(): void
    {
        $user = $this->completedUser();
        $persona = ['nome' => '', 'empresa' => 'Vistoria Express', 'area' => 'Vistoria veicular'];
        $simulation = $this->simulationFor($user, $persona);

        $instructions = (string) (new LeadSimulationAgent($user, $persona, $simulation))->instructions();

        $this->assertStringContainsString('Nome: não informado', $instructions);
        $this->assertStringContainsString('o nome do responsável pode faltar', $instructions);
        $this->assertStringNotContainsString('Olá, Lead!', $instructions);
        $this->assertStringContainsString(
            (new LeadSimulationService)->outreachMessage($user, $persona),
            $instructions,
        );
    }

    public function test_outreach_uses_a_no_name_template_when_the_persona_has_no_name(): void
    {
        $user = User::factory()->create(['name' => 'Rafael Souza']);
        AgentConfig::factory()->completed()->forUser($user)->create();

        $outreach = (new LeadSimulationService)->outreachMessage($user, ['nome' => '']);

        $this->assertSame(
            'Olá! Tudo bem? Aqui é Rafael. Criação de sites institucionais para pequenos negócios — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?',
            $outreach,
        );
        $this->assertStringNotContainsString('Lead', $outreach);
        $this->assertStringNotContainsString('Olá, !', $outreach);
    }

    public function test_parse_persona_keeps_an_empty_name_when_the_json_is_valid(): void
    {
        config(['ai.simulation_fake' => false]);

        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);
        $raw = <<<'RAW'
        {
          "nome": "",
          "empresa": "Vistoria Express",
          "area": "Vitoria veicular",
          "publico": {
            "site": "Site institucional com formulário de contato.",
            "digital": "",
            "resumo": "Empresa familiar com duas unidades."
          },
          "privado": {
            "dores": ["Agenda manual"],
            "necessidades": ["Organizar os pedidos"],
            "etapa": "Avaliando opções.",
            "tom": "Direto."
          }
        }
        RAW;

        LeadPersonaAgent::fake([$raw]);
        LeadSimulationAgent::fake(['Mensagem inicial']);

        (new LeadSimulationService)->runPersonaTurn($simulation);

        $simulation->refresh();

        $this->assertSame('', $simulation->persona['nome']);
        $this->assertSame('Vistoria Express', $simulation->persona['empresa']);
        $this->assertSame('Site institucional com formulário de contato.', $simulation->persona['publico']['site']);
        $this->assertSame('', $simulation->persona['publico']['digital']);
        $this->assertSame('Empresa familiar com duas unidades.', $simulation->persona['publico']['resumo']);
    }

    public function test_agent_instructions_prioritize_a_light_discovery_question_then_the_idea(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $instructions = (string) (new LeadSimulationAgent($user, null, $simulation))->instructions();

        $this->assertStringContainsString('Faça UMA pergunta de descoberta leve', $instructions);
        $this->assertStringContainsString(
            'uma pergunta de descoberta leve, apresente a PRIMEIRA IDEIA DE TRABALHO',
            $instructions,
        );
        $this->assertStringContainsString('nunca responda só com um agradecimento', $instructions);
        $this->assertStringContainsString('Nunca enumere alternativas', $instructions);
    }

    public function test_agent_instructions_demand_natural_non_robotic_whatsapp_style(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $instructions = (string) (new LeadSimulationAgent($user, null, $simulation))->instructions();

        $this->assertStringContainsString('Estilo e naturalidade no WhatsApp', $instructions);
        $this->assertStringContainsString('frases curtas e coloquiais', $instructions);
        $this->assertStringContainsString(
            'Nunca comente o próprio processo nem justifique a sua abordagem: nada de',
            $instructions,
        );
        $this->assertStringContainsString('sem parágrafo de autodefesa', $instructions);
        $this->assertStringContainsString('Não peça desculpas longas', $instructions);
    }

    public function test_agent_ignores_legacy_private_fields_and_handles_a_missing_persona(): void
    {
        $user = $this->completedUser();
        $legacy = [
            'nome' => 'Lead Antigo',
            'empresa' => 'Empresa Antiga',
            'area' => 'Comércio',
            'necessidades' => ['Necessidade privada legada que não pode vazar'],
            'contexto' => 'Contexto privado legado que não pode vazar',
        ];
        $simulation = $this->simulationFor($user, $legacy);

        $legacyInstructions = (string) (new LeadSimulationAgent($user, $legacy, $simulation))->instructions();
        $missingInstructions = (string) (new LeadSimulationAgent($user, null, $simulation))->instructions();

        foreach ([$legacyInstructions, $missingInstructions] as $instructions) {
            $this->assertStringContainsString('sem informação pública registrada; não invente pesquisa', $instructions);
            $this->assertStringNotContainsString('Necessidade privada legada que não pode vazar', $instructions);
            $this->assertStringNotContainsString('Contexto privado legado que não pode vazar', $instructions);
        }

        $this->assertStringContainsString('Lead Antigo', $legacyInstructions);
        $this->assertStringContainsString('Empresa Antiga', $legacyInstructions);
        $this->assertStringContainsString('Comércio', $legacyInstructions);
    }

    public function test_flag_lead_signal_tool_exposes_the_three_signal_values_in_its_schema(): void
    {
        $user = $this->completedUser();
        $simulation = $this->simulationFor($user);

        $schema = (new ObjectSchema(
            (new FlagLeadSignal($simulation))->schema(new JsonSchemaTypeFactory),
        ))->toSchema();

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['signal', 'excerpt'], array_keys($schema['properties']));
        $this->assertSame(['signal'], $schema['required']);
        $this->assertSame([
            LeadSignal::Interesse->value,
            LeadSignal::Qualificado->value,
            LeadSignal::NaoInteressado->value,
        ], $schema['properties']['signal']['enum']);
    }

    public function test_index_selects_the_latest_conversation_and_lists_sidebar_summaries_newest_first(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = $this->completedUser();
        $older = $this->simulationFor($user, ['nome' => 'Lead Antigo']);
        $this->travel(1)->minutes();
        $newer = $this->simulationFor($user, ['nome' => 'Lead Novo']);
        $service = new LeadSimulationService;
        $service->recordSkillLoad($newer, 'discovery');
        $service->recordSkillLoad($older, 'closing');

        $this->actingAs($user)
            ->get(route('testing.lead-sim.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Testing/LeadSimulator', false)
                ->has('simulations', 2)
                ->where('simulations.0.id', $newer->id)
                ->where('simulations.0.title', 'Lead Novo')
                ->where('simulations.1.id', $older->id)
                ->where('simulations.1.title', 'Lead Antigo')
                ->where('simulation.id', $newer->id)
                ->where('simulation.persona.nome', 'Lead Novo')
                ->where('messages', [])
                ->where('chatPending', false)
                ->where('signals', [])
                ->has('skills', 1)
                ->where('skills.0.slug', 'discovery'));
    }

    public function test_show_renders_the_requested_conversation_with_all_its_props(): void
    {
        config(['testing_routes.enabled' => true]);

        $service = new LeadSimulationService;
        $user = $this->completedUser();
        $selected = $this->simulationFor($user, ['nome' => 'Lead Selecionado']);
        $other = $this->simulationFor($user, ['nome' => 'Outro Lead']);
        $selected->forceFill(['pending_since' => now()])->save();
        $service->recordSignal($selected, LeadSignal::Interesse->value, 'Tenho interesse.');
        $service->recordSkillLoad($selected, 'asking-effective-questions');
        $service->recordSkillLoad($other, 'closing');

        $this->actingAs($user)
            ->get(route('testing.lead-sim.show', $selected))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Testing/LeadSimulator', false)
                ->has('simulations', 2)
                ->where('simulation.id', $selected->id)
                ->where('simulation.persona.nome', 'Lead Selecionado')
                ->where('messages', [])
                ->where('chatPending', true)
                ->has('signals', 1)
                ->where('signals.0.signal', LeadSignal::Interesse->value)
                ->has('skills', 1)
                ->where('skills.0.slug', 'asking-effective-questions')
                ->has('nicheOptions'));
    }

    public function test_store_validates_the_optional_niche(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();
        $route = route('testing.lead-sim.store');

        $this->actingAs($user)
            ->post($route, ['niche' => str_repeat('a', 256)])
            ->assertInvalid(['niche' => 'O nicho não pode ter mais de 255 caracteres.']);

        $this->actingAs($user)
            ->post($route, ['niche' => ['Clínicas']])
            ->assertInvalid(['niche' => 'O nicho deve ser um texto.']);

        Queue::assertNotPushed(ProcessAgentChatTurn::class);
        $this->assertDatabaseCount('lead_simulations', 0);
    }

    public function test_store_persists_the_niche_and_passes_it_to_the_persona_job(): void
    {
        config(['testing_routes.enabled' => true]);
        Queue::fake();

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('testing.lead-sim.store'), ['niche' => '  Vistoria veicular  '])
            ->assertRedirect();

        $simulation = LeadSimulation::query()->sole();
        $this->assertSame('Vistoria veicular', $simulation->nicho);
        $this->assertDatabaseHas('lead_simulations', [
            'id' => $simulation->id,
            'nicho' => 'Vistoria veicular',
        ]);

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->mode === 'simulation-persona'
            && $job->simulation?->is($simulation)
            && $job->niche === 'Vistoria veicular');
    }

    public function test_fake_persona_uses_a_selected_niche_through_the_dispatched_job(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => true,
        ]);

        $user = $this->completedUser();
        $user->agentConfig()->update(['niches' => 'Vistoria veicular, Funilaria']);

        $this->actingAs($user)
            ->post(route('testing.lead-sim.store'), ['niche' => 'Vistoria veicular'])
            ->assertRedirect();

        $simulation = LeadSimulation::query()->sole()->fresh();
        $this->assertSame('Vistoria veicular', $simulation->nicho);
        $this->assertSame('Vistoria veicular', $simulation->persona['area']);
        $this->assertStringContainsString('Vistoria veicular', $simulation->persona['empresa']);
        $this->assertStringContainsString('Vistoria veicular', $simulation->persona['publico']['resumo']);
        $this->assertStringContainsString('Vistoria veicular', $simulation->persona['privado']['necessidades'][0]);
        $this->assertStringNotContainsString('não se enquadra', $simulation->persona['privado']['etapa']);
    }

    public function test_fake_persona_for_a_niche_outside_the_attended_options_is_explicitly_out_of_scope(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => true,
        ]);

        $user = $this->completedUser();
        $user->agentConfig()->update(['niches' => 'Clínicas, Restaurantes']);

        $this->actingAs($user)
            ->post(route('testing.lead-sim.store'), ['niche' => 'Vistoria veicular'])
            ->assertRedirect();

        $simulation = LeadSimulation::query()->sole()->fresh();
        $this->assertSame('Vistoria veicular', $simulation->persona['area']);
        $this->assertNotContains($simulation->persona['area'], ['Clínicas', 'Restaurantes']);
        $this->assertStringContainsString('Vistoria veicular', $simulation->persona['empresa']);
        $this->assertStringContainsString('Vistoria veicular', $simulation->persona['publico']['resumo']);
        $this->assertStringContainsString('não se enquadra nos nichos atendidos', $simulation->persona['privado']['etapa']);
    }

    public function test_persona_agent_instructions_require_the_selected_niche_and_flag_an_out_of_scope_lead(): void
    {
        $user = $this->completedUser();
        $user->agentConfig()->update(['niches' => 'Clínicas, Restaurantes']);

        $attended = (string) (new LeadPersonaAgent($user, 'Clínicas'))->instructions();
        $outside = (string) (new LeadPersonaAgent($user, 'Vistoria veicular'))->instructions();

        $this->assertStringContainsString('Nicho escolhido: Clínicas', $attended);
        $this->assertStringContainsString('DEVE ser de um lead desse nicho', $attended);
        $this->assertStringContainsString('no máximo 1 achado', $attended);
        $this->assertStringContainsString('O resumo é opcional', $attended);
        $this->assertStringContainsString('"publico"', $attended);
        $this->assertStringContainsString('"privado"', $attended);
        $this->assertStringContainsString('"dores"', $attended);
        $this->assertStringContainsString('"necessidades"', $attended);
        $this->assertStringContainsString('NÃO coloque dores', $attended);
        $this->assertStringContainsString('Nicho escolhido: Vistoria veicular', $outside);
        $this->assertStringContainsString('NÃO consta entre os nichos atendidos', $outside);
        $this->assertStringContainsString('DE FORA dos nichos atendidos', $outside);
        $this->assertStringContainsString('não se enquadra nos nichos atendidos', $outside);
    }

    public function test_niche_options_are_parsed_deduplicated_limited_and_exposed_on_index_and_show(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = $this->completedUser();
        $user->agentConfig()->update([
            'niches' => " Clínicas \nclínicas; Vistoria veicular, ,\r\nFunilaria\nPintura,Pet shop,Escolas,Oficinas,Restaurantes,Extra",
        ]);
        $simulation = $this->simulationFor($user);
        $expected = [
            'Clínicas',
            'Vistoria veicular',
            'Funilaria',
            'Pintura',
            'Pet shop',
            'Escolas',
            'Oficinas',
            'Restaurantes',
        ];

        $this->assertSame($expected, (new LeadSimulationService)->nicheOptionsFor($user));

        $this->actingAs($user)
            ->get(route('testing.lead-sim.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('nicheOptions', $expected));

        $this->actingAs($user)
            ->get(route('testing.lead-sim.show', $simulation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('nicheOptions', $expected));
    }

    public function test_niche_options_keep_parenthesized_groups_and_drop_prose(): void
    {
        $user = $this->completedUser();
        $user->agentConfig()->update([
            'niches' => 'Nichos atendidos: SSMA (segurança, saúde e meio ambiente), '
                .'vistoria veicular, financeiro, lojas, entre outros. '
                .'Nichos não atendidos: o usuário não informou nenhum segmento '
                .'ou tipo de projeto que não atende.',
        ]);

        $this->assertSame([
            'SSMA (segurança, saúde e meio ambiente)',
            'vistoria veicular',
            'financeiro',
            'lojas',
        ], (new LeadSimulationService)->nicheOptionsFor($user));
    }

    public function test_niche_options_return_empty_for_prose_only_text(): void
    {
        $user = $this->completedUser();
        $user->agentConfig()->update([
            'niches' => 'O usuário ainda não definiu os segmentos atendidos. '
                .'Atendimento remoto para todo o Brasil.',
        ]);

        $this->assertSame([], (new LeadSimulationService)->nicheOptionsFor($user));
    }
}
