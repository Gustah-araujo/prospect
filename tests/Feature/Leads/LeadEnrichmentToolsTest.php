<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Ai\Tools\FetchUrl;
use App\Ai\Tools\FindContactInfo;
use App\Ai\Tools\InstagramProfile;
use App\Ai\Tools\MetaAdLibrary;
use App\Ai\Tools\SaveEnrichment;
use App\Ai\Tools\SearchWeb;
use App\Ai\Tools\TransitionLead;
use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class LeadEnrichmentToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_web_returns_normalized_results(): void
    {
        config([
            'services.tavily.api_key' => 'key',
            'services.tavily.base_url' => 'http://tavily.test',
        ]);

        Http::fake([
            'http://tavily.test/search' => Http::response([
                'results' => [[
                    'title' => 'Clínica Sorriso',
                    'url' => 'https://clinicasorriso.com.br',
                    'content' => 'Odontologia.',
                ]],
            ]),
        ]);

        $result = (string) (new SearchWeb)->handle(new Request([
            'query' => 'clinica sorriso blumenau',
            'count' => 3,
        ]));

        $this->assertStringContainsString('Clínica Sorriso', $result);
        $this->assertStringContainsString('https://clinicasorriso.com.br', $result);
        $this->assertStringContainsString('Odontologia.', $result);
    }

    public function test_fetch_url_returns_page_markdown(): void
    {
        config(['services.jina.reader_url' => 'http://jina.test']);

        Http::fake([
            'http://jina.test/https://clinicasorriso.com.br' => Http::response('# Clínica Sorriso', 200),
        ]);

        $result = (string) (new FetchUrl)->handle(new Request([
            'url' => 'https://clinicasorriso.com.br',
        ]));

        $this->assertSame('# Clínica Sorriso', trim($result));
    }

    public function test_find_contact_info_reads_home_and_contact_page(): void
    {
        config(['services.jina.reader_url' => 'http://jina.test']);

        Http::fake([
            'http://jina.test/https://site.com.br' => Http::response(
                'Contato: contato@site.com.br e https://www.instagram.com/site',
                200,
            ),
            'http://jina.test/https://site.com.br/contato' => Http::response(
                'Telefone: (47) 99999-0001',
                200,
            ),
        ]);

        $result = (string) (new FindContactInfo)->handle(new Request([
            'url' => 'https://site.com.br',
        ]));

        $this->assertStringContainsString('contato@site.com.br', $result);
        $this->assertStringContainsString('(47) 99999-0001', $result);
        $this->assertStringContainsString('https://www.instagram.com/site', $result);
    }

    public function test_find_contact_info_reports_when_nothing_is_found(): void
    {
        config(['services.jina.reader_url' => 'http://jina.test']);

        Http::fake([
            '*' => Http::response('Site sem contatos.', 200),
        ]);

        $result = (string) (new FindContactInfo)->handle(new Request([
            'url' => 'https://site.com.br',
        ]));

        $this->assertStringContainsString('Nenhum contato público encontrado', $result);
    }

    public function test_save_enrichment_persists_the_dossier_and_updates_the_contact(): void
    {
        $run = $this->makeRun();
        $lead = $run->opportunity;
        $contact = $lead->contact;

        $result = (string) (new SaveEnrichment($run))->handle(new Request([
            'summary' => 'Clínica local, sem departamento de marketing.',
            'verdict' => 'faz_sentido',
            'fit_score' => 82,
            'company_size' => 'pequeno',
            'pains' => ['captação de pacientes'],
            'signals' => ['site institucional', 'reviews positivos'],
            'sources' => ['https://clinicasorriso.com.br'],
            'contact' => [
                'phone' => '(47) 98888-0000',
                'notes' => 'Confirmado por telefone.',
            ],
        ]));

        $this->assertStringContainsString('faz sentido', $result);

        $run->refresh();
        $this->assertSame('faz_sentido', $run->findings['verdict']);
        $this->assertSame(82, $run->findings['fit_score']);
        $this->assertSame(['captação de pacientes'], $run->findings['pains']);

        $contact->refresh();
        $this->assertSame('(47) 98888-0000', $contact->phone);
        $this->assertSame('Confirmado por telefone.', $contact->notes);

        // Updating the contact never creates another lead/opportunity.
        $this->assertSame(1, Opportunity::query()->where('user_id', $run->user_id)->count());
    }

    public function test_save_enrichment_requires_a_valid_verdict(): void
    {
        $run = $this->makeRun();

        $this->expectException(ValidationException::class);

        (new SaveEnrichment($run))->handle(new Request([
            'summary' => 'x',
            'verdict' => 'talvez',
        ]));
    }

    public function test_transition_to_qualified_promotes_the_lead_to_the_funnel(): void
    {
        $run = $this->makeRun();
        $lead = $run->opportunity;

        $result = (string) (new TransitionLead($run))->handle(new Request([
            'target' => 'qualificado',
            'reason' => 'Aderente ao nicho.',
        ]));

        $this->assertStringContainsString('qualificado', $result);

        $lead->refresh();
        $this->assertSame(LeadCycleStatus::Qualified, $lead->lead_status);
        $this->assertSame('Aderente ao nicho.', $lead->lead_reason);
        $this->assertNotNull($lead->position);

        // Qualifying promotes to the funnel but keeps a read-only record on
        // the leads board (the "qualificado" column).
        $this->assertTrue(
            Opportunity::query()->forLeadsBoard($run->user)->whereKey($lead->id)->exists(),
        );
    }

    public function test_transition_to_rejected_appends_to_the_rejected_column_without_closing(): void
    {
        $run = $this->makeRun();
        $lead = $run->opportunity;

        $existing = Opportunity::factory()->forContact($lead->contact)->create([
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);

        (new TransitionLead($run))->handle(new Request([
            'target' => 'reprovado',
            'reason' => 'Rede grande com departamento próprio.',
        ]));

        $lead->refresh();
        $this->assertSame(LeadCycleStatus::Rejected, $lead->lead_status);
        $this->assertSame(1, $lead->position);
        $this->assertNull($lead->closed_at);
        $this->assertSame(0, $existing->refresh()->position);
    }

    public function test_transition_to_enriched_parks_the_lead_for_manual_review(): void
    {
        $run = $this->makeRun();

        (new TransitionLead($run))->handle(new Request([
            'target' => 'enriquecido',
            'reason' => 'Evidência inconclusiva.',
        ]));

        $lead = $run->opportunity->refresh();
        $this->assertSame(LeadCycleStatus::Enriched, $lead->lead_status);
        $this->assertSame('Evidência inconclusiva.', $lead->lead_reason);
    }

    public function test_transition_is_refused_when_the_lead_is_already_terminal(): void
    {
        $run = $this->makeRun();
        $run->opportunity->forceFill(['lead_status' => LeadCycleStatus::Rejected])->save();

        $this->expectException(ValidationException::class);

        (new TransitionLead($run))->handle(new Request(['target' => 'enriquecido']));
    }

    public function test_transition_requires_a_reason(): void
    {
        $run = $this->makeRun();

        try {
            (new TransitionLead($run))->handle(new Request(['target' => 'qualificado']));
            $this->fail('Expected ValidationException for a missing reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());

            $lead = $run->opportunity()->first();
            $this->assertSame(LeadCycleStatus::NotEnriched, $lead->lead_status);
            $this->assertNull($lead->lead_reason);
        }
    }

    public function test_transition_requires_a_known_target(): void
    {
        $run = $this->makeRun();

        $this->expectException(ValidationException::class);

        (new TransitionLead($run))->handle(new Request(['target' => 'qualificado_demais']));
    }

    public function test_instagram_profile_returns_normalized_profile(): void
    {
        $run = $this->makeRun();
        $this->fakeApify();

        Http::fake([
            'http://apify.test/v2/actors/*' => Http::response([[
                'fullName' => 'Clínica Sorriso',
                'username' => 'clinicasorriso',
                'biography' => 'Odontologia e estética.',
                'followersCount' => 12340,
                'postsCount' => 56,
                'followsCount' => 210,
                'isBusinessAccount' => true,
                'businessCategoryName' => 'Clínicas odontológicas',
                'verified' => false,
                'externalUrl' => 'https://clinicasorriso.com.br',
                'latestPosts' => [[
                    'timestamp' => '2025-08-12T16:19:28.000Z',
                    'likesCount' => 1234,
                    'caption' => 'Novo tratamento.',
                    'url' => 'https://www.instagram.com/p/ABC/',
                ]],
            ]]),
        ]);

        $result = (string) (new InstagramProfile($run))->handle(new Request([
            'username' => 'https://www.instagram.com/clinicasorriso',
        ]));

        $this->assertStringContainsString('Clínica Sorriso', $result);
        $this->assertStringContainsString('@clinicasorriso', $result);
        $this->assertStringContainsString('12.340', $result);
        $this->assertStringContainsString('Clínicas odontológicas', $result);
        $this->assertStringContainsString('https://clinicasorriso.com.br', $result);
        $this->assertStringContainsString('https://www.instagram.com/p/ABC/', $result);
        $this->assertStringContainsString('1.234 curtidas', $result);
    }

    public function test_instagram_profile_reports_when_not_found(): void
    {
        $run = $this->makeRun();
        $this->fakeApify();

        Http::fake([
            'http://apify.test/v2/actors/*' => Http::response([]),
        ]);

        $result = (string) (new InstagramProfile($run))->handle(new Request([
            'username' => 'nao_existe',
        ]));

        $this->assertStringContainsString('Perfil não encontrado', $result);
    }

    public function test_meta_ad_library_returns_normalized_ads(): void
    {
        $run = $this->makeRun();
        $this->fakeApify();

        Http::fake([
            'http://apify.test/v2/actors/*' => Http::response([[
                'pageName' => 'Clínica Sorriso',
                'isActive' => true,
                'startDateFormatted' => '2025-08-01T07:00:00.000Z',
                'endDateFormatted' => '2025-08-20T07:00:00.000Z',
                'publisherPlatform' => ['FACEBOOK', 'INSTAGRAM'],
                'snapshot' => [
                    'pageLikeCount' => 8500,
                    'pageCategories' => ['Health/beauty'],
                    'body' => ['text' => 'Agende sua avaliação.'],
                    'linkUrl' => 'https://clinicasorriso.com.br/agendar',
                ],
            ]]),
        ]);

        $result = (string) (new MetaAdLibrary($run))->handle(new Request([
            'url' => 'clinicasorriso',
        ]));

        $this->assertStringContainsString('Clínica Sorriso', $result);
        $this->assertStringContainsString('[ativo]', $result);
        $this->assertStringContainsString('FACEBOOK, INSTAGRAM', $result);
        $this->assertStringContainsString('8.500', $result);
        $this->assertStringContainsString('Agende sua avaliação.', $result);
        $this->assertStringContainsString('https://clinicasorriso.com.br/agendar', $result);
    }

    public function test_meta_ad_library_reports_when_nothing_is_found(): void
    {
        $run = $this->makeRun();
        $this->fakeApify();

        Http::fake([
            'http://apify.test/v2/actors/*' => Http::response([]),
        ]);

        $result = (string) (new MetaAdLibrary($run))->handle(new Request([
            'url' => 'https://www.facebook.com/clinicasorriso',
        ]));

        $this->assertStringContainsString('Nenhum anúncio encontrado', $result);
    }

    public function test_apify_queries_are_capped_per_lead(): void
    {
        $run = $this->makeRun();
        $this->fakeApify();
        config(['lead_enrichment.max_apify_queries_per_lead' => 2]);

        Http::fake([
            'http://apify.test/v2/actors/*' => Http::response([
                ['username' => 'clinicasorriso', 'fullName' => 'Clínica Sorriso'],
            ]),
        ]);

        (new InstagramProfile($run))->handle(new Request(['username' => 'clinicasorriso']));
        (new InstagramProfile($run))->handle(new Request(['username' => 'clinicasorriso']));

        $this->expectException(ValidationException::class);

        (new InstagramProfile($run))->handle(new Request(['username' => 'clinicasorriso']));
    }

    public function test_apify_tool_fails_without_api_key(): void
    {
        $run = $this->makeRun();
        config(['services.apify.api_key' => null]);

        try {
            (new InstagramProfile($run))->handle(new Request(['username' => 'clinicasorriso']));
            $this->fail('Expected ValidationException for a missing Apify key.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('APIFY_API_KEY', $exception->errors()['username'][0] ?? '');
        }
    }

    private function fakeApify(): void
    {
        config([
            'services.apify.api_key' => 'apify-key',
            'services.apify.base_url' => 'http://apify.test',
            'services.apify.timeout' => 30,
        ]);
    }

    private function makeRun(): LeadEnrichmentRun
    {
        $user = User::factory()->create();
        AgentConfig::factory()->completed()->forUser($user)->create();

        $contact = Contact::factory()->forUser($user)->create(['name' => 'Clínica Sorriso']);
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        return LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);
    }
}
