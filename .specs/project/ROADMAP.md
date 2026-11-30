# Roadmap

**Current Milestone:** M1 — Fundação: pipeline manual
**Status:** Planning

---

## M1 — Fundação: pipeline manual

**Goal:** Usuário configura o agente e gerencia leads manualmente num kanban — valida o modelo de dados e a máquina de estados do pipeline **antes** de automatizar qualquer coisa.
**Target:** Pipeline navegável de ponta a ponta com dados criados à mão.

### Features

**Autenticação e conta do usuário** - PLANNED

- Login/registro padrão do scaffold Breeze/Inertia
- Usuário único dono do pipeline (v1)

**Tela de configurações do agente** - PLANNED

- Tom de conversa (texto livre + presets)
- Descrição do serviço oferecido
- Limites/guardrails: o que o usuário NÃO pode prometer
- Cadências de prospecção e follow-up

**Kanban de leads** - PLANNED

- Colunas = estados do pipeline (importado → em enriquecimento → pronto para contato → em conversa com agente → aguardando humano → em conversa com humano → follow-up → fechado / recusado / descartado)
- Drag-and-drop entre colunas
- Card com resumo do lead e último evento

**CRUD manual de leads** - PLANNED

- Criar/editar lead com número de WhatsApp
- Registro manual de eventos de pipeline (valida a state machine que os agentes vão usar)

---

## M2 — O agente conversa (WhatsApp)

**Goal:** Agente faz o primeiro contato via WhatsApp, responde dúvidas, apresenta a proposta e escalona para o humano quando detecta interesse.
**Target:** Uma conversa real do primeiro "olá" até o handoff humano, sem intervenção.

### Features

**Integração WhatsApp API (Meta Cloud API)** - PLANNED

- Setup WABA: número dedicado, webhook de recepção, envio de mensagens
- Vinculação mensagem ↔ lead
- 1º contato via template aprovado pela Meta com variáveis (replaces por lead)
- Após a 1ª resposta do lead: janela de serviço de 24h → agente conversa livremente
- Gestão de templates na tela de configurações

**Agente conversacional** - PLANNED

- Primeiro contato + apresentação da proposta com base nas configurações (tom, serviço, limites)
- Resposta às dúvidas iniciais dentro dos guardrails
- Detecção de interesse / recusa explícita

**Escalonamento para humano** - PLANNED

- Ao detectar interesse: move lead no kanban + notifica o usuário
- Critério de escalação configurável

**Handoff: visão da conversa** - PLANNED

- Timeline da conversa no lead
- Usuário assume e responde pela interface (ou pelo próprio WhatsApp)

---

## M3 — Leads entram, sistema qualifica e insiste

**Goal:** Usuário importa a lista via CSV; o sistema enriquece e qualifica cada lead antes do contato e mantém o pipeline aquecido com follow-up automático.
**Target:** Um CSV importado vira leads qualificados no kanban e follow-ups rodando, sem intervenção humana além do upload.

### Features

**Importação de leads via CSV** - PLANNED

- Upload com mapeamento de colunas (nome, telefone, site, ...)
- Deduplicação na entrada (telefone/site)
- Leads entram no kanban como "importado"

**Agente de enriquecimento** - PLANNED

- Visita o site do lead e coleta sinais: plataforma (WordPress antigo, Wix e similares), pixels de tráfego presentes/ausentes, avaliações, dados públicos relevantes
- Pontua contra os requisitos/limites configurados pelo usuário; lead sem potencial vai para "descartado" com motivo registrado
- Só depois do enriquecimento o lead fica "pronto para contato"

**Follow-up automático** - PLANNED

- Leads sem fechamento e sem recusa recebem follow-up em cadência configurável
- Número máximo de tentativas antes de arquivar

**Painel de execução dos agentes** - PLANNED

- Histórico de execuções (enriquecimentos, conversas, follow-ups)
- Erros visíveis (falha de API, limite atingido)

---

## Future Considerations

- Prospecção ativa de leads no Google Maps — scraper próprio em PHP atrás de `LeadSource`
- Separar prospecção e enriquecimento em agentes distintos
- Enriquecimento via Instagram (perfil público do negócio)
- Multi-usuário / multi-tenant
- Outros canais: e-mail, Instagram DM
- Analytics de funil e taxa de conversão por etapa
- Agendamento de reuniões integrado (handoff com horário marcado)
- A/B de tom de conversa

### Referências por fase (estudadas em 2026-11-30)

**Prospecção (Google Maps):**

- [google-maps-scraper-kit](https://github.com/mahanaicoach/google-maps-scraper-kit) — engine Python + Chrome headless com REST API local (AGPL-3.0, licença comercial disponível). Referência principal de know-how: consent wall, user-agent para obter `review_count`, backoff em rate-limit, `--grid` + dedupe por `place_id` para passar do cap de ~120/busca, crawl do site do negócio por HTTP+regex. **Plano B:** rodar como sidecar Docker e integrar via REST (comercial license se modificado ou servido em SaaS).
- [bungkust/google-maps-scraper](https://github.com/bungkust/bungkust-skills) — skill Playwright (~50 resultados/busca, sem API key). Escopo: uso interativo/manual (ex.: o próprio agente de código monta uma lista pontual para importar); não é para produção.

**Enriquecimento/qualificação:**

- [houston/buscar-leads](https://www.skillsdirectory.com/skills/gethouston-buscar-leads-houston) — skill de workflow para agente conversacional (Composio + Firecrawl; não usar como engine). Conceito já absorvido pelo agente de enriquecimento (AD-007): playbook com desqualificadores duros, fit VERDE/AMARELO/VERMELHO e "cada lead cita o sinal que o trouxe".
- [google-maps-scraper-kit](https://github.com/mahanaicoach/google-maps-scraper-kit) — o flag `--tech` (detecção de Meta Pixel, Google Ads tag, CMS — WordPress/Wix/Shopify —, mobile-friendly, `intent_score`) e o crawl de e-mails/sociais por HTTP+regex são exatamente a classe de sinais que o agente de enriquecimento coleta; o código serve de referência direta de implementação em qualquer linguagem.

---

## Pendências que bloqueiam specs

1. **Provedor de LLM** + orçamento por conversa (M2 e enriquecimento do M3)
2. **Critério de "demonstrou interesse"** (M2) — gatilho objetivo de escalonamento
3. **Setup Meta Business/WABA** + aprovação do template de 1º contato (M2)
4. **Checklist de enriquecimento** (M3) — lista exata de sinais coletados + regras de corte configuráveis
5. **LGPD** — origem/consentimento da lista importada + opt-out no primeiro contato (M2/M3)
