<?php

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappIntegration;
use App\Enums\WhatsappNumberStatus;
use App\Http\Controllers\AgentConfigController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ConfigAdjustmentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadSimulationController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OpportunityController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\WhatsappNumberController;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\AgentConfigService;
use App\Services\EvolutionClient;
use App\Services\WhatsappWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Single entry point: every landing lands on a sensible target instead of an
// empty shell page (TD8). The `home` name is what the guest middleware falls
// back to for authenticated users hitting guest routes.
//
// T8 (ONB-01.1): a verified user whose agent config is still pending is
// dispatched to the onboarding chat — the chat OPENS on landing, but this is
// only a dispatch decision: every app route stays freely navigable.
Route::get('/', function (Request $request) {
    $user = $request->user();

    if ($user === null) {
        return redirect()->route('login');
    }

    if (! $user->hasVerifiedEmail()) {
        return redirect()->route('verification.notice');
    }

    return AgentConfigService::isComplete($user)
        ? redirect()->route('funnel.index')
        : redirect()->route('onboarding.show');
})->name('home');

// Public marketing landing (`/lp`): standalone page, no auth, no app
// chrome. It is the only public route that renders content (the root
// redirects guests to login), so it lives before the `guest` group.
Route::get('/lp', [LandingController::class, 'index'])->name('landing');

// Evolution webhook (WA-03): public, authenticated by the `X-Webhook-Token`
// header (fail-closed in WebhookController) and excluded from CSRF in
// bootstrap/app.php. It never renders Inertia and never runs an LLM/HTTP
// call — it persists the inbound message and queues the agent turn.
Route::post('/webhooks/evolution', [WebhookController::class, 'evolution'])
    ->middleware('throttle:60,1')
    ->name('webhooks.evolution');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

