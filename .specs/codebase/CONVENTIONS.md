# Conventions

Fonte completa: `AGENTS.md` na raiz + skill `coding-patterns` (carregar sempre antes de codar).

- **UUIDs** em todas as rotas/IDs expostos — nunca auto-increment
- **ApiResource obrigatório** — toda resposta de controller passa por Resource
- **FormRequests por ação** (StoreXRequest, UpdateXRequest) — nunca validação inline
- **Services** para lógica de negócio — não em controllers/models
- **Inertia puro** — shared data (user, status, flash) no HandleInertiaRequests; resto via props; mutações via useForm()
- **Domain folders** para Pages/Components; hooks em hooks/; utils em lib/
- **shadcn/ui** em components/ui/ — instalar via `npx shadcn@latest add`, nunca editar
- **Feature tests apenas** (PHPUnit); Cypress para E2E
- **Smoke tests obrigatórios** — 1 PHPUnit por rota GET (assertOk + assertInertia) + 1 Cypress por página principal
- **data-cy** para E2E (ex.: `data-cy="submit-button"`) — adicionar ao criar componente
- **UI em pt-BR, código em inglês**
- Commits sem número de história (AGENTS.local.md)
- PRs de agentes sempre DRAFT
- TDD-first: teste antes da implementação
