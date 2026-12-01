# Fase 2 — Agentes IA: Pré-requisitos Design

**Spec**: `.specs/features/fase-2/spec.md`
**Context**: `.specs/features/fase-2/context.md`
**Status**: Approved (2026-12-01)

---

## Architecture Overview

Monolito Laravel + Inertia seguindo o fluxo Fase 1 (Route → Controller → FormRequest → Service → ApiResource → Inertia page). Duas novas camadas: **integração LLM** via Laravel AI SDK (`laravel/ai`) e **gate de config** (alerta + read-only).

```mermaid
graph TD
    subgraph Frontend[React/Inertia]
        ONB[Onboarding Chat Page]
        SET[Configurações do Agente]
        LEADS[Vista Leads kanban]
        FUNNEL[Funil kanban]
        BELL[Notificações]
        ALERT[Alerta config pendente sobre boards]
    end

    subgraph Backend[Laravel]
        OC[OnboardingController]
        ACC[AgentConfigController]
        LC[LeadController]
        NC[NotificationsController]
        MW[EnsureAgentConfigComplete middleware 403]
        OS[OnboardingService]
        ACS[AgentConfigService]
        LCS[LeadCycleService]
        AGENT[OnboardingAgent - laravel/ai]
        SCRIPT[ScriptedOnboardingAgent fake E2E]
        DB[(opportunities + agent_configs + agent_conversations + notifications)]
    end

    ONB --> OC --> OS
    SET --> ACC --> ACS
    LEADS --> LC --> LCS
    FUNNEL --> LC
    OS --> AGENT
    OS -.config fake. --> SCRIPT
    AGENT -->|tools: SaveServiceProfile / RecordStyleExample / CompleteOnboarding| ACS
    AGENT --> DB
    LCS --> DB
    LCS -->|Potencial| DB
    MW -->|403 config incompleta| LC
    ALERT -.shared prop agent_config.--> FUNNEL & LEADS
```

**Fluxo de captura de identidade (ONB/CONF):** o `OnboardingAgent` (SDK oficial) conduz a entrevista por LLM com tools que gravam incrementalmente no `AgentConfig` — o model decide quando os dados bastam e chama `CompleteOnboarding`, que seta `config_completed_at`. Escrever via onboarding OU via formulário manual (`PUT /configuracoes`) completa a config e desliga alerta + read-only.

**Fluxo do lead (LEAD):** checkbox no contato → `LeadCycleService::createLeadFromContact` (opportunidade `lead_status=nao_enriquecido`, visível só na vista Leads). Transições por drag (mesma mecânica otimista/rollback do funil); drop em "Qualificado" promove o card ao funil. Potencial = flag + notificação in-app.

### Decisão de integração LLM: Laravel AI SDK (`laravel/ai`)

Pesquisa (2026-12-01, docs oficiais + GitHub): candidatos eram **Prism PHP** (comunitário, echolabsdev — ativo, multi-provider, fakes), **openai-php/laravel** (comunitário, OpenAI-only, `OpenAI::fake()`) e **`laravel/ai` — SDK first-party "The official AI SDK for Laravel"** (branch 1.x, ~996 commits, MIT, exige PHP `^8.3` + illuminate `^12|^13` → compatível com o stack). Escolhido o SDK oficial porque:

- **Conversa persistida de graça**: `RemembersConversations` + migrations `agent_conversations`/`agent_conversation_messages` — é o transcript de onboarding da spec (retomada pós-interrupção, ONB-01.5) sem tabela própria.
- **Agents first-class**: classes `App\Ai\Agents\*` com `instructions()`, `messages()`, `tools()`, `schema()`; `make:agent` stub.
- **Testing first-class**: `OnboardingAgent::fake([...])` com respostas roteirizadas (lista, closure ou auto por schema) + `assertPrompted`/`preventStrayPrompts` — determinístico e sem custo no PHPUnit.
- **Multi-provider + failover**: OpenAI, Anthropic, Gemini, Groq, DeepSeek, Ollama, OpenRouter, openai-compatible — a Fase 3 herda a abstração (enriquecimento/prospecção) e failover `provider: [Lab::OpenAI, Lab::Anthropic]` vem pronto.
- **Streaming disponível** (SSE + protocolo Vercel/AG-UI) — **não usado na Fase 2** (v1 não-streaming: POST → redirect → re-render; Inertia-puro e simples de testar). Enhancement futuro.

