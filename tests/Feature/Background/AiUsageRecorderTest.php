<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Ai\Agents\LeadEnrichmentAgent;
use App\Ai\Agents\ProspectAgent;
use App\Ai\Agents\WhatsappConversationAgent;
use App\Enums\ProspectRunStatus;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\ProspectRun;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Services\AiUsageRecorder;
use App\Support\AiCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Tests\TestCase;

class AiUsageRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_cost_charges_cached_input_at_its_own_rate_without_double_counting(): void
    {
        $usage = new TextUsage(
            inputTokens: 1_000_000,
            outputTokens: 0,
            cacheReadInputTokens: 200_000,
            cacheWriteInputTokens: 300_000,
        );

        // 500_000 uncached * $1 + 200_000 * $0.10 + 300_000 * $1.25 = $895_000
        $this->assertSame(0.895, AiCost::for('claude-haiku-5-5', $usage));
    }

    public function test_cost_is_zero_for_a_model_without_a_rate(): void
    {
        config(['ai.pricing' => ['default' => ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0]]]);

        $usage = new TextUsage(inputTokens: 1_000_000, outputTokens: 1_000_000);

        $this->assertSame(0.0, AiCost::for('unknown-model', $usage));
    }

    public function test_it_accumulates_usage_on_a_prospect_run(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);
        $usage = new TextUsage(
            inputTokens: 1_000,
            outputTokens: 200,
            cacheReadInputTokens: 400,
            cacheWriteInputTokens: 100,
            reasoningTokens: 20,
        );

        app(AiUsageRecorder::class)->record($agent, $usage, new Meta('opencode', 'claude-haiku-5-5'));

        $run->refresh();

        $this->assertSame(1_000, $run->tokens_in);
        $this->assertSame(200, $run->tokens_out);
        $this->assertSame(400, $run->cache_read_tokens);
        $this->assertSame(100, $run->cache_write_tokens);
        $this->assertSame(20, $run->reasoning_tokens);
        $this->assertSame(1, $run->turn_count);
        $this->assertNotNull($run->last_turn_at);
        $this->assertGreaterThan(0.0, (float) $run->cost_usd);
    }

    public function test_it_accumulates_on_every_turn_of_a_run(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);
        $usage = new TextUsage(inputTokens: 100, outputTokens: 10);

        $recorder = app(AiUsageRecorder::class);
        $recorder->record($agent, $usage, new Meta('opencode', 'claude-haiku-5-5'));
        $recorder->record($agent, $usage, new Meta('opencode', 'claude-haiku-5-5'));

        $run->refresh();

        $this->assertSame(200, $run->tokens_in);
        $this->assertSame(20, $run->tokens_out);
        $this->assertSame(2, $run->turn_count);
    }

    public function test_it_accumulates_usage_on_a_lead_enrichment_run(): void
    {
        $user = User::factory()->create();
        $opportunity = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create())
            ->create();

        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create();

        app(AiUsageRecorder::class)->record(
            new LeadEnrichmentAgent($run),
            new TextUsage(inputTokens: 500, outputTokens: 50),
            new Meta('opencode', 'claude-haiku-5-5'),
        );

        $run->refresh();

        $this->assertSame(500, $run->tokens_in);
        $this->assertSame(50, $run->tokens_out);
        $this->assertSame(1, $run->turn_count);
    }

    public function test_it_accumulates_usage_on_a_whatsapp_conversation(): void
    {
        $conversation = WhatsappConversation::factory()->create();

        app(AiUsageRecorder::class)->record(
            new WhatsappConversationAgent($conversation),
            new TextUsage(inputTokens: 300, outputTokens: 30),
            new Meta('opencode', 'claude-haiku-5-5'),
        );

        $conversation->refresh();

        $this->assertSame(300, $conversation->tokens_in);
        $this->assertSame(30, $conversation->tokens_out);
        // The conversation service already owns `turn_count`; the recorder must
        // not add a second increment per turn.
        $this->assertSame(0, $conversation->turn_count);
    }

    public function test_target_context_carries_run_and_owner(): void
    {
        $run = $this->prospectRun();

        $context = AiUsageRecorder::contextFor(new ProspectAgent($run));

        $this->assertSame('prospect_run', $context['run_type']);
        $this->assertSame($run->id, $context['run_id']);
        $this->assertSame($run->user_id, $context['user_id']);
        $this->assertSame('conv-1', $context['conversation_id']);
    }

    private function prospectRun(): ProspectRun
    {
        return ProspectRun::query()->create([
            'user_id' => User::factory()->create()->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'status' => ProspectRunStatus::Running,
            'conversation_id' => 'conv-1',
        ]);
    }
}
