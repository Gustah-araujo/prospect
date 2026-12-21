<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StartProspectRunRequest;
use App\Http\Requests\UpdateProspectConfigRequest;
use App\Http\Resources\LeadEnrichmentRunResource;
use App\Http\Resources\ProspectConfigResource;
use App\Http\Resources\ProspectRunResource;
use App\Models\LeadEnrichmentRun;
use App\Models\ProspectRun;
use App\Models\User;
use App\Services\LeadEnrichmentService;
use App\Services\ProspectConfigService;
use App\Services\ProspectRunService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agents screen (one page, two agents): the prospecting agent (reusable
 * config + run history + dispatch) and the lead-enrichment agent (run
 * history + dispatch).
 *
 * Reads are open (like the leads board); the writes are business mutations
 * gated by `agent.config`, exactly like the other dispatch/transition
 * routes. Ownership is implicit — the lists are scoped to the authenticated
 * user's own runs.
 */
class AgentController extends Controller
{
    public function __construct(
        private readonly ProspectConfigService $configService,
        private readonly ProspectRunService $prospectService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->owner($request);

        return Inertia::render('Agents/Index', [
            'config' => ProspectConfigResource::make($this->configService->for($user)),
            'prospectRuns' => ProspectRunResource::collection(
                ProspectRun::query()
                    ->where('user_id', $user->id)
                    ->orderByRaw("case when status in ('running', 'awaiting_scrape') then 0 else 1 end")
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get(),
            ),
            'enrichmentRuns' => LeadEnrichmentRunResource::collection(
                LeadEnrichmentRun::query()
                    ->where('user_id', $user->id)
                    ->with([
                        'opportunity' => $this->withoutSoftDeletes(...),
                        'contact' => $this->withoutSoftDeletes(...),
                    ])
                    ->orderByRaw("case when status = 'running' then 0 else 1 end")
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get(),
            ),
        ]);
    }

    public function updateProspectConfig(UpdateProspectConfigRequest $request): RedirectResponse
    {
        $this->configService->update($this->owner($request), $request->validated());

        Toast::success('Configuração de prospecção salva!');

        return redirect()->route('agent.index');
    }

    public function startProspect(StartProspectRunRequest $request): RedirectResponse
    {
        $user = $this->owner($request);
        $config = $this->configService->for($user);

        /** @var array{city?: string|null, keywords?: list<string>|null} $payload */
        $payload = $request->validated();

        $city = trim((string) ($payload['city'] ?? $config->city ?? ''));
        $keywords = $this->keywords($payload['keywords'] ?? $config->keywords ?? []);

        if ($city === '' || $keywords === []) {
            Toast::error('Informe a cidade e pelo menos um nicho na configuração da prospecção.');

            return redirect()->route('agent.index');
        }

        $this->prospectService->start(
            $user,
            $city,
            $keywords,
            $this->configService->params($config),
        );

        Toast::success('Prospecção iniciada!');

        return redirect()->route('agent.index');
    }

    public function startEnrichment(Request $request): RedirectResponse
    {
        $service = app(LeadEnrichmentService::class);

        // One lead per click: the run is queued even while another is
        // running; `dispatchNext` starts it (or an older pending one) when
        // the global slot is free.
        $queued = $service->enqueueNext($this->owner($request));
        $started = $service->dispatchNext();

        if ($queued === null && $started === null) {
            Toast::error('Nenhum lead elegível para enriquecimento agora.');

            return redirect()->route('agent.index');
        }

        Toast::success('Enriquecimento disparado!');

        return redirect()->route('agent.index');
    }

    /**
     * Normalize the keywords payload into a list of trimmed, non-empty terms.
     *
     * @param  list<mixed>  $raw
     * @return list<string>
     */
    private function keywords(array $raw): array
    {
        $keywords = [];

        foreach ($raw as $value) {
            if (! is_string($value)) {
                continue;
            }

            $term = trim($value);

            if ($term !== '') {
                $keywords[] = $term;
            }
        }

        return $keywords;
    }

    /**
     * Eager-load a relation including soft-deleted rows, so a run whose
     * contact was deleted keeps showing its name.
     *
     * @return callable(BelongsTo<Model, LeadEnrichmentRun>): BelongsTo<Model, LeadEnrichmentRun>
     */
    private function withoutSoftDeletes(): callable
    {
        return fn (BelongsTo $query): BelongsTo => $query->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * The `auth` middleware guarantees an authenticated user on these routes.
     */
    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        return $user;
    }
}
