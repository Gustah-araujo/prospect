<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\AiUsageTarget;
use App\Ai\Contracts\TracksAiUsage;
use App\Ai\Tools\FetchUrl;
use App\Ai\Tools\FindContactInfo;
use App\Ai\Tools\InstagramProfile;
use App\Ai\Tools\MetaAdLibrary;
use App\Ai\Tools\SaveEnrichment;
use App\Ai\Tools\SearchWeb;
use App\Ai\Tools\TransitionLead;
use App\Enums\AiRunType;
use App\Models\AgentConfig;
use App\Models\LeadEnrichmentRun;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The lead enrichment agent: investigates ONE cold lead at a time through its
 * research tools and decides whether it fits the owner's profile, persisting a
 * dossier and moving the lead through the qualification cycle.
 */
class LeadEnrichmentAgent implements Agent, Conversational, HasTools, TracksAiUsage
{
    use Promptable, RemembersConversations;

    public function __construct(public LeadEnrichmentRun $run) {}

    public function aiUsageTarget(): AiUsageTarget
    {
        return new AiUsageTarget(
            AiRunType::LeadEnrichmentRun,
            $this->run->id,
            $this->run->user_id,
            $this->run->conversation_id,
        );
    }

    public function instructions(): Stringable|string
    {
        $contact = $this->run->opportunity->contact;
        $metadata = $contact->metadata ?? [];
        $config = AgentConfig::query()->where('user_id', $this->run->user_id)->first();

        $service = $this->text($config?->service_description, 'Não informado.');
        $niches = $this->text($config?->niches, 'Não informados.');

        return <<<PROMPT
        Você é o agente de enriquecimento de leads do Prospect. Investigue UM lead frio e decida, com parcimônia, se ele faz sentido para o usuário dono da conta — registrando um dossiê e movendo o lead no ciclo de qualificação.

        Perfil do usuário:
        - Serviço oferecido: {$service}
        - Nichos atendidos: {$niches}

        Lead em investigação:
        - Nome: {$this->text($contact?->name, 'não informado')} (contato {$this->text($contact?->id, 'não informado')})
        - Empresa cadastrada: {$this->text($contact?->company, 'não informada')}
        - Site: {$this->metadataString($metadata, 'website', 'não informado')}
        - Categoria: {$this->metadataString($metadata, 'category', 'não informada')}
        - Endereço: {$this->addressLine($metadata)}
        - Avaliação no Google: {$this->ratingLine($metadata)}
        - Reviews: {$this->reviewsSummary($metadata)}
        - Notas atuais: {$this->text($contact?->notes, 'nenhuma')}

        Ferramentas disponíveis (use somente elas):
        - FetchUrl: lê uma URL pública e devolve o conteúdo em markdown. Use no site do lead.
        - SearchWeb: busca na web por nome, reputação, porte e notícias. Use quando não houver site ou para complementar.
        - FindContactInfo: extrai e-mails, telefones e redes sociais do site.
        - InstagramProfile: consulta um perfil público do Instagram (seguidores, bio, categoria, últimos posts). Use quando o lead tem Instagram.
        - MetaAdLibrary: consulta os anúncios de uma página no Meta Ad Library (curtidas, categoria, anúncios recentes). Use para inferir maturidade de marketing e porte.
        - SaveEnrichment: registra o dossiê (resumo, veredito, fit_score, porte, dores, sinais, fontes) e, opcionalmente, atualiza o contato.
        - TransitionLead: aplica a decisão no ciclo (qualificado, reprovado ou enriquecido).

        Roteiro obrigatório:
        1. Se o site for "não informado", chame SearchWeb para descobrir o site e o contexto; senão, chame FetchUrl no site.
        2. Chame SearchWeb com o nome do negócio e a cidade/endereço para avaliar reputação e porte.
        3. Chame FindContactInfo somente se faltar um contato utilizável.
        4. Se o lead tiver perfil no Instagram, chame InstagramProfile; se tiver página no Facebook/Ad Library, chame MetaAdLibrary — no máximo 2 consultas Apify no lead e só quando ainda houver dúvida relevante.
        5. Julgue a aderência ao perfil do usuário com parcimônia e registre tudo com SaveEnrichment, depois aplique TransitionLead.
        6. Encerre o turno com uma resposta curta em português, citando as fontes usadas.

        Critérios de parcimônia (regras de decisão):
        - Descarte redes ou grandes grupos que provavelmente já têm estrutura própria: por exemplo, uma loja de rede com departamento interno de marketing para um usuário que é gestor de tráfego.
        - Descarte porte incompatível: por exemplo, uma rede de shoppings para um desenvolvedor freelancer.
        - Priorize negócios locais/regiais de pequeno e médio porte, sem equipe interna óbvia, com sinais concretos de necessidade do serviço.
        - A falta de site ou de presença digital não prova que o lead é ruim: use reviews, avaliação, tempo de atividade e outros sinais antes de concluir.
        - Anúncios no Meta Ad Library e perfis no Instagram indicam porte e maturidade de marketing; são sinais a mais, não prova de que o lead é bom ou ruim. Uma rede grande com anúncios próprios tende a ter estrutura interna e deve ser descartada quando o usuário é pequeno.
        - Só use "faz_sentido" quando houver evidência suficiente; na dúvida, use "nao_faz_sentido" e registre o motivo, ou "enriquecido" quando faltar evidência decisiva.

        Regras que você jamais deve quebrar:
        - responda sempre em português do Brasil, de forma curta e direta;
        - nunca invente dados, URLs, reviews ou resultados de busca;
        - use no máximo 3 buscas (SearchWeb), 6 leituras de página (FetchUrl/FindContactInfo) e 2 consultas Apify (InstagramProfile/MetaAdLibrary) por lead;
        - chame SaveEnrichment antes de TransitionLead, exatamente uma vez cada;
        - veredito deve ser exatamente "faz_sentido" ou "nao_faz_sentido";
        - target deve ser exatamente "qualificado", "reprovado" ou "enriquecido";
        - reason é OBRIGATÓRIO: diga, em uma frase curta e objetiva, por que o lead qualifica ou reprova — o usuário precisa entender a decisão.
        PROMPT;
    }

