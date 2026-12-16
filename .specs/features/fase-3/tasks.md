# Fase 3 — Orquestração WhatsApp Tasks

**Design**: `.specs/features/fase-3/design.md`
**Spec**: `.specs/features/fase-3/spec.md`
**Status**: Executed COMPLETE (2026-12-17) — Fase 3 (primeira fatia WhatsApp) fechada; ver Progress Log

**Progress Log**:

- T1 ✅ DONE (`0914d63`) — `EvolutionClient` `sendText`/`setWebhook`/`getWebhook` + fake, `PhoneNumber`, `config/whatsapp.php`, `.env.example`, `phpunit.xml`; 26 testes
- T2 ✅ DONE (`9b828fc`) — enum + migrations + models + factory + relation/scopes; 10 testes; desvios: índice único antes de `constrained()` e FK explícita em `WhatsappMessage::conversation()`
- T3+T4 ✅ DONE (`ee97fdb`) — `WhatsappSender` (override + delay), `WhatsappContactService`, `WhatsappConversationService::start`, agente + `SendWhatsappMessage`, `StartWhatsappContactJob`, `ScriptedWhatsappAgent`, action/rota; 19 testes
- T8 ✅ DONE (`5c6d95a`) — `setWebhook` ao conectar o número + comando `whatsapp:configure-webhook`; 6 testes
- T5 ✅ DONE (`cb4a330`) — Resource + shared prop + tipos + botão/badge no card; 5 testes
- T6+T7 ✅ DONE (`49828e0`) — webhook + controller + rota (CSRF except) + `ProcessWhatsappTurnJob` + `MarkInterested`/`MarkRejected` + `rejectAsLost`; 25 testes
- T9 ✅ DONE (`057a311`) — rotas testing-only + comandos + specs W1–W4/W6 + J3; E2E 6/6
- T10 ✅ DONE (`8bc1819`) — `WhatsappInterestEmail` (queued) + dedup do e-mail genérico
- Fix ✅ (`492f082`) — fake-key única entre processos de fila
- Fix ✅ (`f5dffe5`) — 1 conversa por oportunidade + docs
- T11 ✅ DONE — gates finais, coverage 90.33%, docs de estado

**Infra de execução** (lições Fase 1/2 + AGENTS.md):

- PHP/Composer/npm sempre no container: `docker exec -w /var/www/html/prospect wdocker-php85-1 <cmd>`
- Gate por task: `php artisan test` + `composer quality` + `npm run quality`
- E2E: só no host, `CYPRESS_BASE_URL=http://prospect.localhost`, **`npm run build` obrigatório antes** (nginx serve o bundle)
- PHPUnit: SQLite `:memory:`, `QUEUE_CONNECTION=sync` (dispatch depois do commit), `EVOLUTION_FAKE=true`, `AI_WHATSAPP_FAKE=true`
- Queue worker (`queue:listen`) precisa estar rodando para os jobs de WhatsApp no E2E
- Infra do webhook: o DNS do Docker resolve `*.localhost` para o próprio loopback (RFC 6761) — o webhook local usa `http://nginx/webhooks/evolution` (alias DNS do serviço nginx) e o `server_name` do `prospect.conf` inclui `nginx`

---

## Execution Plan

### Fase A — Fundação (Evolution + modelagem)

```
T1 ──[P]── T2
```

### Fase B — Contato inicial

```
T1,T2 ──→ T3 ──→ T4
```

### Fase C — Webhook, loop e UI

```
T2 ──→ T6 ──→ T7 ──┐
T3 ──→ T4 ─────────┼──→ T5
T1 ──→ T8 ─────────┘
```

### Fase D — Fechamento

```
T5,T7 ──→ T9 ──┐
T7 ──────→ T10 ┴──→ T11
```

---

## Task Breakdown

### T1: EvolutionClient (envio + webhook) + PhoneNumber + config [P]

