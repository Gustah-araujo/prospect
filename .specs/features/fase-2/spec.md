# Fase 2 — Agentes IA: Pré-requisitos Specification

## Problem Statement

Os agentes de IA da Fase 3 precisam de dois insumos que ainda não existem no produto: (1) um **ciclo do lead modelado** — hoje a Oportunidade só tem estágio de venda, sem noção de lead pesquisado, qualificado, reprovado ou escalado; e (2) a **identidade do usuário** — o que ele faz, para quem, com quais limites e com qual tom — para os agentes saberem como representá-lo. A Fase 2 entrega essa modelagem e essa captura, com um agente de onboarding **LLM real** que já de-risca a integração de IA antes da orquestração WhatsApp da Fase 3.

## Goals

- [x] Leads visíveis e manipuláveis numa **vista "Leads" própria** (kanban por estado do ciclo), com o funil 5 colunas intocado
- [x] Identidade do usuário capturada por **onboarding conversacional com LLM real** (pulável; alerta persistente sobre os kanbans + sistema read-only até a config completa), editável e refazível via Configurações
- [x] Integração LLM da plataforma (chave própria) isolada atrás de interface, reutilizável pela Fase 3, com custo zero em testes
- [x] Quality gates verdes (`composer quality`, `npm run quality`) + smoke test por rota/página

## Out of Scope

| Feature | Reason |
|---|---|
| Agentes rodando (job de enriquecimento, prospecção) | Fase 3 — a Fase 2 entrega o ciclo + override manual |
| WhatsApp Cloud API (webhooks, templates, janela 24h) | Fase 3 |
| Inbox de chat in-platform | D7 — conversa continua no WhatsApp do usuário |
| BYO de chave de IA por usuário | Decisão — chave da plataforma no MVP |
| Importação, notas/timeline, dashboard | Fase 4 |
| Estágios customizáveis (funil ou Leads) | D3 |
| Presets prontos de tom de conversa | Deferred — tom é aprendido no onboarding e editável |

---

## User Stories

### P1: Lead a partir do contato ⭐ MVP (LEAD-01)

**User Story**: As a user, I want to flag a contact as "enviar para os agentes" so that the lead enters the agent pipeline.

**Why P1**: Entrada do funil de leads — sem isso a vista Leads nasce vazia e os agentes da Fase 3 não têm matéria-prima.

**Acceptance Criteria**:
1. WHEN user cria contato com o checkbox "enviar para os agentes" marcado (padrão: marcado — *default confirmável*) THEN system SHALL criar uma Oportunidade em ciclo "Não enriquecido", de propriedade do usuário, com título padrão = nome do contato, **visível apenas na vista Leads** (não no funil).
2. WHEN checkbox desmarcado THEN system SHALL criar somente o contato, sem lead.
3. WHEN user edita um contato e marca a opção THEN system SHALL criar o lead se não existir lead ativo (pré-promoção) para o contato — nunca duplicar.
4. WHEN contato é criado sem alterações posteriores THEN o lead é editável como qualquer oportunidade (valor BRL opcional, vazio na criação).

**Independent Test**: Criar contato com checkbox → lead "Não enriquecido" aparece na vista Leads; criar sem checkbox → só contato.

---

### P1: Vista Leads (kanban por estado) ⭐ MVP (LEAD-02)

**User Story**: As a user, I want to see all my leads organized by agent-cycle state in a dedicated kanban so that I can follow the agent pipeline before it hits my funnel.

**Why P1**: Escolha de produto (D9) — o ciclo do agente vive fora do funil de vendas.

**Acceptance Criteria**:
1. WHEN user abre a vista Leads (nav "Leads") THEN system SHALL renderizar 4 colunas fixas — **Não enriquecido / Enriquecido / Qualificado / Reprovado** — com somente os seus leads (Policy-scoped, 404-escopado).
2. WHEN uma coluna está vazia THEN system SHALL mostrar empty state por coluna.
3. WHEN usuário não tem nenhum lead THEN system SHALL mostrar empty state com CTA apontando para a criação de contato com o checkbox.
4. WHEN card é renderizado THEN system SHALL exibir contato (nome preservado se soft-deleted — padrão Fase 1) e identificação de origem.

