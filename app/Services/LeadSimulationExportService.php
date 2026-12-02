<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeadSimulation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class LeadSimulationExportService
{
    public function __construct(private readonly LeadSimulationService $simulationService) {}

    /**
     * @return array{path: string, name: string}
     */
    public function buildZipFor(User $user): array
    {
        $path = tempnam(sys_get_temp_dir(), 'lead-sim-export-');

        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário de exportação.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            unlink($path);
            throw new RuntimeException('Não foi possível abrir o arquivo ZIP de exportação.');
        }

        $usedNames = [];
        $simulations = $user->leadSimulations()
            ->oldest('created_at')
            ->oldest('id')
            ->get();

        try {
            foreach ($simulations as $simulation) {
                $filename = $this->csvFilename($simulation, $usedNames);

                if (! $zip->addFromString($filename, $this->buildCsvFor($simulation))) {
                    throw new RuntimeException('Não foi possível adicionar uma conversa ao ZIP.');
                }
            }
        } catch (Throwable $exception) {
            $zip->close();
            unlink($path);
            throw $exception;
        }

        $zip->close();

        return [
            'path' => $path,
            'name' => 'simulacoes-lead-'.now()->format('Y-m-d-Hi').'.zip',
        ];
    }

    /**
     * @param  array<string, true>  $usedNames
     */
    private function csvFilename(LeadSimulation $simulation, array &$usedNames): string
    {
        $personaName = $simulation->persona['nome'] ?? null;
        $slug = is_string($personaName) ? Str::slug($personaName) : '';
        $base = $slug !== ''
            ? 'simulacao-'.$slug
            : 'simulacao-'.Str::before($simulation->id, '-');
        $filename = $base;
        $suffix = 2;

        while (isset($usedNames[mb_strtolower($filename)])) {
            $filename = $base.'-'.$suffix;
            $suffix++;
        }

        $usedNames[mb_strtolower($filename)] = true;

        return $filename.'.csv';
    }

    private function buildCsvFor(LeadSimulation $simulation): string
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Não foi possível criar o CSV temporário.');
        }

        fwrite($stream, "\xEF\xBB\xBF");
        $this->writeCsvRow($stream, [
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
        ]);

        /** @var array<string, mixed> $persona */
        $persona = $simulation->persona ?? [];
        $public = is_array($persona['publico'] ?? null) ? $persona['publico'] : [];
        $private = is_array($persona['privado'] ?? null) ? $persona['privado'] : [];

        // Legacy and null personas intentionally leave all layer columns empty.
        foreach ($this->simulationService->messagesFor($simulation) as $message) {
            $this->writeCsvRow($stream, [
                $simulation->id,
                $simulation->nicho ?? '',
                $this->csvText($persona['nome'] ?? null),
                $this->csvText($persona['empresa'] ?? null),
                $this->csvText($persona['area'] ?? null),
                $this->csvText($public['site'] ?? null),
                $this->csvText($public['digital'] ?? null),
                $this->csvText($public['resumo'] ?? null),
                $this->csvList($private['dores'] ?? null),
                $this->csvList($private['necessidades'] ?? null),
                $this->csvText($private['etapa'] ?? null),
                $this->csvText($private['tom'] ?? null),
                $message['role'] === 'assistant' ? 'Agente' : 'Lead',
                $message['content'],
                $message['created_at'] === null
                    ? ''
                    : Carbon::parse($message['created_at'])->format('Y-m-d H:i:s'),
            ]);
        }

        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        if ($contents === false) {
            throw new RuntimeException('Não foi possível ler o CSV temporário.');
        }

        return $contents;
    }

    private function csvText(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function csvList(mixed $value): string
    {
        if (! is_array($value)) {
            return '';
        }

        return implode(' | ', array_filter($value, is_string(...)));
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $row
     */
    private function writeCsvRow($stream, array $row): void
    {
        if (fputcsv($stream, $row, ';', '"', '\\') === false) {
            throw new RuntimeException('Não foi possível escrever uma linha do CSV.');
        }
    }
}
