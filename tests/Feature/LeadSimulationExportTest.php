<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\LeadPersonaAgent;
use App\Ai\Agents\LeadSimulationAgent;
use App\Models\AgentConfig;
use App\Models\LeadSimulation;
use App\Models\User;
use App\Services\LeadSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use ZipArchive;

class LeadSimulationExportTest extends TestCase
{
    use RefreshDatabase;

    private function completedUser(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /** @param array<string, mixed>|null $persona */
    private function simulationFor(User $user, ?array $persona = null, ?string $niche = null): LeadSimulation
    {
        $simulation = (new LeadSimulationService)->createFor($user, $niche);

        if ($persona !== null) {
            $simulation->forceFill(['persona' => $persona])->save();
        }

        return $simulation;
    }

    /**
     * @return array<string, string>
     */
    private function zipEntries(TestResponse $response): array
    {
        $binaryResponse = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $binaryResponse);
        $path = $binaryResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        $entries = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            $contents = $zip->getFromIndex($index);
            $this->assertIsString($name);
            $this->assertIsString($contents);
            $entries[$name] = $contents;
        }

        $zip->close();
        unlink($path);

        return $entries;
    }

    /**
     * @return list<list<string|null>>
     */
    private function csvRows(string $contents): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contents);
        $stream = fopen('php://temp', 'r+');
        $this->assertIsResource($stream);
        fwrite($stream, substr($contents, 3));
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, null, ';', '"', '\\')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    public function test_export_route_answers_404_when_testing_routes_are_disabled(): void
    {
        config(['testing_routes.enabled' => false]);

        $user = $this->completedUser();

        $this->actingAs($user)
            ->get(route('testing.lead-sim.export'))
            ->assertNotFound();
    }

    public function test_export_without_conversations_redirects_with_an_error(): void
    {
        config(['testing_routes.enabled' => true]);

        $user = $this->completedUser();

        $this->actingAs($user)
            ->get(route('testing.lead-sim.export'))
            ->assertRedirect(route('testing.lead-sim.index'))
            ->assertSessionHas('error', 'Nenhuma conversa para exportar.');
    }

    public function test_export_downloads_one_uniquely_named_csv_per_owned_conversation(): void
    {
        config(['testing_routes.enabled' => true]);
        $this->travelTo(Carbon::parse('2026-12-02 15:04:05'));

        $user = $this->completedUser();
        $persona = ['nome' => 'José da Silva'];
        $this->simulationFor($user, $persona);
        $this->simulationFor($user, $persona);
        $withoutPersona = $this->simulationFor($user);
        $otherUser = $this->completedUser();
        $this->simulationFor($otherUser, ['nome' => 'Conversa de Outro Usuário']);

        $expectedZipName = 'simulacoes-lead-2026-12-02-1504.zip';
        $response = $this->actingAs($user)
            ->get(route('testing.lead-sim.export'))
            ->assertOk()
            ->assertHeader('content-type', 'application/zip')
            ->assertDownload($expectedZipName);

        $entries = $this->zipEntries($response);
        $fallbackName = 'simulacao-'.Str::before($withoutPersona->id, '-').'.csv';

        $this->assertEqualsCanonicalizing([
            'simulacao-jose-da-silva.csv',
            'simulacao-jose-da-silva-2.csv',
            $fallbackName,
        ], array_keys($entries));
        $this->assertCount(3, $entries);
        $this->assertStringNotContainsString('Conversa de Outro Usuário', implode('', $entries));
    }

    public function test_csv_contains_bom_persona_niche_and_visible_messages_in_order(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => false,
        ]);

        $user = $this->completedUser();
        $service = new LeadSimulationService;
        $simulation = $service->createFor($user, 'Clínicas');
        $persona = [
            'nome' => 'José Álvares',
            'empresa' => 'Clínica Horizonte',
            'area' => 'Saúde e bem-estar',
            'publico' => [
                'site' => 'Site institucional, sem agendamento.',
                'digital' => 'Instagram com fotos dos tratamentos.',
                'resumo' => 'Clínica que atende pacientes particulares.',
            ],
            'privado' => [
                'dores' => ['Agenda ociosa', 'Pouca divulgação'],
                'necessidades' => ['Atrair pacientes', 'Divulgar tratamentos'],
                'etapa' => 'Avaliando opções.',
                'tom' => 'Diretor objetivo e cordial.',
            ],
        ];

        LeadPersonaAgent::fake([json_encode($persona, JSON_THROW_ON_ERROR)]);
        LeadSimulationAgent::fake(['Primeira mensagem do agente.', 'Resposta final do agente.']);

        $service->runPersonaTurn($simulation);
        $service->chatTurn($simulation->fresh(), 'Quero contratar; envie "condições".');

        $response = $this->actingAs($user)->get(route('testing.lead-sim.export'));
        $response->assertOk();
        $entries = $this->zipEntries($response);
        $this->assertArrayHasKey('simulacao-jose-alvares.csv', $entries);

        $csv = $entries['simulacao-jose-alvares.csv'];
        $rows = $this->csvRows($csv);

        $this->assertSame([[
            'conversa',
            'nicho_solicitado',
            'persona_nome',
            'persona_empresa',
            'persona_area',
            'agente_sabe_site',
            'agente_sabe_digital',
            'agente_sabe_resumo',
            'lead_dores',
            'lead_necessidades',
            'lead_etapa',
            'lead_tom',
            'papel',
            'mensagem',
            'data_hora',
        ]], array_slice($rows, 0, 1));
        $this->assertCount(4, $rows);

        foreach (array_slice($rows, 1) as $row) {
            $this->assertSame([
                $simulation->id,
                'Clínicas',
                'José Álvares',
                'Clínica Horizonte',
                'Saúde e bem-estar',
                'Site institucional, sem agendamento.',
                'Instagram com fotos dos tratamentos.',
                'Clínica que atende pacientes particulares.',
                'Agenda ociosa | Pouca divulgação',
                'Atrair pacientes | Divulgar tratamentos',
                'Avaliando opções.',
                'Diretor objetivo e cordial.',
            ], array_slice($row, 0, 12));
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row[14] ?? '');
        }

        $this->assertSame(['Agente', 'Lead', 'Agente'], array_column(array_slice($rows, 1), 12));
        $this->assertSame([
            'Primeira mensagem do agente.',
            'Quero contratar; envie "condições".',
            'Resposta final do agente.',
        ], array_column(array_slice($rows, 1), 13));
        $this->assertStringNotContainsString(LeadSimulationService::OUTREACH_SEED, $csv);
    }

    public function test_csv_leaves_persona_and_niche_columns_empty_when_they_are_absent(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => false,
        ]);

        $user = $this->completedUser();
        $service = new LeadSimulationService;
        $simulation = $this->simulationFor($user);
        LeadSimulationAgent::fake(['Resposta sem persona.']);
        $service->chatTurn($simulation, 'Olá');

        $response = $this->actingAs($user)->get(route('testing.lead-sim.export'));
        $response->assertOk();
        $entries = $this->zipEntries($response);
        $rows = $this->csvRows($entries['simulacao-'.Str::before($simulation->id, '-').'.csv']);

        $this->assertCount(3, $rows);

        foreach (array_slice($rows, 1) as $row) {
            $this->assertSame(array_fill(0, 11, ''), array_slice($row, 1, 11));
        }
    }

    public function test_csv_leaves_public_and_private_layer_columns_empty_for_a_legacy_persona(): void
    {
        config([
            'testing_routes.enabled' => true,
            'ai.simulation_fake' => false,
        ]);

        $user = $this->completedUser();
        $service = new LeadSimulationService;
        $simulation = $this->simulationFor($user, [
            'nome' => 'Lead Legado',
            'empresa' => 'Empresa Legada',
            'area' => 'Comércio',
            'necessidades' => ['Necessidade antiga que não entra nas colunas novas'],
            'contexto' => 'Contexto antigo que não entra nas colunas novas',
        ]);
        LeadSimulationAgent::fake(['Resposta para persona legada.']);
        $service->chatTurn($simulation, 'Olá');

        $response = $this->actingAs($user)->get(route('testing.lead-sim.export'));
        $response->assertOk();
        $entries = $this->zipEntries($response);
        $csv = $entries['simulacao-lead-legado.csv'];
        $rows = $this->csvRows($csv);

        $this->assertCount(3, $rows);

        foreach (array_slice($rows, 1) as $row) {
            $this->assertSame(['Lead Legado', 'Empresa Legada', 'Comércio'], array_slice($row, 2, 3));
            $this->assertSame(array_fill(0, 7, ''), array_slice($row, 5, 7));
        }

        $this->assertStringNotContainsString('Necessidade antiga que não entra nas colunas novas', $csv);
        $this->assertStringNotContainsString('Contexto antigo que não entra nas colunas novas', $csv);
    }
}
