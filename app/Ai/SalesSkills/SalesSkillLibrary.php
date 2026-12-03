<?php

declare(strict_types=1);

namespace App\Ai\SalesSkills;

use InvalidArgumentException;
use RuntimeException;

/**
 * Reads the vendored sales skills and exposes their lightweight catalog.
 * Catalog entries and file contents are memoized for the PHP process.
 */
class SalesSkillLibrary
{
    /** @var array<string, array{name: string, description: string}>|null */
    private static ?array $catalog = null;

    /** @var array<string, string> */
    private static array $contents = [];

    /** @return array<string, array{name: string, description: string}> */
    public function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }

        $paths = glob(base_path('resources/ai/sales-skills/*/SKILL.md'));

        if ($paths === false) {
            throw new RuntimeException('Unable to scan the sales skill library.');
        }

        $entries = [];

        foreach ($paths as $path) {
            $slug = basename(dirname($path));
            $content = $this->read($path);
            self::$contents[$slug] = $content;
            $entries[$slug] = $this->parseFrontmatter($content, $slug);
        }

        $ordered = [];

        foreach (array_keys($this->whenToUse()) as $slug) {
            if (isset($entries[$slug])) {
                $ordered[$slug] = $entries[$slug];
                unset($entries[$slug]);
            }
        }

        return self::$catalog = array_merge($ordered, $entries);
    }

    public function load(string $slug): string
    {
        if (! array_key_exists($slug, $this->catalog())) {
            throw new InvalidArgumentException("Unknown sales skill [{$slug}].");
        }

        return self::$contents[$slug]
            ??= $this->read(base_path("resources/ai/sales-skills/{$slug}/SKILL.md"));
    }

    /** @return array<string, string> */
    public function whenToUse(): array
    {
        return [
            'active-listening' => 'O lead respondeu algo vago, ambíguo ou cheio de contexto: antes de responder, identifique o que está sendo dito de fato e o que ficou implícito.',
            'building-rapport' => 'Início da conversa ou tom frio/defensivo: criar conexão genuína e confiança com leveza, sem forçar intimidade.',
            'discovery' => 'Começou a explorar a situação do lead: conduzir descoberta estruturada de necessidades antes de qualquer proposta, um tema por vez.',
            'asking-effective-questions' => 'Vai perguntar algo ao lead: escolher a melhor pergunta do momento (aberta, SPIN, implicação), uma por mensagem.',
            'qualifying-leads' => 'Precisa entender aderência, momento e processo de decisão sem transformar a conversa em formulário.',
            'objection-handling' => 'Lead manifestou objeção (preço, prazo, confiança, já tenho solução, não tenho tempo): aplicar ouvir, acolher, explorar e só então responder.',
            'closing' => 'Apareceram sinais de compra (perguntas sobre prazo, entrega, contratação, urgência): reconhecer e avançar para o próximo passo com o responsável humano.',
            'storytelling' => 'Um caso concreto tornaria o benefício tangível — use somente com base no perfil do serviço; nunca invente resultados ou clientes.',
            'micro-commitment-stacking' => 'Vai pedir algo ao lead: calibre o tamanho do pedido (reconhecer o problema → interesse → micro-compromisso → próximo passo), nunca salte níveis.',
            'social-proof-injection' => 'Momento de respaldar credibilidade — apenas com o que o perfil do serviço permitir; nunca invente clientes ou casos.',
            'competitor-mention-handling' => 'Lead citou concorrente, sistema pronto ou outras opções: responder estrategicamente sem desmerecer ninguém.',
            'pricing-discussion-logic' => 'Lead perguntou de preço: contextualizar valor, adiar ou transferir a negociação — nunca negocie valores (o humano fecha).',
            'disqualification-messaging' => 'Ficou claro que o lead não é fit (nicho fora, sem intenção): encerrar com elegância preservando a relação.',
            'handoff-detection' => 'Lead interessado e qualificado: detectar o momento certo de passar para o responsável humano e conduzir o handoff.',
        ];
    }

    private function read(string $path): string
    {
        $content = file_get_contents($path);

        if (! is_string($content)) {
            throw new RuntimeException("Unable to read sales skill at [{$path}].");
        }

        return $content;
    }

    /** @return array{name: string, description: string} */
    private function parseFrontmatter(string $content, string $slug): array
    {
        if (preg_match('/\A---\R(?<frontmatter>.*?)\R---(?:\R|$)/s', $content, $matches) !== 1) {
            throw new RuntimeException("Missing frontmatter in sales skill [{$slug}].");
        }

        return [
            'name' => $this->frontmatterValue($matches['frontmatter'], 'name', $slug),
            'description' => $this->frontmatterValue($matches['frontmatter'], 'description', $slug),
        ];
    }

    private function frontmatterValue(string $frontmatter, string $key, string $slug): string
    {
        if (preg_match("/^{$key}:\\s*(.+)$/m", $frontmatter, $matches) !== 1 || trim($matches[1]) === '') {
            throw new RuntimeException("Missing {$key} in frontmatter for sales skill [{$slug}].");
        }

        return trim($matches[1]);
    }
}
