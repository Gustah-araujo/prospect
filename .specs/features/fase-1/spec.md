# Fase 1 — MVP Fundacional Specification

## Problem Statement

Gestores de tráfego e devs freelance administram leads e propostas em planilhas e conversas soltas de WhatsApp, sem visão do funil e perdendo follow-ups. A Fase 1 entrega o ciclo completo: entrar na conta, cadastrar contatos e arrastar oportunidades até o fechamento.

## Goals

- [ ] Cadastro → verificação → login funcionando ponta a ponta
- [ ] CRUD de contatos com busca e isolamento por usuário
- [ ] Funil Kanban com drag-and-drop persistindo a movimentação
- [ ] Quality gates verdes (composer/npm quality + smoke tests por rota/página)

## Out of Scope

| Feature | Reason |
|---|---|
| Times/convites | Decisão D1 — multi-conta individual na Fase 1 |
| Notas/timeline | Fase 2 |
| Dashboard de métricas | Fase 2 |
| Estágios customizáveis | D3 — estágios fixos no código |
| Integração de e-mail/WhatsApp | Fase futura |
| Importação/exportação | Fase 2 |
| Cobrança | Fase 3 |

---

## User Stories

### P1: Registro com verificação de e-mail ⭐ MVP (AUTH-01)

**User Story**: As a visitor, I want to create an account and verify my e-mail so that I can access my own CRM.

**Why P1**: Porta de entrada do SaaS multi-conta (D1, D4); comandos Cypress já existem aguardando.

**Acceptance Criteria**:
1. WHEN visitor submits valid registration (nome, e-mail único, senha + confirmação) THEN system SHALL create the account, send a verification e-mail (via queue) and log the user in with an unverified state.
2. WHEN user opens the verification link (signed, expiring) THEN system SHALL mark the e-mail as verified and redirect to the app.
3. WHEN unverified user tries to access app routes THEN system SHALL be redirected to the verification notice screen.
4. WHEN registration has invalid data or duplicate e-mail THEN system SHALL re-show the form with field-level errors in pt-BR.

**Independent Test**: Registrar via Cypress (`register` command) → confirmar e-mail no Mailpit → acessar o app.

---

### P1: Login e logout ⭐ MVP (AUTH-02)

**User Story**: As a registered user, I want to log in and out so that my data stays private.

**Acceptance Criteria**:
1. WHEN user submits correct credentials on /login THEN system SHALL start a session and redirect to the funnel.
2. WHEN credentials are wrong THEN system SHALL show a generic auth error (no user enumeration).
3. WHEN user logs out THEN system SHALL invalidate the session and redirect to /login.
4. WHEN anonymous user hits any app route THEN system SHALL redirect to /login.
5. WHEN authenticated user hits /login or /register THEN system SHALL redirect to the app.

**Independent Test**: Login/logout via Cypress; acesso anônimo redireciona.

---

### P2: Reset de senha (AUTH-03)

**User Story**: As a user who forgot the password, I want to reset it via e-mail so that I regain access.

**Acceptance Criteria**:
1. WHEN user requests reset for a registered e-mail THEN system SHALL send a signed reset link (queued) with generic success feedback either way.
2. WHEN user opens the link with a valid token and submits new password THEN system SHALL update the password and invalidate previous sessions.

**Independent Test**: Fluxo via Mailpit + nova senha faz login.

---

### P1: Criar contato ⭐ MVP (CNT-01)

**User Story**: As a user, I want to register a contact (client/lead) so that I can track my business relationships.

**Acceptance Criteria**:
1. WHEN user submits valid contact (nome obrigatório; e-mail, telefone, empresa, notas opcionais) THEN system SHALL persist it owned by the current user and show it in the list.
2. WHEN required fields are missing THEN system SHALL show field-level errors (StoreContactRequest).
3. WHEN contact is created THEN system SHALL return it as ContactResource (UUID id).

**Independent Test**: Feature test asserts persistence + Resource shape; E2E asserts the list shows the new contact.

---

### P1: Listar e buscar contatos ⭐ MVP (CNT-02)

**User Story**: As a user, I want to list my contacts and search by name/e-mail so that I can find people quickly.

**Acceptance Criteria**:
1. WHEN user opens the contacts page THEN system SHALL list only their contacts (paginated) ordered by most recent.
2. WHEN user searches THEN system SHALL filter by nome or e-mail (case-insensitive), scoped to their own contacts only.
3. WHEN list is empty THEN system SHALL show an empty state with CTA to create the first contact.

**Independent Test**: Seed de 2 usuários com contatos → busca de um não traz do outro.

---

### P1: Editar e excluir contato ⭐ MVP (CNT-03)

**User Story**: As a user, I want to edit and delete a contact so that my data stays accurate.

**Acceptance Criteria**:
1. WHEN user edits a valid contact THEN system SHALL persist changes and re-render the updated data.
2. WHEN user confirms deletion THEN system SHALL soft-delete the contact.
3. WHEN user attempts to edit/delete another user's contact (direct UUID) THEN system SHALL return 404 via Policy (no existence leak).