**Independent Test**: Feature test de isolamento cross-user; E2E smoke das 4 colunas.

---

### P1: Transições manuais do ciclo (override humano) ⭐ MVP (LEAD-03)

**User Story**: As a user, I want to move leads between cycle states by hand so that the pipeline works before agents exist — and I keep an override after they do.

**Why P1**: Sem agentes na Fase 2, o override manual é o que torna a vista utilizável de verdade na fase.

**Acceptance Criteria**:
1. WHEN user arrasta card para "Enriquecido" THEN system SHALL atualizar otimisticamente e persistir o estado (reload preserva).
2. WHEN user arrasta card para "Qualificado" THEN system SHALL **promover**: o lead sai da vista Leads e a oportunidade entra no funil na coluna "Novo" com badge "Qualificado" — transição terminal (irreversível, padrão Fase 1).
3. WHEN user arrasta card para "Reprovado" THEN system SHALL marcar como descartado, mantendo o card na coluna "Reprovado" da vista Leads, fora do funil — descarte do agente ≠ negócio perdido; terminal (irreversível — *default confirmável*).
4. WHEN persist falha THEN system SHALL reverter o update otimista e mostrar error toast (padrão Fase 1).
5. WHEN user tenta transicionar lead de outro usuário (UUID direto) THEN system SHALL retornar 404 via Policy.

**Independent Test**: Arrastar para "Qualificado" → card aparece no funil em "Novo" com badge; arrastar para "Reprovado" → fica na vista.

---

### P1: Potencial + notificação in-app ⭐ MVP (LEAD-04)

**User Story**: As a user, I want qualified deals that show interest flagged as "Potencial" with a notification so that I take over the conversation at the right moment (D7).

**Why P1**: Materializa a decisão D7 (escala para o humano) dentro da plataforma.

**Acceptance Criteria**:
1. WHEN user marca um card qualificado do funil como "Potencial" (ação no card) THEN system SHALL sinalizar com destaque visual no card e criar uma notificação in-app para o dono.
2. WHEN user abre as notificações THEN system SHALL listar não lidas (tipo Potencial + futuros), permitindo marcar como lida.
3. WHEN user tenta marcar lead de outro usuário THEN system SHALL retornar 404 via Policy.

**Independent Test**: Marcar Potencial → sino/badge mostra 1 não lida com o lead.

---

### P1: Configurações do Agente ⭐ MVP (CONF-01)

**User Story**: As a user, I want to review and edit my agent identity (service, niches, tone) so that agents represent me correctly — without redoing the whole onboarding.

**Why P1**: Fonte única da verdade da identidade do usuário; onboarding escreve aqui, usuário edita direto.

**Acceptance Criteria**:
1. WHEN user abre Configurações THEN system SHALL mostrar: descrição do serviço (o que faz + diferenciais), limites de nicho (atende/não atende), tom de conversa (resumo aprendido + exemplos de estilo das simulações) e CTA "refazer onboarding".
2. WHEN user edita e salva THEN system SHALL validar via FormRequest e persistir, retornando Resource atualizado.
3. WHEN dados são de outro usuário THEN system SHALL bloquear via Policy (404-escopado).
4. WHEN user preenche manualmente todos os campos obrigatórios e salva THEN system SHALL marcar a config como completa — e o alerta de config pendente (CONF-02) SHALL sumir dos boards.

**Independent Test**: Editar descrição do serviço → persiste e reflete na tela; preencher tudo manualmente → alerta some.

---

### P1: Alerta de config pendente sobre os kanbans ⭐ MVP (CONF-02)

**User Story**: As a user without agent config, I want a persistent alert over the kanbans so that I always know the agents aren't representing me yet — while still being able to explore the app.

**Why P1**: Com o onboarding pulável (ONB-01), o alerta é o mecanismo que garante a captura da identidade sem bloquear o uso do produto.

**Acceptance Criteria**:
1. WHEN usuário com config incompleta abre o Funil ou a vista Leads THEN system SHALL exibir alerta fixo sobre o board — **não dispensável** — com CTAs "fazer onboarding" e "preencher Configurações".
2. WHEN a config fica completa — via onboarding (ONB-01) OU preenchimento manual em Configurações (CONF-01) — THEN system SHALL remover o alerta de ambos os boards.
3. WHEN config completa é editada com dados válidos THEN system SHALL mantê-la completa (campos obrigatórios validados no FormRequest — config completa não regride a incompleta).

