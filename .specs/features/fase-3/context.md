# Fase 3 Context — Orquestração WhatsApp

**Gathered:** 2026-12-16
**Spec:** `.specs/features/fase-3/spec.md`
**Status:** Draft — aguardando aprovação

---

## Feature Boundary

A Fase 3 (primeira fatia) entrega o **ciclo de contato WhatsApp do agente com o lead qualificado**: um botão **"Contactar"** no card do funil dispara um job em background que roda o **agente de conversa** e envia a abordagem inicial via **Evolution API**; a Evolution entrega por **webhook** as respostas do lead, que disparam novos turnos em background onde o agente **resume a conversa e decide** — responde, **escala por interesse** (Potencial + notificação) ou **encerra por desinteresse** (Perdido + Reprovado).

**Não** entrega: inbox de chat in-platform (a conversa continua no WhatsApp do usuário), viewer completo do transcript, template aprovado na Meta (a Evolution usa Baileys — conta comum, sem aprovação de template), roteamento entre múltiplos números, importação de contatos.

**Escopo de atuação do agente (D13, herdado):** contato inicial, esclarecimento pré-interesse, descarte educado e mensagem de escalação. **Nunca** propõe, negocia valor ou fecha — nesse ponto a conversa pertence ao humano.

---

## Implementation Decisions

### Gateway WhatsApp: Evolution API (não Cloud API da Meta)

- A Evolution API **já está integrada** ao projeto (`EvolutionClient`, tela de números, commit `fc9c507`) e a instância roda em `evolution-api:8080` (v2.3.8, Baileys). A Fase 3 se apoia nela em vez da Cloud API da Meta.
- **Consequência:** não há template pré-aprovado nem janela de customer service obrigatória (regras da Cloud API). O agente pode conduzir a conversa livremente — mas isso **não** remove o limite de escopo (D13).
- **Risco de anti-spam:** Baileys é protocolo de conta comum; envio em massa pode aumentar chance de bloqueio. Mitigação: delay entre mensagens configurável e volume baixo nos testes.

### Contato inicial

- **Botão "Contactar"** somente em cards de **lead qualificado** (`lead_status = qualificado`) com telefone (ou override configurado) e ainda sem nenhuma conversa (o modelo é 1:1).
- A **abordagem inicial é gerada pelo LLM** (serviço + tom + exemplares de estilo da `AgentConfig`), não é template fixo.
- O clique dispara `StartWhatsappContactJob` em background — nunca uma chamada LLM/HTTP no request.

### Webhook de entrada

- A Evolution entrega `messages.upsert` para `POST /webhooks/evolution` (token compartilhado no header).
- O `WhatsappWebhookService` resolve instância → `WhatsappNumber` → usuário → conversa por `target_jid`, persiste o inbound (dedup por `message_key`) e despacha `ProcessWhatsappTurnJob`.
- **Segurança:** token (`X-Webhook-Token`) + fail-closed (sem token configurado → 404) + rate limit.

### Agente de conversa

- `WhatsappConversationAgent` (`Agent, Conversational, HasTools`) com `RemembersConversations`; instruções carregam contexto do lead, `AgentConfig` e o transcript recente.
- Ferramentas: `SendWhatsappMessage` (responde), `MarkInterested` (escala), `MarkRejected` (encerra).
- Cada resposta do lead = um turno; o agente decide a cada turno quando parar.

### Override de telefone

- `WHATSAPP_PHONE_OVERRIDE` **global** na `.env`: todo envio vai para esse número, independente do telefone do contato.
- O número **real** de destino é persistido em `target_jid` (com o override já aplicado) — é a chave de resolução do webhook.
- **Várias conversas** no mesmo número são permitidas; o webhook escolhe a conversa ativa mais recente do `target_jid` (ambiguidade aceitável em teste, registrada em log).

### Limites de conversa

- **Sem janela de tempo e sem teto de turnos** nesta primeira fase (decisão do usuário). O agente decide quando parar.
- As chaves `WHATSAPP_MAX_TURNS` / `WHATSAPP_DAILY_CAP` existem no config como `null` (ilimitado) para uso futuro — não são aplicadas.
- O lock de turno (`pending_since`) permanece para evitar turns concorrentes na mesma conversa.

### Escalação e encerramento

- **Interesse** → reusa `LeadCycleService::markPotential` (flag `is_potential` + notificação in-app + e-mail P2); conversa `escalated`; agente para de mandar mensagem.
- **Desinteresse** → `stage = lost` **e** `lead_status = reprovado` (com `closed_at` + `lead_reason`); conversa `rejected`; o card sai do funil e fica na vista Leads como reprovado. Precisa de caminho próprio (não reusa `transition`, que rejeita lead terminal).

---

## Defaults flagged (assumidos — confirmar na revisão)

- **Um número WhatsApp por usuário** é escolhido (o primeiro `connected`); múltiplos números ficam para depois.
- **Sem telefone e sem override** → botão "Contactar" desabilitado com orientação ("Conecte um número no WhatsApp nas Configurações").
- **Uma conversa por oportunidade, nunca reaberta** — `opportunity_id` é único; um segundo clique em "Contactar" (inclusive após `escalated`/`rejected`/`failed`) é recusado.
- **`is_potential` já marcado** → `markPotential` não duplica a flag; a notificação pode repetir (aceitável por enquanto).
- **Sem `Expired`**: conversa sem resposta permanece `active` indefinidamente (consequência de "sem limites").

---

## Agent's Discretion

- Formato exato das instruções do agente e dos exemplares de estilo usados.
- Texto e tom das mensagens geradas (o LLM decide, dentro do escopo D13).
- Número máximo de mensagens por turno (1 por padrão).
- Detalhes visuais do badge/estado no card.
- Estratégia de normalização de telefone (comparação pelos últimos dígitos).

---

## Specific References

- `EvolutionClient` (`app/Services/EvolutionClient.php`) — base para `sendText`/`setWebhook`/`getWebhook`.
- `ProcessAgentChatTurn` / `ChatPendingService` — padrão de turno assíncrono + lock de janela.
- `LeadEnrichmentAgent` / `LeadEnrichmentService` — molde de agente + orquestração de run.
- `LeadCycleService` — transições do ciclo e `markPotential`.
- `ScriptedOnboardingAgent` — molde de fake E2E env-gated.
- `OpportunityCard` / `OpportunityResource` — onde o botão e o estado entram.
- `WhatsappNumberService` / `WhatsappNumber` — onde o webhook é configurado.

---

## Deferred Ideas

- Viewer de conversa (transcript) dentro da plataforma.
- Janela de 24h / teto de turnos / daily cap (config já existe como `null`).
- Múltiplos números por usuário com roteamento por nicho/horário.
- Plantão humano in-platform (assumir a conversa pelo app).
- Templates pré-aprovados (só faria sentido migrando para a Cloud API).