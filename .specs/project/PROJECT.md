# Prospect

**Vision:** Um agente autônomo de prospecção de clientes que contacta leads via WhatsApp, conduz a conversa inicial (tira dúvidas, apresenta a proposta) e escalona para o humano assim que o lead demonstra interesse. O usuário acompanha todo o pipeline num kanban web e controla o comportamento do agente numa tela de configurações.

**For:** Prestadores de serviço e profissionais que dependem de captação constante de clientes e não têm tempo para prospecção manual.

**Solves:** O alto custo de tempo de procurar leads, fazer o primeiro contato e responder as mesmas dúvidas iniciais repetidamente — o agente faz isso diariamente e só entrega ao humano conversas com interesse real.

## Goals

- **Qualificação automática na entrada:** lead importado sai enriquecido e pontuado no kanban, pronto para contato — sem triagem manual do usuário
- **Escalonamento confiável:** toda conversa com interesse detectado aparece para o humano agir em minutos
- **Zero over-promessa:** o agente nunca vende algo fora dos limites configurados pelo usuário (guardrails de escopo do serviço)
- **Follow-up consistente:** leads que não fecharam mas não recusaram recebem follow-up automático em cadência configurável

## Tech Stack

**Core:**

- Framework: Laravel 13 (PHP 8.3+)
- Frontend: React 19 + InertiaJS 2.x + TypeScript (strict) + shadcn/ui + Tailwind v4
- Database: MariaDB (dev/test: SQLite in-memory)
- Queue: queue worker do Laravel (já provisionado no `docker-compose.prod.yml`)

**Key dependencies:**

- API de WhatsApp: **Meta Cloud API oficial** — 1º contato por template aprovado com variáveis (replaces); após a 1ª resposta do lead, agente conversa livremente na janela de serviço de 24h
- Fonte de leads (MVP): **importação via CSV** feita pelo usuário
- Enriquecimento: inspeção do site do lead (HTTP + regex; headless opcional) + LLM para pontuação
- Provedor de LLM para os agentes conversacionais (pendente)
- Testing: PHPUnit (feature) + Cypress (E2E)

## Scope

**v1 includes:**

- **Tela de configurações do agente:** tom de conversa, descrição do serviço oferecido, limites do que o usuário consegue entregar (guardrails anti-over-promessa), cadência de prospecção e follow-up
- **Importação de leads via CSV:** usuário sobe a própria lista de leads; mapeamento de colunas e deduplicação na entrada
- **Agente de enriquecimento:** antes do contato, visita o site do lead e coleta sinais (plataforma do site — WordPress antigo, Wix e similares —, pixels de tráfego presentes/ausentes, avaliações, dados públicos relevantes); aplica os requisitos do usuário e corta leads sem potencial, registrando o motivo
- **Agente de contato via WhatsApp API:** primeiro contato, resposta às dúvidas iniciais, apresentação da proposta, continuação da conversa enquanto o lead responde
- **Detecção de interesse e escalonamento:** ao identificar interesse, transfere a conversa para o usuário (com notificação)
- **Kanban de leads:** cartões representam cada lead em seu estado do pipeline (importado → em enriquecimento → pronto para contato → em conversa com agente → aguardando humano → em conversa com humano → follow-up → fechado / recusado / descartado)
- **Follow-up automático:** mensagens de reativação para leads que não fecharam e não recusaram

**Explicitly out of scope:**

- **Prospecção ativa (raspagem de fontes):** busca de leads no Google Maps e enriquecimento via Instagram ficam para fase futura
- Multi-usuário / multi-tenant (v1 é uma conta de usuário dona do pipeline)
- Outros canais de contato (e-mail, Instagram DM, telefone)
- Analytics e relatórios avançados de funil
- Integração com CRMs externos
- App mobile nativo

## Constraints

- **API de WhatsApp (Meta Cloud API):** 1º contato exige template aprovado pela Meta (conta Business/WABA + número dedicado); conversa livre só dentro da janela de 24h após resposta do lead — o fluxo do agente depende disso
- **Origem da lista é o usuário:** na importação via CSV, a base legal do dado é responsabilidade de quem importa — a tela de importação deve deixar isso claro; opt-out continua obrigatório no contato
- **Enriquecimento depende de sites acessíveis:** sinais técnicos vêm do HTML público; site bloqueando bots ou inexistente limita a qualificação (lead pode seguir com pontuação incompleta)
- **Custo variável:** cada conversa consome LLM + mensagens de API (conversas de marketing são cobradas por sessão); cadências precisam ser configuráveis
- **LGPD / base legal:** prospecção ativa via WhatsApp exige cuidado com consentimento e opt-out — revisar antes do M3
