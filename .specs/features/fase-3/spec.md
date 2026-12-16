# Fase 3 — Orquestração WhatsApp Specification

## Problem Statement

O produto já qualifica leads (Fase 2) e já conecta o número WhatsApp do usuário (Evolution API), mas **ninguém fala com o lead**. A Fase 3 (primeira fatia) fecha a lacuna: o usuário clica **"Contactar"** no card de um lead qualificado e um **agente de IA** assume o contato inicial no WhatsApp, responde às mensagens do lead e decide, a cada resposta, se **escala o lead ao humano** (interesse) ou **encerra com educação** (desinteresse) — tudo em background, com o usuário apenas acompanhando o estado no funil.

## Goals

- [x] Botão **"Contactar"** no card de lead qualificado, disparando um **job em background** com a abordagem inicial gerada pelo agente
- [x] Envio de mensagens via **Evolution API** com **override de telefone** global na `.env` (todo envio vai para o mesmo número)
- [x] **Webhook de entrada** da Evolution que persiste o transcript, deduplica e dispara novos turnos do agente
- [x] **Agente de conversa** que resume o histórico e decide a cada resposta: responde, escala (interesse) ou encerra (desinteresse)
- [x] **Escalação por interesse** → `is_potential` + notificação; **encerramento por desinteresse** → Perdido + Reprovado
- [x] Estado da conversa visível no funil (badge/status no card)
- [x] Qualidade: `composer quality` + `npm run quality` verdes, smoke test por rota/página, custo de LLM zero em testes

## Out of Scope

| Feature | Reason |
|---|---|
| Inbox de chat in-platform | D7 — a conversa continua no WhatsApp do usuário |
| Viewer de transcript dentro do app | Deferred — o resumo fica persistido para auditoria |
| Template aprovado na Meta / Cloud API | A Evolution usa Baileys (conta comum) — sem aprovação |
| Janela de 24h / teto de turnos / daily cap | Decisão — sem limites nesta fase (config `null` para o futuro) |
| Múltiplos números por usuário com roteamento | Deferred — usa o primeiro número conectado |
| Plantão humano in-platform | Deferred |
| Negociação, proposta, fechamento | D13 — o agente nunca faz isso; escala ao humano |

---

## User Stories

### P1: Contactar lead qualificado ⭐ MVP (WA-01)

**User Story**: As a user, I want to click "Contactar" on a qualified lead so that my AI agent starts the WhatsApp conversation for me.

**Why P1**: É a entrada do fluxo — sem isso nenhum lead é contactado.

**Acceptance Criteria**:
1. WHEN um card de **lead qualificado** (não terminal, com telefone ou override configurado e ainda sem conversa) é renderizado THEN system SHALL exibir a ação **"Contactar"**.
2. WHEN a ação é clicada THEN system SHALL criar a conversa (`queued`), despachar `StartWhatsappContactJob` e retornar ao funil com toast de confirmação — **sem** chamar LLM nem HTTP no request.
3. WHEN o job roda THEN o agente SHALL gerar a **abordagem inicial** (serviço + tom + exemplares de estilo) e enviá-la via Evolution; a conversa passa a `active`.
4. WHEN não há telefone nem override, OU não há número WhatsApp conectado, OU já existe qualquer conversa THEN a ação SHALL estar indisponível, com indicação do motivo.
5. WHEN lead de outro usuário é contactado (UUID direto) THEN system SHALL retornar 404.

**Independent Test**: Clicar "Contactar" → conversa criada + job enfileirado + mensagem inicial enviada (fake).

---

### P1: Envio via Evolution com override de telefone ⭐ MVP (WA-02)

**User Story**: As a user, I want the agent's messages to go through my connected WhatsApp number — and, in test, always to one fixed number.

**Why P1**: Sem o envio não existe conversa; o override é o que permite testar com segurança.

