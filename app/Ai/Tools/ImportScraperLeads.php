<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Services\LeadImportService;
use App\Services\ScraperClient;
use App\Services\ScraperException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Downloads the scraper job CSV, imports the leads into the owner's account
 * (deduplicated) and cleans the job up on the scraper container.
 */
class ImportScraperLeads implements Tool
{
    public function __construct(public ProspectRun $run) {}

    public function description(): Stringable|string
    {
        return 'Baixa o CSV do job do scraper concluído (status ok), cadastra os leads no sistema sem duplicar contatos existentes e apaga o job no scraper. Chame apenas quando CheckScraperJob retornar ok.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->refresh();

        if ($this->run->status === ProspectRunStatus::Completed) {
            return 'Os leads deste processo já foram importados anteriormente.';
        }

        $jobId = $this->run->scraper_job_id;

        if ($jobId === null) {
            throw ValidationException::withMessages([
                'scraper_job_id' => 'Nenhum job do scraper foi iniciado neste processo.',
            ]);
        }

        $client = app(ScraperClient::class);

        try {
            $csv = $client->downloadCsv($jobId);
        } catch (ScraperException $exception) {
            throw ValidationException::withMessages(['scraper' => $exception->getMessage()]);
        }

        $result = app(LeadImportService::class)->importCsv($this->run->user, $csv);

        try {
            $client->deleteJob($jobId);
        } catch (ScraperException $exception) {
            report($exception);
        }

        $this->run->forceFill([
            'status' => ProspectRunStatus::Completed,
            'imported_count' => $result['created'],
            'skipped_count' => $result['skipped'],
            'error' => null,
            'next_check_at' => null,
        ])->save();

        return "Importação concluída: {$result['created']} leads cadastrados, {$result['skipped']} ignorados de {$result['total']} linhas.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
