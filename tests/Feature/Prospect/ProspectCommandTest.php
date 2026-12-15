<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Agents\ProspectAgent;
use App\Enums\ProspectRunStatus;
use App\Jobs\RunProspectAgentTurn;
use App\Models\ProspectRun;
use App\Models\User;
use App\Services\ProspectRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProspectCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_a_prospect_run_and_dispatches_the_agent_turn(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'dono@exemplo.com']);

        $this->artisan('leads:prospect', [
            'keyword' => ['odontológicas', 'clínicas de estética'],
            '--city' => 'Blumenau, SC',
            '--user' => 'dono@exemplo.com',
            '--depth' => '3',
            '--no-email' => true,
            '--fast-mode' => true,
            '--max-time' => '900',
        ])
            ->expectsOutputToContain('Prospecção iniciada')
            ->assertSuccessful();

        $run = ProspectRun::query()->firstOrFail();

        $this->assertSame($user->id, $run->user_id);
        $this->assertSame('Blumenau, SC', $run->city);
        $this->assertSame(['odontológicas', 'clínicas de estética'], $run->keywords);
        $this->assertSame([
            'depth' => 3,
            'email' => false,
            'fast_mode' => true,
            'extra_reviews' => false,
            'max_time' => 900,
            'lang' => 'pt',
        ], $run->params);
        $this->assertSame(ProspectRunStatus::Running, $run->status);

        Queue::assertPushed(RunProspectAgentTurn::class, fn (RunProspectAgentTurn $job): bool => $job->run->is($run));
    }

    public function test_command_invokes_the_prospect_agent_rather_than_the_scraper(): void
    {
        $user = User::factory()->create(['email' => 'dono@exemplo.com']);
        ProspectAgent::fake(['Prospecção iniciada pelo agente.']);

        $this->artisan('leads:prospect', [
            'keyword' => ['odontológicas'],
            '--city' => 'Blumenau, SC',
            '--user' => 'dono@exemplo.com',
        ])->assertSuccessful();

        ProspectAgent::assertPrompted(ProspectRunService::START_MESSAGE);

        $run = ProspectRun::query()->firstOrFail();
        $this->assertNotNull($run->conversation_id);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $run->conversation_id,
            'role' => 'user',
            'content' => ProspectRunService::START_MESSAGE,
        ]);
    }

    public function test_command_requires_a_known_user_city_and_valid_options(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'dono@exemplo.com']);

        $this->artisan('leads:prospect', ['keyword' => ['odontológicas'], '--city' => 'Blumenau, SC'])
            ->expectsOutputToContain('Informe o e-mail do usuário')
            ->assertFailed();

        $this->artisan('leads:prospect', ['keyword' => ['odontológicas'], '--city' => 'Blumenau, SC', '--user' => 'naoexiste@exemplo.com'])
            ->expectsOutputToContain('Usuário não encontrado')
            ->assertFailed();

        $this->artisan('leads:prospect', ['keyword' => ['odontológicas'], '--user' => 'dono@exemplo.com'])
            ->expectsOutputToContain('Informe a cidade')
            ->assertFailed();

        $this->artisan('leads:prospect', ['keyword' => ['odontológicas'], '--city' => 'Blumenau, SC', '--user' => 'dono@exemplo.com', '--depth' => '99'])
            ->expectsOutputToContain('--depth deve ser um inteiro entre 1 e 50')
            ->assertFailed();

        $this->assertDatabaseCount('prospect_runs', 0);
        Queue::assertNotPushed(RunProspectAgentTurn::class);
    }

    public function test_command_enables_extra_reviews_in_detailed_mode(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'dono@exemplo.com']);

        $this->artisan('leads:prospect', [
            'keyword' => ['odontológicas'],
            '--city' => 'Blumenau, SC',
            '--user' => 'dono@exemplo.com',
            '--extra-reviews' => true,
        ])->assertSuccessful();

        $this->assertTrue(ProspectRun::query()->firstOrFail()->params['extra_reviews']);
    }
}
