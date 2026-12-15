<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Services\JinaReaderClient;
use App\Services\UrlFetchException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Extracts public contact information (e-mails, phones and social profiles)
 * from a company website, complementing the e-mail the scraper already found.
 */
class FindContactInfo implements Tool
{
    public function description(): Stringable|string
    {
        return 'Extrai contatos públicos do site do lead (e-mails, telefones e redes sociais) a partir da home e da página de contato. Use quando faltar um contato direto ou para confirmar o e-mail já cadastrado.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{url: string} $data */
        $data = $request->validate([
            'url' => ['required', 'string', 'url', 'max:2000'],
        ]);

        try {
            $pages = $this->pagesToRead($data['url']);
        } catch (UrlFetchException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        $content = implode("\n", $pages);

        $emails = $this->emails($content);
        $phones = $this->phones($content);
        $social = $this->socialLinks($content);

        if ($emails === [] && $phones === [] && $social === []) {
            return 'Nenhum contato público encontrado no site.';
        }

        $lines = [];

        if ($emails !== []) {
            $lines[] = 'E-mails: '.implode(', ', $emails);
        }

        if ($phones !== []) {
            $lines[] = 'Telefones: '.implode(', ', $phones);
        }

        if ($social !== []) {
            $lines[] = 'Redes: '.implode(', ', $social);
        }

        return implode("\n", $lines);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->required()->description(
                'URL do site do lead (preferencialmente a página inicial).',
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private function pagesToRead(string $url): array
    {
        $content = app(JinaReaderClient::class)->read($url);

        $pages = [$content];

        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $scheme = (string) parse_url($url, PHP_URL_SCHEME);

        if ($host !== '' && ! str_ends_with(trim($path, '/'), 'contato')) {
            try {
                $pages[] = app(JinaReaderClient::class)->read("{$scheme}://{$host}/contato");
            } catch (UrlFetchException) {
                // A contact page is optional; the home page alone is enough.
            }
        }

        return $pages;
    }

    /**
     * @return list<string>
     */
    private function emails(string $content): array
    {
        preg_match_all('/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/', $content, $matches);

        return $this->unique($matches[0], 10);
    }

    /**
     * @return list<string>
     */
    private function phones(string $content): array
    {
        preg_match_all(
            '/(?:\+55[\s.-]?)?\(?\d{2}\)?[\s.-]?(?:9\d{4}|\d{4})[-.\s]?\d{4}\b/',
            $content,
            $matches,
        );

        return $this->unique($matches[0], 10);
    }

    /**
     * @return list<string>
     */
    private function socialLinks(string $content): array
    {
        preg_match_all(
            '/\bhttps?:\/\/(?:www\.)?(?:instagram|facebook|linkedin)\.com\/[^\s\]\)"\'<>]+/',
            $content,
            $matches,
        );

        return $this->unique($matches[0], 10);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function unique(array $values, int $limit): array
    {
        $result = [];

        foreach ($values as $value) {
            $normalized = mb_strtolower(trim($value));

            if ($normalized === '') {
                continue;
            }

            if (! in_array($normalized, $result, true)) {
                $result[] = $normalized;
            }
        }

        return array_slice($result, 0, $limit);
    }
}
