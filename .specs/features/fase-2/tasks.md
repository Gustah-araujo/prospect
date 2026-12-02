# Fase 2 — Agentes IA: Pré-requisitos Tasks

**Design**: `.specs/features/fase-2/design.md`
**Status**: Executed COMPLETE (2026-12-02) — Fase 2 fechada; ver Progress Log

**Progress Log**:
- T1 ✅ DONE (`962bec7`) — laravel/ai ^1.4 + provider opencode + HasConversations; 3 testes; migrations SDK aplicadas ao dev DB
- T2 ✅ DONE (`b99a1f9`) — enum + 3 migrations + factory + scopes; 5 testes; SPEC_DEVIATION: notifications table precisa `timestamps()` no Laravel 13 (stub do framework); migrations aplicadas ao dev DB pelo orquestrador
- Orquestrador: árvore validada, 59 tests/355 assertions verdes, `composer quality` + `npm run quality` verdes
- T3 ✅ DONE (`8e223ae`) — AgentConfigService + middleware `agent.config` + shared props; 15 testes novos (74 total); regressão 403 da Fase 1 corrigida nos setups via factory `completed()`
- T4 ✅ DONE (`7d1ed67`) — testing routes `/testing/*` (JSON, gate config-based) + `cy.completeAgentConfig()`; flags `.env`/`.env.example`/`phpunit.xml`; **Fase 1 E2E 26/26 verde** (setups com completeAgentConfig); 78 feature tests
- **Fase A completa** (4/4 tasks)
- T5 ✅ DONE (`bcada6b`) — Configurações (CONF-01) + alerta pendente (CONF-02) + disables (CONF-03 UI); 84 tests; 29/29 E2E
- T6 ✅ DONE (`ac8fdda`) — OnboardingAgent (Promptable+RemembersConversations+HasTools, provider opencode) + 3 tools; 7 testes (91 total); descoberta documentada: `Tool::handle(Request)` + erro via ValidationException → re-pergunta do modelo
- T9 ✅ DONE (`2e922be`) — checkbox "Enviar para os agentes" + `LeadCycleService::createLeadFromContact` (sem duplicata, desmarcar não destrói) + `has_active_lead`; 7 testes (98 total); specs Fase 1 intactas
- T7 ✅ DONE (`383d483`) — OnboardingService + ScriptedOnboardingAgent (state machine por config, determinístico entre requests) + controller (throttle 20/min) + chat page + CTAs habilitados; 9 testes (107 total); Cypress 32/32 (O1/O4/O5); vendor APIs documentadas (ConversationStore+PaginatesConversations, StoredMessage)
- T8 ✅ DONE (`4214905`) — redirects pós-login (login/verify/raiz) → onboarding quando config pendente; regressão feature+E2E corrigida; 112 tests; 34/34 E2E (O2 pula→read-only, O3 fluxo completo)
- **Fase B completa** (T5–T9)
- T10 ✅ DONE (`8d19743`) — LeadController + MoveLeadRequest + `transition` (terminal 422, promoção p/ funil em Novo) + resource com lead fields; 10 testes (122 total); SPEC_DEVIATION defensiva: guard p/ lead_status null (422 'Somente leads podem ser movidos no ciclo.' — sem teste, cobrir no T12)
- T11 ✅ DONE (`4e60b06`) — types/lead + Pages/Leads + LeadsBoard (mold FunnelBoard) + badge Qualificado no funil + nav Leads; E2E 6 specs (40/40 total); L6 via técnica 422 do funnel (500 stub abre dialog do Inertia — documentado)
- T12 ✅ DONE (`4c774ae`, re-despacho pós-pausa) — Potencial + notificações: `markPotential`/`unmarkPotential`, `LeadMarkedPotential` (database sync), `NotificationsController` + `NotificationResource`, sino/badge no header, página `/notificacoes`, ação Potencial + destaque no card qualificado; **guard T10 coberto** (422 null `lead_status`); 12 testes novos (134 total); E2E L6 + smoke notificações (42/42); SPEC_DEVIATIONS: nomes de rota distintos POST/DELETE (`leads.potential`/`leads.unpotential` — design autoritativo), payload superconjunto das duas listas do design; fix de ambiente: queue worker morto desde a pausa → restabelecido
- T13 ✅ DONE (`0e7c470`) — `LeadMarkedPotentialEmail` (mail + ShouldQueue, actionUrl `route('funnel.index')`, pt-BR) com hook no `markPotential` (dono recebe database sync + e-mail queued); 2 testes novos (136 total); SPEC_DEVIATION: allow-list de `Notification::fake` não funciona no Laravel 13.8 → `tests/Support/PartialNotificationFake.php` (fake só da classe de e-mail, database channel segue real)
- T14 ✅ DONE (`fde1279`) [P] com T13 — L7 (alerta config pendente nos dois boards + desbloqueio via Configurações) + `jornada2.cy.js` J2 (registra → verifica e-mail → onboarding roteirizado → contato c/ checkbox → qualifica → funil com badge → Potencial → notificação); revisão dos 16 cenários: todos existem e passam (44/44); fix de flake pré-existente no L6 (toast sonner cobre o sino — esperar `[data-sonner-toast]` desmontar, sem `cy.wait(n)`)
- T15 ✅ DONE (commit do fechamento) — gates finais verdes (136 tests / 981 assertions, `composer quality`, `npm run quality`, E2E 44/44); coverage ratchet **17.05% → 88.51%**; ROADMAP Fase 2 → COMPLETE; STATE requirements 11/11 → Verified; lição: `composer coverage-check --update` não repassa o flag (composer o intercepta) → `php artisan coverage:check --update`
- **Fase D completa — Fase 2 DONE** (T1–T15)