**Independent Test**: Usuário novo pula o onboarding → alerta sobre funil e Leads; preenche Configurações manualmente → alerta some.

---

### P1: Sistema read-only até config completa ⭐ MVP (CONF-03)

**User Story**: As a user without agent config, I want the system read-only so that no business data enters the pipeline without the identity the agents need — while I can still explore every screen.

**Why P1**: Com o onboarding pulável (ONB-01), o read-only garante que nenhum lead/contato seja criado sem a identidade do usuário — sem bloquear a navegação de exploração do produto.

**Acceptance Criteria**:
1. WHEN usuário com config incompleta navega THEN system SHALL permitir acesso a todas as telas (funil, Leads, contatos, Configurações) em modo leitura.
2. WHEN config incompleta THEN system SHALL desabilitar toda escrita sobre dados de negócio — criar/editar/excluir contatos, criar/editar/excluir/mover oportunidades e leads, marcar Potencial — com indicação visual do motivo e CTA para onboarding/Configurações.
3. WHEN usuário com config incompleta tenta escrita via requisição direta (POST/PUT/PATCH/DELETE) THEN system SHALL rejeitar no servidor (403) — o gate não é só UI.
4. WHEN config fica completa — via onboarding (ONB-01) OU manualmente (CONF-01) — THEN system SHALL reabilitar imediatamente todas as ações de escrita.
5. WHEN em modo read-only THEN a tela de Configurações SHALL permanecer editável — é o caminho de desbloqueio manual (e o onboarding permanece acessível).

**Independent Test**: Usuário pula onboarding → botões desabilitados e escrita via POST rejeitada (403); preenche Configurações manualmente → ações reabilitadas.

---

### P1: Onboarding conversacional (LLM real) ⭐ MVP (ONB-01)

**User Story**: As a new user, I want a conversational onboarding with a real agent so that my identity is captured naturally — and I can skip it to explore the product first.

**Why P1**: Captura da identidade é pré-requisito dos agentes (roadmap); LLM real de-risca a integração de IA na Fase 2 (D10). Pulável para não travar o primeiro contato com o produto.

**Acceptance Criteria**:
1. WHEN usuário sem config completa faz login THEN system SHALL abrir o chat de onboarding — **pulável** ("explorar o sistema primeiro"), sem bloquear nenhuma rota do app. **Rev. 2026-12-02:** o usuário NÃO digita a primeira mensagem — CTA "Iniciar onboarding" dispara a mensagem fixa de abertura ("Vamos começar o onboarding"); composer é textarea multiline (Enter = quebra de linha, Ctrl/Cmd+Enter = enviar).
2. WHEN conversa roda THEN o agente SHALL conduzir por LLM (chave da plataforma) perguntas sobre profissão, serviço, diferenciais e limites/nichos — dinâmicas, reagindo às respostas.
3. WHEN onboarding é concluído (entrevista + **≥3 cenários** de simulação) THEN system SHALL salvar os dados nas Configurações do Agente (CONF-01) e o alerta de config pendente (CONF-02) SHALL desaparecer. **Rev. 2026-12-02:** era "≥1 cenário".
4. WHEN user pula o onboarding THEN system SHALL manter o alerta sobre os kanbans (CONF-02) e o sistema em modo read-only (CONF-03) até a config ficar completa — via onboarding ou manualmente.
5. **Rev. 2026-12-02 (assíncrono):** WHEN turno é enviado THEN system SHALL processá-lo em queue (nunca LLM no request) com polling no frontend; WHEN a chamada do LLM falha THEN system SHALL reportar a falha e exibir erro com retry via polling (janela fechou sem nova resposta), preservando o transcript; o usuário pode pular e retomar depois (transcript persistido).
6. WHEN abuso de turno/custo THEN guardrails SHALL limitar (rate limit por conversa — detalhe na design).

**Independent Test**: Novo usuário loga → chat abre → pula → navega com alerta visível; concluir → alerta some e config populada.

---

### P1: Simulação de conversas (aprender o tom) ⭐ MVP (ONB-02)

