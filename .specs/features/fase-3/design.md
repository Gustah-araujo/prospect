# Fase 3 — Orquestração WhatsApp Design

**Spec**: `.specs/features/fase-3/spec.md`
**Context**: `.specs/features/fase-3/context.md`
**Status**: Draft — aguardando aprovação

---

## Architecture Overview

Monolito Laravel + Inertia (mesmo fluxo das fases anteriores: Route → Controller → FormRequest → Service → ApiResource → Inertia page). A novidade é a **integração assíncrona com a Evolution API**: envio via HTTP client, entrada via webhook público, e o agente rodando em **jobs de fila**.

```mermaid
graph TD
    subgraph Frontend[React/Inertia]
        FUNNEL[Funil - card qualificado]
        CARD[Botao Contactar + badge]
    end

    subgraph Backend[Laravel]
        OC[OpportunityController.contact]
        WCS[WhatsappContactService]
        SJC[StartWhatsappContactJob]
        WHS[WhatsappWebhookService]
        WCV[WhatsappWebhookController]
        PJT[ProcessWhatsappTurnJob]
        WVCS[WhatsappConversationService]
        WS[WhatsappSender]
        EC[EvolutionClient]
        AG[WhatsappConversationAgent]
        LCS[LeadCycleService]
        DB[(whatsapp_conversations / whatsapp_messages / opportunities)]
    end

    subgraph Evo[Evolution API]
        SEND[sendText]
        HOOK[webhook messages.upsert]
    end

    FUNNEL --> CARD --> OC --> WCS
    WCS -->|dispatch| SJC --> WVCS
    WVCS --> AG
    AG -->|SendWhatsappMessage| WS --> EC --> SEND
    AG -->|MarkInterested / MarkRejected| LCS
    WVCS --> DB
    EC -->|setWebhook| Evo
    HOOK --> WCV --> WHS
    WHS -->|dispatch| PJT --> WVCS
    WS --> DB
```

**Fluxo de contato:** botão → `WhatsappContactService::start` (valida, cria conversa `queued`, despacha job) → `StartWhatsappContactJob` → `WhatsappConversationService::start` (roda o agente; a tool `SendWhatsappMessage` envia via `WhatsappSender` → `EvolutionClient::sendText`) → conversa `active`.

**Fluxo de resposta:** Evolution → `POST /webhooks/evolution` (token) → `WhatsappWebhookService::handle` (resolve instância/usuário/conversa, dedup, grava inbound, despacha) → `ProcessWhatsappTurnJob` → `WhatsappConversationService::runTurn` (lock + agente) → agente responde (`SendWhatsappMessage`) ou decide (`MarkInterested`/`MarkRejected`).

### Decisão de integração: Evolution API (Baileys), não Cloud API da Meta

A Evolution já está integrada (`EvolutionClient` + tela de números, `fc9c507`) e roda em `evolution-api:8080`. A Fase 3 se apoia nela — o que **elimina** a exigência de template pré-aprovado e a janela de customer service da Cloud API. Em contrapartida, o número é uma conta comum (Baileys) e o envio em massa pode aumentar risco de bloqueio: delay configurável (`WHATSAPP_REPLY_DELAY`) e volume baixo nos testes.

**Webhook local:** o DNS embutido do Docker resolve qualquer `*.localhost` para `127.0.0.1` (RFC 6761), então o container da Evolution **não** alcança `prospect.localhost` — o pedido bateria no loopback do próprio container. O webhook local usa o alias DNS do serviço nginx (`http://nginx/webhooks/evolution`), com `nginx` incluído no `server_name` do `prospect.conf`; em produção, usa-se o domínio real.

### Decisão de orquestração: jobs de fila, nunca no request

Todo turno do agente (contato inicial e respostas) roda em `ShouldQueue`, com lock de turno (`pending_since`) e `report()` no catch — o mesmo molde de `ProcessAgentChatTurn`/`RunProspectAgentTurn`. Nenhuma chamada LLM/HTTP no ciclo da request web.

---

## Code Reuse Analysis

