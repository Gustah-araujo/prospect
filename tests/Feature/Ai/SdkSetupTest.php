<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Concerns\HasConversations;
use Tests\TestCase;

class SdkSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_conversation_tables_exist(): void
    {
        $this->assertTrue(
            Schema::hasTable('agent_conversations'),
            'Expected table agent_conversations to exist — are the laravel/ai migrations published?',
        );

        $this->assertTrue(
            Schema::hasTable('agent_conversation_messages'),
            'Expected table agent_conversation_messages to exist — are the laravel/ai migrations published?',
        );
    }

    public function test_opencode_provider_is_configured(): void
    {
        $provider = config('ai.providers.opencode');

        $this->assertIsArray($provider);
        $this->assertSame('anthropic', $provider['driver']);
        $this->assertSame(
            env('OPENCODE_MODEL') ?? 'claude-haiku-5-5',
            $provider['models']['text']['default'],
        );
    }

    public function test_user_participates_in_agent_conversations(): void
    {
        $this->assertContains(
            HasConversations::class,
            class_uses_recursive(User::class),
            'Expected App\Models\User to use the laravel/ai participant trait.',
        );
    }
}
