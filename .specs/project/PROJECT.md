# Prospect

**Vision:** CRM de vendas simples e sem atrito para profissionais de serviço independentes.
**For:** Gestores de tráfego e desenvolvedores freelance (pequenos fornecedores de serviço).
**Solves:** Leads e oportunidades espalhados em planilhas/WhatsApp — falta um lugar único para acompanhar o funil comercial de quem vende sozinho.

## Goals

- Permitir que um freelancer registre, acompanhe e feche oportunidades em um funil Kanban, em menos de 2 minutos por interação.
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

**v1 (Fase 1 — MVP Fundacional):**

- Auth completa (registro com verificação de e-mail, login, logout, proteção de rotas)
- CRUD de Contatos/Clientes com busca
- Funil Kanban de Oportunidades com estágios fixos e drag-and-drop

**Explicitly out of scope (v1):**

- Times/convites/multiusuário por conta
- Notas/timeline por contato
- Dashboard com métricas
- Estágios customizáveis
- Integração de e-mail, importação/exportação
- Cobrança/assinaturas

## Constraints

- Técnico: qualidade obrigatória (`composer quality`, `npm run quality`), TDD-first, smoke tests por rota/página.
- Arquitetura: UUIDs em rotas, ApiResource obrigatório, FormRequests por ação, Services para lógica de negócio, Policies para autorização.
- UI em pt-BR; código em inglês.
