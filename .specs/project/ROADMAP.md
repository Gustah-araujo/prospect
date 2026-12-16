# Roadmap

**Current Milestone:** Fase 3 — Orquestração WhatsApp (primeira fatia: contato e conversa do agente)
**Status:** Fase 1 COMPLETE (2026-12-01); Fase 2 COMPLETE (2026-12-02); Fase 3 spec/design/tasks DONE (draft, 2026-12-16) — aguardando aprovação para execução

**Definição de MVP (2026-12-01):** MVP = Fase 1 + Fase 2 + Fase 3. O funil Kanban sozinho é commodity e não fecha o MVP — o diferencial do produto é a **orquestração de agentes de IA que qualificam e convertem leads via WhatsApp (API oficial da Meta)**, com o humano fechando o negócio.

---

## Fase 1 — MVP Fundacional

**Goal:** Um freelancer se cadastra, cadastra seus contatos e acompanha suas oportunidades em um funil Kanban até fechar.
**Target:** Critério — registrar conta → criar contato → mover oportunidade até "Ganho" funcionando ponta a ponta, com quality gates verdes.

### Features

**Autenticação** - COMPLETE

- Registro com verificação de e-mail (notifications queueables custom), login/logout com rate limit, reset de senha

**Contatos** - COMPLETE

- CRUD com dialogs, busca case-insensitive, paginação, isolamento por usuário (404-escopado)

**Funil de Oportunidades** - COMPLETE

- Kanban 5 colunas com dragula, movimentação otimista com rollback, terminal Ganho/Perdido, posição persistida

---

## Fase 2 — Agentes IA: Pré-requisitos

**Goal:** Preparar o terreno dos agentes: modelar o ciclo do lead no funil e capturar a identidade do usuário (o que ele faz, para quem, com qual tom) para os agentes saberem como representá-lo.

### Features

**Modelagem do ciclo do lead** - COMPLETE

- Evolução da Oportunidade: estágio/flags adicionais para ciclo do agente — "Não enriquecido" (recém-cadastrado, ainda sem pesquisa), enriquecido, qualificado (aprovado pelo agente), reprovado/descartado, e "Potencial" (escalado para o humano)
- Lead Não enriquecido entra no funil automaticamente ao cadastrar contato

**Configurações do Agente** - COMPLETE

- Tela de configurações por usuário: tom de conversa desejado
- Descrição do serviço do usuário (o que ele faz, diferenciais) e limites das habilidades — ex.: gestor de tráfego focado em lojas de moda e hotelaria (não oferecer serviços para outros nichos)
- Refazível a qualquer momento (não só no onboarding)

**Onboarding conversacional** - COMPLETE

- Chatbot dentro da plataforma para usuários novos: agente de onboarding pergunta sobre profissão/serviço e limites do usuário
- Simulação de conversas com leads: o usuário responde a cenários para o agente aprender o tom de conversa desejado
- Pode ser refeito a qualquer momento via Configurações

---

## Fase 3 — Orquestração WhatsApp (primeira fatia: contato e conversa)

**Goal:** O agente de IA assume o contato inicial com leads qualificados no WhatsApp (via Evolution API), responde às mensagens e decide quando escalar ao humano (interesse) ou encerrar (desinteresse).

**Spec:** `.specs/features/fase-3/spec.md` (WA-01..08, NOTIF-02) — design/tasks em `.specs/features/fase-3/`.

### Features

**Contato e conversa do agente (Evolution API)** - PLANNED (spec/design/tasks DONE)

- Botão "Contactar" no card de lead qualificado → job em background com abordagem inicial gerada pelo LLM
- Envio via Evolution API (Baileys — já integrada) com **override de telefone global** na `.env` (`WHATSAPP_PHONE_OVERRIDE`)
- Webhook de entrada (`messages.upsert`) → transcript persistido + dedup + novo turno do agente
- Agente resume a conversa e decide: responde, escala (interesse → Potencial + notificação) ou encerra (desinteresse → Perdido + Reprovado)
- Escopo D13 preservado: o agente nunca propõe, negocia valor ou fecha

**Integração WhatsApp (números + webhook)** - DONE (setup) / PLANNED (webhook)

- Conexão do número via Evolution (`WhatsappNumberService` + tela de Configurações) — DONE
- Configuração automática do webhook da Evolution por número + comando de reconfiguração — PLANNED (WA-08)
- Sem template aprovado/janela de 24h: a Evolution usa Baileys (conta comum); delay anti-spam configurável

**Agente de Enriquecimento/Qualificação** - DONE

- Job de enriquecimento para leads "Não enriquecido": pesquisa (web/Apify) e decide qualificado/reprovado/enriquecido
- Implementado em `LeadEnrichmentAgent` / `EnrichLeadJob` / `lead_enrichment_runs`

---

## Fase 4 — Produtividade (pós-MVP)

**Goal:** Reduzir fricção do uso diário e dar visão do estado do negócio.

### Features

**Notas e Timeline** - PLANNED

- Anotações por contato/oportunidade com histórico

**Dashboard** - PLANNED

- Contadores: leads novos, propostas abertas, ganhos no mês (+ métricas de conversão dos agentes)

**Importação** - PLANNED

- Importar contatos de CSV

---

## Fase 5 — Crescimento

**Goal:** Sustentar o produto como SaaS.

### Features

**Times e convites** - PLANNED
**Cobrança/assinaturas** - PLANNED
**Relatórios de funil** - PLANNED

---

## Future Considerations

- Estágios customizáveis por conta
- Inbox de chat dentro da plataforma (assumir conversas pelo Prospect via API — MVP entrega apenas notificação)
- Campos customizáveis no contato
- Exportação/API pública
- App mobile (PWA)
- Meta Business Agent como alternativa à orquestração própria (avaliar na design da Fase 3)