**Independent Test**: Feature test cross-user; E2E edita e exclui com confirmação.

---

### P1: Criar oportunidade ⭐ MVP (PIPE-01)

**User Story**: As a user, I want to create an opportunity linked to a contact so that I can track a deal.

**Acceptance Criteria**:
1. WHEN user submits valid opportunity (título obrigatório; contato obrigatório de sua lista; valor BRL opcional) THEN system SHALL persist it in the "Novo" stage, owned by the user.
2. WHEN contato informado não pertence ao usuário THEN validation SHALL fail (404/403 — sem leak).
3. WHEN fields are invalid THEN system SHALL show field-level errors (StoreOpportunityRequest).

**Independent Test**: Feature test de criação + ownership; E2E cria card no board.

---

### P1: Funil Kanban ⭐ MVP (PIPE-02)

**User Story**: As a user, I want to see my opportunities as a Kanban board (Novo → Contatado → Proposta → Ganho / Perdido) so that I have a clear view of my funnel.

**Acceptance Criteria**:
1. WHEN user opens the funnel THEN system SHALL render 5 fixed columns with only their opportunities, each showing título, contato e valor.
2. WHEN a column has no cards THEN system SHALL show an empty state per column.
3. WHEN user drags a card to another column THEN the UI SHALL update optimistically and persist the new stage via API-like route; refresh keeps the position.
4. WHEN drag fails to persist THEN system SHALL roll back the optimistic update and show error toast.

**Independent Test**: E2E arrasta um card e recarrega — estágio persiste.

---

### P1: Fechar / excluir oportunidade ⭐ MVP (PIPE-03)

**User Story**: As a user, I want to mark an opportunity as Ganho or Perdido (or delete it) so that the funnel reflects reality.

**Acceptance Criteria**:
1. WHEN user drops a card into Ganho or Perdido THEN system SHALL persist the terminal stage (with timestamp de fechamento) and prevent moving it back to an open stage via drag.
2. WHEN user deletes an opportunity THEN system SHALL remove it from the board after confirmation.
3. WHEN user attempts to modify another user's opportunity THEN system SHALL return 404 via Policy.

**Independent Test**: Feature tests de terminal stage + ownership; E2E fecha e exclui.

---

### P2: Editar oportunidade (PIPE-04)

**Acceptance Criteria**:
1. WHEN user edits título/valor/contato THEN system SHALL persist and re-render the card.
2. WHEN contato substituído não pertence ao usuário THEN validation SHALL fail.

**Independent Test**: Feature test.

---

## Edge Cases

- WHEN unverified user tries any app action THEN system SHALL block with the verification notice (AUTH-01.3).
- WHEN contact with linked opportunities is deleted THEN system SHALL keep the opportunity visible (contato soft-deleted → card mostra nome preservado) — sem cascata destrutiva na Fase 1.
- WHEN user drags card while offline/failed request THEN system SHALL revert to previous column and toast the error.
- WHEN value is entered THEN system SHALL accept only valid BRL decimal; empty = sem valor.
- WHEN two users register the same e-mail THEN only the first succeeds.
- WHEN user owns zero contacts and opens funnel THEN creation of opportunity SHALL prompt/inform that a contact is needed first.

---

## E2E Scenarios (Cypress)

**Princípios** (conforme `e2e-testing`): E2E cobre apenas jornadas críticas, fluxos de auth e interações complexas de UI (drag-and-drop, dialogs, Radix combobox). Validações, policies e regras de negócio ficam nos feature tests PHPUnit — nunca duplicar em ambas as camadas. Todo componente interativo ganha `data-cy="kebab-case"` no momento da criação. Sem `cy.wait(n)` fixo; sempre aguardar condição observável.

**Specs em `cypress/e2e/`**, 4-space indent, comentários em inglês, `it` lê como especificação.

### `auth.cy.js` — habilita comandos prontos `register`, `getVerificationLink`, `waitForVerificationLink`

| # | Cenário (`it`) | Cobertura | Observações de infra |
|---|---|---|---|
| A1 | smoke: páginas de registro e login renderizam sem crash | AUTH-01, AUTH-02 | landmarks (`main`) apenas |
| A2 | registra conta, verifica e-mail via Mailpit e entra no app | AUTH-01 | `register` + `waitForVerificationLink` (polling Mailpit); toast de sucesso via `assertToast` |
| A3 | usuário não verificado é direcionado à tela de aviso de verificação | AUTH-01 | acessa rota do app antes de clicar no link |
| A4 | faz login com credenciais válidas e vai ao funil | AUTH-02 | `data-cy="email-input"`, `data-cy="password-input"`, `data-cy="submit-button"` |
| A5 | mostra erro genérico para credenciais inválidas | AUTH-02 | sem enumeração de usuário (texto único para senha/e-mail errados) |
| A6 | faz logout e volta ao login | AUTH-02 | |
| A7 | visitante anônimo em rota do app é redirecionado ao login | AUTH-02 | `cy.visit('/contatos')` → `cy.url().should('match', /\/login/)` |
| A8 | usuário autenticado em /login ou /register é redirecionado ao app | AUTH-02 | |
| A9 | (P2) reset de senha: pede link, redefine via Mailpit e loga com a nova senha | AUTH-03 | polling Mailpit; nova senha entra no fluxo completo |

