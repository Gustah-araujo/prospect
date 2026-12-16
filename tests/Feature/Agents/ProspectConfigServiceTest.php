<?php

declare(strict_types=1);

namespace Tests\Feature\Agents;

use App\Models\ProspectConfig;
use App\Models\User;
use App\Services\ProspectConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProspectConfigServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_returns_a_new_model_when_never_saved(): void
    {
        $user = User::factory()->create();

        $config = app(ProspectConfigService::class)->for($user);

        $this->assertFalse($config->exists);
        $this->assertNull($config->city);
        $this->assertDatabaseCount('prospect_configs', 0);
    }

    public function test_for_returns_the_saved_config(): void
    {
        $user = User::factory()->create();
        $saved = ProspectConfig::factory()->forUser($user)->create([
            'city' => 'Joinville, SC',
        ]);

        $config = app(ProspectConfigService::class)->for($user);

        $this->assertTrue($config->is($saved));
        $this->assertSame('Joinville, SC', $config->city);
    }

    public function test_update_creates_the_config(): void
    {
        $user = User::factory()->create();

        $config = app(ProspectConfigService::class)->update($user, [
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas'],
            'params' => ['depth' => 10],
        ]);

        $this->assertTrue($config->exists);
        $this->assertSame('Blumenau, SC', $config->city);
        $this->assertDatabaseHas('prospect_configs', [
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
        ]);
    }

    public function test_update_replaces_the_existing_config(): void
    {
        $user = User::factory()->create();
        ProspectConfig::factory()->forUser($user)->create([
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas'],
        ]);

        app(ProspectConfigService::class)->update($user, [
            'city' => 'Florianópolis, SC',
            'keywords' => ['academias'],
            'params' => ['depth' => 3],
        ]);

        $this->assertDatabaseCount('prospect_configs', 1);
        $this->assertDatabaseHas('prospect_configs', [
            'user_id' => $user->id,
            'city' => 'Florianópolis, SC',
        ]);
    }

    public function test_params_merge_over_the_defaults(): void
    {
        $config = new ProspectConfig(['params' => ['depth' => 12]]);

        $params = app(ProspectConfigService::class)->params($config);

        $this->assertSame(12, $params['depth']);
        $this->assertSame(5, ProspectConfigService::DEFAULT_PARAMS['depth']);
        $this->assertTrue($params['email']);
        $this->assertSame('pt', $params['lang']);
    }
}