**Infra de execução** (lições Fase 1 + AGENTS.md):

- PHP/Composer/npm sempre no container: `docker exec -w /var/www/html/prospect wdocker-php85-1 <cmd>`
- Gate por task: `php artisan test` + `composer quality` + `npm run quality`
- E2E: só no host, `CYPRESS_BASE_URL=http://prospect.localhost`, **`npm run build` obrigatório antes** (nginx serve o bundle)
- PHPUnit: SQLite `:memory:`, `QUEUE_CONNECTION=sync` (notificações queued rodam sync — sem worker)

---

## Execution Plan

### Fase A — Fundação

```
T1 ──┐
     ├─[P]──→ T3 ──→ T4
T2 ──┘
```

### Fase B — Identidade & Onboarding

```
T4 ──→ T5 ──→ T6 ──┬──→ T7 ──→ T8
                    └──→ T9 ──→ (Fase C)
(T9 roda [P] com T7; T8 depende só de T7)
```

### Fase C — Ciclo do lead

```
T9 ──→ T10 ──→ T11 ──→ T12
```

### Fase D — Fechamento

```
T12 ──┬──→ T13 ──[P]──┐
      └───────────────┼──→ T15
         T14 ─────────┘
```

---

## Task Breakdown

### T1: Instalação do laravel/ai + wiring opencode [P]

**What**: SDK oficial instalado e configurado com o provider `opencode` (padrão fin), migrations de conversa aplicadas.
**Where**: `composer.json`, `config/ai.php`, `app/Models/User.php`, `database/migrations/` (vendor:publish)
**Depends on**: None
**Reuses**: molde `config/ai.php` do fin (`driver: anthropic`, `url`/`key`/`model` das env `OPENCODE_*` — já presentes no `.env`)
**Requirement**: infra ONB-01 | **Commit**: `feat(ai): install laravel/ai with opencode provider`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `composer require laravel/ai` (^1.2) + `vendor:publish` + `migrate` (tabelas `agent_conversations`, `agent_conversation_messages`)
- [ ] `config/ai.php` com provider nomeado `opencode` (molde do fin)
- [ ] `User` com `HasConversations`
- [ ] Gates: `php artisan test` verde (50+1 existentes, zero remoções) + `composer quality` + `npm run quality`

**Tests**: feature (+2 — smoke de config/migrations do SDK)
**Gate**: full

---

### T2: Modelagem do ciclo do lead e da config [P]