**Provider/model (decisão do usuário, 2026-12-01)**: o primeiro provedor será **`claude-haiku-5-5` via assinatura opencode-go** — endpoint Anthropic-compatível `https://opencode.ai/inference/anthropic/v1`, **mesmo padrão do projeto fin** (repo `Gustah-araujo/fin`: usa `laravel/ai ^1.2` — o mesmo SDK escolhido aqui — com provider nomeado `opencode`, `driver => 'anthropic'`, `url`/`key`/`model` vindos das env `OPENCODE_*`). Wiring: `config/ai.php` do Prospect replica o molde do fin — provider `'opencode'` (`driver: 'anthropic'`, `url: env('OPENCODE_BASE_URL')`, `key: env('OPENCODE_API_KEY')`, `models.text.default: env('OPENCODE_MODEL', 'claude-haiku-5-5')`) e o `OnboardingAgent` prompta com `provider: 'opencode'`. O bloco `OPENCODE_*` já existe no `.env` e `.env.example`; o `.env` local recebe **`OPENCODE_API_KEY=dummy`** até a chave real (usuário providencia após a implementação final). Referência de custo (pesquisa 2026-12-01, fontes oficiais, para quando a conta deixar de ser da assinatura): Haiku 5.5 direto = $0.10/$0.50 por MTok in/out ≈ **~US$ 0,004 por onboarding**; failover para providers diretos (ex. `[Lab::Anthropic, Lab::OpenAI]` — GPT-6 Luna tem o mesmo preço da Haiku) é uma linha de config se um dia for necessário. **Gemini descartado** para escala: 7× mais caro hoje, dobra em 01/01/2027, cap Tier 1 de US$ 250/mês. Qualidade pt-BR: não documentada por nenhum provider — avaliação prática; trocar de provider/model continua sendo uma linha de config.

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
|---|---|---|
| Kanban drag otimista + rollback | `resources/js/Components/Funnel/FunnelnelBoard.tsx` (padrão dragula + snapshot + onError) | `LeadsBoard` replica o padrão (containers, `moves` exclui terminal, restore-node-antes-do-setState, `router.patch` + rollback) |
| `OpportunityService::moveTo` | `app/Services/OpportunityService.php` | `LeadCycleService::transition` replica o pattern transacional (compact origem / shift destino / terminal 422) sobre `lead_status` |
| 404-scoping | `ContactController::findOwnedContact` (`whereUuid` + resolve via relação do owner + `abort(404)`) | `LeadController`, `AgentConfigController` idem |
| FormRequest + messages pt-BR | `app/Http/Requests/*` | Novos requests seguem o molde (typed accessors, `Rule::exists` scoped por `user_id`) |
| Toast | `app/Support/Toast.php` + `assertToast` (Cypress) | Mutações com toast; move/transition sem flash (padrão board) |
| `ContactForm` dialog | `resources/js/Components/Contacts/ContactForm.tsx` | Adiciona checkbox "Enviar para os agentes" no stack `space-y-4` |
| `OpportunityCard` badge terminal | `resources/js/Components/Funnel/OpportunityCard.tsx` | Adiciona badge "Qualificado" + ação Potencial no card |
| `AppSidebar` nav array | `resources/js/Components/AppSidebar.tsx` | Items "Leads" e "Configurações" |
| Enum pattern | `app/Enums/OpportunityStage.php` (`label()`, `isTerminal()`) | `LeadCycleStatus` idem |
| Types pattern | `resources/js/types/opportunity.ts` | `types/lead.ts` idem (union + labels + grouping) |
| Comandos Cypress pré-existentes | `cypress/support/commands.js` | `cy.seedNotifications`/`cy.clearNotifications` já apontam para `POST/DELETE /testing/notifications` — implementamos a rota e os comandos passam a funcionar |
| Notificações queued | `App\Notifications\*` + `ShouldQueue` (Fase 1) | Padrão para o e-mail de Potencial (P2) |

### Integration Points