**What**: Estende o `EvolutionClient` com `sendText`/`setWebhook`/`getWebhook` (e o fake em memória), cria o helper `PhoneNumber`, o `config/whatsapp.php` e as flags de ambiente.
**Where**: `app/Services/EvolutionClient.php`, `app/Support/PhoneNumber.php`, `config/whatsapp.php`, `.env.example`, `phpunit.xml`
**Depends on**: None
**Reuses**: `EvolutionClient` (padrão de request/resolve/fake), `ScraperClient` (molde de resolve_url)
**Requirement**: WA-02, WA-08 (base) | **Commit**: `feat(whatsapp): evolution sendText and webhook client`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `sendText(instance, number, text)` → `POST /message/sendText/{instance}` com `{ number, text }`
- [ ] `setWebhook(instance, url, events, enabled, headers)` → `POST /webhook/set/{instance}` com `{ webhook: { ... } }`
- [ ] `getWebhook(instance)` → `GET /webhook/find/{instance}`
- [ ] Fake registra envios (`fakeSentMessages`) e webhooks (`fakeWebhook`) + `fakeReset`
- [ ] `PhoneNumber::normalize/toJid/matches` com testes
- [ ] `config/whatsapp.php` + `.env.example` com as chaves; `phpunit.xml` com `EVOLUTION_FAKE=true`
- [ ] Gates: `php artisan test` (+~8) + `composer quality` + `npm run quality`

**Tests**: feature (client fake, normalização)
**Gate**: full

---

### T2: Modelagem da conversa e das mensagens [P]

**What**: Enum `WhatsappConversationStatus`, migrations `whatsapp_conversations`/`whatsapp_messages`, models, factory e relation/scope na `Opportunity`.
**Where**: `app/Enums/WhatsappConversationStatus.php`, `app/Models/{WhatsappConversation,WhatsappMessage,Opportunity}.php`, `database/migrations/*`, `database/factories/WhatsappConversationFactory.php`
**Depends on**: None
**Reuses**: molde `LeadEnrichmentRun` (HasUuids/casts), `Opportunity` (relations/scopes)
**Requirement**: WA-01..07 (base) | **Commit**: `feat(whatsapp): conversation and message models`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `create_whatsapp_conversations_table` + `create_whatsapp_messages_table` (índices/unique conforme design)
- [ ] `WhatsappConversation` (fillable/casts/relations/scope `active`) + `WhatsappMessage`
- [ ] `Opportunity::whatsappConversation()` + eager-load nos scopes `forBoard`/`forLeadsBoard`
- [ ] Factory com estados (`queued`/`active`/`escalated`/`rejected`)
- [ ] Gates: `php artisan test` (+~5) + `composer quality` + `npm run quality`

**Tests**: feature (models, scopes, factory)
**Gate**: full

---

### T3: Envio + contato inicial (service + rota) [P]

**What**: `WhatsappSender` (override + normalização + persistência) e `WhatsappContactService` (validação + criação + dispatch), rota e action no controller.
**Where**: `app/Services/{WhatsappSender,WhatsappContactService}.php`, `app/Http/Controllers/OpportunityController.php`, `routes/web.php`
**Depends on**: T1, T2
**Reuses**: `EvolutionClient` (T1), `PhoneNumber` (T1), `findOwnedOpportunity` 404-scoping, `Toast`, `WhatsappNumber`
**Requirement**: WA-01 (backend), WA-02 | **Commit**: `feat(whatsapp): contact service with phone override`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `WhatsappSender::send` aplica override, normaliza, chama `EvolutionClient::sendText`, persiste outbound
- [ ] `WhatsappContactService::start` valida (qualificado/telefone/número/ausência de conversa) e cria conversa `queued`
- [ ] `POST /opportunities/{opportunity}/whatsapp/contact` (`auth`+`verified`+`agent.config`+`whereUuid`) com toast
- [ ] Dispatch **depois** do commit; falha da Evolution → conversa `failed`
- [ ] Gates: `php artisan test` (+~8: override, validações, 404 cross-user, gate 403, falha do envio) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T4: Agente de conversa + tool de envio + job de contato