**What**: Enum `LeadCycleStatus`, colunas `lead_status`/`is_potential` em `opportunities`, tabela `agent_configs`, tabela padrão `notifications`, factory e scopes.
**Where**: `app/Enums/LeadCycleStatus.php`, `app/Models/{Opportunity,AgentConfig}.php`, `database/migrations/*`, `database/factories/AgentConfigFactory.php`
**Depends on**: None
**Reuses**: molde `OpportunityStage` (label/isTerminal), molde `Contact` (HasUuids/SoftDeletes), `scopeForBoard`
**Requirement**: LEAD-01..04, CONF-01..03 (base) | **Commit**: `feat(leads): lead cycle columns, agent_configs and notifications tables`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] Migration ALTER `opportunities` (`lead_status` nullable + `is_potential` bool + índice `(user_id, lead_status)`)
- [ ] `create_agent_configs` (1:1 user, campos do design) + `create_notifications_table`
- [ ] `Opportunity`: casts/fillable + `scopeForBoard` exclui leads pré-qualificação + novo `scopeForLeadsBoard`
- [ ] `AgentConfig` model + factory com state `completed`
- [ ] Gates: `php artisan test` (+5 novos) + `composer quality` + `npm run quality`

**Tests**: feature (enum, scopes, factory)
**Gate**: full

---

### T3: Gate read-only — AgentConfigService + middleware + shared props

**What**: Serviço de config, middleware `agent.config` (403), shared props e regressão da suite feature Fase 1.
**Where**: `app/Services/AgentConfigService.php`, `app/Http/Middleware/EnsureAgentConfigComplete.php`, `bootstrap/app.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php` (aplicar middleware), `tests/Feature/*` (regressão)
**Depends on**: T2
**Reuses**: padrão 404-scoping; molde de middleware aliases do framework (registrados em `bootstrap/app.php`); shared props existentes
**Requirement**: CONF-03 (backend), CONF-02 (prop) | **Commit**: `feat(config): read-only gate middleware and agent config service`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `AgentConfigService` (isComplete/applyOnboardingData/updateManually/recordStyleExample) com transação
- [ ] Alias `agent.config` registrado e aplicado às rotas de mutação (contacts/opportunities)
- [ ] Shared props: `agent_config.complete` + `unread_notifications_count`
- [ ] Setups da suite feature Fase 1 ganham config completa (factory) — **suite feature inteira verde** (regressão do design)
- [ ] Gates: `php artisan test` (+~9: 403 por rota com config pendente, props, monotonicidade da config) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T4: Testing routes `/testing/*` + comandos Cypress + flags

**What**: Rotas testing-only env-gated (agent-config + notifications), comando `cy.completeAgentConfig()` e regressão da suite E2E Fase 1.
**Where**: `routes/web.php`, `app/Http/Middleware/EnsureTestingRoutesEnabled.php` (config-based), `cypress/support/commands.js`, `.env`/`.env.example`/`phpunit.xml` (flags), `cypress/e2e/*` (setups)
**Depends on**: T3 (route agent-config usa o service), T2 (notifications)
**Reuses**: comandos pré-existentes `cy.seedNotifications`/`cy.clearNotifications` (já apontam para `POST/DELETE /testing/notifications`); padrão CSRF do `cy.login`
**Requirement**: edge case spec (rota 404 fora de teste) + infra E2E | **Commit**: `feat(testing): testing-only routes for agent config and notifications`

**Tools**: MCP: NONE — Skill: `coding-patterns`, `e2e-testing`

**Done when**:
- [ ] `POST /testing/agent-config` completa a config do usuário logado; `POST/DELETE /testing/notifications` cria/limpa notificações (comandos pré-existentes passam a funcionar)
- [ ] Gate via config (`testing_routes.enabled` ← env `TESTING_ROUTES`) — abort 404 quando off
- [ ] `.env` local: `TESTING_ROUTES=true` + `AI_ONBOARDING_FAKE=true`; `.env.example`: `false`/`false`; `phpunit.xml`: `TESTING_ROUTES=true`
- [ ] Novo comando `cy.completeAgentConfig()`; setups E2E Fase 1 (auth/contacts/funnel/jornada) chamam após login — **suite E2E Fase 1 verde de novo** (gate 403 quebrou em T3; documentado no design)
- [ ] Gates: `php artisan test` (+4, incluindo 404 com flag off via config swap) + `composer quality` + `npm run quality` + E2E suite Fase 1 (host, com build)

**Tests**: feature + e2e (regressão)
**Gate**: full

---

