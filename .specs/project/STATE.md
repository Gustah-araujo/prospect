# State

## Decisions

- **D1 — Modelo de usuário (2026-11-30):** SaaS multi-conta; cada usuário vê apenas seus dados. Isolamento via user_id nas tabelas + Policies. Sem times na Fase 1.
- **D2 — Escopo da Fase 1 (2026-11-30):** Auth + Contatos (CRUD) + Funil Kanban com estágios fixos e drag-and-drop. Sem notas/dashboard/estágios custom.
- **D3 — Estágios do funil (2026-11-30):** Fixos no código (Novo, Contatado, Proposta, Ganho, Perdido); Ganho/Perdido são terminais. Customização fica para fase futura.
- **D4 — Registro (2026-11-30):** Registro aberto com verificação de e-mail (comandos Cypress de register + Mailpit já existem aguardando).

## Blockers

(nenhum)

## Lessons

- Mapeamento brownfield (2026-11-30): código é boilerplate limpo — só existe `GET /` (Home vazia), User padrão e infra de qualidade. Comandos Cypress `register`/Mailpit prontos aguardando rotas de auth.

## Todos

- [x] Aprovar spec da Fase 1 (`.specs/features/fase-1/spec.md`)
- [x] Design da Fase 1 (`.specs/features/fase-1/design.md`) — aprovado (dragula confirmado pelo usuário)
- [x] Tasks da Fase 1 (`.specs/features/fase-1/tasks.md`) — 18 tasks, aguardando aprovação
- [ ] Executar Phase 1 (T1–T3)

## Deferred Ideas

- Estágios customizáveis, campos custom, integração WhatsApp — ver ROADMAP Future Considerations.

## Preferences

- (nenhuma registrada)
