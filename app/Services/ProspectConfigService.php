<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProspectConfig;
use App\Models\User;

/**
 * Reads and writes the per-user prospecting configuration used by the Agents
 * screen. The config is the source of truth for the city/niches/scraper
 * params; dispatching a run without an explicit payload reuses it.
 */
class ProspectConfigService
{
    /**
     * Scraper defaults applied when a saved config omits them (mirrors the
     * `leads:prospect` command defaults).
     *
     * @var array{depth: int, email: bool, fast_mode: bool, extra_reviews: bool, max_time: int, lang: string}
     */
    public const DEFAULT_PARAMS = [
        'depth' => 5,
        'email' => true,
        'fast_mode' => false,
        'extra_reviews' => false,
        'max_time' => 600,
        'lang' => 'pt',
    ];

    /**
     * The user's config, or an empty unpersisted model while it has never
     * been saved (the Resource renders the defaults/blank form).
     */
    public function for(User $user): ProspectConfig
    {
        return $user->prospectConfig ?? new ProspectConfig;
    }

    /**
     * Create or update the user's config.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): ProspectConfig
    {
        return ProspectConfig::query()->updateOrCreate(
            ['user_id' => $user->id],
            $data,
        );
    }

    /**
     * The saved params merged over the defaults, so the UI always has a
     * complete payload even for partially filled rows.
     *
     * @return array{depth: int, email: bool, fast_mode: bool, extra_reviews: bool, max_time: int, lang: string}
     */
    public function params(ProspectConfig $config): array
    {
        $raw = is_array($config->params) ? $config->params : [];

        return [
            'depth' => $this->intParam($raw, 'depth', self::DEFAULT_PARAMS['depth']),
            'email' => $this->boolParam($raw, 'email', self::DEFAULT_PARAMS['email']),
            'fast_mode' => $this->boolParam($raw, 'fast_mode', self::DEFAULT_PARAMS['fast_mode']),
            'extra_reviews' => $this->boolParam($raw, 'extra_reviews', self::DEFAULT_PARAMS['extra_reviews']),
            'max_time' => $this->intParam($raw, 'max_time', self::DEFAULT_PARAMS['max_time']),
            'lang' => $this->stringParam($raw, 'lang', self::DEFAULT_PARAMS['lang']),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function intParam(array $raw, string $key, int $default): int
    {
        return isset($raw[$key]) && is_numeric($raw[$key])
            ? (int) $raw[$key]
            : $default;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function boolParam(array $raw, string $key, bool $default): bool
    {
        return is_bool($raw[$key] ?? null) ? $raw[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function stringParam(array $raw, string $key, string $default): string
    {
        return is_string($raw[$key] ?? null) ? $raw[$key] : $default;
    }
}