### T5: Página de Configurações + alerta pendente + disables no UI

**What**: Página/rota de Configurações do Agente com formulário manual, banner de config pendente sobre o funil e ações desabilitadas quando pendente.
**Where**: `app/Http/Controllers/AgentConfigController.php`, `app/Http/Requests/UpdateAgentConfigRequest.php`, `app/Http/Resources/AgentConfigResource.php`, `routes/web.php`, `resources/js/Pages/Settings/Agent.tsx`, `resources/js/Components/{Settings,Shared}/*`, ALTERs em `ContactForm`/`Funnel*`/`AppSidebar`
**Depends on**: T3 (service/shared props)
**Reuses**: molde de página+form (dialogs Fase 1), `useForm`, nav array do `AppSidebar`, flash-toasts
**Requirement**: CONF-01, CONF-02 (UI), CONF-03 (UI) | **Commit**: `feat(settings): agent configuration page with pending alert`

**Tools**: MCP: NONE — Skills: `coding-patterns`, `design-system`, `e2e-testing`

**Done when**:
- [ ] GET/PUT `/configuracoes` (edit + update) com FormRequest e Resource; smoke GET ok
- [ ] Página com textareas (3 campos), exemplares read-only, CTA "Refazer onboarding" (disabled até T7 — link preparado), editável com config pendente
- [ ] `AgentConfigPendingAlert` não dispensável com CTAs duplos, montado no `Funnel/Index`
- [ ] Botões de criar/editar/excluir + drag bloqueados quando `agent_config.complete === false` (Contatos + Funil)
- [ ] Nav item `Configurações`
- [ ] Gates: `php artisan test` (+~6: smoke, update persiste, save manual seta `config_completed_at` e alerta some via prop, validação) + `composer quality` + `npm run quality` + E2E `settings.cy.js` S1/S2/S3 (host, build)

**Tests**: feature + e2e (S1–S3)
**Gate**: full

---

### T6: OnboardingAgent + tools de gravação incremental

**What**: Agente LLM do onboarding (entrevista + simulação) com as 3 tools que gravam no `AgentConfig`.
**Where**: `app/Ai/Agents/OnboardingAgent.php`, `app/Ai/Tools/{SaveServiceProfile,RecordStyleExample,CompleteOnboarding}.php`
**Depends on**: T1 (SDK), T3 (AgentConfigService)
**Reuses**: `Promptable`/`RemembersConversations` do SDK; `AgentConfigService` (T3)
**Requirement**: ONB-01.2, ONB-02 | **Commit**: `feat(ai): onboarding agent with config tools`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `instructions()` pt-BR (entrevista: profissão/serviço/diferenciais/limites; depois ≥1 cenário simulando persona de lead; respostas sempre em pt-BR)
- [ ] Tools chamam `AgentConfigService` incrementalmente; `CompleteOnboarding` exige os 3 campos (erro ao model → re-pergunta)
- [ ] Agent prompta com `provider: 'opencode'`
- [ ] Gates: `php artisan test` (+~6 com `OnboardingAgent::fake` — gravação incremental por tool, complete valida, `assertPrompted`) + `composer quality` + `npm run quality`

**Tests**: feature (SDK fakes — zero chamadas reais)
**Gate**: full

---

### T7: OnboardingService + fake roteirizado + chat (controller + página) [P]

**What**: Fluxo de chat ponta a ponta: service com conversa persistida, `ScriptedOnboardingAgent` para E2E, controller com throttle e página de chat com skip e estado de conclusão.
**Where**: `app/Services/OnboardingService.php`, `app/Ai/Agents/ScriptedOnboardingAgent.php`, `app/Http/Controllers/OnboardingController.php`, `app/Http/Requests/SendOnboardingMessageRequest.php`, `routes/web.php`, `resources/js/Pages/Onboarding/Index.tsx`, `resources/js/Components/Onboarding/ChatPanel.tsx`
**Depends on**: T6
**Reuses**: `RemembersConversations` (`forUser`/`continueOrStart`, `ConversationStore` para render), molde de página/form Fase 1, `Toast`
**Requirement**: ONB-01.1/3/4/5, ONB-02, ONB-03 | **Commit**: `feat(onboarding): onboarding chat with scripted fake for e2e`

