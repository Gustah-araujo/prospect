# State

**Last Updated:** 2026-11-30
**Current Work:** MVP redefinido — leads via CSV + agente de enriquecimento; prospecção ativa movida para futuro

---

## Recent Decisions (Last 60 days)

### AD-001: Pipeline manual antes da automação (2026-11-30)

**Decision:** M1 entrega o kanban + CRUD manual de leads + configurações, sem agente.
**Reason:** A state machine do pipeline (estados do lead) é o contrato que os agentes vão mutar; validá-la manualmente primeiro evita retrabalho de automação sobre modelo errado.
**Trade-off:** A parte "legal" (agentes) só chega no M2/M3.
**Impact:** M2 e M3 dependem diretamente da máquina de estados definida no M1.

### AD-002: v1 single-user (2026-11-30)

**Decision:** Uma conta de usuário dona do pipeline; sem multi-tenant no v1.
**Reason:** Simplifica auth, policies e escopo de dados no v1.
**Trade-off:** Migração futura para multi-usuário exigirá scoping de dados.
**Impact:** Sem tabelas de workspace/team no v1; policies triviais.

### AD-003: Mapeamento brownfield adiado (2026-11-30)

**Decision:** Não gerar os 7 docs de `.specs/codebase/` agora.
**Reason:** O código é scaffold puro sem lógica de negócio; convenções já documentadas no AGENTS.md e no skill `coding-patterns`.
**Trade-off:** Sem snapshot arqueológico do scaffold.
**Impact:** Rodar brownfield mapping quando houver código de domínio relevante.

### AD-004: WhatsApp via Meta Cloud API — template → conversa livre (2026-11-30)

**Decision:** Usar a API oficial da Meta (Cloud API). O primeiro contato é um template aprovado com variáveis (replaces) por lead; após a 1ª resposta do lead, o agente conversa livremente (janela de serviço de 24h).
**Reason:** Sem risco de ban do número e dentro das regras da Meta; o fluxo template→resposta→livre é exatamente o modelo de sessão da plataforma.
**Trade-off:** Exige conta Business/WABA, número dedicado, aprovação de template e custo por sessão de conversa.
**Impact:** M2 precisa de setup WABA + gestão de templates nas configurações; follow-ups agendados devem respeitar a janela de 24h.

### AD-005: Fonte de leads = Google Maps (cidade/estado) + enriquecimento via Instagram (2026-11-30)

**Decision:** O agente de prospecção busca leads no Google Maps, com região (cidade ou estado) escolhida pelo usuário; o Instagram enriquece os dados do lead.
**Reason:** Maps cobre negócios locais com telefone público; o perfil do Instagram dá contexto para personalizar a abordagem do agente.
**Trade-off:** Nenhuma das plataformas tem API oficial de lead gen — pode exigir provedor terceiro e há risco de ToS.
**Impact:** M3 inclui consulta por região + job de enriquecimento; verificar viabilidade/ToS antes da spec (Places API direta vs. provedor).

### AD-006: MVP sem prospecção ativa — leads via CSV (2026-11-30)

**Decision:** O MVP descarta a raspagem de fontes; o usuário importa a própria lista de leads via CSV e o agente de contato trabalha a partir dela. Prospecção ativa (Google Maps) volta ao roadmap como fase futura.
**Reason:** Tira do caminho crítico a parte mais frágil e juridicamente sensível (ToS do Google, APIs não oficiais); valida o pipeline e os agentes com uma fonte de leads controlada.
**Trade-off:** O usuário coleta os leads no MVP; sem fluxo 100% autônomo de ponta a ponta ainda.
**Impact:** M3 reescrito (CSV + enriquecimento + follow-up); kit e skills ficam como referência para a prospecção futura.

### AD-007: Fase de enriquecimento no pipeline, antes do contato (2026-11-30)

**Decision:** Novo estágio no pipeline — lead importado passa por enriquecimento (visita ao site: plataforma, pixels de tráfego, avaliações) e qualificação contra os requisitos do usuário antes de ficar "pronto para contato"; lead sem potencial vai para "descartado" com motivo. No futuro, prospecção e enriquecimento viram agentes separados.
**Reason:** Poupa a janela de conversa da Meta (cobrada por sessão) e evita o agente de contato gastar mensagens com lead ruim; sinais técnicos (WP antigo, Wix, pixel faltando) são coletáveis por HTTP/regex determinístico. Pontuação inspirada no skill houston/buscar-leads (fit + desqualificadores, sinal citado).
**Trade-off:** Estado extra na máquina de estados + mais um agente no MVP.
**Impact:** A state machine do M1 já nasce com os estados de enriquecimento; M3 inclui o agente de enriquecimento; sinais exatos e regras de corte ficam pendentes de spec.

---

## Active Blockers

(nenhum)

---

## Lessons Learned

(nenhuma ainda)

---

## Quick Tasks Completed

| #     | Description                                        | Date       | Commit | Status  |
| ----- | -------------------------------------------------- | ---------- | ------ | ------- |
| 001   | Inicializar PROJECT.md + ROADMAP.md + STATE.md     | 2026-11-30 | —      | ✅ Done |

---

## Deferred Ideas

- [ ] Prospecção ativa via Google Maps (scraper próprio em PHP atrás de `LeadSource`; kit google-maps-scraper-kit como referência/plano B) — Captured during: estudo de fontes de leads
- [ ] Enriquecimento via Instagram (perfil público do negócio) — Captured during: estudo de fontes de leads
- [ ] Separar prospecção e enriquecimento em agentes distintos — Captured during: decisão do escopo do MVP
- [ ] A/B de tom de conversa — Captured during: inicialização do roadmap

---

## Todos

- [ ] Especificar checklist de enriquecimento: sinais coletados + regras de corte configuráveis — bloqueia spec do M3
- [ ] Escolher provedor de LLM + orçamento de custo por conversa — bloqueia design do M2 e do enriquecimento
- [ ] Definir critério objetivo de "demonstrou interesse" (gatilho de escalonamento) — M2
- [ ] Setup Meta Business/WABA (número dedicado, verificação) + criação/aprovação do template de 1º contato — M2
- [ ] Pesquisar LGPD: origem/consentimento da lista importada + opt-out no primeiro contato — M2/M3

---

## Preferences

**Model Guidance Shown:** never
**Interaction:** usuário prefere responder em texto livre a formulários estruturados de perguntas
