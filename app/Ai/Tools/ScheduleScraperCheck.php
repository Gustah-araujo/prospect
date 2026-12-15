<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\ProspectRun;
use App\Services\ProspectRunService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Schedules a delayed re-invocation of the prospect agent (5 minutes in the
 * future) so it can check the scraper job again through CheckScraperJob.
 * A second call while a check is already scheduled is a harmless no-op.
 */
class ScheduleScraperCheck implements Tool
{
    public function __construct(public ProspectRun $run) {}

    public function description(): Stringable|string
    {
        return 'Agenda uma nova verificação do job do scraper para daqui a 5 minutos. Chame quando CheckScraperJob retornar pending ou working — e encerre o turno em seguida. Nunca agende duas vezes sem nova consulta.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->refresh();

        if ($this->run->status->isTerminal()) {
            throw ValidationException::withMessages([
                'status' => 'Este processo já foi encerrado.',
            ]);
        }

        if ($this->run->scraper_job_id === null) {
            throw ValidationException::withMessages([
                'scraper_job_id' => 'Nenhum job do scraper foi iniciado neste processo.',
            ]);
        }

        if ($this->run->next_check_at !== null && $this->run->next_check_at->isFuture()) {
            return 'Já existe uma verificação agendada para '.$this->run->next_check_at->format('H:i').'.';
        }

        $next = app(ProspectRunService::class)->scheduleCheck($this->run);

        if ($next === null) {
            throw ValidationException::withMessages([
                'scraper_job_id' => 'Não foi possível agendar a verificação agora.',
            ]);
        }

        return 'Verificação agendada para '.$next->format('H:i').' (em '.ProspectRunService::CHECK_DELAY_MINUTES.' minutos). Encerre o turno com um resumo curto.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