**Tools**: MCP: NONE — Skills: `coding-patterns`, `design-system`, `e2e-testing`

**Done when**:
- [ ] `OnboardingService::chatTurn` (continua/inicia conversa; id persistido no `AgentConfig`) + `restart` (novo transcript, config intacta)
- [ ] `ScriptedOnboardingAgent` (env `AI_ONBOARDING_FAKE`) — turnos determinísticos SEM LLM, mesmos writers
- [ ] GET `/onboarding` (mensagens + completion) + POST `/onboarding/message` (throttle `onboarding-chat:20,1`) + POST `/onboarding/restart`; smoke GET ok
- [ ] Erro do LLM → flash error + input preservado; skip = link "Explorar o sistema primeiro" para `/funil`
- [ ] CTA "Refazer onboarding" (T5) ligado ao `restart`
- [ ] Gates: `php artisan test` (+~8: smoke, turno persistido, throttle 429, restart, erro do provider, completion via scripted) + `composer quality` + `npm run quality` + E2E O1 (smoke), O4 (retomada), O5 (refazer, host, build)

**Tests**: feature + e2e (O1, O4, O5)
**Gate**: full

---

### T8: Redirects pós-login + regressão de redirects

**What**: Login/verificação/rota `/` levam usuários sem config ao onboarding; suite feature atualizada.
**Where**: `app/Http/Controllers/Auth/LoginController.php`, `app/Http/Controllers/Auth/EmailVerificationController.php`, `routes/web.php` (dispatcher `/`), `tests/Feature/Auth/*`
**Depends on**: T7 (rota `/onboarding` existe)
**Reuses**: padrão `redirect()->intended` existente
**Requirement**: ONB-01.1 | **Commit**: `feat(onboarding): post-login redirect for pending agent config`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] Sem config: login → `/onboarding`, verify → `/onboarding`, `/` → `/onboarding`; com config: inalterado (`/funil`)
- [ ] `LoginTest`/`EmailVerificationTest`/`RootRedirectTest` atualizados (usuários com config via factory; novos casos sem config)
- [ ] Gates: `php artisan test` (+~6) + `composer quality` + `npm run quality` + E2E O2 (pula → alerta sobre boards) e O3 (completa → alerta some) (host, build)

**Tests**: feature + e2e (O2, O3)
**Gate**: full

---

### T9: Checkbox "Enviar para os agentes" [P]

**What**: Contato pode nascer como lead (checkbox default marcado no create) e ser convertido depois no edit, sem duplicatas nem destruição.
**Where**: `app/Http/Requests/{Store,Update}ContactRequest.php`, `app/Services/{ContactService,LeadCycleService}.php` (`createLeadFromContact`), `resources/js/Components/Contacts/ContactForm.tsx`, `tests/Feature/ContactTest.php`
**Depends on**: T2, T3
**Reuses**: `ContactService::create/update`, molde de request Fase 1, componente `checkbox` do shadcn
**Requirement**: LEAD-01 | **Commit**: `feat(leads): send contact to agents checkbox`

**Tools**: MCP: NONE — Skill: `coding-patterns`, `design-system`

**Done when**:
- [ ] Checkbox no `ContactForm` (default marcado no create; no edit reflete lead ativo) com `data-cy="send-to-agents-checkbox"`
- [ ] `createLeadFromContact`: título = nome do contato, `lead_status=nao_enriquecido`, `stage=new`, position append; no-op se lead ativo existe; desmarcar não destrói
- [ ] Gates: `php artisan test` (+~6) + `composer quality` + `npm run quality`
- [ ] E2E L2 fica para T11 (vista Leads não existe ainda — merge forward explícito)

**Tests**: feature
**Gate**: full

---

### T10: Leads — backend (vista, transições, promoção)

