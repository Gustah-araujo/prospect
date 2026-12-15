<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\TestUserOnboardingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TestUserOnboardingSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_test_user_with_completed_onboarding(): void
    {
        $this->seed(TestUserOnboardingSeeder::class);

        $user = User::query()->where('email', TestUserOnboardingSeeder::USER_EMAIL)->firstOrFail();
        $config = $user->agentConfig;

        $this->assertTrue(Hash::check(TestUserOnboardingSeeder::PASSWORD, $user->password));
        $this->assertNotNull($config);
        $this->assertNotNull($config?->config_completed_at);
        $this->assertStringContainsString('Desenvolvedor web', (string) $config?->service_description);
        $this->assertStringContainsString('SSMA', (string) $config?->niches);
        $this->assertStringContainsString('proximidade sem informalidade', (string) $config?->tone_summary);
        $this->assertCount(4, $config?->style_examples ?? []);
    }

    public function test_it_is_idempotent_for_the_same_email(): void
    {
        $this->seed(TestUserOnboardingSeeder::class);
        $this->seed(TestUserOnboardingSeeder::class);

        $this->assertSame(1, User::query()->where('email', TestUserOnboardingSeeder::USER_EMAIL)->count());
    }
}