| System | Integration Method |
|---|---|
| `laravel/ai` | `composer require laravel/ai` + `vendor:publish` (config `config/ai.php` + migrations `agent_conversations*`) + `User` usa `HasConversations` |
| `opportunities` (Fase 1) | Nova migration ALTER: colunas `lead_status` (enum nullable), `is_potential` (bool) + índice `(user_id, lead_status)` |
| `HandleInertiaRequests` | Novas shared props: `agent_config: {complete: bool}` e `unread_notifications_count` (alerta + sino em toda página autenticada) |
| `notifications` (Laravel DB channel) | Migration padrão `notifications` — in-app bell; User já é `Notifiable` |
| Redirects pós-login | `LoginController::store`, `EmailVerificationController::verify`, dispatcher da rota `/` → `/onboarding` quando config incompleta |

---

## Components

### Backend

#### `app/Enums/LeadCycleStatus.php`

- **Purpose**: estados do ciclo do lead (D6/D9)
- **Cases**: `NotEnriched = 'nao_enriquecido'`, `Enriched = 'enriquecido'`, `Qualified = 'qualificado'`, `Rejected = 'reprovado'`
- **Interfaces**: `label(): string` (pt-BR: Não enriquecido/Enriquecido/Qualificado/Reprovado), `isTerminal(): bool` (qualified/rejected → true — terminais na vista Leads)
- **Reuses**: molde de `OpportunityStage`

#### `app/Models/AgentConfig.php`

- **Purpose**: identidade do usuário para os agentes (fonte única, CONF-01/02/03)
- **Fillable**: `user_id, service_description, niches, tone_summary, style_examples, onboarding_conversation_id, config_completed_at`
- **Casts**: `style_examples => array`, `config_completed_at => datetime`
- **Relations**: `user(): BelongsTo`
- **Reuses**: molde `Contact` (HasUuids, HasFactory)

#### `app/Models/Opportunity.php` (ALTER)

- **Fillable** += `lead_status, is_potential`; **Casts** += `lead_status => LeadCycleStatus?` (nullable enum), `is_potential => boolean`
- **Scopes**: `scopeForBoard` ganha filtro `where(fn: lead_status IS NULL OR = qualificado)` (leads pré-qualificação não poluem o funil); novo `scopeForLeadsBoard(User)` — `whereIn(lead_status, [nao_enriquecido, enriquecido, reprovado])`, eager contact `withoutGlobalScope(SoftDeletingScope)`, order `lead_status, position` (mesmo padrão do board)

#### `app/Services/AgentConfigService`

- **Interfaces**: `isComplete(User $user): bool` (registro existe E `config_completed_at` != null), `applyOnboardingData(User, array $fields): AgentConfig` (upsert parcial; seta `config_completed_at` quando chamado com `tone_summary` + dados obrigatórios presentes), `updateManually(User, array $validated): AgentConfig` (upsert; **seta `config_completed_at` apenas quando os 3 campos obrigatórios estão preenchidos — config completa nunca regride**), `recordStyleExample(User, string $scenario, string $response): void`
- **Dependencies**: `AgentConfig`, DB transaction
- **Reuses**: padrão static-service Fase 1

#### `app/Services/LeadCycleService`

- **Interfaces**:
  - `createLeadFromContact(User $user, Contact $contact): Opportunity` — transaction; cria oportunidade `title = $contact->name` (default confirmado), `stage = New`, `lead_status = NotEnriched`, `position` = append na coluna; **no-op se já existe lead ativo** (`lead_status IN (nao_enriquecido, enriquecido)`) para o contato
  - `transition(Opportunity $lead, LeadCycleStatus $target, int $position): Opportunity` — transaction; 422 ValidationException se estado atual é terminal (`O lead já foi qualificado ou reprovado.`); compacta origem/shift destino (pattern `moveTo`); **se `$target = Qualified`: promoção** — `stage = New` com position append na coluna Novo, `closed_at` intocado
  - `markPotential(Opportunity $opportunity): void` — seta `is_potential = true` + cria `LeadMarkedPotential` (database notification, sync)
  - `unmarkPotential(Opportunity $opportunity): void`