**What**: Rotas e regra de negócio do ciclo: index scoped, transition com terminais e promoção ao funil, resource com campos de lead.
**Where**: `app/Http/Controllers/LeadController.php`, `app/Http/Requests/MoveLeadRequest.php`, `app/Services/LeadCycleService.php` (`transition`), `app/Http/Resources/OpportunityResource.php`, `routes/web.php`
**Depends on**: T9 (leads existem), T3 (gate)
**Reuses**: `OpportunityService::moveTo` (compact/shift/terminal), `findOwnedOpportunity` 404-scoping, `MoveOpportunityRequest` (typed accessors)
**Requirement**: LEAD-02 (backend), LEAD-03 | **Commit**: `feat(leads): lead cycle transitions with funnel promotion`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] GET `/leads` (scope, smoke ok) + PATCH `/leads/{opportunity}/transition` sob `agent.config`
- [ ] `transition`: terminal atual → 422 pt-BR; `qualificado` → promoção (`stage=new` append, permanece com badge no funil); `reprovado` terminal na vista
- [ ] `OpportunityResource` += `lead_status`, `is_potential`
- [ ] Gates: `php artisan test` (+~9: transições válidas/inválidas, promoção, cross-user 404, view scoped, ordering, gate) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T11: Leads — frontend (kanban por estado) + E2E

**What**: Vista Leads em kanban com drag otimista/rollback, promoção via drop em "Qualificado", badge no funil e nav.
**Where**: `resources/js/types/lead.ts`, `resources/js/Pages/Leads/Index.tsx`, `resources/js/Components/Leads/{LeadsBoard,LeadCycleColumn,LeadCard}.tsx`, ALTERs em `OpportunityCard.tsx` (badge), `AppSidebar.tsx`
**Depends on**: T10, T5 (alerta + disables)
**Reuses**: `FunnelBoard` (dragula/snapshot/rollback/reconcile — replicar), `types/opportunity.ts` (molde), `AgentConfigPendingAlert`
**Requirement**: LEAD-02 (UI), LEAD-03 (UI) | **Commit**: `feat(leads): leads kanban view with cycle transitions`

**Tools**: MCP: NONE — Skills: `coding-patterns`, `design-system`, `e2e-testing`

**Done when**:
- [ ] 4 colunas fixas (`data-cy="column-nao-enriquecido"` etc.), dragula `moves` exclui `reprovado`, empty states fora do drop-zone
- [ ] Drop em "Qualificado" promove (card sai da vista; redirect re-render); rollback em falha (intercept → toast)
- [ ] Alerta montado na vista; drag bloqueado quando config pendente; badge "Qualificado" no card do funil; nav `Leads`
- [ ] Gates: `php artisan test` (zero regressão) + `composer quality` + `npm run quality` + E2E `leads.cy.js` L1–L5 + L2 do checkbox (host, build)

**Tests**: e2e (L1–L5, L2)
**Gate**: full

---

### T12: Potencial + notificações in-app

**What**: Marcar/desmarcar Potencial no card qualificado, notificação database, sino com badge e página de notificações.
**Where**: `app/Services/LeadCycleService.php` (markPotential/unmark), `app/Notifications/LeadMarkedPotential.php`, `app/Http/Controllers/NotificationsController.php`, `app/Http/Resources/NotificationResource.php`, `routes/web.php`, `resources/js/Pages/Notifications/Index.tsx`, `resources/js/Components/AppHeader.tsx` (bell), ALTER em `OpportunityCard.tsx` (ação Potencial + destaque)
**Depends on**: T11
**Reuses**: canal database (sync — sino instantâneo), `Notifiable` do User, shared prop `unread_notifications_count` (T3), padrão card-action do `OpportunityCard`
**Requirement**: LEAD-04 | **Commit**: `feat(leads): potential flag with in-app notifications`

**Tools**: MCP: NONE — Skills: `coding-patterns`, `design-system`, `e2e-testing`

**Done when**:
- [ ] POST/DELETE `/leads/{opportunity}/potential` + GET `/notificacoes` + mark-read/read-all (smoke ok)
- [ ] Marcar: `is_potential` + notificação criada (data com lead/contato); desmarcar: reverte sem notificar
- [ ] Bell com badge na header; página lista não lidas primeiro; `data-cy` completos
- [ ] Gates: `php artisan test` (+~7: marca/notifica, unmark, cross-user 404, read/read-all, badge count) + `composer quality` + `npm run quality` + E2E L6 + smoke notificações (host, build)

**Tests**: feature + e2e (L6)
**Gate**: full

---

### T13: (P2) E-mail de Potencial [P]

