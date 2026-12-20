<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Tools\GeocodeCity;
use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class GeocodeCityToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_geocodes_a_city_and_stores_the_coordinates_on_the_run(): void
    {
        $run = $this->makeRun();

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-26.9195567', 'lon' => '-49.0658025', 'display_name' => 'Blumenau, SC'],
            ]),
        ]);

        $result = (new GeocodeCity($run))->handle(new Request(['city' => 'Blumenau, SC']));

        $this->assertStringContainsString('-26.9195567', (string) $result);
        $this->assertStringContainsString('-49.0658025', (string) $result);

        $run->refresh();
        $this->assertSame('-26.9195567', $run->lat);
        $this->assertSame('-49.0658025', $run->lon);

        Http::assertSent(fn ($request): bool => $request->url() !== ''
            && str_contains($request->url(), 'nominatim.openstreetmap.org')
            && $request['q'] === 'Blumenau, SC'
            && $request['countrycodes'] === 'br'
            && $request->hasHeader('User-Agent'));
        Http::assertSentCount(1);
    }

    public function test_it_caches_city_coordinates_to_avoid_repeated_nominatim_calls(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-26.9195567', 'lon' => '-49.0658025'],
            ]),
        ]);

        (new GeocodeCity($this->makeRun()))->handle(new Request(['city' => 'Blumenau, SC']));
        // Same city, different case/spacing: cache hit, no second HTTP call.
        (new GeocodeCity($this->makeRun()))->handle(new Request(['city' => '  blumenau,   sc ']));

        Http::assertSentCount(1);
    }

    public function test_it_rejects_a_city_not_found_by_nominatim(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);

        $this->expectException(ValidationException::class);

        (new GeocodeCity($this->makeRun()))->handle(new Request(['city' => 'Cidade Que Não Existe']));
    }

    public function test_it_reports_nominatim_failures_as_validation_errors(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['message' => 'down'], 500)]);

        $this->expectException(ValidationException::class);

        (new GeocodeCity($this->makeRun()))->handle(new Request(['city' => 'Blumenau, SC']));
    }

    private function makeRun(): ProspectRun
    {
        $user = User::factory()->create();

        return ProspectRun::query()->create([
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'status' => ProspectRunStatus::Running,
        ]);
    }
}