- **Dependencies**: `Opportunity`, `LeadMarkedPotential`, DB transaction
- **Reuses**: `OpportunityService::moveTo` (compaction/shifting/terminal)

#### `app/Ai/Agents/OnboardingAgent.php`

- **Purpose**: agente LLM que entrevista o usuário e roda as simulações (ONB-01/02)
- **Implements**: `Agent, Conversational` com `Promptable, RemembersConversations`
- **Interfaces**:
  - `instructions(): string` — system prompt pt-BR: conduz entrevista (profissão/serviço/diferenciais/limites de nicho), depois simula personas de lead reagindo à oferta do usuário (min. 1 cenário), responde sempre em pt-BR, chama tools nos momentos certos, nunca inventa dados
  - `messages()` via trait (conversa persistida pelo SDK)
  - `tools(): iterable` — `SaveServiceProfile`, `RecordStyleExample`, `CompleteOnboarding`
- **Location**: `app/Ai/Agents/` + `app/Ai/Tools/` (stub via `php artisan make:agent`)
- **Reuses**: SDK `RemembersConversations` (transcript + retomada)

#### `app/Ai/Tools/` (3 tools)

- **`SaveServiceProfile(service_description: string, niches: string)`** — chama `AgentConfigService::applyOnboardingData`
- **`RecordStyleExample(scenario: string, response: string)`** — grava exemplar de estilo em `style_examples`
- **`CompleteOnboarding(tone_summary: string)`** — valida presença dos 3 campos obrigatórios (exceção p/ o model re-perguntar) e seta `config_completed_at`
- Cada tool recebe `User` por constructor (`make(user: $user)`)

#### `app/Services/OnboardingService`

- **Interfaces**: `chatTurn(User $user, string $message): void` — resolve o agente (real ou scripted, ver Tech Decisions), `continueOrStart($agentConfig->onboarding_conversation_id, as: $user)` (persiste o id no AgentConfig), prompt, deixa o SDK gravar a troca; `restart(User): void` — zera `onboarding_conversation_id` (novo transcript no próximo turno; config existente NÃO é apagada — overwrite só no CompleteOnboarding)
- **Dependencies**: `OnboardingAgent`, `ScriptedOnboardingAgent`, `AgentConfig`, `ConversationStore` (leitura de mensagens para a página)
- **Reuses**: `RemembersConversations` (`forUser`/`continueOrStart`)

#### `app/Http/Middleware/EnsureAgentConfigComplete.php`

- **Purpose**: gate read-only (CONF-03) — 403 no servidor, não só UI
- **Behavior**: user autenticado + `!AgentConfigService::isComplete` → `abort(403, 'Configure o agente para liberar as ações.')`
- **Registration**: alias `agent.config` em `bootstrap/app.php`; aplicado a `contacts.store/update/destroy`, `opportunities.store/move/update/destroy`, `leads.transition`, `leads.potential` (mark/unmark). **Fora do gate**: onboarding, configurações, notificações, testing routes
- **Frontend**: `onError` do useForm/router → toast de erro (padrão rollback Fase 1); componentes também desabilitam preventivamente via shared prop `agent_config.complete`

#### Controllers (pattern Fase 1: index/edit inline, dialogs na Index, sem resource routing por causa do `whereUuid`)

- **`OnboardingController`** — `show()` (Inertia `Onboarding/Index`: mensagens do `ConversationStore` + `agent_config.complete` + `onboarding_conversation_id`), `message(SendOnboardingMessageRequest)` (throttle `onboarding-chat:20,1`) → `OnboardingService::chatTurn` → redirect `onboarding.show`, `restart()` → redirect `onboarding.show`
- **`AgentConfigController`** — `edit()` (Inertia `Settings/Agent`: `AgentConfigResource` + exemplares), `update(UpdateAgentConfigRequest)` → `AgentConfigService::updateManually` → toast `Configurações salvas!` → redirect
- **`LeadController`** — `index()` (Inertia `Leads/Index`: `OpportunityResource::collection` via `scopeForLeadsBoard`), `transition(MoveLeadRequest, via `findOwnedLead` 404-scoped)` → `LeadCycleService::transition` → redirect `leads.index` **sem toast** (padrão board), `markPotential`/`unmarkPotential` → toast `Lead marcado como Potencial!` / desmarcado
- **`NotificationsController`** — `index()` (Inertia `Notifications/Index`: notificações não lidas + lidas recentes), `markRead(string $notificationId)` / `markAllRead()` (resolve via `$user->notifications()`), redirect + toast

