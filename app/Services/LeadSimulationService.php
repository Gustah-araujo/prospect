<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\LeadPersonaAgent;
use App\Ai\Agents\LeadSimulationAgent;
use App\Ai\Agents\ScriptedLeadSimulationAgent;
use App\Ai\SalesSkills\SalesSkillLibrary;
use App\Enums\LeadSignal;
use App\Models\AgentConfig;
use App\Models\LeadSimulation;
use App\Models\LeadSimulationSignal;
use App\Models\LeadSimulationSkillLoad;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\PaginatesConversations;
use Laravel\Ai\Storage\StoredMessage;

/**
 * Multi-conversation lead simulator. Each row owns its generated lead persona,
 * SDK conversation pointer, pending window and qualification signals.
 *
 * @phpstan-type PublicPersona array{site: string, digital: string, resumo: string}
 * @phpstan-type PrivatePersona array{dores: list<string>, necessidades: list<string>, etapa: string, tom: string}
 * @phpstan-type Persona array{nome: string, empresa: string, area: string, publico: PublicPersona, privado: PrivatePersona}
 */
class LeadSimulationService
{
    public const STALE_AFTER_MINUTES = ChatPendingService::STALE_AFTER_MINUTES;

    /**
     * Generic placeholder for a future Meta-approved outreach template.
     * Fixed message with replaceable variables only (Meta business-initiated
     * templates do not allow per-recipient free text).
     *
     * Structure follows the vendored sales skills: warm, personal greeting
     * (building-rapport), one line on what the business does ({{2}},
     * copywriting), a soft value hook (written-communication) and a tiny
     * yes/no first ask (micro-commitment-stacking) — never a demo/pitch ask.
     *
     * Variables: {{1}} lead first name, {{2}} short service line, {{3}} owner first name.
     */
    public const OUTREACH_TEMPLATE = 'Olá, {{1}}! Tudo bem? Aqui é {{3}}. {{2}} — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?';

    /** Same first contact for leads whose responsible name the outreach could not reveal. */
    public const OUTREACH_TEMPLATE_NO_NAME = 'Olá! Tudo bem? Aqui é {{3}}. {{2}} — e tenho uma ideia que pode fazer sentido para o seu negócio. Posso compartilhar aqui rapidinho?';

    private const OUTREACH_TRAILING_CONNECTORS = [
        'com', 'e', 'de', 'para', 'que', 'até', 'em', 'do', 'da', 'dos', 'das', 'por', 'um', 'uma',
    ];

    /** Internal turn opener, stored by the SDK but hidden from the visible transcript. */
    public const OUTREACH_SEED = '[CONTROLE INTERNO DA SIMULAÇÃO: envie agora a primeira mensagem usando exatamente o template de outreach.]';

    private const PERSONA_PROMPT = 'Gere agora a persona de um lead já qualificado para este negócio, seguindo exatamente o formato JSON solicitado.';

    /** Deterministic persona for local demos and E2E, without an LLM call. */
    public const FAKE_PERSONA = [
        'nome' => 'Marina Duarte',
        'empresa' => 'Clínica Vida',
        'area' => 'Saúde e bem-estar',
        'publico' => [
            'site' => 'Site institucional simples, sem agendamento online.',
            'digital' => '',
            'resumo' => 'Clínica pequena, atende pacientes particulares na região.',
        ],
        'privado' => [
            'dores' => ['Agenda com horários ociosos', 'Dificuldade para divulgar tratamentos'],
            'necessidades' => ['Atrair novos pacientes', 'Organizar o agendamento de consultas'],
            'etapa' => 'Avaliando opções para melhorar a presença digital.',
            'tom' => 'Direto, prático e desconfiado de promessas genéricas.',
        ],
    ];

    public function createFor(User $user, ?string $niche = null): LeadSimulation
    {
        return LeadSimulation::query()->create([
            'user_id' => $user->id,
            'nicho' => $this->normalizeNiche($niche),
            'persona' => null,
            'conversation_id' => null,
        ]);
    }

