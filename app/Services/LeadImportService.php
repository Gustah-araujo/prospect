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

        $updates = [
            'metadata' => array_merge($contact->metadata ?? [], $metadata),
        ];
        $notes = $this->notesFromMetadata($metadata);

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