| Componente | Local | Como usar |
|---|---|---|
| Client HTTP Evolution | `app/Services/EvolutionClient.php` | Adicionar `sendText`/`setWebhook`/`getWebhook` + fake |
| Padrão de job de turno | `app/Jobs/ProcessAgentChatTurn.php`, `RunProspectAgentTurn.php` | `ProcessWhatsappTurnJob`/`StartWhatsappContactJob` (timeout, report, lock) |
| Lock de janela | `app/Services/ChatPendingService.php` | `pending_since` por conversa (mesma mecânica, escopo conversa) |
| Agente + tools | `app/Ai/Agents/LeadEnrichmentAgent.php`, `app/Ai/Tools/TransitionLead.php` | `WhatsappConversationAgent` + tools |
| Orquestração de run | `app/Services/LeadEnrichmentService.php`, `ProspectRunService.php` | `WhatsappConversationService` |
| Ciclo do lead | `app/Services/LeadCycleService.php` | `markPotential` (reuso); novo `rejectAsLost` |
| Transições/terminal | `app/Services/OpportunityService.php` | Mecânica de compact/shift (não reusada direto na rejeição) |
| Fake E2E env-gated | `app/Ai/Agents/ScriptedOnboardingAgent.php` | `ScriptedWhatsappAgent` |
| 404-scoping | `OpportunityController::findOwnedOpportunity` | `contact` na mesma controller |
| Resource aninhado | `app/Http/Resources/OpportunityResource.php` | `whatsapp_conversation` via `whenLoaded` |
| Notificação Potencial | `app/Notifications/LeadMarkedPotential.php` | Reuso em `markPotential` |
| Setup do número | `app/Services/WhatsappNumberService.php` | `setWebhook` após criar a instância |
| Shared props | `HandleInertiaRequests` | `whatsapp.phone_override_configured` |
| Tipos board | `resources/js/types/opportunity.ts` | `whatsapp_conversation` |
| Card do funil | `resources/js/Components/Funnel/OpportunityCard.tsx` | Botão + badge |

---

## Components

### Backend

#### `app/Enums/WhatsappConversationStatus.php`

- **Cases**: `Queued = 'queued'`, `Active = 'active'`, `Escalated = 'escalated'`, `Rejected = 'rejected'`, `Failed = 'failed'`
- **Interfaces**: `label()` (pt-BR), `isActive()` (queued/active), `isTerminal()` (escalated/rejected/failed)

#### `app/Models/WhatsappConversation.php`

- **Fillable**: `user_id, opportunity_id, whatsapp_number_id, status, target_jid, conversation_id, summary, turn_count, pending_since, decision_reason, decided_at, started_at, finished_at`
- **Casts**: `status => WhatsappConversationStatus`, `turn_count => integer`, `pending_since/decided_at/started_at/finished_at => datetime`
- **Relations**: `user()`, `opportunity()`, `whatsappNumber()`, `messages(): HasMany`
- **Scope**: `scopeActive(Builder)` → `whereIn('status', [Queued, Active])`
- **Reuses**: molde `LeadEnrichmentRun` (HasUuids, casts)

#### `app/Models/WhatsappMessage.php`

- **Fillable**: `whatsapp_conversation_id, message_key, from_me, body, media_type, status, message_timestamp`
- **Casts**: `from_me => boolean`, `message_timestamp => datetime`
- **Relations**: `conversation(): BelongsTo`

#### `app/Models/Opportunity.php` (ALTER)

- **Relation**: `whatsappConversation(): HasOne`
- **Scopes**: `scopeForBoard` e `scopeForLeadsBoard` eager-load `whatsappConversation`

#### `app/Support/PhoneNumber.php`

- `normalize(?string): ?string` — somente dígitos
- `toJid(string): string` — `{digits}@s.whatsapp.net`
- `matches(?string $a, ?string $b): bool` — compara os últimos 10 dígitos (tolerante a DDI/DDD)

#### `app/Services/EvolutionClient.php` (ALTER)

- `sendText(string $instanceName, string $number, string $text): array` → `POST /message/sendText/{instance}` com `{ number, text }`
- `setWebhook(string $instanceName, string $url, array $events, bool $enabled = true, array $headers = []): array` → `POST /webhook/set/{instance}` com `{ webhook: { url, enabled, events, headers } }`
- `getWebhook(string $instanceName): ?array` → `GET /webhook/find/{instance}`
- **Fake**: `self::$fakeSent[]` (instance/number/text), `self::$fakeWebhooks[instance]`; acessores `fakeSentMessages()` / `fakeWebhook(instance)` + `fakeReset()`

#### `app/Services/WhatsappSender.php`

