# Handoff

**Date:** 2026-12-01
**Feature:** Fase 2 — Agentes IA: Pré-requisitos
**Task:** T12 (Potencial + notificações) — cancelado limpo; árvore íntegra no T11

## Completed ✓

- **T1–T11** (Fases A + B + C-parcial), commits `962bec7` → `4e60b06`:
  - laravel/ai ^1.4 + provider `opencode` (padrão fin, D11) + `HasConversations`
  - Modelagem: `LeadCycleStatus`, `lead_status`/`is_potential`, `agent_configs`, `notifications` table, factories/scopes
  - Gate read-only (`agent.config` middleware 403 + shared props) e testing routes `/testing/*` + `cy.completeAgentConfig()`
  - Settings (CONF-01) + alerta pendente (CONF-02) + disables no UI (CONF-03)
  - `OnboardingAgent` + 3 tools; chat com `ScriptedOnboardingAgent` (E2E determinístico); redirects pós-login
  - Checkbox "Enviar para os agentes" (LEAD-01); backend de transições + promoção (LEAD-03); kanban Leads + badge (LEAD-02)
- **122 feature tests** (851 assertions), **40/40 E2E**, `composer quality` + `npm run quality` verdes
- Migrations aplicadas ao dev DB; `OPENCODE_API_KEY=dummy` no `.env` local

## In Progress

- Nenhum — T12 abortado antes de escrever qualquer arquivo

## Pending

1. **T12** — re-despachar sub-agente (escopo em `.specs/features/fase-2/tasks.md`; incluir teste do guard T10: null `lead_status` → 422)
2. **T13 [P] T14** — e-mail queued de Potencial (P2) `[P]` jornada J2 + suite Cypress completa
3. **T15** — gates finais, `coverage:check --update`, STATE/ROADMAP/spec → Verified
4. Pós-implementação: chave real da assinatura opencode-go no `.env` local (D11 — usuário providencia)

## Blockers

- Nenhum técnico. Nota de infra: model default dos sub-agentes (`opencode-go/mimo-v2.5`) indisponível — usar override `model: opencode-go/glm-5.3`

## Context

- Branch: `master`; remote `origin` (github-gustah) — tudo commitado e pushed no fim da sessão
- Uncommitted: nenhum (após o commit de handoff)
- Related: `.specs/features/fase-2/tasks.md` (Progress Log task-a-task com commits), STATE.md D9–D11, design.md (decisões técnicas)
