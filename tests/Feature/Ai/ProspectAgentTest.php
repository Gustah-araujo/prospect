<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Ai\Agents\ProspectAgent;
use App\Ai\Tools\CheckScraperJob;
use App\Ai\Tools\GeocodeCity;
use App\Ai\Tools\ImportScraperLeads;
use App\Ai\Tools\ScheduleScraperCheck;
use App\Ai\Tools\StartScraperJob;
use App\Ai\Tools\UpdateLead;
use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\ToolNameResolver;
use Tests\TestCase;

class ProspectAgentTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructions_cover_the_prospecting_workflow_and_run_context(): void
    {
        $run = $this->makeRun();

        $instructions = (string) (new ProspectAgent($run))->instructions();

        foreach (['GeocodeCity', 'StartScraperJob', 'CheckScraperJob', 'ScheduleScraperCheck', 'ImportScraperLeads', 'UpdateLead'] as $toolName) {
            $this->assertStringContainsString($toolName, $instructions);
        }

        $this->assertStringContainsString('Blumenau, SC', $instructions);
        $this->assertStringContainsString('odontológicas', $instructions);
        $this->assertStringContainsStringIgnoringCase('5 minutos', $instructions);
        $this->assertStringContainsStringIgnoringCase('português', $instructions);
        $this->assertStringContainsStringIgnoringCase('nunca invente', $instructions);
    }

    public function test_agent_exposes_the_six_prospect_tools_bound_to_the_run(): void
    {
        $run = $this->makeRun();
        $tools = [...(new ProspectAgent($run))->tools()];

        $this->assertCount(6, $tools);
        $this->assertInstanceOf(GeocodeCity::class, $tools[0]);
        $this->assertInstanceOf(StartScraperJob::class, $tools[1]);
        $this->assertInstanceOf(CheckScraperJob::class, $tools[2]);
        $this->assertInstanceOf(ScheduleScraperCheck::class, $tools[3]);
        $this->assertInstanceOf(ImportScraperLeads::class, $tools[4]);
        $this->assertInstanceOf(UpdateLead::class, $tools[5]);

        $this->assertSame('GeocodeCity', ToolNameResolver::resolve($tools[0]));
        $this->assertSame('StartScraperJob', ToolNameResolver::resolve($tools[1]));
        $this->assertSame('CheckScraperJob', ToolNameResolver::resolve($tools[2]));
        $this->assertSame('ScheduleScraperCheck', ToolNameResolver::resolve($tools[3]));
        $this->assertSame('ImportScraperLeads', ToolNameResolver::resolve($tools[4]));
        $this->assertSame('UpdateLead', ToolNameResolver::resolve($tools[5]));

        foreach (array_slice($tools, 0, 5) as $tool) {
            $this->assertSame($run->id, $tool->run->id);
        }

        $this->assertSame($run->user_id, $tools[5]->user->id);

        foreach ($tools as $tool) {
            $this->assertNotSame('', trim((string) $tool->description()));
        }
    }

    public function test_agent_returns_canned_response_and_remembers_the_conversation(): void
    {
        $run = $this->makeRun();
        $user = $run->user;

        ProspectAgent::fake(['Busca em andamento.']);

        $response = ProspectAgent::make(run: $run)
            ->forUser($user)
            ->prompt('oi', provider: 'opencode');

        $this->assertSame('Busca em andamento.', (string) $response);
        ProspectAgent::assertPrompted('oi');
        $this->assertNotNull($response->conversationId);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $response->conversationId,
            'role' => 'user',
            'content' => 'oi',
        ]);
    }

    private function makeRun(): ProspectRun
    {
        $user = User::factory()->create();

        return ProspectRun::query()->create([
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'params' => ['depth' => 5, 'email' => true, 'fast_mode' => false, 'max_time' => 600, 'lang' => 'pt'],
            'status' => ProspectRunStatus::Running,
        ]);
    }
}
