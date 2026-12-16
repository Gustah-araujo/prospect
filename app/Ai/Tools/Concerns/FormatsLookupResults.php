<?php

declare(strict_types=1);

namespace App\Ai\Tools\Concerns;

/**
 * Small, shared readers for the loosely typed payloads returned by Apify
 * Actors, so the tool summaries stay predictable and never leak nulls.
 */
trait FormatsLookupResults
{
    /**
     * @param  array<string, mixed>  $item
     */
    private function text(array $item, string $key, string $fallback = ''): string
    {
        $value = $item[$key] ?? null;

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        return $fallback;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function number(array $item, string $key): string
    {
        $value = $item[$key] ?? null;

        return is_numeric($value) ? number_format((float) $value, 0, ',', '.') : 'não informado';
    }

    /**
     * @param  array<mixed, mixed>  $item
     * @return array<string, mixed>
     */
    private function withStringKeys(array $item): array
    {
        $result = [];

        foreach ($item as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