**What**: Notificação por e-mail queued quando o lead é marcado Potencial.
**Where**: `app/Notifications/LeadMarkedPotentialEmail.php` (mail + ShouldQueue), hook no `LeadCycleService::markPotential`
**Depends on**: T12
**Reuses**: padrão Fase 1 (`ShouldQueue` + assertion de actionUrl), Mailpit
**Requirement**: NOTIF-01 | **Commit**: `feat(notifications): queued email for potential leads`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] E-mail pt-BR com lead/contato e link do app, enfileirado (nunca sync)
- [ ] Gates: `php artisan test` (+2: enfileirada no mark; conteúdo/actionUrl) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T14: E2E onboarding completo + jornada J2 + suite inteira [P]

**What**: Especificações E2E de onboarding consolidadas (O2/O3 já em T8; aqui o que falta) + jornada ponta a ponta J2 + suite Cypress inteira verde.
**Where**: `cypress/e2e/{onboarding,jornada2}.cy.js` (consolidação), `cypress/e2e/*` (checagem geral)
**Depends on**: T7, T8, T11, T12 (jornada cobre tudo)
**Reuses**: comandos `register`, Mailpit, `assertToast`, `selectCombobox`, `completeAgentConfig`; padrão J1
**Requirement**: cobertura E2E da spec (16 cenários) | **Commit**: `test(e2e): onboarding specs and fase 2 journey`

**Tools**: MCP: NONE — Skill: `e2e-testing`

**Done when**:
- [ ] `jornada2.cy.js` J2: registra → verifica e-mail → onboarding (fake roteirizado) → cria contato com checkbox → qualifica → card no funil com badge → marca Potencial → notificação — dados únicos por run
- [ ] Revisão dos 16 cenários da spec: cada um existe e passa (leads 7, onboarding 5, settings 3, jornada 1)
- [ ] `npm run build` + **suite Cypress completa verde** (Fase 1 + Fase 2)

**Tests**: e2e
**Gate**: full + cypress completa

---

### T15: Fechamento — gates, coverage e docs de estado

**What**: Validação final da fase: gates completos, baseline de coverage atualizada e docs de estado (STATE/ROADMAP/spec).
**Where**: `coverage-baseline.json`, `.specs/project/{STATE,ROADMAP}.md`, `.specs/features/fase-2/spec.md` (status dos requirements)
**Depends on**: T13, T14
**Reuses**: `composer coverage-check --update` (ratchet)
**Requirement**: fechamento | **Commit**: `chore: fase 2 gates, coverage baseline and state docs`

**Tools**: MCP: NONE — Skill: NONE

**Done when**:
- [ ] `php artisan test` full + `composer quality` + `npm run quality` + suite Cypress — tudo verde
- [ ] `coverage:check --update` (baseline só sobe)
- [ ] ROADMAP: Fase 2 → COMPLETE; STATE: todos os requirements da spec → Verified, todos os 11 IDs mapeados
- [ ] Lessons da execução registradas no STATE

**Tests**: none (meta — todos os gates acima)
**Gate**: full

---

## Task Granularity Check

| Task | Escopo | Status |
|---|---|---|
| T1 | Instalação + config do SDK | ✅ 1 entrega coesa |
| T2 | 3 migrations + 2 models + enum + factory + scopes | ⚠️ OK — uma entrega (modelagem), arquivos correlatos |
| T3 | Service + middleware + shared props + regressão | ⚠️ OK — o gate é uma entrega (backend CONF-03) |
| T4 | 3 rotas + 1 comando + flags + regressão E2E | ⚠️ OK — infra de teste, uma entrega |
| T5 | Página settings + alerta + disables | ⚠️ OK — fatia vertical CONF-01 |
| T6 | 1 agent + 3 tools | ⚠️ OK — agente sem tools é inútil; um conceito |
| T7 | Service + fake + controller + página | ⚠️ OK — fatia vertical do chat (ONB) |
| T8 | 3 pontos de redirect + regressão | ✅ 1 entrega |
| T9 | 1 checkbox end-to-end | ✅ 1 entrega |
| T10 | Backend leads (3 rotas + service) | ✅ 1 fatia backend |
| T11 | Kanban leads (UI + E2E) | ✅ 1 fatia frontend |
| T12 | Potencial + notificações | ⚠️ OK — fatia vertical LEAD-04 |
| T13 | 1 notification class | ✅ 1 entrega |
| T14 | Specs E2E restantes + jornada | ✅ 1 entrega (E2E) |
| T15 | Meta-fechamento | ✅ 1 entrega |