**User Story**: As a user in onboarding, I want to rehearse lead conversations with the agent playing the lead so that it learns my desired tone.

**Why P1**: É o mecanismo de captura do tom — diferencial prometido pelo roadmap.

**Acceptance Criteria** (rev. 2026-12-02):
1. WHEN entrevista (serviço/limites) conclui THEN o agente SHALL conduzir cenários de simulação gerados por LLM. **Rev. 2 (2026-12-02, D13):** cenários **framed pós-template** ("lead respondeu ao template inicial dizendo X") em **4 arquétipos**: (a) primeira mensagem livre pós-template; (b) dúvidas pré-interesse — **incl. pergunta de preço, respondida sem negociar, remetendo detalhes ao humano**; (c) lead sem interesse (descarte educado); (d) **mensagem de escalação** quando o interesse aparece. **Cenários pós-interesse (negociação/desconto/fechamento) proibidos** — nesse ponto a conversa já pertence ao humano.
2. WHEN user responde a cada cenário THEN system SHALL armazenar as respostas como exemplos de estilo na config do agente (few-shot para a Fase 3) — cada exemplar com **id estável (uuid)**, habilitando exclusão futura.
3. WHEN ao menos **3 cenários** foram respondidos THEN o gate do `CompleteOnboarding` libera a conclusão. **Escopo (rev.):** a exigência vive SÓ nesse gate — o `isComplete()` global (CONF-03) continua exigindo apenas os 3 campos, para que remoção de exemplo nunca re-trave o app em read-only.

**Independent Test**: Responder simulação → exemplos aparecem na config (CONF-01).

---

### P1: Ajustar configurações conversacionalmente ⭐ MVP (ONB-03, rev. 2026-12-02)

**User Story**: As a user, I want to adjust a single part of my agent config (tone, niches, examples) through a chat so that I don't redo the whole onboarding to change one thing.

**Why P1**: Roadmap exige identidade editável a qualquer momento; entrada é a tela de Configurações. **Rev. 2026-12-02:** "refazer onboarding" completo não faz sentido para quem só quer mudar o tom — substituído por ajuste conversacional cirúrgico.

**Acceptance Criteria** (rev. 2026-12-02):
1. WHEN user clica "Ajustar configurações" em Configurações THEN chat abre **não-bloqueante** (app acessível) com a mensagem fixa "Vamos ajustar os meus dados de configurações" e o agente pergunta **o que** ajustar.
2. WHEN user explica a mudança THEN o agente SHALL aplicar **somente o que foi pedido** via tools granulares (descrição do serviço / nichos / tom), confirmando em pt-BR o que mudou.
3. WHEN user pede remover um exemplo de estilo THEN system SHALL excluir o exemplar pelo id (`DeleteStyleExample`); pedidos de adição usam o record existente.
4. WHEN config está incompleta THEN a rota de ajuste SHALL redirecionar ao onboarding (não se ajusta o que não existe).
5. WHEN qualquer ajuste roda THEN a config completa PERMANECE completa (lock global intacto — `isComplete()` não depende de exemplos).

**Independent Test**: Ajustar o tom via chat → só o tom muda em Configurações (demais campos intocados).

*(Histórico: ONB-03 original — "refazer onboarding" com overwrite completo — descontinuado na mesma revisão; restart, rota `/onboarding/restart` e CTA removidos.)*

---

### P2: E-mail de Potencial (NOTIF-01)

**User Story**: As a user away from the app, I want an e-mail when a lead becomes Potencial so that I don't miss the handover.

**Why P2**: Notificação in-app já cobre o MVP (LEAD-04); e-mail é redundância útil.

**Acceptance Criteria**:
1. WHEN lead é marcado Potencial THEN system SHALL enfileirar e-mail ao dono com lead/contato e link do app (queue + Mailpit, padrão Fase 1).

**Independent Test**: Marcar Potencial → e-mail no Mailpit.

---

## Edge Cases