- `send(WhatsappConversation $conversation, string $text): WhatsappMessage`
- Aplica `config('whatsapp.phone_override')` (se preenchido), normaliza, garante `target_jid`, chama `EvolutionClient::sendText`, persiste o `WhatsappMessage` (`from_me = true`) e atualiza `summary`/`turn_count` quando aplicável
- Lança `EvolutionException` em falha (o job marca `failed`)

#### `app/Services/WhatsappContactService.php`

- `start(Opportunity $opportunity): WhatsappConversation`
  - **Valida** (ValidationException pt-BR): `lead_status = qualificado`; não terminal; telefone ou override; número conectado do usuário; nenhuma conversa existente (1:1)
  - **Transaction**: cria `WhatsappConversation` (`queued`, `target_jid` = override ?? telefone)
  - **Dispatch** `StartWhatsappContactJob` **depois** do commit (lição Fase 2: `QUEUE_CONNECTION=sync` no phpunit)
- `connectedNumber(User): ?WhatsappNumber` — primeiro `status = connected`

#### `app/Services/WhatsappWebhookService.php`

- `handle(array $payload): void`
  - Ignora `event !== 'messages.upsert'`, `fromMe`, grupos/`status@broadcast`
  - Resolve `instance` → `WhatsappNumber` → `user_id`
  - Normaliza `remoteJid` → `target_jid`; resolve a conversa `active` mais recente
  - **Dedup**: `message_key` único; duplicata → return
  - Persiste inbound (`body` do `conversation`/`extendedTextMessage.text`/marcador de mídia)
  - Despacha `ProcessWhatsappTurnJob`

#### `app/Services/WhatsappConversationService.php`

- `start(WhatsappConversation): void` — roda o agente com a mensagem fixa de abertura
- `runTurn(WhatsappConversation, string $inbound): void`
  - `beginTurn` (lock `pending_since`; se já pendente, retorna)
  - `(new WhatsappConversationAgent($conversation))->continueOrStart($conversation->conversation_id, as: $user)->prompt($inbound, provider: 'opencode')`
  - Persiste `conversation_id`; `refresh`; `turn_count++`
  - `finally` → `clearTurn`
- `escalate(Opportunity, string $reason): void` — `LeadCycleService::markPotential` + conversa `escalated`
- `reject(Opportunity, string $reason): void` — `LeadCycleService::rejectAsLost` + conversa `rejected`

#### `app/Ai/Agents/WhatsappConversationAgent.php`

- **Implements**: `Agent, Conversational, HasTools` com `Promptable, RemembersConversations`
- **`instructions()`**: contexto do lead (nome, empresa, telefone), `AgentConfig` (serviço/nichos/tom/exemplares) e transcript recente; escopo D13 explícito; decisão por turno
- **`tools()`**: `SendWhatsappMessage`, `MarkInterested`, `MarkRejected`

#### `app/Ai/Tools/`

- **`SendWhatsappMessage(text)`** — valida `text` (1..2000), chama `WhatsappSender::send`, retorna confirmação; máx. 1 por turno (contador na conversa)
- **`MarkInterested(reason)`** — `WhatsappConversationService::escalate`
- **`MarkRejected(reason)`** — `WhatsappConversationService::reject`

#### `app/Jobs/`

- **`StartWhatsappContactJob`** — `handle(WhatsappConversationService)`; `timeout=130`; catch → `report()` + `failed`
- **`ProcessWhatsappTurnJob`** — idem; lê o inbound mais recente da conversa

#### `app/Services/LeadCycleService.php` (ALTER)

- `rejectAsLost(Opportunity $lead, string $reason): void` — force-update `stage = lost`, `lead_status = reprovado`, `closed_at = now()`, `lead_reason = $reason` (não reusa `transition`, que rejeita terminal)

#### Controllers / Requests / Resources

- **`OpportunityController::contact(Request)`** — `findOwnedOpportunity` + `authorize('update')` + `WhatsappContactService::start` + `Toast::success` + redirect `funnel.index`
- **`WebhookController::evolution(Request)`** — valida token, `WhatsappWebhookService::handle`, retorna 200 (JSON)
- **`WhatsappConversationResource`** — `status, decision_reason, decided_at`
- **`OpportunityResource` (ALTER)** — += `whatsapp_conversation: WhatsappConversationResource|null` (`whenLoaded`)

#### `app/Services/WhatsappNumberService.php` (ALTER)

- Após criar a instância com sucesso, chama `EvolutionClient::setWebhook($instance, url, ['messages.upsert'], true, ['X-Webhook-Token' => token])`
- Falha do webhook → `report()` sem desfazer a conexão