**Acceptance Criteria**:
1. WHEN uma mensagem é enviada THEN system SHALL normalizar o número (E.164/JID) e chamar `EvolutionClient::sendText` na instância do usuário.
2. WHEN `WHATSAPP_PHONE_OVERRIDE` está preenchido THEN **todo** envio SHALL ir para esse número, e o `target_jid` da conversa SHALL ser esse número (não o do contato).
3. WHEN a Evolution falha THEN a mensagem NÃO SHALL ser persistida como enviada; o erro SHALL ser reportado e a conversa marcada `failed`.
4. WHEN o envio é bem-sucedido THEN system SHALL persistir o `WhatsappMessage` outbound (`from_me = true`, `message_key` da API).

**Independent Test**: Enviar com override → a Evolution (fake) recebe o número do override; sem override → recebe o número do contato.

---

### P1: Webhook de respostas do lead ⭐ MVP (WA-03)

**User Story**: As a user, I want the agent to react to the lead's replies automatically.

**Why P1**: É o que transforma o contato em uma conversa.

**Acceptance Criteria**:
1. WHEN a Evolution entrega `messages.upsert` em `POST /webhooks/evolution` THEN system SHALL validar o token (`X-Webhook-Token`) e processar o evento.
2. WHEN o evento é de uma mensagem **do lead** (não `fromMe`, não grupo/status) THEN system SHALL persistir o inbound no transcript (dedup por `message_key`; duplicata → 200 sem reprocessar) e despachar `ProcessWhatsappTurnJob` para a conversa ativa correspondente.
3. WHEN a conversa correspondente não existe/está encerrada THEN system SHALL responder 200 sem despachar turno (evento é apenas registrado ou ignorado).
4. WHEN o token está ausente/incorreto OU não configurado THEN system SHALL responder 401/404 (fail-closed) e não processar nada.
5. WHEN a instância é desconhecida THEN system SHALL responder 200 sem efeitos (log).

**Independent Test**: POST de webhook com token válido → inbound persistido + job enfileirado; token inválido → 401; duplicata → sem segundo job.

---

### P1: Agente de conversa (resume e decide) ⭐ MVP (WA-04)

**User Story**: As an agent, I want to read the conversation and decide each turn so that I keep the conversation natural and stop at the right moment.

**Why P1**: É o cérebro da fase — a decisão de escalar/parar.

**Acceptance Criteria**:
1. WHEN um turno roda THEN o agente SHALL receber o contexto do lead, a `AgentConfig` (serviço, nichos, tom, exemplares) e o transcript recente, e decidir entre **responder**, **escalar** ou **encerrar**.
2. WHEN decide responder THEN SHALL chamar `SendWhatsappMessage` (máx. 1 por turno) e a conversa permanece `active`.
3. WHEN o LLM falha THEN o erro SHALL ser reportado, a conversa NÃO avança de estado e o lock de turno é liberado.
4. WHEN o escopo for respeitado THEN o agente NUNCA apresenta proposta, negocia valor ou fecha negócio (D13) — dúvida de preço é respondida sem negociar e remetida ao humano.

**Independent Test**: Turno com scripted fake → mensagem respondida (ou decisão) conforme o roteiro; falha do LLM → lock liberado.

---

### P1: Escalação por interesse ⭐ MVP (WA-05)

**User Story**: As a user, I want to be notified the moment a lead shows interest so that I take over the conversation.

**Why P1**: Materializa D7 na conversa (o humano assume).

**Acceptance Criteria**:
1. WHEN o agente detecta **interesse** THEN SHALL marcar a oportunidade como **Potencial** (`is_potential = true` + notificação in-app), marcar a conversa como `escalated` e **parar** de enviar mensagens.
2. WHEN a conversa está `escalated` THEN respostas posteriores do lead NÃO disparam novos turnos.
3. WHEN a oportunidade é escalada THEN a notificação SHALL ser criada para o dono (reuso do fluxo de Potencial).

**Independent Test**: Scripted "interesse" → `is_potential = true` + conversa `escalated` + notificação criada + sem novos turns.

---

### P1: Encerramento por desinteresse ⭐ MVP (WA-06)

**User Story**: As a user, I want the agent to politely close a conversation with a lead that is not interested and stop contacting it.

**Why P1**: Evita insistência e limpa o funil.

