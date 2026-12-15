<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ProspectRunService;
use Illuminate\Console\Command;

/**
 * Starts a prospecting run through the prospecting agent (never the scraper
 * directly). The first agent turn is queued right away; delayed turns check
 * the scraper job every 5 minutes until the leads are imported.
 */
class ProspectLeadsCommand extends Command
{
    protected $signature = 'leads:prospect
        {keyword* : Palavras-chave/nichos da busca (uma ou mais)}
        {--city= : Cidade/região da busca (ex.: "Blumenau, SC")}
        {--user= : E-mail do usuário dono dos leads}
        {--depth=5 : Profundidade da busca no Google Maps (1-50)}
        {--no-email : Não extrair e-mails dos sites dos negócios}
        {--fast-mode : Usar o modo rápido do scraper}
        {--extra-reviews : Coletar reviews anônimas do Google (modo detalhado; deixa o job mais lento)}
        {--max-time=600 : Tempo máximo do job no scraper em segundos (30-3600)}';

    protected $description = 'Inicia uma prospecção de leads pelo agente de prospecção e cadastra os resultados no sistema';

    public function handle(ProspectRunService $service): int
    {
        $city = trim((string) $this->option('city'));
        $email = trim((string) $this->option('user'));
        $keywords = $this->keywords();
        $depth = $this->intOption('depth', 1, 50);
        $maxTime = $this->intOption('max-time', 30, 3600);

        if ($city === '') {
            $this->error('Informe a cidade com --city.');

            return self::FAILURE;
        }

        if ($keywords === []) {
            $this->error('Informe ao menos uma palavra-chave.');

            return self::FAILURE;
        }

        if ($depth === null) {
            $this->error('A opção --depth deve ser um inteiro entre 1 e 50.');

            return self::FAILURE;
        }

        if ($maxTime === null) {
            $this->error('A opção --max-time deve ser um inteiro entre 30 e 3600.');

            return self::FAILURE;
        }

        if ($email === '') {
            $this->error('Informe o e-mail do usuário com --user.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $this->error("Usuário não encontrado: {$email}");

            return self::FAILURE;
        }

        $fastMode = (bool) $this->option('fast-mode');

        $run = $service->start($user, $city, $keywords, [
            'depth' => $depth,
            'email' => ! (bool) $this->option('no-email'),
            'fast_mode' => $fastMode,
            // Reviews exigem o modo detalhado; fast mode nunca as coleta.
            'extra_reviews' => ! $fastMode && (bool) $this->option('extra-reviews'),
            'max_time' => $maxTime,
            'lang' => 'pt',
        ]);

        $this->info("Prospecção iniciada (run {$run->id}) para {$email} em {$city}.");
        $this->line('Palavras-chave: '.implode(', ', $keywords));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function keywords(): array
    {
        /** @var array<int, mixed> $raw */
        $raw = $this->argument('keyword');
        $keywords = [];

        foreach ($raw as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }

            $term = trim($keyword);

            if ($term !== '') {
                $keywords[] = $term;
            }
        }

        return $keywords;
    }

    private function intOption(string $name, int $min, int $max): ?int
    {
        $raw = $this->option($name);

        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_string($raw) && preg_match('/^-?\d+$/', trim($raw)) === 1) {
            $value = (int) trim($raw);
        } else {
            return null;
        }

        return $value >= $min && $value <= $max ? $value : null;
    }
}
