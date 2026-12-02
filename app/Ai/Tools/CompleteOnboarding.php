<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * ONB-02: closes the onboarding with the observed tone summary. Refuses
 * (via the SDK tool error convention) when the identity saved so far is
 * still incomplete OR fewer than three style examples were recorded,
 * so the model goes back to the interview/simulation instead of
 * stamping a config it cannot act on.
 *
 * Scope rule: the three-example requirement lives ONLY in this gate.
 * {@see AgentConfigService::isComplete()} — the CONF-03 read-only lock
 * predicate — keeps requiring just the three identity fields and
 * ignores style_examples. A config completed here stays complete even
 * if a later conversational step deletes an example: deleting one must
 * never re-lock the whole app in read-only (the completion timestamp is
 * monotonic by design).
 */
class CompleteOnboarding implements Tool
{
    /**
     * Style rehearsals the interview must record before completion.
     * Public on purpose: a floor for the LLM agent's flow — the
     * scripted fake walks the four post-template archetypes (above
     * this floor) — and a future delete-example step must reason
     * about the same threshold.
     */
    public const MIN_STYLE_EXAMPLES = 3;

    public function __construct(public User $user) {}

    public function description(): Stringable|string
    {
        return 'Conclui o onboarding salvando o resumo do tom de conversa observado nas respostas do usuário. Só chame depois de salvar o perfil de serviço e registrar pelo menos três exemplos de estilo — um para cada cenário simulado.';
    }

    public function handle(Request $request): Stringable|string
    {
        $data = $request->validate([
            'tone_summary' => ['required', 'string'],
        ]);

        $config = AgentConfig::query()->where('user_id', $this->user->id)->first();

        $missing = [];

        if (blank($config?->service_description)) {
            $missing['service_description'] = 'A descrição do serviço do usuário ainda não foi salva. Conduza a entrevista e chame a tool SaveServiceProfile antes de concluir o onboarding.';
        }

        if (blank($config?->niches)) {
            $missing['niches'] = 'Os nichos de atuação do usuário ainda não foram salvos. Descubra quais nichos ele atende e não atende e chame a tool SaveServiceProfile antes de concluir o onboarding.';
        }

        $recorded = count($config->style_examples ?? []);

        if ($recorded < self::MIN_STYLE_EXAMPLES) {
            $missing['style_examples'] = "O onboarding exige pelo menos três exemplos de estilo — gravados até agora: {$recorded}. Conduza a simulação com mais um cenário e registre a resposta do usuário com a tool RecordStyleExample antes de concluir o onboarding.";
        }

        // The gateway catches ValidationException and returns its messages
        // to the model as the tool result (InvokesTools), so the agent can
        // course-correct and re-ask instead of failing the run.
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        // The service stamps config_completed_at itself: with service
        // description, niches and this tone summary all present, the
        // config is complete and the gate opens (monotonic).
        AgentConfigService::applyOnboardingData($this->user, [
            'tone_summary' => $data['tone_summary'],
        ]);

        return 'Tom de conversa salvo e configuração concluída. Onboarding finalizado com sucesso!';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tone_summary' => $schema->string()->required()->description(
                'Resumo em português do tom de conversa observado nas respostas do usuário: formalidade, objetividade, proximidade, uso de emojis etc.',
            ),
        ];
    }
}
