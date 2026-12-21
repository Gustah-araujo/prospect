<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_default_to_system_theme(): void
    {
        $content = $this->get(route('login'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-theme-preference="system"', $content);
        $this->assertStringNotContainsString('class="dark"', $content);
    }

    public function test_authenticated_user_defaults_to_system_theme(): void
    {
        $user = User::factory()->create();

        $content = $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-theme-preference="system"', $content);
    }

    public function test_dark_preference_adds_dark_class_to_html(): void
    {
        $user = User::factory()->create(['theme' => 'dark']);

        $content = $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-theme-preference="dark"', $content);
        $this->assertStringContainsString('class="dark"', $content);
    }

    public function test_light_preference_keeps_html_without_dark_class(): void
    {
        $user = User::factory()->create(['theme' => 'light']);

        $content = $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-theme-preference="light"', $content);
        $this->assertStringNotContainsString('class="dark"', $content);
    }

    public function test_user_can_update_theme(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('agent-config.edit'))
            ->post(route('theme.update'), ['theme' => 'dark'])
            ->assertRedirect(route('agent-config.edit'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'theme' => 'dark',
        ]);
    }

    public function test_theme_must_be_a_known_value(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('theme.update'), ['theme' => 'blue'])
            ->assertInvalid('theme');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'theme' => 'system',
        ]);
    }

    public function test_guests_cannot_update_theme(): void
    {
        $this->post(route('theme.update'), ['theme' => 'dark'])
            ->assertRedirect(route('login'));
    }
}
