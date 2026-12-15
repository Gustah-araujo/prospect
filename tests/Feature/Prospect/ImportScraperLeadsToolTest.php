<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Tools\ImportScraperLeads;
use App\Enums\LeadCycleStatus;
use App\Enums\ProspectRunStatus;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\ProspectRun;
use App\Models\User;
use App\Services\LeadImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Tests\TestCase;

class ImportScraperLeadsToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.scraper.base_url' => 'http://scraper.test']);
    }

    public function test_import_tool_downloads_imports_dedupes_and_deletes_the_scraper_job(): void
    {
        $run = $this->makeRun();
        Contact::factory()->forUser($run->user)->create([
            'name' => 'Studio Bella (já cadastrado)',
            'email' => 'contato@studiobella.com.br',
            'phone' => null,
        ]);

        $csv = (string) file_get_contents(base_path('tests/Fixtures/scraper-results.csv'));

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-1/download' => Http::response($csv, 200),
            'http://scraper.test/api/v1/jobs/job-1' => Http::response(['message' => 'deletion queued'], 202),
        ]);

        $result = (string) (new ImportScraperLeads($run))->handle(new Request([]));

        // Row 3 is skipped by the email fallback (existing contact).
        $this->assertStringContainsString('2 leads cadastrados', $result);
        $this->assertStringContainsString('1 ignorados', $result);
        $this->assertStringContainsString('3 linhas', $result);

        $run->refresh();
        $this->assertSame(ProspectRunStatus::Completed, $run->status);
        $this->assertSame(2, $run->imported_count);
        $this->assertSame(1, $run->skipped_count);
        $this->assertNull($run->next_check_at);

        $this->assertDatabaseHas('contacts', [
            'user_id' => $run->user_id,
            'name' => 'Clínica Sorriso Odontologia',
            'email' => 'contato@clinicasorriso.com.br',
            'phone' => '(47) 99999-0001',
            'source' => LeadImportService::SOURCE,
            'external_id' => 'ChIJ-sorriso',
        ]);

        $contact = Contact::query()->where('external_id', 'ChIJ-sorriso')->firstOrFail();
        $this->assertSame('https://clinicasorriso.com.br', $contact->metadata['website'] ?? null);
        $this->assertSame('Dentist', $contact->metadata['category'] ?? null);
        $this->assertSame('4.9', $contact->metadata['review_rating'] ?? null);

        $notes = (string) $contact->notes;
        $this->assertStringContainsString('Categoria: Dentist', $notes);
        $this->assertStringContainsString('Site: https://clinicasorriso.com.br', $notes);
        $this->assertStringContainsString('Endereço: R. XV de Novembro, 100 - Centro, Blumenau - SC', $notes);
        $this->assertStringContainsString('Avaliação: 4.9 estrelas · 120 avaliações', $notes);
        $this->assertStringContainsString('Google Maps: https://maps.google.com/?cid=1', $notes);
        $this->assertStringContainsString('Place ID: ChIJ-sorriso', $notes);

        $lead = Opportunity::query()->where('contact_id', $contact->id)->firstOrFail();
        $this->assertSame(LeadCycleStatus::NotEnriched, $lead->lead_status);

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'DELETE'
            && $request->url() === 'http://scraper.test/api/v1/jobs/job-1');
    }

    public function test_importing_the_same_csv_again_creates_no_duplicates(): void
    {
        $run = $this->makeRun();
        $csv = (string) file_get_contents(base_path('tests/Fixtures/scraper-results.csv'));
        $importer = app(LeadImportService::class);

        $first = $importer->importCsv($run->user, $csv);
        $second = $importer->importCsv($run->user, $csv);

        $this->assertSame(['created' => 3, 'skipped' => 0, 'total' => 3], $first);
        $this->assertSame(['created' => 0, 'skipped' => 3, 'total' => 3], $second);
        $this->assertSame(3, Contact::query()->where('user_id', $run->user_id)->count());
        $this->assertSame(3, Opportunity::query()->where('user_id', $run->user_id)->count());
    }

    public function test_reimporting_refreshes_scraped_contacts_without_touching_manual_ones(): void
    {
        $run = $this->makeRun();
        $csv = (string) file_get_contents(base_path('tests/Fixtures/scraper-results.csv'));

        $manual = Contact::factory()->forUser($run->user)->create([
            'email' => 'contato@studiobella.com.br',
            'notes' => 'Notas manuais',
        ]);
        $scraped = Contact::factory()->forUser($run->user)->create([
            'name' => 'Clínica Sorriso Odontologia',
            'email' => 'contato@clinicasorriso.com.br',
            'phone' => null,
            'notes' => null,
            'source' => LeadImportService::SOURCE,
            'external_id' => 'ChIJ-sorriso',
            'metadata' => null,
        ]);

        $result = app(LeadImportService::class)->importCsv($run->user, $csv);

        $this->assertSame(['created' => 1, 'skipped' => 2, 'total' => 3], $result);

        $scraped->refresh();
        $this->assertStringContainsString('Site: https://clinicasorriso.com.br', (string) $scraped->notes);
        $this->assertSame('Dentist', $scraped->metadata['category'] ?? null);
        $this->assertSame('(47) 99999-0001', $scraped->phone);

        $this->assertSame('Notas manuais', $manual->refresh()->notes);
    }

    public function test_import_dedupes_by_phone_fallback_and_within_the_same_csv(): void
    {
        $run = $this->makeRun();
        Contact::factory()->forUser($run->user)->create([
            'name' => 'Contato com telefone',
            'email' => null,
            'phone' => '(47) 98888-0000',
        ]);

        $csv = <<<'CSV'
        title,phone,emails,website,category,address,review_rating,review_count,place_id,link
        Clínica Sorriso,(47) 99999-0001,contato@clinicasorriso.com.br,https://clinicasorriso.com.br,Dentist,Centro,4.9,120,ChIJ-sorriso,https://maps.google.com/?cid=1
        Clínica Sorriso repetida,(47) 99999-0001,contato@clinicasorriso.com.br,https://clinicasorriso.com.br,Dentist,Centro,4.9,120,ChIJ-sorriso,https://maps.google.com/?cid=1
        Lead com telefone existente,(47) 98888-0000,novo@exemplo.com,,Salon,Centro,4.5,10,ChIJ-outro,https://maps.google.com/?cid=4
        CSV;
        $csv = str_replace("\n        ", "\n", $csv);

        $result = app(LeadImportService::class)->importCsv($run->user, $csv);

        $this->assertSame(['created' => 1, 'skipped' => 2, 'total' => 3], $result);
        $this->assertSame(2, Contact::query()->where('user_id', $run->user_id)->count());
    }

    public function test_import_tool_is_idempotent_for_a_completed_run(): void
    {
        $run = $this->makeRun();
        $run->forceFill([
            'status' => ProspectRunStatus::Completed,
            'scraper_job_id' => 'job-1',
        ])->save();

        Http::fake();

        $result = (string) (new ImportScraperLeads($run))->handle(new Request([]));

        $this->assertStringContainsString('já foram importados', $result);
        Http::assertNothingSent();
    }

    public function test_import_tool_reports_download_failures(): void
    {
        $run = $this->makeRun();

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-1/download' => Http::response(['message' => 'not ready'], 404),
        ]);

        $this->expectException(ValidationException::class);

        (new ImportScraperLeads($run))->handle(new Request([]));
    }

    public function test_import_keeps_google_reviews_in_metadata_and_notes(): void
    {
        $run = $this->makeRun();

        $result = app(LeadImportService::class)->importCsv($run->user, $this->csvWithReviews());

        $this->assertSame(['created' => 1, 'skipped' => 0, 'total' => 1], $result);

        $contact = Contact::query()->where('user_id', $run->user_id)->firstOrFail();

        $this->assertArrayHasKey('user_reviews', $contact->metadata ?? []);
        $this->assertArrayHasKey('review_collection', $contact->metadata ?? []);

        $notes = (string) $contact->notes;
        $this->assertStringContainsString('Reviews por estrela: 5:90;4:20;1:10', $notes);
        $this->assertStringContainsString('Reviews: 5★ (Maria) atendimento ótimo', $notes);
        $this->assertStringContainsString('Coleta de reviews: status partial · coletadas 12 de 120', $notes);
        $this->assertStringContainsString('Link reviews: https://maps.google.com/reviews', $notes);
    }

    /**
     * @return resource
     */
    private function csvStream()
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Não foi possível criar o stream de teste.');
        }

        return $stream;
    }

    private function csvWithReviews(): string
    {
        $stream = $this->csvStream();

        fputcsv($stream, [
            'title', 'phone', 'emails', 'website', 'category', 'address',
            'review_rating', 'review_count', 'place_id', 'link',
            'reviews_per_rating', 'user_reviews', 'user_reviews_extended',
            'reviews_link', 'review_collection',
        ]);

        fputcsv($stream, [
            'Clínica Sorriso', '(47) 99999-0001', 'contato@clinicasorriso.com.br',
            'https://clinicasorriso.com.br', 'Dentist', 'Centro', '4.9', '120',
            'ChIJ-reviews', 'https://maps.google.com/?cid=9',
            '5:90;4:20;1:10',
            json_encode([['text' => 'atendimento ótimo', 'rating' => 5, 'author' => 'Maria']]),
            '',
            'https://maps.google.com/reviews',
            json_encode(['status' => 'partial', 'collected' => 12, 'expected' => 120, 'reason' => 'limited']),
        ]);

        rewind($stream);

        $csv = stream_get_contents($stream);

        fclose($stream);

        return $csv === false ? '' : $csv;
    }

    private function makeRun(): ProspectRun
    {
        $user = User::factory()->create();

        return ProspectRun::query()->create([
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'status' => ProspectRunStatus::Running,
            'scraper_job_id' => 'job-1',
        ]);
    }
}