**What**: `WhatsappConversationAgent` (instruções + tool `SendWhatsappMessage`), `WhatsappConversationService::start`, `StartWhatsappContactJob` e o fake E2E `ScriptedWhatsappAgent`.
**Where**: `app/Ai/Agents/{WhatsappConversationAgent,ScriptedWhatsappAgent}.php`, `app/Ai/Tools/SendWhatsappMessage.php`, `app/Services/WhatsappConversationService.php`, `app/Jobs/StartWhatsappContactJob.php`
**Depends on**: T2, T3
**Reuses**: `Promptable`/`RemembersConversations`, `WhatsappSender` (T3), `AgentConfig`, molde `LeadEnrichmentAgent`
**Requirement**: WA-01, WA-04 | **Commit**: `feat(whatsapp): conversation agent with send tool`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `instructions()` com contexto + `AgentConfig` + transcript + escopo D13
- [ ] `SendWhatsappMessage` (máx. 1/turno) → `WhatsappSender`
- [ ] `WhatsappConversationService::start` roda o agente; `StartWhatsappContactJob` (`timeout=130`, report, failed)
- [ ] `ScriptedWhatsappAgent` (env `AI_WHATSAPP_FAKE`) roteirizado
- [ ] Gates: `php artisan test` (+~6 com fake do agente) + `composer quality` + `npm run quality`

**Tests**: feature (agente fake, tool, job)
**Gate**: full

---

### T5: UI — botão "Contactar" + estado no card + Resource

**What**: Botão/badge no card do funil, campo no `OpportunityResource` e tipo TS; shared prop do override.
**Where**: `app/Http/Resources/{WhatsappConversationResource,OpportunityResource}.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/types/{whatsapp,opportunity}.ts`, `resources/js/Components/Funnel/OpportunityCard.tsx`
**Depends on**: T3, T4
**Reuses**: `whenLoaded` (Resource), `router.post` + toast, `data-cy` na criação
**Requirement**: WA-01 (UI), WA-07 | **Commit**: `feat(whatsapp): contact button and conversation status on card`

**Tools**: MCP: NONE — Skills: `coding-patterns`, `design-system`, `e2e-testing`

**Done when**:
- [ ] `OpportunityResource` += `whatsapp_conversation` (`whenLoaded`); shared prop `whatsapp.phone_override_configured`
- [ ] Botão `data-cy="card-contact-button"` + badge `data-cy="card-whatsapp-status"` com os estados
- [ ] Desabilitado sem telefone/override, sem número, com qualquer conversa ou config pendente
- [ ] Gates: `php artisan test` (+~4: resource, smoke da página) + `composer quality` + `npm run quality` + E2E W1/W2 (host, build)

**Tests**: feature + e2e (W1, W2)
**Gate**: full

---

### T6: Webhook de entrada + persistência + segurança

**What**: `WhatsappWebhookService` (resolução, dedup, persistência, dispatch) + `WebhookController` + rota pública com token.
**Where**: `app/Services/WhatsappWebhookService.php`, `app/Http/Controllers/WebhookController.php`, `routes/web.php`
**Depends on**: T2
**Reuses**: `WhatsappMessage` (T2), `PhoneNumber` (T1), `WhatsappNumber`, `ProcessWhatsappTurnJob` (T7 — merge forward)
**Requirement**: WA-03 | **Commit**: `feat(whatsapp): inbound webhook with token and dedup`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] Ignora `fromMe`, grupos, `status@broadcast`; suporta texto e marcador de mídia
- [ ] Resolve instância → número → usuário → conversa ativa mais recente por `target_jid`
- [ ] Dedup por `message_key`; token inválido/ausente/não configurado → 401/404; instância desconhecida → 200
- [ ] Despacha `ProcessWhatsappTurnJob` (merge forward: o job é criado em T7; o teste de T6 cobre o dispatch via `Bus::fake`/`Queue::fake`)
- [ ] Gates: `php artisan test` (+~8) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T7: Turno do agente + decisões (escalar/reprovar)