### `contacts.cy.js`

| # | Cenário (`it`) | Cobertura | Observações de infra |
|---|---|---|---|
| C1 | smoke: página de contatos renderiza sem crash | CNT-02 | |
| C2 | cria contato e ele aparece na listagem | CNT-01 | formulário com `data-cy` por campo; sucesso via `assertToast` |
| C3 | busca filtra a lista por nome e por e-mail | CNT-02 | digitação aguardando resultado observável, sem sleep |
| C4 | lista vazia mostra empty state com CTA para o primeiro contato | CNT-02 | usuário novo da sessão |
| C5 | edita contato e a listagem reflete a mudança | CNT-03 | |
| C6 | exclui contato após confirmação e ele sai da listagem | CNT-03 | dialog de confirmação (Radix), aguardar unmount |

Isolamento entre contas, validações de campo e 404 cross-user: **feature tests PHPUnit** (CNT-01/02/03), não E2E.

### `funnel.cy.js`

| # | Cenário (`it`) | Cobertura | Observações de infra |
|---|---|---|---|
| F1 | smoke: board renderiza com as 5 colunas fixas | PIPE-02 | `main` + colunas com `data-cy="column-novo"` etc. |
| F2 | cria oportunidade e o card nasce em "Novo" | PIPE-01 | contato criado no setup do teste (UI ou seed); Radix combobox via `selectCombobox` |
| F3 | coluna sem cards mostra empty state | PIPE-02 | |
| F4 | arrasta card para outra coluna e a posição persiste após reload | PIPE-02 | critério central; interceptar a rota de movimentação (`cy.intercept(...).as(...)`) e aguardar `@` antes do reload |
| F5 | rollback otimista quando a movimentação falha | PIPE-02.4 | `cy.intercept` com status 500 forçado → card volta à coluna original + `assertToast` de erro |
| F6 | solta card em "Ganho" e ele vira terminal (não volta para estágio aberto) | PIPE-03 | assert de timestamp de fechamento visível no card |
| F7 | exclui oportunidade após confirmação | PIPE-03 | dialog de confirmação |

Movimentação para outro usuário, validação de valor BRL e contato inexistente: **feature tests PHPUnit** (PIPE-01/02/03), não E2E.

### `jornada.cy.js` — jornada crítica de ponta a ponta

| # | Cenário (`it`) | Cobertura | Observações de infra |
|---|---|---|---|
| J1 | novo usuário: registra → verifica e-mail (Mailpit) → cria contato → cria oportunidade → arrasta até "Ganho" | AUTH-01, CNT-01, PIPE-01, PIPE-02, PIPE-03 | o teste de referência do MVP; todos os passos com dados únicos por run (`e2e-${Date.now()}@example.com`); nenhuma dependência de outro teste |

### Resumo de cobertura por camada

- **E2E (22 cenários):** auth completo, CRUD visível de contatos, drag-and-drop + persistência + rollback, terminal stages, jornada ponta a ponta, smoke por página (5 páginas: register, login, contatos, funil, aviso de verificação).
- **Feature tests PHPUnit (fora do escopo E2E):** validações (Store/Update requests), policies e isolamento cross-user, edge cases (valor BRL inválido, contato inexistente, e-mail duplicado), contratos de ApiResource, e-mails enfileirados.

---

## Requirement Traceability

| ID | Story | Phase | Status |
|---|---|---|---|
| AUTH-01 | P1 Registro + verificação | Implement | Verified |
| AUTH-02 | P1 Login/logout | Implement | Verified |
| AUTH-03 | P2 Reset de senha | Implement | Verified |
| CNT-01 | P1 Criar contato | Implement | Verified |
| CNT-02 | P1 Listar/buscar contatos | Implement | Verified |
| CNT-03 | P1 Editar/excluir contato | Implement | Verified |
| PIPE-01 | P1 Criar oportunidade | Implement | Verified |
| PIPE-02 | P1 Funil Kanban | Implement | Verified |
| PIPE-03 | P1 Fechar/excluir oportunidade | Implement | Verified |
| PIPE-04 | P2 Editar oportunidade | Implement | Verified |

**Coverage:** 10 total, 10 mapped, 0 unmapped ✅ — verificados por 51 feature tests (PHPUnit) + 26 cenários E2E (Cypress, suite completa verde) + jornada J1 ponta a ponta.

---

## Success Criteria

- [ ] Jornada completa: registrar → verificar → criar contato → criar oportunidade → mover até Ganho, em < 5 min
- [ ] Zero vazamento de dados entre contas (testes cross-user em todos os models)
- [ ] `composer quality` + `npm run quality` verdes; smoke test por rota/página
- [ ] UI 100% pt-BR