**Acceptance Criteria**:
1. WHEN o agente detecta **desinteresse** THEN SHALL enviar uma despedida educada (opcional), marcar a oportunidade como **Perdido** (`stage = lost`, `closed_at`) **e** **Reprovado** (`lead_status = reprovado` + `lead_reason`), marcar a conversa como `rejected` e **parar**.
2. WHEN a oportunidade é encerrada THEN ela SHALL sair do funil (Perdido) e ficar na vista Leads na coluna **Reprovado**.
3. WHEN a conversa está `rejected` THEN respostas posteriores NÃO disparam novos turnos.

**Independent Test**: Scripted "sem interesse" → card sai do funil, aparece em Reprovado na vista Leads, conversa `rejected`.

---

### P1: Estado da conversa no funil ⭐ MVP (WA-07)

**User Story**: As a user, I want to see at a glance whether my agent is talking to a lead, escalated it, or closed it.

**Why P1**: Sem visibilidade o usuário não confia no agente.

**Acceptance Criteria**:
1. WHEN o card do funil é renderizado THEN SHALL exibir o **estado da conversa** (contatando / em conversa / potencial) quando houver conversa.
2. WHEN a conversa é encerrada como reprovado THEN o card SHALL sair do funil (já coberto por WA-06) e o estado SHALL refletir `reprovado` na vista Leads.
3. WHEN a config do agente está pendente THEN a ação "Contactar" SHALL estar desabilitada (gate read-only CONF-03).

**Independent Test**: Contactar → badge "Em conversa"; escalar → badge "Potencial".

---

### P1: Configuração do webhook por número ⭐ MVP (WA-08)

**User Story**: As a user connecting my WhatsApp number, I want the platform to register the webhook automatically so that replies flow without manual setup.

**Why P1**: Sem o webhook a Evolution não avisa o app.

**Acceptance Criteria**:
1. WHEN um número é conectado com sucesso THEN system SHALL configurar o webhook da instância na Evolution (`POST /webhook/set/{instance}`) apontando para `WHATSAPP_WEBHOOK_URL` com o token e os eventos de mensagem.
2. WHEN o webhook é reconfigurado (comando) THEN system SHALL atualizar a URL/token de todas as instâncias conectadas.
3. WHEN a configuração do webhook falha THEN o erro SHALL ser reportado sem desfazer a conexão do número.

**Independent Test**: Conectar número → `EvolutionClient::setWebhook` chamado com a URL/token; comando reconfigura instâncias existentes.

---

### P2: Notificação por e-mail de interesse (NOTIF-02)

**User Story**: As a user away from the app, I want an e-mail when a lead shows interest in the WhatsApp conversation.

**Why P2**: A notificação in-app (WA-05) já cobre o MVP; o e-mail é redundância.

**Acceptance Criteria**:
1. WHEN um lead é escalado por interesse THEN system SHALL enfileirar um e-mail ao dono (fila + Mailpit, padrão Fase 1).

**Independent Test**: Escalar → e-mail no Mailpit.

---

## Edge Cases

- WHEN a Evolution entrega um evento de mensagem **enviada pelo próprio app** (`fromMe = true`) THEN system SHALL ignorar (não tratar como resposta do lead).
- WHEN a Evolution entrega um evento de **grupo** ou `status@broadcast` THEN system SHALL ignorar.
- WHEN chega uma mensagem de mídia (imagem/áudio/documento) THEN system SHALL registrar o tipo e usar um marcador textual no transcript (ex.: `<imagem>`), sem baixar o arquivo.
- WHEN o override está ativo e **duas conversas** estão ativas no mesmo `target_jid` THEN o webhook escolhe a **mais recente** e registra a ambiguidade em log.
- WHEN o webhook chega **antes** do job de contato gravar a conversa como `active` THEN o lock/estado `queued` evita turno concorrente; a mensagem fica registrada e o próximo turno a considera.
- WHEN um número é **removido** (soft/hard) com conversas ativas THEN as conversas não recebem novos turns (instância não encontrada).
- WHEN o lead responde após a conversa `escalated`/`rejected` THEN nenhum turno é disparado (o humano assumiu).
- WHEN a Evolution está indisponível durante o webhook THEN a entrega falha no lado da Evolution (retry dela); o app não perde mensagens já entregues.
- WHEN o token do webhook não está configurado THEN todas as chamadas são rejeitadas (fail-closed) — nunca processar sem autenticação.