**What**: `ProcessWhatsappTurnJob`, tools `MarkInterested`/`MarkRejected`, `WhatsappConversationService::runTurn/escalate/reject` e `LeadCycleService::rejectAsLost`.
**Where**: `app/Jobs/ProcessWhatsappTurnJob.php`, `app/Ai/Tools/{MarkInterested,MarkRejected}.php`, `app/Services/{WhatsappConversationService,LeadCycleService}.php`
**Depends on**: T4, T6
**Reuses**: `markPotential` (reuso), lock `pending_since`, `SendWhatsappMessage` (T4)
**Requirement**: WA-04, WA-05, WA-06 | **Commit**: `feat(whatsapp): conversation turns with escalation and rejection`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `runTurn` com lock (`pending_since`), `continueOrStart`, `turn_count++`, `finally` libera lock
- [ ] `MarkInterested` → `escalate` (`markPotential` + `escalated`); `MarkRejected` → `reject` (`rejectAsLost` + `rejected`)
- [ ] `rejectAsLost`: `stage=lost`, `lead_status=reprovado`, `closed_at`, `lead_reason`
- [ ] Conversa terminal não dispara novos turnos; falha do LLM libera lock
- [ ] Gates: `php artisan test` (+~9) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T8: Configuração do webhook na conexão do número + comando [P]

**What**: `WhatsappNumberService` configura o webhook ao criar a instância; comando de reconfiguração.
**Where**: `app/Services/WhatsappNumberService.php`, `app/Console/Commands/ConfigureWhatsappWebhookCommand.php`, `routes/console.php`
**Depends on**: T1
**Reuses**: `EvolutionClient::setWebhook` (T1), padrão de comando (`LeadEnrichmentScheduleCommand`)
**Requirement**: WA-08 | **Commit**: `feat(whatsapp): configure evolution webhook on number connect`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] `setWebhook` após criar a instância (URL/token/eventos); falha reportada sem desfazer a conexão
- [ ] `php artisan whatsapp:configure-webhook` reconfigura instâncias `connected`
- [ ] Gates: `php artisan test` (+~4) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T9: Rota testing-only + E2E do loop de conversa

**What**: Rota `/testing/whatsapp/webhook` (env-gated) para injetar respostas; E2E W1–W6 + jornada J3.
**Where**: `routes/web.php`, `cypress/support/commands.js`, `cypress/e2e/whatsapp-contact.cy.js`, `cypress/e2e/jornada3.cy.js`
**Depends on**: T5, T7
**Reuses**: `EnsureTestingRoutesEnabled`, `ScriptedWhatsappAgent` (T4), comandos `login`/`completeAgentConfig`/`assertToast`
**Requirement**: cobertura E2E (WA-01..07) | **Commit**: `test(e2e): whatsapp contact and conversation loop`

**Tools**: MCP: NONE — Skill: `e2e-testing`

**Done when**:
- [ ] `cy.seedWhatsappWebhook(payload)` via `POST /testing/whatsapp/webhook`
- [ ] W1–W6 passam (contato, interesse→Potencial, desinteresse→Reprovado, override, gate pendente)
- [ ] `jornada3.cy.js` J3 ponta a ponta
- [ ] `npm run build` + suite Cypress completa verde

**Tests**: e2e
**Gate**: full + cypress completa

---

### T10: (P2) E-mail de interesse [P]

**What**: Notificação por e-mail queued quando o lead é escalado por interesse.
**Where**: `app/Notifications/WhatsappInterestEmail.php`, hook em `WhatsappConversationService::escalate`
**Depends on**: T7
**Reuses**: `LeadMarkedPotentialEmail` (molde), `PartialNotificationFake`
**Requirement**: NOTIF-02 | **Commit**: `feat(notifications): queued email for whatsapp interest`

**Tools**: MCP: NONE — Skill: `coding-patterns`

**Done when**:
- [ ] E-mail pt-BR com lead/contato e link do app, enfileirado
- [ ] Gates: `php artisan test` (+2) + `composer quality` + `npm run quality`

**Tests**: feature
**Gate**: full

---

### T11: Fechamento — gates, coverage e docs de estado

**What**: Validação final: gates completos, baseline de coverage e docs (STATE/ROADMAP/spec).
**Where**: `coverage-baseline.json`, `.specs/project/{STATE,ROADMAP}.md`, `.specs/features/fase-3/spec.md`
**Depends on**: T9, T10
**Reuses**: `composer coverage-check --update` (ratchet)
**Requirement**: fechamento | **Commit**: `chore: fase 3 gates, coverage baseline and state docs`

**Tools**: MCP: NONE — Skill: NONE