#### FormRequests

- `SendOnboardingMessageRequest` — `message: required string max:2000`
- `UpdateAgentConfigRequest` — `service_description: required string max:5000`, `niches: required string max:5000`, `tone_summary: required string max:5000` (manual exige os 3 — config completa é monotônica)
- `MoveLeadRequest` — `cycle_status: Rule::in(LeadCycleStatus)`, `position: required integer min:0` + typed accessors
- `StoreContactRequest`/`UpdateContactRequest` (ALTER) — += `send_to_agents: sometimes boolean` (default false; o frontend envia true por padrão no create)

#### Resources

- `OpportunityResource` (ALTER) — += `lead_status: ?string` (enum value), `is_potential: bool` (funnel badge + leads board usam o mesmo resource)
- `AgentConfigResource` (novo) — `service_description, niches, tone_summary, style_examples, config_completed_at` (settings page)
- `NotificationResource` (novo) — `id, data, read_at, created_at` (via `$this->resource->data` array)

#### `app/Notifications/LeadMarkedPotential.php`

- Database channel (sync — sino instantâneo, sem dependência de worker no E2E), `data`: `{opportunity_id, title, contact_name}`
- P2 (`NOTIF-01`): `app/Notifications/LeadMarkedPotentialEmail` — mail channel + `ShouldQueue` (padrão Fase 1 de e-mail nunca sync no request), link para `/funil`

