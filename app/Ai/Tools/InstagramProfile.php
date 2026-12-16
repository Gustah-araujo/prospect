<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ConsumesApifyQuota;
use App\Ai\Tools\Concerns\FormatsLookupResults;
use App\Models\LeadEnrichmentRun;
use App\Services\ApifyClient;
use App\Services\ApifyException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Looks up a public Instagram profile through Apify and returns a compact
 * business summary (followers, category, website, recent posts) — a niche
 * signal for the enrichment agent's size and fit judgement.
 */
class InstagramProfile implements Tool
{
    use ConsumesApifyQuota, FormatsLookupResults;

    private const ACTOR = 'apify/instagram-profile-scraper';

    private const MAX_POSTS = 3;

    public function __construct(public LeadEnrichmentRun $run) {}

    public function description(): Stringable|string
    {
        return 'Consulta um perfil público do Instagram (Apify) e devolve nome, bio, seguidores, posts, categoria e últimos posts. Use quando o lead tem perfil no Instagram e esses sinais ajudam a avaliar porte e aderência.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{username: string} $data */
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
        ]);

        $this->claimApifyQuery($this->run);

        try {
            $items = app(ApifyClient::class)->run(
                self::ACTOR,
                ['usernames' => [$this->normalizeUsername($data['username'])]],
                1,
            );
        } catch (ApifyException $exception) {
            throw ValidationException::withMessages(['username' => $exception->getMessage()]);
        }

        return $this->format($items);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'username' => $schema->string()->required()->description(
                'Username, URL ou ID do perfil no Instagram (ex.: clinicasorriso).',
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function format(array $items): string
    {
        $profile = $items[0] ?? null;

        if (! is_array($profile)) {
            return 'Perfil não encontrado no Instagram.';
        }

        $lines = array_merge(
            $this->identity($profile),
            $this->metrics($profile),
            $this->details($profile),
            $this->posts($profile),
        );

        return implode("\n", array_filter($lines));
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function identity(array $profile): array
    {
        $name = $this->text($profile, 'fullName');
        $username = $this->text($profile, 'username');

        return ['Perfil: '.($name !== '' ? $name : 'sem nome').($username !== '' ? " (@{$username})" : '')];
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function metrics(array $profile): array
    {
        return [
            'Seguidores: '.$this->number($profile, 'followersCount')
            .' · Posts: '.$this->number($profile, 'postsCount')
            .' · Seguindo: '.$this->number($profile, 'followsCount'),
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function details(array $profile): array
    {
        $lines = [];

        $bio = $this->text($profile, 'biography');

        if ($bio !== '') {
            $lines[] = 'Bio: '.mb_substr($bio, 0, 300);
        }

        $lines[] = $this->typeLine($profile);

        $website = $this->text($profile, 'externalUrl');

        if ($website !== '') {
            $lines[] = "Site: {$website}";
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function typeLine(array $profile): string
    {
        $type = ($profile['isBusinessAccount'] ?? null) === true ? 'empresa' : 'pessoal';
        $category = $this->text($profile, 'businessCategoryName');
        $verified = ($profile['verified'] ?? null) === true ? 'sim' : 'não';

        return "Tipo: {$type}"
            .($category !== '' ? " · Categoria: {$category}" : '')
            ." · Verificado: {$verified}";
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function posts(array $profile): array
    {
        $posts = $this->latestPosts($profile['latestPosts'] ?? null);

        return $posts === [] ? [] : array_merge(['Últimos posts:'], $posts);
    }

    /**
     * @return list<string>
     */
    private function latestPosts(mixed $posts): array
    {
        if (! is_array($posts) || $posts === []) {
            return [];
        }

        $lines = [];

        foreach (array_slice($posts, 0, self::MAX_POSTS) as $post) {
            if (! is_array($post)) {
                continue;
            }

            $post = $this->withStringKeys($post);
            $likes = $this->number($post, 'likesCount');
            $caption = $this->text($post, 'caption');

            /** @var list<string> $parts */
            $parts = array_filter([
                $this->text($post, 'timestamp') !== '' ? '[ '.$this->text($post, 'timestamp').' ]' : '',
                $likes !== 'não informado' ? "{$likes} curtidas" : '',
                $caption !== '' ? '"'.mb_substr($caption, 0, 160).'"' : '',
                $this->text($post, 'url'),
            ]);

            if ($parts !== []) {
                $lines[] = implode(' · ', $parts);
            }
        }

        return $lines;
    }

    private function normalizeUsername(string $value): string
    {
        $value = trim($value);

        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            $path = (string) parse_url($value, PHP_URL_PATH);
            $value = trim($path, '/');
        }

        return ltrim($value, '@');
    }
}