**Done when**:
- [ ] `php artisan test` full + `composer quality` + `npm run quality` + suite Cypress — verde
- [ ] `coverage:check --update` (baseline só sobe)
- [ ] ROADMAP: Fase 3 (fatia WhatsApp) → COMPLETE; STATE: requirements → Verified, 9/9 mapeados
- [ ] Lessons da execução registradas no STATE

**Tests**: none (meta)
**Gate**: full

---

## Task Granularity Check

| Task | Escopo | Status |
|---|---|---|
| T1 | Client + helper + config | ✅ 1 entrega (infra de integração) |
| T2 | 2 migrations + 2 models + enum + factory + relation | ⚠️ OK — modelagem coesa |
| T3 | 2 services + rota + action | ✅ fatia vertical do contato |
| T4 | 1 agente + 1 tool + 1 job + service | ⚠️ OK — agente sem tool/job é inútil |
| T5 | Resource + prop + types + card | ✅ fatia vertical de UI |
| T6 | Service + controller + rota | ✅ 1 entrega (webhook) |
| T7 | Job + 2 tools + service + método no LeadCycleService | ⚠️ OK — o turno é uma entrega |
| T8 | 1 service ALTER + 1 comando | ✅ 1 entrega |
| T9 | Rota testing + comandos + 2 specs E2E | ✅ 1 entrega (E2E) |
| T10 | 1 notification class + hook | ✅ 1 entrega |
| T11 | Meta-fechamento | ✅ 1 entrega |

## Diagram-Definition Cross-Check

| Task | Depends on (corpo) | Diagrama | Status |
|---|---|---|---|
| T1 | None | raiz | ✅ |
| T2 | None | raiz | ✅ |
| T3 | T1, T2 | T1,T2 → T3 | ✅ |
| T4 | T2, T3 | T3 → T4 | ✅ |
| T5 | T3, T4 | T4 → T5 | ✅ |
| T6 | T2 | T2 → T6 | ✅ |
| T7 | T4, T6 | T6 → T7 | ✅ |
| T8 | T1 | T1 → T8 | ✅ |
| T9 | T5, T7 | T5,T7 → T9 | ✅ |
| T10 | T7 | T7 → T10 | ✅ |
| T11 | T9, T10 | T9,T10 → T11 | ✅ |

## Test Co-location Validation

| Task | Camada criada/modificada | Matrix exige | Task diz | Status |
|---|---|---|---|---|
| T1 | client/helper/config | feature | feature | ✅ |
| T2 | models/enums/migrations | feature | feature | ✅ |
| T3 | services + rota | feature + smoke | feature | ✅ |
| T4 | agente/tools/job/service | feature | feature | ✅ |
| T5 | Resource + página/card | feature + smoke + e2e | feature + e2e (W1/W2) | ✅ |
| T6 | service + controller + rota | feature | feature | ✅ |
| T7 | job/tools/service | feature | feature | ✅ |
| T8 | service + comando | feature | feature | ✅ |
| T9 | rota testing + specs E2E | e2e | e2e | ✅ |
| T10 | notification (queue) | feature | feature | ✅ |
| T11 | docs/infra | none | none | ✅ |

**Merge forward explícito:** T6 despacha `ProcessWhatsappTurnJob`, criado em T7 — T6 cobre o dispatch com `Queue::fake` e T7 entrega o job.

---

## Parallel Execution Map

```
Fase A:  T1 ─[P]─ T2
Fase B:  T1,T2 ──→ T3 ──→ T4
Fase C:  T2 ──→ T6 ──→ T7 ──→ T5
         T1 ──→ T8 ───────────┘
Fase D:  T5,T7 ──→ T9 ──┐
         T7 ──────→ T10 ┴──→ T11
```

**Restrição de paralelismo:** tasks que tocam `routes/web.php` (T3, T6, T8, T9) nunca rodam em paralelo entre si. `[P]` só onde não há arquivo compartilhado: T1×T2 (client vs migrations), T8×T3/T4 (service do número vs contato/agente), T10×T9 (notificação vs E2E).

**Execução via sub-agentes** (uma por task, contexto = definição da task + coding-patterns/e2e-testing + slices do design/spec): o orquestrador valida a árvore (`git status` + arquivos alvo) antes de despachar (lição Fase 1 sobre colisão de agentes).