#### Routes (`routes/web.php`, todas `auth+verified`, `whereUuid` onde aplica)

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/onboarding` | `onboarding.show` | — |
| POST | `/onboarding/message` | `onboarding.message` | `throttle:onboarding-chat` |
| POST | `/onboarding/restart` | `onboarding.restart` | — |
| GET | `/configuracoes` | `agent-config.edit` | — |
| PUT | `/configuracoes` | `agent-config.update` | — |
| GET | `/leads` | `leads.index` | — |
| PATCH | `/leads/{opportunity}/transition` | `leads.transition` | `agent.config` |
| POST | `/leads/{opportunity}/potential` | `leads.potential` | `agent.config` |
| DELETE | `/leads/{opportunity}/potential` | `leads.unpotential` | `agent.config` |
| GET | `/notificacoes` | `notifications.index` | — |
| POST | `/notificacoes/{notification}/read` | `notifications.read` | — |
| POST | `/notificacoes/read-all` | `notifications.read-all` | — |
| POST | `/testing/agent-config` | `testing.agent-config` | env gate |
| POST/DELETE | `/testing/notifications` | `testing.notifications` | env gate |

**Testing routes gate** (`bootstrap/app.php` ou `routes/web.php` com condicional): registradas somente se `env('TESTING_ROUTES', false)` — `abort(404)` caso contrário. Dev/E2E (`.env` da máquina) e phpunit.xml setam `TESTING_ROUTES=true`; `.env.example` (production-oriented) fica sem. **SPEC_DEVIATION**: a spec citava `/_testing/agent-config`; alinhamos para `/testing/*` — os comandos Cypress pré-existentes (`cy.seedNotifications` → `POST /testing/notifications`) já usam esse prefixo; consistência vence.

**Redirects pós-login (ALTER em 3 pontos)**: `LoginController::store` (`intended(config completa ? '/funil' : '/onboarding')`), `EmailVerificationController::verify`, dispatcher de `/` — verified sem config → `onboarding.show`; com config → `/funil` (inalterado).

**HandleInertiaRequests (ALTER)**: += `agent_config: ['complete' => AgentConfigService::isComplete($user)]` (guest → `complete: false`), `unread_notifications_count` (só autenticado; `0` para guest).

### Frontend

#### `resources/js/types/lead.ts`
- `LeadCycleStatus` union, `LEAD_CYCLE_STATUSES` (ordem das colunas: nao_enriquecido, enriquecido, qualificado, reprovado), `LEAD_STATUS_LABELS` pt-BR, `isTerminalLeadStatus()`, `groupOpportunitiesByLeadStatus()` — molde `types/opportunity.ts`

#### `resources/js/Pages/Leads/Index.tsx` + `Components/Leads/{LeadsBoard,LeadCycleColumn,LeadCard}.tsx`
- **LeadsBoard** replica `FunnelBoard` (244 linhas): dragula containers por coluna, `moves` exclui `reprovado` (terminal), snapshot + restore-node + `router.patch(route('leads.transition'))` + rollback onError, reconcile em props novas
- Drop na coluna **Qualificado** → transition → card sai da vista (redirect re-render); empty state por coluna (`Solte cards aqui.`) fora do drop-zone
- **LeadCard**: nome do contato, título, valor, badge do ciclo; `data-cy="lead-card-{id}"`, `data-id`, `data-cycle`
- Página monta `AgentConfigPendingAlert` quando `agent_config.complete === false`

#### `resources/js/Components/Shared/AgentConfigPendingAlert.tsx`
- Banner fixo não dispensável sobre os boards (Funnel + Leads): "Configure o agente para liberar as ações do sistema." + CTAs `Fazer onboarding` (→ `onboarding.show`) e `Configurações` (→ `agent-config.edit`); `data-cy="agent-config-alert"`

#### Gate read-only no UI (CONF-03.2)
- Botões de criar/editar/excluir/mover (Contatos/Index, Funnel/Index + dialogs, Leads/Index) recebem `disabled={!agentConfigComplete}` + tooltip "Requer configuração do agente"; drag do LeadsBoard/FunnelBoard bloqueado (`moves: () => agentConfigComplete`) quando pendente

#### `resources/js/Pages/Onboarding/Index.tsx` + `Components/Onboarding/ChatPanel.tsx`
- Lista de mensagens (assistant/user, bolhas), input `useForm` `data-cy="onboarding-message-input"` + `submit-button`, estado "digitando" (loading enquanto `form.processing`), link **"Explorar o sistema primeiro"** (`data-cy="onboarding-skip"`, navega para `/funil` — pulável, sem backend)
- Quando `agent_config.complete` vira true no turno: estado de conclusão ("Onboarding concluído! 🎉") + CTA `Ir para o funil`
- Não-streaming: cada turno é POST → redirect → re-render

#### `resources/js/Pages/Settings/Agent.tsx` + `Components/Settings/AgentConfigForm.tsx`
- Textareas `service_description`/`niches`/`tone_summary` (`data-cy` por campo), exemplares de estilo (read-only), CTA **"Refazer onboarding"** → POST `onboarding.restart` (não-bloqueante), editável mesmo com config pendente (é o desbloqueio manual)
- `data-cy="agent-config-form"`, `submit-button`

#### `resources/js/Pages/Notifications/Index.tsx` + bell no `AppHeader`
- Bell (`data-cy="notifications-bell"`) com badge `unread_notifications_count` → link `/notificacoes`; página lista não lidas primeiro, ação "marcar como lida" por item + "marcar todas"

#### ALTERs em componentes Fase 1
- `ContactForm` — checkbox **"Enviar para os agentes"** (`data-cy="send-to-agents-checkbox"`, default **marcado no create**; no edit reflete a existência de lead ativo; desmarcar não destrói lead)
- `OpportunityCard` — badge "Qualificado" quando `lead_status='qualificado'`; ação **"Marcar como Potencial"**/**desmarcar** no menu do card (`data-cy="card-potential-button"`), visível só para cards qualificados não-terminais; destaque visual quando `is_potential`
- `AppSidebar` — item `Leads` (`data-cy="nav-leads"`, ícone `Sparkles`, seção Vendas) + `Configurações` (`data-cy="nav-settings", seção Geral`)

---

## Data Models

### Migration: `add_lead_cycle_to_opportunities`

```text
opportunities
  lead_status    string NULL (enum values)   [index composite (user_id, lead_status)]
  is_potential   boolean NOT NULL default false
```

`NULL` = oportunidade comum (nunca passou pelo ciclo). Regra de visão: funil = `lead_status NULL OR qualificado`; vista Leads = `nao_enriquecido | enriquecido | reprovado`.