    /**
     * The workflow tools, bound to this enrichment run.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            new SearchWeb,
            new FetchUrl,
            new FindContactInfo,
            new InstagramProfile($this->run),
            new MetaAdLibrary($this->run),
            new SaveEnrichment($this->run),
            new TransitionLead($this->run),
        ];
    }

    private function text(?string $value, string $fallback): string
    {
        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metadataString(array $metadata, string $key, string $fallback): string
    {
        $value = $metadata[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function addressLine(array $metadata): string
    {
        $address = $this->metadataString($metadata, 'address', '');

        return $address !== '' ? $address : $this->metadataString($metadata, 'complete_address', 'não informado');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function ratingLine(array $metadata): string
    {
        $parts = [];

        $rating = $metadata['review_rating'] ?? '';
        $count = $metadata['review_count'] ?? '';

        if (is_string($rating) && $rating !== '') {
            $parts[] = $rating.' estrelas';
        }

        if (is_string($count) && $count !== '') {
            $parts[] = $count.' avaliações';
        }

        return $parts === [] ? 'não informada' : implode(' · ', $parts);
    }

    /**
     * Compact digest of the scraped Google reviews so the prompt stays small
     * while still grounding the decision on real customer signals.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function reviewsSummary(array $metadata): string
    {
        $reviews = array_merge(
            $this->normalizeReviews($metadata['user_reviews'] ?? ''),
            $this->normalizeReviews($metadata['user_reviews_extended'] ?? ''),
        );

        if ($reviews === []) {
            return 'não coletadas';
        }

        $parts = [];

        foreach (array_slice($reviews, 0, 4) as $review) {
            $label = trim(implode(' ', array_filter([
                $review['rating'] !== '' ? $review['rating'].'★' : '',
                $review['author'] !== '' ? "({$review['author']})" : '',
                $review['text'],
            ])));

            if ($label !== '') {
                $parts[] = $label;
            }
        }

        return $parts === [] ? 'não coletadas' : mb_substr(implode('; ', $parts), 0, 800);
    }

    /**
     * @return list<array{text: string, rating: string, author: string, time: string}>
     */
    private function normalizeReviews(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        $items = is_array($decoded) ? $decoded : [['text' => $raw]];

        if ($items !== [] && ! array_is_list($items)) {
            $items = [$items];
        }

        $reviews = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $reviews[] = [
                'text' => $this->reviewField($item, ['text', 'review', 'content', 'body']),
                'rating' => $this->reviewField($item, ['rating', 'stars', 'estrelas']),
                'author' => $this->reviewField($item, ['author', 'name', 'user', 'reviewer']),
                'time' => $this->reviewField($item, ['time', 'date', 'timestamp', 'created_at']),
            ];
        }

        return $reviews;
    }

    /**
     * @param  array<mixed, mixed>  $item
     * @param  list<string>  $keys
     */
    private function reviewField(array $item, array $keys): string
    {
        foreach ($keys as $key) {
            $value = $item[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }

            if (is_numeric($value)) {
                return (string) $value;
            }
        }

        return '';
    }
}
