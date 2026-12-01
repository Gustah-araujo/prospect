# Prospect

**Vision:** CRM de vendas para profissionais de serviço independentes, com agentes de IA que qualificam e convertem leads via WhatsApp (API oficial da Meta) — o humano fecha o negócio.
**For:** Gestores de tráfego e desenvolvedores freelance (pequenos fornecedores de serviço).
**Solves:** Leads e oportunidades espalhados em planilhas/WhatsApp — falta um lugar único para acompanhar o funil comercial de quem vende sozinho, e prospecção manual consome o tempo que deveria ir para o fechamento.

## Goals

- Permitir que um freelancer registre, acompanhe e feche oportunidades em um funil Kanban, em menos de 2 minutos por interação.
- Agentes de IA qualificam leads automaticamente (pesquisa + descarte de sem potencial) e conduzem a abordagem inicial e a conversa de conversação no WhatsApp, liberando o usuário para o fechamento.
- Cada conta vê exclusivamente seus próprios dados (multi-conta SaaS, isolamento por usuário).
- Manter a operação leve: sem cerimônia de CRM corporativo — poucos campos, fluxo direto.

## Tech Stack

**Core:**

- Backend: Laravel 13, PHP 8.3+
- Frontend: React 19 + InertiaJS 2.x + TypeScript (strict)
- UI: Tailwind v4 + shadcn/ui
- Database: MariaDB (dev: SQLite in-memory nos testes)

**Key dependencies:** Vite, PHPUnit (feature tests), Cypress (E2E), Mailpit (dev/prod de e-mail).

## Scope

**MVP = Fase 1 + Fase 2 + Fase 3 (ver ROADMAP).** O funil Kanban sozinho não fecha o MVP — o diferencial é a orquestração de agentes de IA no WhatsApp.

**Fase 1 — MVP Fundacional (COMPLETE):**

- Auth completa (registro com verificação de e-mail, login, logout, proteção de rotas)
- CRUD de Contatos/Clientes com busca
- Funil Kanban de Oportunidades com estágios fixos e drag-and-drop

**Fase 2 — Agentes IA: Pré-requisitos:**

- Ciclo do lead na Oportunidade: "Não enriquecido" → qualificado/reprovado → "Potencial"
- Configurações do Agente: tom de conversa, descrição do serviço e limites do usuário (refazível)
- Onboarding conversacional (chatbot de perguntas + simulação de conversas para aprender o tom)

**Fase 3 — Agentes IA: Orquestração WhatsApp (fecha o MVP):**

- Integração WhatsApp Cloud API da Meta (webhooks, template aprovado, customer service window de 24h — a confirmar)
- Agente de enriquecimento/qualificação (periódico; descarta leads sem potencial)
- Agente de prospecção/conversão (abordagem via template; conversa livre na janela; escala "Potencial" para o humano via notificação ou encerra como "Perdido")

**Explicitly out of scope (MVP):**

- Inbox de chat na plataforma — escala acontece via notificação; conversa continua no WhatsApp do usuário
- Times/convites/multiusuário por conta
- Notas/timeline por contato, dashboard com métricas
- Estágios customizáveis
- Integração de e-mail, importação/exportação
- Cobrança/assinaturas

## Constraints

- Técnico: qualidade obrigatória (`composer quality`, `npm run quality`), TDD-first, smoke tests por rota/página.
- Arquitetura: UUIDs em rotas, ApiResource obrigatório, FormRequests por ação, Services para lógica de negócio, Policies para autorização.
- UI em pt-BR; código em inglês.
