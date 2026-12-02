# Roadmap

**Current Milestone:** Fase 3 — Agentes IA: Orquestração WhatsApp (fecha o MVP)
**Status:** Fase 1 COMPLETE (2026-12-01); Fase 2 COMPLETE (2026-12-02) — próximo passo: spec da Fase 3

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

## Fase 3 — Agentes IA: Orquestração WhatsApp (fecha o MVP)

**Goal:** Agentes de IA atuando no ciclo comercial completo via API oficial da Meta (Cloud API): qualificar leads, abordar via WhatsApp e converter ou encerrar — escalando para o humano no momento certo.

### Features

**Integração WhatsApp Cloud API (Meta)** - PLANNED

- Conexão da conta WhatsApp Business do usuário (Cloud API), webhooks para mensagens recebidas/status
- Mensagens fora da janela de conversa somente via template aprovado na Meta; conversa livre apenas dentro da customer service window (24h após resposta do lead — duração exata a confirmar na design)
- Respeitar opt-in, messaging limits e políticas da Meta

**Agente de Enriquecimento/Qualificação** - PLANNED

- Job agendado/acionado periodicamente para leads "Não enriquecido": pesquisa o lead (empresa/persona) e classifica como qualificado ou descarta educadamente
- Descarte antecipado de leads sem potencial de conversão, conforme perfil de serviço do usuário (Configurações)

**Agente de Prospecção/Conversão** - PLANNED

- Envia abordagem inicial aos leads qualificados usando template aprovado na Meta
- Após resposta do lead, conversa livre dentro da janela de 24h para tentar converter
- Lead demonstra interesse → marca como "Potencial", notifica o usuário e escala a conversa para o humano (conversa continua fora da plataforma, no WhatsApp do usuário)
- Lead recusa → agente agradece educadamente, encerra a conversa e move o lead para "Perdido"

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