### Migration: `create_agent_configs`

```text
agent_configs
  id                          uuid PK
  user_id                     FK users CASCADE, UNIQUE (1:1)
  service_description         text NULL
  niches                      text NULL      # o que faz/diferenciais + limites de nicho
  tone_summary                text NULL
  style_examples              json NULL     # [{scenario, response}] (few-shot Fase 3)
  onboarding_conversation_id  string NULL   # conversa do SDK (transcript/retomada)
  config_completed_at         timestamp NULL
  timestamps
```

**"Config completa"** (gate, alerta, CONF-02): `config_completed_at != NULL` — setado por `CompleteOnboarding` ou pelo primeiro save manual com os 3 campos preenchidos.

### Migration: `create_notifications_table`

Tabela padrão do canal database do Laravel (uuid, type, notifiable morphs, data json, read_at nullable).

### Migrations do SDK (`vendor:publish` laravel/ai)

`agent_conversations` + `agent_conversation_messages` (transcript do onboarding; retomada via `ConversationStore`).

### Model shape (frontend, `types/agent-config.ts` + `types/notification.ts`)

```typescript
interface AgentConfig {
  service_description: string
  niches: string
  tone_summary: string
  style_examples: { scenario: string; response: string }[]
  config_completed_at: string | null
}

interface AppNotification {
  id: string
  data: { title: string; body?: string; opportunity_id?: string }
  read_at: string | null
  created_at: string
}
```

`Opportunity` (types) += `lead_status: LeadCycleStatus | null`, `is_potential: boolean`.

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
|---|---|---|
| LLM indisponível / erro do provider no turno | Exceção do SDK capturada no `OnboardingController` → redirect back com flash error "O agente não respondeu. Tente novamente." — input preservado (form data não é limpo em erro) | Mensagem de retry; usuário pode pular; nada é perdido |
| Escrita com config pendente (UI) | Botões disabled + tooltip | Motivo visível + CTAs do alerta |
| Escrita com config pendente (força bruta HTTP) | Middleware `agent.config` → 403 pt-BR | Toast de erro via onError |
| Drag para ciclo a partir de terminal (reprovado/qualificado) | `ValidationException` 422 (`'cycle_status' => 'Lead reprovado/qualificado não pode ser movido.'`) | Rollback otimista + toast (padrão move Fase 1) |
| Cross-user em lead/config (UUID direto) | `whereUuid` + resolve via relação do owner → 404 | Sem leak de existência |
| Throttle do onboarding excedido | `throttle:onboarding-chat` (20/min por user) → 429 | Mensagem de aguardar (guardrail de custo) |
| Abuso de registro/signup para queimar LLM | Rate limit de registro (Fase 1) + throttle por conversa | Custo contido; guardrails adicionais na config do SDK |
| Tool `CompleteOnboarding` sem dados obrigatórios | Tool lança erro ao model → agente re-pergunta | Onboarding não completa com identidade vazia |

---

## Testing Strategy

- **PHPUnit (feature, SQLite memory)**: um teste por critério WHEN/THEN da spec. Onboarding: `OnboardingAgent::fake([...])` com turnos roteirizados + `assertPrompted` (SDK fake — sem HTTP, sem custo); tools testadas diretamente (gravação incremental no `AgentConfig`); gate 403 em todas as rotas de negócio com config pendente; máquina de estados (terminais, promoção, duplicata de lead, cross-user 404); notificação criada no Potencial; testing route 404 fora do gate. Helpers: `AgentConfigFactory` (state `completed`) para setups.
- **E2E (Cypress, contra prospect.localhost)**: onboarding determinístico via **`ScriptedOnboardingAgent`** — classe PHP env-gated (`AI_ONBOARDING_FAKE=true` no `.env` dev/E2E; ausente em prod) que produz a entrevista/simulação roteirizadas SEM LLM e chama os mesmos `AgentConfigService` writers. Novo comando `cy.completeAgentConfig()` → `POST /testing/agent-config` para setups (substitui o passo de onboarding nas specs Fase 1).
- **`npm run build` antes de E2E** (nginx serve o bundle — lição Fase 1).

