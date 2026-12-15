<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports scraped Google Maps leads (the scraper's CSV) into the account:
 * one Contact per business plus its pre-qualification lead
 * (nao_enriquecido) through ContactService. Deduplicates on place_id with
 * email/phone fallbacks, so re-importing the same CSV never duplicates.
 */
class LeadImportService
{
    public const SOURCE = 'google_maps';

    /** Metadata columns worth keeping beyond the contact's own fields. */
    private const METADATA_FIELDS = [
        'website', 'category', 'address', 'complete_address', 'review_rating', 'review_count',
        'price_range', 'descriptions', 'link', 'place_id',
        // Google Business Profile review data (extra_reviews / detailed mode).
        'reviews_per_rating', 'reviews_link', 'user_reviews', 'user_reviews_extended',
        'review_collection',
    ];

    /**
     * @return array{created: int, skipped: int, total: int}
     */
    public function importCsv(User $user, string $csv): array
    {
        return DB::transaction(function () use ($user, $csv): array {
            $rows = $this->parseRows($csv);
            $created = 0;
            $skipped = 0;
            $seen = [];

            foreach ($rows as $row) {
                if ($this->importRow($user, $row, $seen)) {
                    $created++;
                } else {
                    $skipped++;
                }
            }

            return ['created' => $created, 'skipped' => $skipped, 'total' => count($rows)];
        });
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen
     */
    private function importRow(User $user, array $row, array &$seen): bool
    {
        $name = $row['title'] ?? '';

        if ($name === '') {
            return false;
        }

        $externalId = $this->externalId($row);
        $key = $user->id.'|'.self::SOURCE.'|'.$externalId;

        if (isset($seen[$key])) {
            return false;
        }

        $seen[$key] = true;
        $email = $this->firstEmail($row['emails'] ?? '');
        $phone = $row['phone'] ?? '';
        $metadata = $this->metadata($row);
        $existing = $this->existingScrapedContact($user, $externalId);

        if ($existing instanceof Contact) {
            $this->refreshExisting($existing, $email, $phone, $metadata);

            return false;
        }

        if ($this->matchesExistingContact($user, $email, $phone)) {
            return false;
        }

        ContactService::create($user, [
            'name' => $name,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'notes' => $this->notesFromMetadata($metadata),
            'source' => self::SOURCE,
            'external_id' => $externalId,
            'metadata' => $metadata,
            'send_to_agents' => true,
        ]);

        return true;
    }

    /**
     * Refresh an already-imported scraped contact with the latest CSV data
     * (notes/metadata, filling missing email/phone) without duplicating it.
     *
     * @param  array<string, string>  $metadata
     */
    private function refreshExisting(Contact $contact, string $email, string $phone, array $metadata): void
    {
        if ($contact->trashed()) {
            return;
        }

        // CSV metadata values are always strings; normalize the merged copy so
        // the notes builder keeps its array<string, string> contract.
        $merged = array_map(
            static fn (mixed $value): string => is_string($value) ? $value : '',
            array_merge($contact->metadata ?? [], $metadata),
        );

        $updates = [
            'metadata' => $merged,
        ];

        // Notes are rebuilt from the MERGED metadata, so a re-import that no
        // longer carries reviews does not drop them from the visible notes.
        $notes = $this->notesFromMetadata($merged);

        if ($notes !== null) {
            $updates['notes'] = $notes;
        }

        if (blank($contact->email) && $email !== '') {
            $updates['email'] = $email;
        }

        if (blank($contact->phone) && $phone !== '') {
            $updates['phone'] = $phone;
        }

        $contact->forceFill($updates)->save();
    }

    /**
     * Human-readable contact notes built from the extra CSV fields (the
     * machine-readable copy stays in the contact's metadata JSON).
     *
     * @param  array<string, string>  $metadata
     */
    private function notesFromMetadata(array $metadata): ?string
    {
        $address = ($metadata['address'] ?? '') !== '' ? $metadata['address'] : ($metadata['complete_address'] ?? '');
        $entries = [
            ['Categoria', $metadata['category'] ?? ''],
            ['Site', $metadata['website'] ?? ''],
            ['Endereço', $address],
            ['Avaliação', $this->ratingSummary($metadata)],
            ['Reviews por estrela', $metadata['reviews_per_rating'] ?? ''],
            ['Reviews', $this->reviewsSummary($metadata)],
            ['Coleta de reviews', $this->reviewCollectionSummary($metadata['review_collection'] ?? '')],
            ['Link reviews', $metadata['reviews_link'] ?? ''],
            ['Faixa de preço', $metadata['price_range'] ?? ''],
            ['Descrição', $metadata['descriptions'] ?? ''],
            ['Google Maps', $metadata['link'] ?? ''],
            ['Place ID', $metadata['place_id'] ?? ''],
        ];
        $lines = [];

        foreach ($entries as $entry) {
            if ($entry[1] !== '') {
                $lines[] = "{$entry[0]}: {$entry[1]}";
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * @param  array<string, string>  $metadata
     */
    private function ratingSummary(array $metadata): string
    {
        $parts = [];

        if (($metadata['review_rating'] ?? '') !== '') {
            $parts[] = $metadata['review_rating'].' estrelas';
        }

        if (($metadata['review_count'] ?? '') !== '') {
            $parts[] = $metadata['review_count'].' avaliações';
        }

        return implode(' · ', $parts);
    }

    /**
     * Compact, human-readable digest of the Google reviews kept in metadata:
     * up to five entries (rating, author and text), truncated so the notes
     * stay readable while the full payload lives in `metadata`.
     *
     * @param  array<string, string>  $metadata
     */
    private function reviewsSummary(array $metadata): string
    {
        $reviews = array_merge(
            $this->normalizeReviews($metadata['user_reviews'] ?? ''),
            $this->normalizeReviews($metadata['user_reviews_extended'] ?? ''),
        );

        $parts = [];

        foreach (array_slice($reviews, 0, 5) as $review) {
            $label = trim(implode(' ', array_filter([
                $review['rating'] !== '' ? $review['rating'].'★' : '',
                $review['author'] !== '' ? "({$review['author']})" : '',
                $review['text'],
            ])));

            if ($label !== '') {
                $parts[] = $label;
            }
        }

        return $parts === [] ? '' : Str::limit(implode('; ', $parts), 600);
    }

    /**
     * Normalize the scraper's review column (JSON when available, raw text
     * otherwise) into a list of string-keyed reviews.
     *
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

    /**
     * One-line summary of the scraper's review_collection object (status and
     * collected/expected counts), so a limited Google sample is visible.
     */
    private function reviewCollectionSummary(mixed $raw): string
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded)
                ? $this->formatReviewCollection($decoded)
                : trim($raw);
        }

        return is_array($raw) ? $this->formatReviewCollection($raw) : '';
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    private function formatReviewCollection(array $data): string
    {
        return implode(' · ', array_filter([
            $this->reviewCollectionStatus($data),
            $this->reviewCollectionCounts($data),
            is_string($data['reason'] ?? null) ? $data['reason'] : '',
        ]));
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    private function reviewCollectionStatus(array $data): string
    {
        $status = $data['status'] ?? null;

        return is_string($status) && $status !== '' ? "status {$status}" : '';
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    private function reviewCollectionCounts(array $data): string
    {
        $counts = [];

        foreach (['collected' => 'coletadas', 'expected' => 'de'] as $key => $label) {
            $value = $data[$key] ?? null;

            if (is_numeric($value)) {
                $counts[] = "{$label} {$value}";
            }
        }

        return implode(' ', $counts);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function externalId(array $row): string
    {
        $placeId = $row['place_id'] ?? '';

        if ($placeId !== '') {
            return Str::limit($placeId, 191, '');
        }

        $link = $row['link'] ?? '';

        if ($link !== '') {
            return 'link:'.sha1($link);
        }

        return 'row:'.sha1(mb_strtolower(($row['title'] ?? '').'|'.($row['address'] ?? '')));
    }

    private function existingScrapedContact(User $user, string $externalId): ?Contact
    {
        $contact = $user->contacts()->withTrashed()
            ->where('source', self::SOURCE)
            ->where('external_id', $externalId)
            ->first();

        return $contact instanceof Contact ? $contact : null;
    }

    private function matchesExistingContact(User $user, string $email, string $phone): bool
    {
        if ($email !== '' && $user->contacts()->withTrashed()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->exists()) {
            return true;
        }

        return $phone !== '' && $user->contacts()->withTrashed()->where('phone', $phone)->exists();
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, string>
     */
    private function metadata(array $row): array
    {
        $metadata = [];

        foreach (self::METADATA_FIELDS as $field) {
            $value = $row[$field] ?? '';

            if ($value !== '') {
                $metadata[$field] = $value;
            }
        }

        return $metadata;
    }

    private function firstEmail(string $raw): string
    {
        $parts = preg_split('/[,;\s]+/', $raw);

        if ($parts === false) {
            return '';
        }

        foreach ($parts as $part) {
            $candidate = trim($part);

            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseRows(string $csv): array
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        fwrite($stream, $clean);
        rewind($stream);

        $header = fgetcsv($stream);

        if (! is_array($header)) {
            fclose($stream);

            return [];
        }

        $columns = array_map(
            static fn (mixed $column): string => trim(strtolower(is_string($column) ? $column : '')),
            $header,
        );
        $rows = [];

        while (($values = fgetcsv($stream)) !== false) {
            if ($values[0] === null) {
                continue;
            }

            $row = [];

            foreach ($columns as $index => $column) {
                $row[$column] = trim($values[$index] ?? '');
            }

            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }
}