---

## E2E Scenarios (Cypress)

**Princípios** (Fase 1 + `e2e-testing`): E2E cobre a jornada crítica e interações complexas; validações, políticas e edge cases ficam nos feature tests PHPUnit. Todo componente interativo ganha `data-cy` na criação. Sem `cy.wait(n)`.

**Determinismo**: `EVOLUTION_FAKE=true` (EvolutionClient em memória) + `AI_WHATSAPP_FAKE=true` (`ScriptedWhatsappAgent` com roteiro por palavra-chave) + rota testing-only `POST /testing/whatsapp/webhook` para injetar a resposta do lead. Zero LLM, zero Evolution real.

### `whatsapp-contact.cy.js`

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| W1 | smoke: funil renderiza e o card qualificado mostra "Contactar" | WA-01, WA-07 | `data-cy="card-contact-button"` |
| W2 | clica "Contactar" → conversa criada e card passa a "Em conversa" | WA-01, WA-02, WA-07 | job via queue worker; fake do Evolution |
| W3 | injeta resposta de interesse via webhook → card fica "Potencial" e notificação aparece | WA-03, WA-04, WA-05 | `cy.request` na rota testing-only; bell/badge |
| W4 | injeta resposta de desinteresse → card sai do funil e o lead vai para "Reprovado" | WA-03, WA-04, WA-06 | vista Leads reflete |
| W5 | override de telefone: o envio usa o número do override | WA-02 | assert no fake (via rota testing-only de introspecção) ou log |
| W6 | botão "Contactar" desabilitado quando a config do agente está pendente | WA-07 | gate CONF-03 |

### `jornada3.cy.js` — jornada crítica da fase

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| J3 | registra → verifica → config completa → contato → qualifica → "Contactar" → agente envia → webhook de interesse → Potencial + notificação | WA-01..05 | dados únicos por run; extensão natural da J2 |

### Resumo de cobertura por camada

- **E2E (7 cenários):** botão/estado no funil, contato inicial, loop de conversa (interesse e desinteresse), override, gate pendente, jornada ponta a ponta J3, smoke.
- **Feature tests PHPUnit (fora do E2E):** validações e policies, isolamento cross-user, contrato de ApiResource, segurança do webhook (token/fail-closed), dedup, resolução de conversa, transições de estado, override (com/sem), falha do LLM (lock liberado), falha da Evolution, comando de reconfiguração, rota testing-only bloqueada fora de teste.

---

## Requirement Traceability

| ID | Story | Phase | Status |
|---|---|---|---|
| WA-01 | P1 Contactar lead qualificado | Design | Verified |
| WA-02 | P1 Envio via Evolution com override | Design | Verified |
| WA-03 | P1 Webhook de respostas | Design | Verified |
| WA-04 | P1 Agente de conversa | Design | Verified |
| WA-05 | P1 Escalação por interesse | Design | Verified |
| WA-06 | P1 Encerramento por desinteresse | Design | Verified |
| WA-07 | P1 Estado da conversa no funil | Design | Verified |
| WA-08 | P1 Configuração do webhook por número | Design | Verified |
| NOTIF-02 | P2 E-mail de interesse | Design | Verified |

**Coverage:** 9 total, 9 mapped to stories, 0 unmapped ✅

---

## Success Criteria

- [x] Jornada J3 ponta a ponta: contato qualificado → "Contactar" → agente envia → resposta do lead → interesse (Potencial + notificação) OU desinteresse (Perdido + Reprovado)
- [x] Override de telefone: com `WHATSAPP_PHONE_OVERRIDE` todo envio vai para o número fixo
- [x] Webhook seguro: sem token válido nada é processado; duplicata não reprocessa
- [x] Escopo D13 respeitado: o agente nunca propõe/negocia/fecha
- [x] `composer quality` + `npm run quality` verdes; smoke test por rota/página nova
- [x] Custo de LLM zero em testes (fakes PHPUnit + scripted agent E2E)
- [x] UI 100% pt-BR