#### `app/Console/Commands/ConfigureWhatsappWebhookCommand.php`

- `php artisan whatsapp:configure-webhook` — reconfigura o webhook de todas as instâncias `connected`

#### Config / Env

`config/whatsapp.php`:

```php
return [
    'phone_override' => env('WHATSAPP_PHONE_OVERRIDE') ?: null,
    'webhook_url' => env('WHATSAPP_WEBHOOK_URL') ?: null,
    'webhook_token' => env('WHATSAPP_WEBHOOK_TOKEN'),
    'reply_delay_seconds' => (int) env('WHATSAPP_REPLY_DELAY', 0),
    'max_turns' => env('WHATSAPP_MAX_TURNS') ?: null,   // null = ilimitado (fase 1)
    'daily_cap' => env('WHATSAPP_DAILY_CAP') ?: null,   // null = ilimitado (fase 1)
    'fake' => env('AI_WHATSAPP_FAKE', false),
];
```

`.env.example` += `WHATSAPP_PHONE_OVERRIDE=`, `WHATSAPP_WEBHOOK_URL=`, `WHATSAPP_WEBHOOK_TOKEN=`, `WHATSAPP_REPLY_DELAY=0`, `WHATSAPP_MAX_TURNS=`, `WHATSAPP_DAILY_CAP=`, `AI_WHATSAPP_FAKE=false`.

#### Routes

| Method | URI | Name | Middleware |
|---|---|---|---|
| POST | `/opportunities/{opportunity}/whatsapp/contact` | `opportunities.whatsapp-contact` | `auth`, `verified`, `agent.config`, `whereUuid` |
| POST | `/webhooks/evolution` | `webhooks.evolution` | público (token no header), `throttle` |
| POST | `/testing/whatsapp/webhook` | `testing.whatsapp-webhook` | `auth`, `verified`, `testing.routes` |

#### `HandleInertiaRequests` (ALTER)

- += `whatsapp: ['phone_override_configured' => config('whatsapp.phone_override') !== null]`

### Frontend

#### `resources/js/types/whatsapp.ts`

- `WhatsappConversationStatus` union, `WHATSAPP_STATUS_LABELS` pt-BR, `isTerminalWhatsappStatus()`

#### `resources/js/types/opportunity.ts` (ALTER)

- `Opportunity` += `whatsapp_conversation: { status: WhatsappConversationStatus; decision_reason: string | null; decided_at: string | null } | null`

#### `resources/js/Components/Funnel/OpportunityCard.tsx` (ALTER)

- Botão **"Contactar"** (`data-cy="card-contact-button"`, ícone WhatsApp) quando `lead_status === 'qualificado'`, não terminal, `contact.phone || whatsapp.phone_override_configured`, sem nenhuma conversa, e `agent_config.complete`
- Badge de estado (`data-cy="card-whatsapp-status"`): `Contatando…` / `Em conversa` / `Potencial`
- `router.post(route('opportunities.whatsapp-contact', { opportunity: id }))` com `onError` → toast

---

## Data Models

### Migration: `create_whatsapp_conversations_table`

```text
whatsapp_conversations
  id                  uuid PK
  user_id             FK users CASCADE
  opportunity_id      FK opportunities CASCADE, UNIQUE
  whatsapp_number_id  FK whatsapp_numbers CASCADE
  status              string default 'queued' (enum values)
  target_jid          string                      # número real (override aplicado)
  conversation_id     string NULL                 # transcript do SDK
  summary             text NULL
  turn_count          integer default 0
  pending_since       timestamp NULL              # lock do turno
  decision_reason     text NULL
  decided_at          timestamp NULL
  started_at          timestamp NULL
  finished_at         timestamp NULL
  timestamps
  index (user_id, status)
```

### Migration: `create_whatsapp_messages_table`

```text
whatsapp_messages
  id                        uuid PK
  whatsapp_conversation_id  FK whatsapp_conversations CASCADE
  message_key               string UNIQUE            # dedup
  from_me                   boolean default false
  body                      text
  media_type                string NULL
  status                    string NULL              # sent/delivered/read
  message_timestamp         timestamp
  timestamps
  index (whatsapp_conversation_id, message_timestamp)
```

---

## Error Handling Strategy

