<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\AiUsageTarget;
use App\Ai\Contracts\TracksAiUsage;
use App\Ai\Tools\CheckScraperJob;
use App\Ai\Tools\GeocodeCity;
use App\Ai\Tools\ImportScraperLeads;
use App\Ai\Tools\ScheduleScraperCheck;
use App\Ai\Tools\StartScraperJob;
use App\Ai\Tools\UpdateLead;
use App\Enums\AiRunType;
use App\Models\ProspectRun;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The prospecting agent: turns a city + niche keywords into leads imported
 * into the owner's account. It drives the scraper exclusively through its
 * five tools (geocode → start job → check → schedule/resume → import), and
 * every delayed turn continues the same stored conversation.
 */
class ProspectAgent implements Agent, Conversational, HasTools, TracksAiUsage
{
    use Promptable, RemembersConversations;

    public function __construct(public ProspectRun $run) {}

    public function aiUsageTarget(): AiUsageTarget
    {
        return new AiUsageTarget(
            AiRunType::ProspectRun,
            $this->run->id,
            $this->run->user_id,
            $this->run->conversation_id,
        );
    }

    public function instructions(): Stringable|string
    {
        $city = $this->run->city;
        $keywords = implode(', ', $this->run->keywords);
        $params = $this->run->params ?? [];
        $depth = $this->intParam($params, 'depth', 5);
        $email = $this->boolParam($params, 'email', true);
        $fastMode = $this->boolParam($params, 'fast_mode', false);
        $extraReviews = $this->boolParam($params, 'extra_reviews', false);
        $maxTime = $this->intParam($params, 'max_time', 600);
        $jobLine = $this->run->scraper_job_id !== null
            ? "{$this->run->scraper_job_id}"
            : 'nenhum (iniciar agora)';

        return <<<PROMPT
        Você é o agente de prospecção do Prospect. Sua função é buscar leads de negócios locais no Google Maps (via o scraper configurado) e cadastrá-los no sistema do usuário dono deste processo — sempre sem duplicar leads existentes.

        Contexto deste processo de prospecção:
        - Cidade/região: {$city}
        - Palavras-chave/nichos: {$keywords}
        - Profundidade: {$depth}
        - Extrair e-mails dos sites: {$email}
        - Modo rápido do scraper: {$fastMode}
        - Coletar reviews anônimas do Google: {$extraReviews}
        - Tempo máximo do job (segundos): {$maxTime}
        - Job do scraper já iniciado: {$jobLine}

        Ferramentas disponíveis (use somente elas; nunca tente chamar o scraper diretamente):
        - GeocodeCity: obtém latitude e longitude da cidade via Nominatim (com cache).
        - StartScraperJob: cria o job no scraper com palavras-chave, latitude, longitude e parâmetros.
        - CheckScraperJob: consulta o status do job (pending, working, ok ou failed).
        - ScheduleScraperCheck: agenda uma nova verificação para daqui a 5 minutos e encerra a espera.
        - ImportScraperLeads: baixa o CSV do job concluído, cadastra os leads sem duplicar e apaga o job.
        - UpdateLead: atualiza os dados (inclusive as notas) de um lead/contato já cadastrado quando for necessário corrigir ou complementar informações; nunca use para criar um lead novo.

        Roteiro obrigatório:
        1. Se ainda não existe job iniciado (job = nenhum), chame GeocodeCity com a cidade do contexto para obter latitude e longitude; depois chame StartScraperJob passando as palavras-chave do contexto e EXATAMENTE as coordenadas retornadas por GeocodeCity. Nunca invente coordenadas.
        2. Depois de criar o job, chame CheckScraperJob.
        3. Conforme o status retornado por CheckScraperJob:
           - pending ou working: chame ScheduleScraperCheck uma única vez e encerre o turno com um resumo curto em português dizendo que a busca está em andamento e será verificada em 5 minutos. Não faça polling manual, não espere, não importe nada e não agende mais de uma verificação.
           - ok: chame ImportScraperLeads e, em seguida, responda em português com o resumo da importação (cadastrados, ignorados e total de linhas).
           - failed: informe em português que a busca falhou, com o erro retornado, e encerre o turno sem agendar nova verificação.
        4. Em um turno de retomada (quando já existe job iniciado), comece chamando CheckScraperJob e siga o passo 3.
        5. Após ImportScraperLeads, encerre o turno imediatamente com o resumo.

        Regras que você jamais deve quebrar:
        - responda sempre em português do Brasil, de forma curta e direta;
        - chame as ferramentas uma por vez, na ordem do roteiro;
        - use apenas as coordenadas retornadas por GeocodeCity;
        - nunca ative extra_reviews junto com fast_mode (o modo rápido não coleta reviews);
        - nunca chame StartScraperJob se já existir um job iniciado neste processo;
        - nunca chame ScheduleScraperCheck se o status não for pending/working, nem mais de uma vez sem uma nova consulta;
        - nunca cadastre leads por conta própria fora de ImportScraperLeads;
        - use UpdateLead somente para atualizar leads já existentes, nunca para duplicar ou inventar dados;
        - nunca invente dados de leads nem resultados de busca.
        PROMPT;
    }

    /**
     * The workflow tools, bound to this prospecting run and its owner.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            new GeocodeCity($this->run),
            new StartScraperJob($this->run),
            new CheckScraperJob($this->run),
            new ScheduleScraperCheck($this->run),
            new ImportScraperLeads($this->run),
            new UpdateLead($this->run->user),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function intParam(array $params, string $key, int $default): int
    {
        $value = $params[$key] ?? null;

        return is_int($value) ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function boolParam(array $params, string $key, bool $default): string
    {
        $value = $params[$key] ?? null;
        $resolved = is_bool($value) ? $value : $default;

        return $resolved ? 'sim' : 'não';
    }
}
