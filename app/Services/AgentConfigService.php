<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agent identity configuration (CONF-03): the data the AI agent needs
 * before it can act on behalf of the user.
 *
 * Completeness is monotonic — once `config_completed_at` is set it is
 * never cleared again; the gate only opens.
 *
 * CONF-04: the conversational adjustment flow writes through the
 * granular update and delete methods — one field per request, never
 * the whole identity at once.
 */
class AgentConfigService
{
    /**
     * Identity fields the onboarding flow may fill.
     *
     * @var list<string>
     */
    private const IDENTITY_FIELDS = ['service_description', 'niches', 'tone_summary', 'style_examples'];

    /**
     * Fields the user must provide before the agent can act.
     *
     * @var list<string>
     */
    private const MANDATORY_FIELDS = ['service_description', 'niches', 'tone_summary'];

    /**
     * A config is complete when the row exists and the completion
     * timestamp has been set (CONF-03 gate predicate).
     */
    public static function isComplete(User $user): bool
    {
        $config = self::config($user);

        return $config !== null && $config->config_completed_at !== null;
    }

    /**
     * Merge onboarding-extracted identity fields into the user's config
     * (upsert keyed by user_id) and stamp the completion timestamp once
     * every mandatory field is non-empty. Never clears an existing
     * completion timestamp.
     *
     * @param  array<string, mixed>  $fields  Only the IDENTITY_FIELDS keys are applied.
     */
    public static function applyOnboardingData(User $user, array $fields): AgentConfig
    {
        $identity = array_intersect_key($fields, array_flip(self::IDENTITY_FIELDS));

        $config = AgentConfig::query()->updateOrCreate(
            ['user_id' => $user->id],
            $identity,
        );

        if ($config->config_completed_at === null && self::hasMandatoryIdentity($config)) {
            $config->forceFill(['config_completed_at' => now()])->save();
        }

        return $config;
    }

    /**
     * Full manual edit of the identity fields (validated data always
     * carries the three mandatory fields): upserts the row and completes
     * the config on first save — monotonic afterwards.
     *
     * @param  array<string, mixed>  $validated  Only the MANDATORY_FIELDS keys are applied.
     */
    public static function updateManually(User $user, array $validated): AgentConfig
    {
        $identity = array_intersect_key($validated, array_flip(self::MANDATORY_FIELDS));

        $config = AgentConfig::query()->updateOrCreate(
            ['user_id' => $user->id],
            $identity,
        );

        if ($config->config_completed_at === null) {
            $config->forceFill(['config_completed_at' => now()])->save();
        }

        return $config;
    }

    /**
     * Granular conversational adjustment (CONF-04): each method updates
     * EXACTLY one identity field inside its own transaction — an
     * adjustment never rewrites fields the user did not ask to change,
     * and never touches the (monotonic) completion timestamp.
     */
    public static function updateServiceDescription(User $user, string $serviceDescription): AgentConfig
    {
        return self::updateIdentityField($user, 'service_description', $serviceDescription);
    }

    /**
     * {@see updateServiceDescription()} — the niche limits field.
     */
    public static function updateNiches(User $user, string $niches): AgentConfig
    {
        return self::updateIdentityField($user, 'niches', $niches);
    }

    /**
     * {@see updateServiceDescription()} — the tone summary field.
     */
    public static function updateToneSummary(User $user, string $toneSummary): AgentConfig
    {
        return self::updateIdentityField($user, 'tone_summary', $toneSummary);
    }

    /**
     * One identity field, one transaction — nothing else moves.
     */
    private static function updateIdentityField(User $user, string $field, string $value): AgentConfig
    {
        return DB::transaction(function () use ($user, $field, $value): AgentConfig {
            return AgentConfig::query()->updateOrCreate(
                ['user_id' => $user->id],
                [$field => $value],
            );
        });
    }

    /**
     * Delete one style example by its id. Legacy rows recorded before the
     * per-example id existed are normalized (assigned their uuid) in the
     * same transaction — the rewrite that persists the removal also
     * backfills the ids of the rows that stay. An unknown id is refused
     * with a ValidationException: the SDK tool convention surfaces it to
     * the model as the tool result, so it re-asks instead of failing the
     * run.
     */
    public static function deleteStyleExample(User $user, string $exampleId): void
    {
        DB::transaction(function () use ($user, $exampleId): void {
            // The local type is wider than the model's: legacy rows
            // recorded before the per-example id may still lack theirs.
            /** @var list<array{id?: string, scenario: string, response: string}> $examples */
            $examples = self::config($user)->style_examples ?? [];

            $normalized = [];

            foreach ($examples as $example) {
                $normalized[] = [
                    'id' => $example['id'] ?? (string) Str::uuid(),
                    'scenario' => $example['scenario'],
                    'response' => $example['response'],
                ];
            }

            $remaining = array_values(array_filter(
                $normalized,
                fn (array $example): bool => $example['id'] !== $exampleId,
            ));

            if (count($remaining) === count($normalized)) {
                throw ValidationException::withMessages([
                    'example_id' => 'Não encontrei um exemplo de estilo com esse id. Confira com o usuário qual exemplo ele quer remover e tente de novo com o id de um exemplo existente.',
                ]);
            }

            AgentConfig::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['style_examples' => $remaining],
            );
        });
    }

    /**
     * Append a style example (scenario + expected response) the agent
     * should mimic. Each example carries its own stable uuid id from
     * the moment it is recorded. Legacy rows written before the id
     * existed are normalized on the NEXT write — this method is the
     * only place that backfills them; reads never mutate storage.
     * Creates the config row when the user has none yet.
     */
    public static function recordStyleExample(User $user, string $scenario, string $response): void
    {
        // `??` uses isset() semantics, so the null-safe object access is
        // covered by the coalesce itself (no warning on a missing row).
        // The local type is wider than the model's: legacy rows
        // recorded before the per-example id may still lack theirs.
        /** @var list<array{id?: string, scenario: string, response: string}> $examples */
        $examples = self::config($user)->style_examples ?? [];

        // Rows recorded before the per-example id existed: assign the
        // missing id here, keeping scenario/response untouched.
        foreach (array_keys($examples) as $index) {
            $examples[$index]['id'] ??= (string) Str::uuid();
        }

        $examples[] = [
            'id' => (string) Str::uuid(),
            'scenario' => $scenario,
            'response' => $response,
        ];

        AgentConfig::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['style_examples' => $examples],
        );
    }

    /**
     * All three mandatory identity fields are filled with non-blank text.
     */
    private static function hasMandatoryIdentity(AgentConfig $config): bool
    {
        foreach (self::MANDATORY_FIELDS as $field) {
            $value = $config->getAttribute($field);

            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }

    private static function config(User $user): ?AgentConfig
    {
        return AgentConfig::query()->where('user_id', $user->id)->first();
    }
}