// Outside the `auth` group on purpose: the e-mail link is opened while logged
// out and the target user is resolved from the signed parameters (framework
// pattern — same as Breeze).
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// App routes (auth + verified). Declared individually instead of
// `Route::resource()` because PendingResourceRegistration has no `whereUuid()`
// and the UUID constraint on `{contact}`/`{opportunity}` is required for the
// ownership strategy in ContactController/OpportunityController (cross-user
// UUID → 404 before the controller).
//
// Business mutations additionally pass the `agent.config` read-only gate
// (CONF-03): 403 while the agent identity config is pending.
Route::middleware(['auth', 'verified'])->group(function (): void {
    // Agent settings (CONF-01): NOT gated by `agent.config` on purpose —
    // the settings page is the manual unlock path for the read-only gate
    // and must stay editable while the config is pending (CONF-03.5).
    Route::get('/configuracoes', [AgentConfigController::class, 'edit'])
        ->name('agent-config.edit');
    Route::put('/configuracoes', [AgentConfigController::class, 'update'])
        ->name('agent-config.update');

    // Interface theme preference (light/dark/system). The chosen value is
    // applied by the root Blade view on the next full render.
    Route::post('/configuracoes/tema', [ThemeController::class, 'update'])
        ->name('theme.update');

    // WhatsApp setup (seção da tela de configurações): cria o número e a
    // instância na Evolution, e remove o número. O QR code é entregue pelo
    // próprio `agent-config.edit` (prop `whatsapp_qr`) e a UI faz polling.
    // Fora do gate `agent.config`: conectar número é setup, não ação do
    // agente.
    Route::post('/whatsapp-numbers', [WhatsappNumberController::class, 'store'])
        ->name('whatsapp-numbers.store');
    Route::delete('/whatsapp-numbers/{number}', [WhatsappNumberController::class, 'destroy'])
        ->whereUuid('number')
        ->name('whatsapp-numbers.destroy');

    // Onboarding chat (ONB-01): same group, also NOT gated by
    // `agent.config` — the chat is the conversational unlock path for
    // the gate and stays reachable for a completed config.
    //
    // The chat-mutation endpoints share the named limiter
    // `onboarding-chat` (20 turns/minute, keyed by user — see
    // AppServiceProvider): one bucket for the start CTA and the
    // message composer, so the fixed start message cannot be used to
    // double the turn budget.
    Route::get('/onboarding', [OnboardingController::class, 'show'])
        ->name('onboarding.show');
    Route::post('/onboarding/start', [OnboardingController::class, 'start'])
        ->middleware('throttle:onboarding-chat')
        ->name('onboarding.start');
    Route::post('/onboarding/message', [OnboardingController::class, 'message'])
        ->middleware('throttle:onboarding-chat')
        ->name('onboarding.message');

    // Conversational config adjustment (CONF-04): reachable only with
    // a complete config — pending users are redirected to the
    // onboarding chat, the flow that fills the config in the first
    // place. The chat-mutation endpoints share the named limiter
    // `onboarding-chat` with the onboarding chat: one turn bucket per
    // user, however they talk to the assistant.
    Route::get('/configuracoes/ajustar', [ConfigAdjustmentController::class, 'show'])
        ->name('config-adjust.show');
    Route::post('/configuracoes/ajustar/start', [ConfigAdjustmentController::class, 'start'])
        ->middleware('throttle:onboarding-chat')
        ->name('config-adjust.start');
    Route::post('/configuracoes/ajustar/message', [ConfigAdjustmentController::class, 'message'])
        ->middleware('throttle:onboarding-chat')
        ->name('config-adjust.message');

    Route::get('/contacts', [ContactController::class, 'index'])
        ->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])
        ->middleware('agent.config')
        ->name('contacts.store');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])
        ->whereUuid('contact')
        ->middleware('agent.config')
        ->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])
        ->whereUuid('contact')
        ->middleware('agent.config')
        ->name('contacts.destroy');

    // Agents screen (prospecting + enrichment): the read view is open (like
    // the leads board); dispatching a run and saving the prospecting config
    // are business mutations gated by `agent.config`.
    Route::get('/agentes', [AgentController::class, 'index'])
        ->name('agent.index');
    Route::put('/agentes/prospeccao/configuracao', [AgentController::class, 'updateProspectConfig'])
        ->middleware('agent.config')
        ->name('agent.prospect-config');
    Route::post('/agentes/prospeccao', [AgentController::class, 'startProspect'])
        ->middleware('agent.config')
        ->name('agent.prospect-run');
    Route::post('/agentes/enriquecimento', [AgentController::class, 'startEnrichment'])
        ->middleware('agent.config')
        ->name('agent.enrichment-run');

    Route::get('/funnel', [OpportunityController::class, 'index'])
        ->name('funnel.index');
    Route::post('/opportunities', [OpportunityController::class, 'store'])
        ->middleware('agent.config')
        ->name('opportunities.store');
    // Contactar pelo WhatsApp (WA-01): cria a conversa e despacha o job de
    // abertura — nenhum LLM/HTTP no request.
    Route::post('/opportunities/{opportunity}/whatsapp/contact', [OpportunityController::class, 'contact'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.whatsapp-contact');
    Route::patch('/opportunities/{opportunity}/move', [OpportunityController::class, 'move'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.move');
    Route::put('/opportunities/{opportunity}', [OpportunityController::class, 'update'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.update');
    Route::delete('/opportunities/{opportunity}', [OpportunityController::class, 'destroy'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.destroy');

    // Leads board (LEAD-02/03): read view is open (like the funnel board);
    // only the cycle transition is a business mutation gated by
    // `agent.config`. Same whereUuid/ownership strategy as above.
    Route::get('/leads', [LeadController::class, 'index'])
        ->name('leads.index');
    Route::patch('/leads/{opportunity}/transition', [LeadController::class, 'transition'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('leads.transition');
    // Enfileira o enriquecimento de um lead específico (botão "Enriquecer"
    // do card). Negócio: gate `agent.config`, mesma estratégia de ownership.
    Route::post('/leads/{opportunity}/enrich', [LeadController::class, 'enrich'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('leads.enrich');

    // Potencial flag (LEAD-04): business mutation on a qualified funnel
    // card — gated by `agent.config` like every other write.
    Route::post('/leads/{opportunity}/potential', [LeadController::class, 'markPotential'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('leads.potential');
    Route::delete('/leads/{opportunity}/potential', [LeadController::class, 'unmarkPotential'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('leads.unpotential');

    // In-app notifications (LEAD-04): deliberately NOT gated by
    // `agent.config` — marking notifications read is not a business write,
    // and the bell must stay usable in the read-only mode. The
    // `{notification}` param is a UUID from the notifications table,
    // resolved manually inside the controller (no route model binding —
    // it is not a first-class app model).
    Route::get('/notificacoes', [NotificationsController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notificacoes/{notification}/read', [NotificationsController::class, 'markRead'])
        ->name('notifications.read');
    Route::post('/notificacoes/read-all', [NotificationsController::class, 'markAllRead'])
        ->name('notifications.read-all');
});

// Testing-only routes (T4): data setup for the PHPUnit and Cypress suites —
// the `testing.routes` middleware answers 404 unless `testing_routes.enabled`
// is on (local dev `.env` and phpunit.xml set TESTING_ROUTES=true; production
// keeps it off). The seeding closures are deliberately NOT behind the
// `agent.config` gate: they are the test-side unlock for CONF-03. Their
// responses are plain JSON (no ApiResource), consumed by cy.request.
Route::middleware(['auth', 'verified', 'testing.routes'])->group(function (): void {
    // Lead simulator: unlike the seeding closures, this is an Inertia product
    // surface and requires the completed commercial persona it simulates.
    Route::middleware('agent.config')->group(function (): void {
        Route::get('/testing/simulador-lead', [LeadSimulationController::class, 'index'])
            ->name('testing.lead-sim.index');
        Route::get('/testing/simulador-lead/export', [LeadSimulationController::class, 'export'])
            ->name('testing.lead-sim.export');
        Route::get('/testing/simulador-lead/{simulation}', [LeadSimulationController::class, 'show'])
            ->whereUuid('simulation')
            ->name('testing.lead-sim.show');
        Route::post('/testing/simulador-lead', [LeadSimulationController::class, 'store'])
            ->middleware('throttle:onboarding-chat')
            ->name('testing.lead-sim.store');
        Route::delete('/testing/simulador-lead/{simulation}', [LeadSimulationController::class, 'destroy'])
            ->whereUuid('simulation')
            ->name('testing.lead-sim.destroy');
        Route::post('/testing/simulador-lead/{simulation}/message', [LeadSimulationController::class, 'message'])
            ->whereUuid('simulation')
            ->middleware('throttle:onboarding-chat')
            ->name('testing.lead-sim.message');
    });

    Route::post('/testing/agent-config', function (Request $request) {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        AgentConfigService::updateManually($user, [
            'service_description' => 'Serviço de teste',
            'niches' => 'Nichos de teste',
            'tone_summary' => 'Tom de teste',
        ]);

        return response()->json(['completed' => true]);
    })->name('testing.agent-config');

    Route::post('/testing/notifications', function (Request $request) {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        // Testing-infra payload handling (not business validation): the
        // Cypress `seedNotifications` command sends `{ count, title }`.
        $countInput = $request->input('count', 3);
        $count = is_numeric($countInput) ? (int) $countInput : 3;
        $count = max(1, min($count, 50));
        $titleInput = $request->input('title');
        $title = is_string($titleInput) ? trim($titleInput) : '';

        $user->notifications()->createMany(array_map(
            fn (): array => [
                'id' => (string) Str::uuid(),
                'type' => 'testing',
                'data' => [
                    'title' => $title !== '' ? $title : 'Notificação de teste',
                    'body' => 'Notificação criada pela rota de teste.',
                ],
            ],
            range(1, $count),
        ));

        return response()->json(['created' => $count]);
    })->name('testing.notifications');

    Route::delete('/testing/notifications', function (Request $request) {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        $user->notifications()->delete();

        return response()->json(['cleared' => true]);
    })->name('testing.notifications.clear');

    // WhatsApp E2E setup (T9): the Cypress specs need a connected number
    // without scanning a QR code, and a way to introspect what the Evolution
    // fake sent. The number is created once per user and reused afterwards.
    Route::post('/testing/whatsapp/connect-number', function (Request $request) {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        $number = $user->whatsappNumbers()
            ->where('status', WhatsappNumberStatus::Connected->value)
            ->first();

        if (! $number instanceof WhatsappNumber) {
            $number = $user->whatsappNumbers()->create([
                'label' => 'WhatsApp de teste',
                'instance_name' => 'prospect-test-'.Str::uuid(),
                'integration' => WhatsappIntegration::Baileys,
                'status' => WhatsappNumberStatus::Connected,
                'remote_number' => '5511999999999',
                'connected_at' => now(),
            ]);
        }

        return response()->json([
            'instance' => $number->instance_name,
            'number' => $number->remote_number,
            // The effective destination (the global override when set): the
            // E2E injects the webhook with this JID so it matches the
            // conversation's `target_jid`.
            'override' => config('whatsapp.phone_override'),
        ]);
    })->name('testing.whatsapp-connect-number');

    // WhatsApp E2E injection (T9): plays the Evolution `messages.upsert`
    // payload through the real webhook service, so the Cypress specs exercise
    // the production path (resolution, dedup, persistence, turn dispatch)
    // without a real Evolution call.
    Route::post('/testing/whatsapp/webhook', function (Request $request) {
        $request->validate([
            'instance' => ['required', 'string'],
            'remote_jid' => ['required', 'string'],
            'text' => ['required', 'string'],
            'from_me' => ['sometimes', 'boolean'],
            'message_key' => ['sometimes', 'string'],
        ]);

        $messageKey = $request->input('message_key');

        app(WhatsappWebhookService::class)->handle([
            'event' => 'messages.upsert',
            'instance' => $request->string('instance')->value(),
            'data' => [
                'key' => [
                    'remoteJid' => $request->string('remote_jid')->value(),
                    'fromMe' => $request->boolean('from_me'),
                    'id' => is_string($messageKey) ? $messageKey : null,
                ],
                'message' => ['conversation' => $request->string('text')->value()],
                'messageTimestamp' => now()->timestamp,
            ],
        ]);

        return response()->json(['status' => 'ok']);
    })->name('testing.whatsapp-webhook');

    // Lead seeding for the WhatsApp specs (T9): the CONF-03 gate blocks the
    // contact/lead UI while the agent config is pending, so the pending-config
    // card state (W6) cannot be reached through the UI. This closure creates a
    // qualified lead directly, like the leads.cy.js UI flow does after the
    // drag-to-qualificado promotion.
    Route::post('/testing/leads', function (Request $request) {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        $contact = $user->contacts()->create([
            'name' => $request->string('name')->value(),
            'phone' => $request->string('phone')->value(),
        ]);

        $lead = $contact->opportunities()->create([
            'user_id' => $user->id,
            'title' => $contact->name,
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Qualified,
            'is_potential' => false,
            'position' => $user->opportunities()
                ->where('stage', OpportunityStage::New->value)
                ->count(),
        ]);

        return response()->json([
            'id' => (string) $lead->id,
            'title' => $lead->title,
            'phone' => $contact->phone,
        ]);
    })->name('testing.leads.store');

    // WhatsApp E2E introspection (T9): the messages recorded by the
    // Evolution fake, so a spec can assert the phone override reached the
    // send (WA-02) without reading server logs.
    Route::get('/testing/whatsapp/sent', function () {
        return response()->json([
            'messages' => EvolutionClient::fakeSentMessages(),
        ]);
    })->name('testing.whatsapp-sent');
});