### Regressões esperadas na suite Fase 1 (quebrarão e serão corrigidas na execução)

1. **Redirects pós-login → `/onboarding`** quando config incompleta: `LoginTest` (authenticate → /funil), `EmailVerificationTest` (verify → /funil), `RootRedirectTest` (verified → funnel), `jornada.cy.js` J1, `auth.cy.js` — setups passam a criar config completa antes do login/verificação.
2. **Gate 403 nas mutações**: `ContactTest`, `OpportunityTest` — usuários de teste precisam de `AgentConfig` completa (factory) OU esperam 403 (novos testes cobrem o gate).
3. **Board do funil**: `forBoard` agora exclui leads pré-qualificação — cards criados pelo checkbox não aparecem no funil (comportamento novo, testado).

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
|---|---|---|
| LLM integration | `laravel/ai` (SDK oficial) | First-party (illuminate ^12\|^13, PHP ^8.3), conversa persistida de graça, agents + tools + fakes first-class; Prism/openai-php ficariam em 2º/3º (comunitários) |
| Transcript de onboarding | Tabelas do SDK (`agent_conversations`) | Retomada/inspeção prontas (ConversationStore); sem tabela custom |
| Estado do onboarding | Tools do agente (`SaveServiceProfile`...) gravam incrementalmente | O model decide o ritmo; falha no meio não perde o que já foi gravado (spec ONB-01.5) |
| Chat v1 | Não-streaming (POST→redirect→re-render) | Inertia-puro, simples, determinístico; SDK tem stream+SSE para enhancement futuro |
| Ciclo do lead | Colunas nullable em `opportunities` (D6: mesma entidade) | Sem tabela nova; views filtram por `lead_status`; estágio de venda (`stage`) fica intacto (D3) |
| `Qualificado`/`Reprovado` | Terminais na vista (irreversíveis) | Padrão Ganho/Perdido da Fase 1; promoção = drop em Qualificado (transição única) |
| Notificações | Database channel sync (+ e-mail queued no P2) | Sino instantâneo sem worker no E2E; e-mail segue a lição Fase 1 (nunca sync) |
| Read-only gate | Middleware + shared prop | Servidor (403) e UI (disabled) dupla camada; enforcement central, não por policy espalhada |
| Testing routes | `/testing/*` + env gate `TESTING_ROUTES` | Prefixo já usado pelos comandos Cypress pré-existentes; 404 em produção |
| Onboarding fake E2E | `ScriptedOnboardingAgent` env-gated | Determinístico entre requests HTTP reais (SDK fake é in-process, serve só PHPUnit) |
| Provider/model | claude-haiku-5-5 via assinatura opencode-go (padrão fin) | Mesmo SDK do fin (`laravel/ai`); endpoint Anthropic-compatível da assinatura cobre o custo do MVP; failover p/ provider direto = 1 linha de config; Gemini 7× mais caro e dobra em 01/2027 |

---

## Requirement → Design Coverage

| ID | Coberto por |
|---|---|
| LEAD-01 | `ContactForm` checkbox + `StoreContactRequest.send_to_agents` + `LeadCycleService::createLeadFromContact` |
| LEAD-02 | `LeadController@index` + `scopeForLeadsBoard` + `LeadsBoard`/`LeadCycleColumn` |
| LEAD-03 | `leads.transition` + `LeadCycleService::transition` (promoção em Qualified) |
| LEAD-04 | `leads.potential` + `LeadMarkedPotential` + bell/`Notifications/Index` |
| CONF-01 | `AgentConfigController@edit/update` + `AgentConfigForm` |
| CONF-02 | `AgentConfigPendingAlert` + shared prop `agent_config.complete` |
| CONF-03 | `EnsureAgentConfigComplete` middleware + disables no UI |
| ONB-01 | `OnboardingAgent` + `OnboardingService` + redirects pós-login + ChatPanel skip |
| ONB-02 | Tools `RecordStyleExample` + persona lead nas `instructions()` |
| ONB-03 | `onboarding.restart` + CTA em Settings/Agent |
| NOTIF-01 | `LeadMarkedPotentialEmail` (queued) |

**Coverage: 11/11 requirements mapeados ✅**