- WHEN onboarding é interrompido (logout mid-chat) THEN system SHALL retomar de onde parou (transcript persistido) — não recomeçar do zero.
- WHEN LLM indisponível THEN user pode pular o onboarding e usar o app normalmente — o alerta (CONF-02) lembra da config pendente.
- WHEN usuário em modo read-only tenta drag no board THEN system SHALL reverter o card e apontar o alerta (UI desabilita + servidor rejeita; rollback padrão Fase 1).
- WHEN em modo read-only THEN marcar notificações como lidas SHALL permanecer permitido (não é escrita de dado de negócio).
- WHEN contato já tem lead ativo (não promovido/reprovado) THEN checkbox não cria duplicata; depois de promovido/reprovado, o mesmo contato pode gerar novo lead (*default confirmável*: 1 lead ativo por contato).
- WHEN contato com lead é soft-deleted THEN card da vista Leads mostra nome preservado (padrão Fase 1, sem cascata destrutiva).
- WHEN valor BRL é preenchido no lead THEN system SHALL aceitar apenas decimal BRL válido (padrão Fase 1).
- WHEN lead qualificado é arrastado no funil até Ganho/Perdido THEN badge "Qualificado" permanece como histórico no card.
- WHEN registro spam tenta queimar LLM THEN rate limit de turnos por conversa + rate limit de registro existente (Fase 1) limitam o custo.
- WHEN rota testing-only (`POST /_testing/agent-config`) é acessada fora de ambiente de teste THEN system SHALL abortar (404) — indisponível em produção.
- WHEN usuário desmarca o checkbox de um contato com lead existente THEN o lead NÃO é destruído (desmarcar não tem efeito retroativo).

---

## E2E Scenarios (Cypress)

**Princípios** (conforme Fase 1 e `e2e-testing`): E2E cobre jornadas críticas e interações complexas (drag-and-drop, chat, dialogs); validações/policies/404 cross-user ficam nos feature tests PHPUnit. Todo componente interativo ganha `data-cy` na criação. Sem `cy.wait(n)`.

**LLM determinístico em teste**: a integração do provider fica atrás de uma rota própria do backend; nos E2E, as chamadas ao provider são **mockadas** (`cy.intercept` no endpoint interno ou fake ligado por env), com turnos roteirizados — nunca chave real, nunca custo.

**Rota testing-only de config**: `POST /_testing/agent-config` (disponível apenas em ambiente de teste) preenche/completa a config do agente do usuário logado sem passar pelo chat. Setups de teste usam essa rota; as specs de onboarding testam o fluxo real com LLM mockado.

**Impacto na suite Fase 1 (regressão esperada)**: todo setup E2E/feature que cria usuário novo chama a rota testing-only antes de usar o app — inclusive a jornada J1 e as specs de contatos/funil. Sem chat, sem LLM.

### `leads.cy.js`

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| L1 | smoke: vista Leads renderiza com as 4 colunas fixas | LEAD-02 | `data-cy="column-nao-enriquecido"` etc. |
| L2 | cria contato com checkbox e o lead nasce em "Não enriquecido" | LEAD-01 | checkbox `data-cy="send-to-agents-checkbox"` |
| L3 | arrasta para "Enriquecido" e persiste após reload | LEAD-03 | `cy.intercept` + aguardar `@` antes do reload |
| L4 | arrasta para "Qualificado" → card entra no funil em "Novo" com badge | LEAD-03 | promoção = deixar a vista Leads |
| L5 | arrasta para "Reprovado" → terminal na vista, fora do funil | LEAD-03 | |
| L6 | marca Potencial → notificação in-app aparece | LEAD-04 | sino/badge + lista de notificações |
| L7 | alerta de config pendente aparece sobre a vista Leads e o funil; completa via Configurações → alerta some | CONF-02 | usuário com config pendente; CTAs do alerta |

### `onboarding.cy.js` (LLM mockado, turnos determinísticos)

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| O1 | smoke: chat de onboarding renderiza sem crash | ONB-01 | |
| O2 | usuário novo pula o onboarding e navega no app; alerta fica sobre os boards e ações de escrita desabilitadas | ONB-01, CONF-02, CONF-03 | CTA "explorar o sistema primeiro"; botões disabled em /funil e /leads |
| O3 | fluxo completo: entrevista + simulação respondida → config salva e alerta some | ONB-01, ONB-02, CONF-02 | turnos mockados; assert em CONF-01 |
| O4 | onboarding interrompido retoma de onde parou | ONB-01 | logout mid-chat → login → transcript preservado |
| ~~O5~~ | ~~refaz onboarding via Configurações~~ — **removido na rev. 2026-12-02** (ONB-03 virou ajuste conversacional) | — | substituído por A5/A6 abaixo |