## Diagram-Definition Cross-Check

| Task | Depends on (corpo) | Diagrama | Status |
|---|---|---|---|
| T1 | None | raiz | ✅ |
| T2 | None | raiz | ✅ |
| T3 | T2 | T2 → T3 | ✅ |
| T4 | T3, T2 | T3 → T4 | ✅ |
| T5 | T3 | T4 → T5 (sequência de fase) | ✅ |
| T6 | T1, T3 | T5 → T6 (T1/T3 já concluídos) | ✅ |
| T7 | T6 | T6 → T7 | ✅ |
| T8 | T7 | T7 → T8 | ✅ |
| T9 | T2, T3 | T6 → T9 ([P] com T7; T2/T3 concluídos) | ✅ |
| T10 | T9, T3 | T9 → T10 | ✅ |
| T11 | T10, T5 | T10 → T11 | ✅ |
| T12 | T11 | T11 → T12 | ✅ |
| T13 | T12 | T12 → T13 | ✅ |
| T14 | T7, T8, T11, T12 | T12 → T14 | ✅ (T7/T8 concluídos antes) |
| T15 | T13, T14 | T13/T14 → T15 | ✅ |

## Test Co-location Validation

| Task | Camada criada/modificada | Matrix exige | Task diz | Status |
|---|---|---|---|---|
| T1 | config/migrations SDK | feature + smoke | feature | ✅ |
| T2 | models/enums/migrations | feature | feature | ✅ |
| T3 | service + middleware + props | feature | feature | ✅ |
| T4 | rotas + comando Cypress | feature + e2e (setups) | feature + e2e | ✅ |
| T5 | página GET nova + form | feature + smoke + e2e página | feature + e2e (S1–S3) | ✅ |
| T6 | agent + tools (service-layer) | feature | feature (SDK fakes) | ✅ |
| T7 | página GET nova + fluxo chat | feature + smoke + e2e página/jornada | feature + e2e (O1, O4, O5) | ✅ |
| T8 | redirects | feature + e2e (jornada auth) | feature + e2e (O2, O3) | ✅ |
| T9 | requests + service + form | feature | feature (L2 merge forward → T11, explícito) | ✅ |
| T10 | controller + service + rotas GET nova | feature + smoke | feature | ✅ |
| T11 | página/kanban | e2e (página + interações complexas) | e2e (L1–L5, L2) | ✅ |
| T12 | página GET nova + notificação | feature + smoke + e2e | feature + e2e (L6) | ✅ |
| T13 | notification (queue) | feature | feature | ✅ |
| T14 | specs E2E | e2e | e2e | ✅ |
| T15 | docs/infra | none (matrix) | none | ✅ |

**Merge forwards explícitos (não é defer silencioso):** L2 → T11 (a vista que o valida nasce lá); O2/O3 → T8 (dependem do redirect que T8 cria).

---

## Parallel Execution Map

```
Fase A:  T1 ─[P]─ T2   →   T3   →   T4
Fase B:  T4   →   T5   →   T6   →   { T7  [P]  T9 }   →   T8
Fase C:  T8   →   T10   →   T11   →   T12
Fase D:  T12   →   { T13  [P]  T14 }   →   T15
```

**Restrição de paralelismo:** tasks que tocam `routes/web.php` (T4, T5, T7, T10, T12) nunca rodam em paralelo entre si — sequência de fase garante. `[P]` só onde não há arquivo compartilhado: T1×T2 (composer vs migrations), T7×T9 (domínios distintos), T13×T14 (notificação vs specs E2E).

**Nota de regressão conhecida:** entre T3 e T4 a suite E2E Fase 1 fica vermelha (gate 403 ativo, setups ainda sem config) — janela documentada no design; T4 fecha com a suite verde.

**Execução via sub-agentes** (uma por task, contexto = definição da task + coding-patterns/e2e-testing + slices do design/spec): o orquestrador valida árvore (`git status` + arquivos alvo) antes de despachar (lição Fase 1 sobre colisão de agentes).