| Cenário | Tratamento | Impacto |
|---|---|---|
| Sem telefone/override, sem número conectado ou conversa ativa | `ValidationException` pt-BR no `contact` | Toast de erro; ação já desabilitada no UI |
| Lead não qualificado / terminal / de outro usuário | 422 / 404 | Sem vazamento de existência |
| Falha do `EvolutionClient::sendText` | `EvolutionException` → job marca `failed` + `report()` | Conversa não avança; mensagem não persistida |
| Falha do LLM no turno | `report()` no catch; `finally` libera o lock | Sem turno preso; pode retry manual |
| Webhook sem token / token inválido / token não configurado | 401/404 (fail-closed) | Nada processado |
| Webhook duplicado (`message_key`) | Ignora (200) | Sem turno duplo |
| Instância desconhecida no webhook | 200 + log | Sem efeito |
| Webhook chega com conversa `queued` | Lock de turno impede concorrência; inbound fica registrado | Próximo turno considera |
| `QUEUE_CONNECTION=sync` no phpunit | Dispatch **depois** do commit da transação | Job roda após o estado persistido |
| Escrita com config pendente | Middleware `agent.config` → 403 | UI desabilita + servidor rejeita |

---

## Testing Strategy

- **PHPUnit (feature, SQLite memory):** `EVOLUTION_FAKE=true` + `AI_WHATSAPP_FAKE=true` no `phpunit.xml` → determinístico e custo zero. Cobertura: contato (cria conversa + job), validações, override (com/sem), resolução de webhook (dedup, token, instância desconhecida, fromMe/grupo), transições de estado, escalação (Potencial + notificação), rejeição (Perdido + Reprovado), falha do LLM (lock liberado), falha da Evolution, comando de reconfiguração, 404 cross-user, gate read-only, rota testing-only bloqueada fora de teste.
- **E2E (Cypress):** `EVOLUTION_FAKE=true` + `AI_WHATSAPP_FAKE=true`; `ScriptedWhatsappAgent` (roteiro por palavra-chave: "interesse" → escala; "não"/"desistir" → rejeita; senão responde); rota `/testing/whatsapp/webhook` injeta a resposta; `npm run build` antes (nginx serve o bundle); queue worker rodando.
- **Helpers novos:** `cy.seedWhatsappWebhook(payload)` (testing route) e possível `cy.whatsappSentMessages()` (introspecção do fake).

---

## Tech Decisions (only non-obvious)

| Decisão | Escolha | Racional |
|---|---|---|
| Gateway | Evolution API (Baileys) | Já integrada; sem template/janela da Cloud API |
| Orquestração | Jobs de fila + lock | LLM/HTTP nunca no request; padrão da fase 2 |
| Agente | `RemembersConversations` + transcript no prompt | Retoma o raciocínio; transcript do WhatsApp alimenta a decisão |
| Override | `target_jid` persistido | Chave única de resolução do webhook (com ou sem override) |
| Rejeição | `rejectAsLost` próprio | `transition` rejeita lead terminal (qualificado) |
| Escalação | Reuso de `markPotential` | Flag + notificação já existentes (LEAD-04) |
| Limites | Config `null` (ilimitado) | Decisão do usuário; chaves prontas para o futuro |
| Webhook seguro | Token em header + fail-closed | Evolution suporta `webhookHeaders`; sem token → 404 |
| Testes | Fakes em processo | Custo zero, determinístico, sem Evolution real |

---

## Requirement → Design Coverage

| ID | Coberto por |
|---|---|
| WA-01 | `OpportunityController::contact` + `WhatsappContactService` + `StartWhatsappContactJob` + `OpportunityCard` |
| WA-02 | `WhatsappSender` + `EvolutionClient::sendText` + `config/whatsapp.phone_override` |
| WA-03 | `WebhookController` + `WhatsappWebhookService` + `WhatsappMessage` (dedup) |
| WA-04 | `WhatsappConversationAgent` + `WhatsappConversationService` + `ProcessWhatsappTurnJob` |
| WA-05 | `MarkInterested` + `WhatsappConversationService::escalate` + `LeadCycleService::markPotential` |
| WA-06 | `MarkRejected` + `WhatsappConversationService::reject` + `LeadCycleService::rejectAsLost` |
| WA-07 | `OpportunityResource.whatsapp_conversation` + `OpportunityCard` badge |
| WA-08 | `WhatsappNumberService` (setWebhook) + `ConfigureWhatsappWebhookCommand` |
| NOTIF-02 | `WhatsappInterestEmail` (queued) no `escalate` |

**Coverage: 9/9 requirements mapeados ✅**