### `adjust.cy.js` (LLM mockado — rev. 2026-12-02)

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| A5 | ajusta o tom via chat a partir das Configurações → persiste, demais campos intocados | ONB-03 | scripted fake; abertura com mensagem fixa |
| A6 | remove exemplo de estilo via chat → Configurações reflete a remoção | ONB-03 | scripted fake; `DeleteStyleExample` por id |

### `settings.cy.js`

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| S1 | smoke: Configurações renderiza | CONF-01 | |
| S2 | edita descrição do serviço → persiste | CONF-01 | |
| S3 | sistema read-only com config pendente: botões de criar contato e drag desabilitados; completa via Configurações → ações reabilitadas | CONF-03, CONF-01 | exerce o desbloqueio manual ponta a ponta |

### `jornada2.cy.js` — jornada crítica Fase 2 (referência da fase)

| # | Cenário (`it`) | Cobertura | Observações |
|---|---|---|---|
| J2 | registra → verifica e-mail → onboarding completo (mock) → cria contato com checkbox → qualifica → card no funil → marca Potencial → notificação | LEAD-01..04, CONF-02, ONB-01, ONB-02 | dados únicos por run; extensão natural da J1 |

### Resumo de cobertura por camada

- **E2E (17 cenários, rev. 2026-12-02):** vista Leads + transições por drag, promoção ao funil, Potencial + notificação, alerta de config pendente, modo read-only + desbloqueio manual, onboarding (skip/fluxo completo com 3 cenários/retomada), **ajuste conversacional (tom + remoção de exemplo)**, Configurações, jornada ponta a ponta J2, smoke por página nova (Leads, Onboarding, Configurações).
- **Feature tests PHPUnit (fora do escopo E2E):** validações (Store/Update), policies e isolamento cross-user em todas as entidades novas, máquina de estados do ciclo (transições válidas/terminais), contrato de ApiResource, gate read-only no servidor (escritas rejeitadas com config pendente em todas as rotas de negócio), guardrails de rate limit, fakes determinísticos do LLM client (custo zero), rota testing-only bloqueada fora de env de teste, e-mail enfileirado (P2).

---

## Requirement Traceability

| ID | Story | Phase | Status |
|---|---|---|---|
| LEAD-01 | P1 Lead a partir do contato | Design | Verified |
| LEAD-02 | P1 Vista Leads kanban | Design | Verified |
| LEAD-03 | P1 Transições manuais do ciclo | Design | Verified |
| LEAD-04 | P1 Potencial + notificação in-app | Design | Verified |
| CONF-01 | P1 Configurações do Agente | Design | Verified |
| CONF-02 | P1 Alerta de config pendente | Design | Verified |
| CONF-03 | P1 Sistema read-only até config | Design | Verified |
| ONB-01 | P1 Onboarding conversacional (LLM, pulável) | Design | Verified |
| ONB-02 | P1 Simulação de conversas | Design | Verified |
| ONB-03 | P1 Refazer onboarding | Design | Verified |
| NOTIF-01 | P2 E-mail de Potencial | Executed | Verified |

**Coverage:** 11 total, 11 mapped to stories, 0 unmapped ✅

---

## Success Criteria

- [x] Jornada Fase 2 ponta a ponta: registrar → onboarding → criar contato com checkbox → qualificar → funil → Potencial → notificação (J2, mockado)
- [x] Usuário novo navega por todas as telas sem config em modo read-only (escritas desabilitadas no UI e rejeitadas no servidor) até completar via onboarding OU preenchimento manual
- [x] Funil 5 colunas com **zero regressão** — suite Fase 1 verde (setups via rota testing-only)
- [x] Rota testing-only indisponível fora de env de teste (feature test)
- [x] Custo de LLM zero em testes (fakes PHPUnit + intercepts E2E); chamadas reais só em uso manual
- [x] `composer quality` + `npm run quality` verdes; smoke test por rota/página nova
- [x] UI 100% pt-BR