    /** Generate and save the lead persona, then make the commercial agent speak first. */
    public function runPersonaTurn(LeadSimulation $simulation, ?string $niche = null): void
    {
        $niche = $this->normalizeNiche($niche ?? $simulation->nicho);
        $persona = config('ai.simulation_fake')
            ? $this->fakePersonaFor($simulation->user, $niche)
            : $this->generatePersona($simulation->user, $niche);

        $simulation->forceFill(['persona' => $persona])->save();

        $this->runAgentTurn($simulation, self::OUTREACH_SEED);
    }

    /**
     * Parse the free-form niches written during onboarding into stable options.
     *
     * The field is prose written by the model during onboarding, so the
     * parse is defensive: commas inside parentheses never split an option,
     * leading labels ("Nichos atendidos:") are stripped and anything that
     * reads like a sentence (boilerplate wording, periods, long fragments)
     * is dropped instead of becoming a bogus option.
     *
     * @return list<string>
     */
    public function nicheOptionsFor(User $user): array
    {
        $niches = AgentConfig::query()->where('user_id', $user->id)->value('niches');

        if (! is_string($niches)) {
            return [];
        }

        // Mask commas inside parentheses so "SSMA (segurança, saúde e meio
        // ambiente)" survives the comma-based split as a single option.
        $masked = preg_replace_callback(
            '/\([^)]*\)/u',
            fn (array $group): string => str_replace(',', self::GROUP_SEPARATOR, $group[0]),
            $niches,
        );

        if ($masked === null) {
            return [];
        }

        $parts = preg_split('/[,;\r\n]+/u', $masked);

        if ($parts === false) {
            return [];
        }

        $options = [];
        $seen = [];

        foreach ($parts as $part) {
            $option = $this->cleanNichePart($part);
            $key = mb_strtolower($option);

            if ($option === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $options[] = $option;

            if (count($options) === 8) {
                break;
            }
        }

        return $options;
    }

    /** Placeholder for commas protected inside parenthesized niche groups. */
    private const GROUP_SEPARATOR = "\x1F";

    /** Turn a raw split fragment into a clean niche option, or '' to reject. */
    private function cleanNichePart(string $part): string
    {
        $option = preg_replace('/\s+/u', ' ', str_replace(self::GROUP_SEPARATOR, ',', $part));
        $option = trim((string) $option, " \t\"'“”‘’");

        // Leading labels: "Nichos atendidos:", "Nicho:", "Lista de nichos:"…
        $option = (string) preg_replace(
            '/^(?:lista de )?nichos?(?:\s+(?:atendidos|servidos|que atendo|de atua[çc][ãa]o))?\s*:\s*/iu',
            '',
            $option,
        );

        // Prose guards: sentences (periods), boilerplate wording the
        // onboarding writes around the list, and runaway fragments.
        if (
            $option === ''
            || str_contains($option, '.')
            || preg_match('/entre outros|n[ãa]o atendidos?|n[ãa]o atende\b|n[ãa]o informou|tipo de projeto|usu[áa]rio/iu', $option) === 1
            || mb_strlen($option) > 60
        ) {
            return '';
        }

        return trim($option);
    }

    /** Continue this simulation only, persisting the SDK pointer on its own row. */
    public function chatTurn(LeadSimulation $simulation, string $message): void
    {
        $this->runAgentTurn($simulation, $message);
    }

    /**
     * Visible transcript, oldest first. The synthetic opener is an
     * implementation detail and is filtered by exact content.
     *
     * @return list<array{id: string, role: string, content: string, created_at: string|null}>
     */
    public function messagesFor(LeadSimulation $simulation): array
    {
        $conversationId = LeadSimulation::query()
            ->whereKey($simulation->id)
            ->value('conversation_id');

        if (! is_string($conversationId)) {
            return [];
        }

        /** @var ConversationStore&PaginatesConversations $store */
        $store = app(ConversationStore::class);

        $stored = array_reverse(
            $store->paginateConversationMessages($conversationId, perPage: 200)->items(),
        );

        $visible = array_filter(
            $stored,
            fn (StoredMessage $message): bool => $message->content !== self::OUTREACH_SEED,
        );

        return array_values(array_map(
            fn (StoredMessage $message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'created_at' => $message->createdAt?->toISOString(),
            ],
            $visible,
        ));
    }

    public function recordSignal(LeadSimulation $simulation, string $signal, ?string $excerpt = null): void
    {
        LeadSimulationSignal::query()->create([
            'user_id' => $simulation->user_id,
            'simulation_id' => $simulation->id,
            'signal' => LeadSignal::from($signal)->value,
            'excerpt' => $excerpt,
        ]);
    }

    /**
     * @return list<array{id: string, signal: string, excerpt: string|null, created_at: string|null}>
     */
    public function signalsFor(LeadSimulation $simulation): array
    {
        $signals = LeadSimulationSignal::query()
            ->where('simulation_id', $simulation->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return array_values(array_map(
            fn (LeadSimulationSignal $signal): array => [
                'id' => $signal->id,
                'signal' => $signal->signal->value,
                'excerpt' => $signal->excerpt,
                'created_at' => $signal->created_at?->toISOString(),
            ],
            $signals->all(),
        ));
    }

    /**
     * Record a real LoadSalesSkill tool call for this conversation. In
     * AI_SIMULATION_FAKE mode the fake agent does not invoke tools, so no
     * skill-load rows are recorded.
     */
    public function recordSkillLoad(LeadSimulation $simulation, string $slug): void
    {
        if (! array_key_exists($slug, app(SalesSkillLibrary::class)->catalog())) {
            throw new InvalidArgumentException("Unknown sales skill [{$slug}].");
        }

        LeadSimulationSkillLoad::query()->create([
            'simulation_id' => $simulation->id,
            'slug' => $slug,
        ]);
    }

    /**
     * @return list<array{id: string, slug: string, loaded_at: string|null}>
     */
    public function skillsFor(LeadSimulation $simulation): array
    {
        $loads = LeadSimulationSkillLoad::query()
            ->where('simulation_id', $simulation->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return array_values(array_map(
            fn (LeadSimulationSkillLoad $load): array => [
                'id' => $load->id,
                'slug' => $load->slug,
                'loaded_at' => $load->created_at?->toISOString(),
            ],
            $loads->all(),
        ));
    }

    /**
     * Delete the row and its signals. The SDK transcript is intentionally left
     * orphaned: this is a testing surface and the SDK owns no cascade for it.
     */
    public function deleteFor(LeadSimulation $simulation): void
    {
        DB::transaction(function () use ($simulation): void {
            $simulation->signals()->delete();
            $simulation->delete();
        });
    }

    /**
     * Sidebar summaries, newest first.
     *
     * @return list<array{id: string, title: string|null, created_at: string|null}>
     */
    public function listFor(User $user): array
    {
        $simulations = LeadSimulation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return array_values(array_map(
            fn (LeadSimulation $simulation): array => [
                'id' => $simulation->id,
                'title' => $simulation->persona['nome'] ?? null,
                'created_at' => $simulation->created_at?->toISOString(),
            ],
            $simulations->all(),
        ));
    }

    /** Open this conversation's window or refuse a second in-flight turn. */
    public function beginPending(LeadSimulation $simulation): void
    {
        DB::transaction(function () use ($simulation): void {
            $current = LeadSimulation::query()
                ->whereKey($simulation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->pending_since !== null) {
                throw ValidationException::withMessages([
                    'message' => 'Aguarde o agente responder.',
                ]);
            }

            $current->forceFill(['pending_since' => now()])->save();
            $simulation->forceFill(['pending_since' => $current->pending_since]);
        });
    }

    public function clearPending(LeadSimulation $simulation): void
    {
        LeadSimulation::query()->whereKey($simulation->id)->update(['pending_since' => null]);
        $simulation->forceFill(['pending_since' => null]);
    }

    /** Render state with the same five-minute stale-window self-heal as chat. */
    public function pendingFor(LeadSimulation $simulation): bool
    {
        $current = LeadSimulation::query()->whereKey($simulation->id)->firstOrFail();
        $since = $current->pending_since;

        if ($since === null) {
            return false;
        }

        if ($since->lt(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            $this->clearPending($current);
            $simulation->forceFill(['pending_since' => null]);

            return false;
        }

        return true;
    }

    /**
     * Substitute only the three declared Meta-style template variables.
     *
     * @param  array{1?: string, 2?: string, 3?: string}  $vars
     */
    public function fillOutreachTemplate(array $vars, string $template = self::OUTREACH_TEMPLATE): string
    {
        return strtr($template, [
            '{{1}}' => $vars[1] ?? '',
            '{{2}}' => $vars[2] ?? '',
            '{{3}}' => $vars[3] ?? '',
        ]);
    }

    /**
     * {{2}} is derived from the first sentence of service_description,
     * stripped of terminal punctuation and cleanly limited to 160 characters.
     * This is deterministic until the business has a separate name field.
     * Legacy persona shapes remain accepted because only the name is read here.
     *
     * @param  array<string, mixed>|null  $persona
     */
    public function outreachMessage(User $user, ?array $persona): string
    {
        $name = $this->stringValue($persona['nome'] ?? null, '');

        if ($name === '') {
            return $this->fillOutreachTemplate([
                2 => $this->serviceName($user),
                3 => $this->firstName($user->name, 'Usuário'),
            ], self::OUTREACH_TEMPLATE_NO_NAME);
        }

        return $this->fillOutreachTemplate([
            1 => $this->firstName($name, 'Lead'),
            2 => $this->serviceName($user),
            3 => $this->firstName($user->name, 'Usuário'),
        ]);
    }

    /**
     * @return Persona
     */
    private function generatePersona(User $user, ?string $niche): array
    {
        $response = (new LeadPersonaAgent($user, $niche))
            ->prompt(self::PERSONA_PROMPT, provider: 'opencode');

        return $this->parsePersona((string) $response);
    }

    /**
     * @return Persona
     */
    private function fakePersonaFor(User $user, ?string $niche): array
    {
        if ($niche === null) {
            return self::FAKE_PERSONA;
        }

        $attended = false;

        foreach ($this->nicheOptionsFor($user) as $option) {
            if (mb_strtolower($option) === mb_strtolower($niche)) {
                $attended = true;
                break;
            }
        }

        $stage = $attended
            ? "Avaliando opções de divulgação para {$niche}."
            : 'Avaliando opções; esta persona não se enquadra nos nichos atendidos pelo agente.';

        return [
            'nome' => 'Marina Duarte',
            'empresa' => "{$niche} Horizonte",
            'area' => $niche,
            'publico' => [
                'site' => "Site institucional de {$niche}, sem sistema no ar.",
                'digital' => '',
                'resumo' => "Empresa de {$niche} com equipe pequena, atende clientes na região.",
            ],
            'privado' => [
                'dores' => ["Dificuldade para atrair clientes de {$niche}"],
                'necessidades' => ["Atrair clientes para {$niche}", 'Divulgar os serviços da empresa'],
                'etapa' => $stage,
                'tom' => 'Direto, prático e desconfiado de promessas genéricas.',
            ],
        ];
    }

    private function normalizeNiche(?string $niche): ?string
    {
        $niche = trim($niche ?? '');

        return $niche === '' ? null : $niche;
    }

    private function runAgentTurn(LeadSimulation $simulation, string $message): void
    {
        $user = $simulation->user;
        $persona = $simulation->persona;

        if (config('ai.simulation_fake')) {
            LeadSimulationAgent::fake(
                fn (): string => $message === self::OUTREACH_SEED
                    ? $this->outreachMessage($user, $persona)
                    : (new ScriptedLeadSimulationAgent)->reply($user, $message),
            );
        }

        $response = (new LeadSimulationAgent($user, $persona, $simulation))
            ->continueOrStart($simulation->conversation_id, as: $user)
            ->prompt($message, provider: 'opencode');

        if ($response->conversationId !== null && $response->conversationId !== $simulation->conversation_id) {
            $simulation->forceFill(['conversation_id' => $response->conversationId])->save();
        }
    }

    /**
     * @return Persona
     */
    private function parsePersona(string $raw): array
    {
        $decoded = $this->decodePersona($raw);

        if ($decoded === null) {
            return [
                'nome' => 'Lead qualificado',
                'empresa' => 'Empresa não informada',
                'area' => 'Área não informada',
                'publico' => ['site' => '', 'digital' => '', 'resumo' => ''],
                'privado' => ['dores' => [], 'necessidades' => [], 'etapa' => '', 'tom' => ''],
            ];
        }

        $public = $this->objectValue($decoded['publico'] ?? null);
        $private = $this->objectValue($decoded['privado'] ?? null);

        return [
            'nome' => $this->optionalStringValue($decoded['nome'] ?? null),
            'empresa' => $this->stringValue($decoded['empresa'] ?? null, 'Empresa não informada'),
            'area' => $this->stringValue($decoded['area'] ?? null, 'Área não informada'),
            'publico' => [
                'site' => $this->stringValue($public['site'] ?? null, ''),
                'digital' => $this->stringValue($public['digital'] ?? null, ''),
                'resumo' => $this->stringValue($public['resumo'] ?? null, ''),
            ],
            'privado' => [
                'dores' => $this->stringListValue($private['dores'] ?? null),
                'necessidades' => $this->stringListValue($private['necessidades'] ?? null),
                'etapa' => $this->stringValue($private['etapa'] ?? null, ''),
                'tom' => $this->stringValue($private['tom'] ?? null, ''),
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    private function decodePersona(string $raw): ?array
    {
        $candidates = [trim($raw)];

        if (preg_match('/\{.*\}/s', $raw, $matches) === 1) {
            array_unshift($candidates, $matches[0]);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode($candidate);

            if ($decoded instanceof \stdClass) {
                return get_object_vars($decoded);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function objectValue(mixed $value): array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }

        return is_array($value) ? $value : [];
    }

    private function optionalStringValue(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return trim($value);
    }

    private function stringValue(mixed $value, string $fallback): string
    {
        if (! is_string($value) || trim($value) === '') {
            return $fallback;
        }

        return trim($value);
    }

    /** @return list<string> */
    private function stringListValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $strings[] = trim($item);
            }
        }

        return $strings;
    }

    private function firstName(string $name, string $fallback): string
    {
        $parts = preg_split('/\s+/u', trim($name));
        $first = is_array($parts) ? ($parts[0] ?? '') : '';

        return $first === '' ? $fallback : $first;
    }

    private function serviceName(User $user): string
    {
        $description = AgentConfig::query()
            ->where('user_id', $user->id)
            ->value('service_description');

        if (! is_string($description) || trim($description) === '') {
            return 'Serviço do negócio';
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', trim($description));
        $first = is_array($sentences) ? ($sentences[0] ?? $description) : $description;

        return $this->shortenServiceName($first);
    }

    private function shortenServiceName(string $first): string
    {
        $first = rtrim(trim($first), ".!? \t\n\r\0\x0B");

        if ($first === '') {
            return 'Serviço do negócio';
        }

        if (mb_strlen($first) <= 160) {
            return $first;
        }

        $truncated = mb_substr($first, 0, 160);
        $boundary = mb_strrpos($truncated, ' ');
        $truncated = $boundary === false ? '' : mb_substr($truncated, 0, $boundary);
        $words = preg_split('/\s+/u', trim($truncated));

        if (! is_array($words)) {
            return 'Serviço do negócio';
        }

        while ($words !== []) {
            $last = $words[array_key_last($words)] ?? '';
            $normalized = mb_strtolower(rtrim($last, ".,;:!? \t\n\r\0\x0B"));

            if (! in_array($normalized, self::OUTREACH_TRAILING_CONNECTORS, true)) {
                break;
            }

            array_pop($words);
        }

        $service = rtrim(trim(implode(' ', $words)), ".,;:!? \t\n\r\0\x0B");

        return $service === '' ? 'Serviço do negócio' : $service;
    }
}
