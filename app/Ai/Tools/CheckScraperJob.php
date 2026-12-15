<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Services\ScraperClient;
use App\Services\ScraperException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Checks the scraper job status for the current prospect run
 * (`pending|working|ok|failed`) and keeps the run status in sync.
 */
class CheckScraperJob implements Tool
{
    public function __construct(public ProspectRun $run) {}

    public function description(): Stringable|string
    {
        return 'Consulta o status do job do scraper (pending, working, ok ou failed) para o processo atual. Use antes de agendar nova verificação, antes de importar e no início de cada turno de retomada.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{job_id?: string|null} $data */
        $data = $request->validate([
            'job_id' => ['nullable', 'string'],
        ]);

        $this->run->refresh();
        $jobId = $data['job_id'] ?? $this->run->scraper_job_id;

        if (! is_string($jobId) || $jobId === '') {
            throw ValidationException::withMessages([
                'job_id' => 'Nenhum job do scraper foi iniciado neste processo.',
            ]);
        }

        try {
            $job = app(ScraperClient::class)->getJob($jobId);
        } catch (ScraperException $exception) {
            if ($exception->getCode() === 404) {
                $this->markFailed('Job não encontrado no scraper.');
            }

            throw ValidationException::withMessages(['scraper' => $exception->getMessage()]);
        }

        $this->applyStatus($job['status'], $job['error']);

        $suffix = $job['status'] === 'failed' && $job['error'] !== '' ? " Erro: {$job['error']}" : '';

        return "Status do job {$jobId}: {$job['status']}.{$suffix}";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'job_id' => $schema->string()->nullable()->description(
                'Opcional; por padrão consulta o job do processo atual.',
            ),
        ];
    }

    private function applyStatus(string $status, string $error): void
    {
        if ($status === 'failed') {
            $this->markFailed($error !== '' ? $error : 'Job falhou no scraper.');

            return;
        }

        if ($status === 'ok') {
            $this->run->forceFill([
                'status' => ProspectRunStatus::Running,
                'error' => null,
            ])->save();

            return;
        }

        // The scheduled check that brought us here is now consumed: clear it
        // so the follow-up ScheduleScraperCheck always queues the NEXT check
        // instead of being fooled by a next_check_at that is still a hair in
        // the future at the exact moment this delayed turn runs.
        $this->run->forceFill([
            'status' => ProspectRunStatus::AwaitingScrape,
            'next_check_at' => null,
            'error' => null,
        ])->save();
    }

    private function markFailed(string $error): void
    {
        $this->run->forceFill([
            'status' => ProspectRunStatus::Failed,
            'error' => $error,
            'next_check_at' => null,
        ])->save();
    }
}
