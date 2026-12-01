# Fase 1 — MVP Fundacional Tasks

**Design**: `.specs/features/fase-1/design.md`
**Spec**: `.specs/features/fase-1/spec.md`
**Status**: Done — 18/18 tasks executadas e commitadas (14 commits). Gates finais: PHPUnit 51 passed · composer/npm quality · build · Cypress 26/26 · cobertura 82,63% (baseline 17,05%). Jornada J1 ponta a ponta verde.

---

## Convenções de execução

- **TDD-first**: todo task de backend escreve os feature tests ANTES do código; tasks de frontend incluem os cenários E2E da spec (co-location — tests nunca são task separado).
- **Commits**: 1 commit por task, formato `tipo(escopo): descrição` — **sem número de história** (AGENTS.local.md).
- **Ambiente**: PHP/Composer/Node apenas no container wdocker do projeto (`docker exec -w /var/www/html/prospect wdocker-phpXX-1 ...` — confirmar a versão no conf do nginx antes de executar). Host nunca roda `php`/`composer`/`npm` direto.
- **Gates**:
  - `quick` — testes da task + lint do escopo (`php artisan test --filter=<Class>` ou `npm run quality`)
  - `full` — `php artisan test` (suite inteira) + `composer quality` + `npm run quality`
  - `e2e` — full + `npx cypress run --spec <spec>` (com app rodando)
- **Sub-agentes**: tasks `[P]` rodam em paralelo (1 sub-agente por task); sequenciais rodam 1 por vez. Cada sub-agente recebe apenas a definição do seu task + CONVENTIONS.md + TESTING.md + trechos relevantes da spec/design.

---

## Execution Plan

### Phase 1: Foundation (Domínio + shared data)

```
T1 ──→ T2
T3 (paralelo)
```

### Phase 2: Auth Backend

```
T4 ──→ T5 ──→ T6
      └─(T5, T6 após T4; T6 não depende de T5)─→ T6
T4 ──→ T7
```

### Phase 3: Auth Frontend (páginas)

```
T4 ──→ T8
T6 ──→ T9
T5 ──→ T10
T4,T5,T7 ──→ T11
```

### Phase 4: Contatos

```
T1,T3 ──→ T12 ──→ T13
```

### Phase 5: Funil

```
T2,T3 ──→ T14 ──→ T15 ──→ T16
```

### Phase 6: Integração

```
T15 ──→ T17
T16,T17 ──→ T18
```

---

## Task Breakdown

### T1: Domínio Contact (migration + model + factory)

**What**: Criar migration `create_contacts_table` (user_id FK cascade, name, email/phone/company/notes nullable, softDeletes, índices user_id+name/email), model `Contact` (HasUuids, SoftDeletes, belongsTo User, hasMany Opportunity) e `ContactFactory`.
**Where**: `database/migrations/`, `app/Models/Contact.php`, `database/factories/ContactFactory.php`
**Depends on**: None
**Reuses**: `users` migration existente (FK user_id)
**Requirement**: CNT-01/02/03 (base)

**Done when**:
- [ ] Migration com FK `user_id` → `users.id` (cascadeOnDelete) + índices
- [ ] Model com `HasUuids`, `SoftDeletes`, `fillable`, relações
- [ ] Factory com estado `for(User)` e overrides
- [ ] `php artisan migrate` roda limpo (SQLite e MariaDB)

**Tests**: none (validado nos tasks T12+ — camada de schema)
**Gate**: quick (`php artisan migrate:fresh` + `php artisan test` suite existente passa)
**Commit**: `feat(contacts): contact model, migration and factory`

---

### T2: Domínio Opportunity (enum + migration + model + factory)

**What**: Criar `app/Enums/OpportunityStage.php` (`new|contacted|proposal|won|lost`, `isTerminal()`, `label()` pt-BR), migration `create_opportunities_table` (user_id FK cascade, contact_id FK restrict, title, stage string index, value decimal(12,2) nullable, position int, closed_at nullable, softDeletes, índice composto user_id+stage+position), model `Opportunity` (HasUuids, SoftDeletes, cast stage→enum, belongsTo User/Contact, `scopeForBoard`) e `OpportunityFactory`.
**Where**: `app/Enums/OpportunityStage.php`, `database/migrations/`, `app/Models/Opportunity.php`, `database/factories/OpportunityFactory.php`
**Depends on**: T1
**Reuses**: `Contact` (T1)
**Requirement**: PIPE-01/02/03 (base)

**Done when**:
- [ ] Enum com `isTerminal()` (won/lost) e `label()` em pt-BR
- [ ] FK `contact_id` → `contacts.id` com `restrictOnDelete` (contacts soft-deleta, mas garantia extra)
- [ ] Cast do enum no model; `scopeForBoard(User)` ordena por stage+position com eager-load `contact`
- [ ] Migration roda limpa

**Tests**: none (validado em T14+)
**Gate**: quick (`php artisan migrate:fresh` + suite existente)
**Commit**: `feat(opportunities): opportunity model, enum, migration and factory`

---

### T3: UserResource + shared data de auth [P]

**What**: Criar `UserResource` (id UUID, name, email, email_verified_at) e adicionar `auth.user` (UserResource ou null) ao `share()` do `HandleInertiaRequests`.
**Where**: `app/Http/Resources/UserResource.php`, `app/Http/Middleware/HandleInertiaRequests.php`
**Depends on**: None
**Reuses**: middleware existente (já tem `status`/`flash`)
**Requirement**: AUTH-01/02 (frontend precisa do user)

**Done when**:
- [ ] `UserResource` com campos do design
- [ ] `usePage().props.auth.user` disponível no frontend (null para guest)
- [ ] Regra de Resource aninhado respeitada

**Tests**: feature (assert de `/` compartilha `auth.user` com usuário autenticado e null como guest)
**Gate**: quick
**Commit**: `feat(inertia): share authenticated user via UserResource`

---

### T4: Registro backend (AUTH-01)

**What**: `RegisterRequest` (name required, email unique, password confirmed min:8), `Auth/RegisterController` (create view Inertia + store: cria User `MustVerifyEmail` → evento → `Auth::login` → redirect `verification.notice`), rotas guest `register`, e adicionar `MustVerifyEmail` ao model `User`. Configurar envio da notification de verificação em queue (ver TD5: validar comportamento built-in do Laravel 13; se não queueable por padrão, enviar com `queue()`).
**Where**: `app/Http/Requests/RegisterRequest.php`, `app/Http/Controllers/Auth/RegisterController.php`, `routes/web.php`, `app/Models/User.php`
**Depends on**: T3
**Reuses**: padrão FormRequest/controller do coding-patterns, `GuestLayout`
**Requirement**: AUTH-01

**Done when** (TDD — tests antes):
- [ ] Feature tests: registro válido cria user (sem verify) + dispara notification em queue + loga + redirect notice; e-mail duplicado/inválido → erros por campo; senha fraca → erro
- [ ] Smoke: GET /register → assertOk + assertInertia
- [ ] Notification enfileirada confirmada (TD5 resolvido e documentado no design)

**Tests**: feature
**Gate**: quick (`php artisan test --filter=Registration`)
**Commit**: `feat(auth): register endpoint with queued verification e-mail`

---

### T5: Verificação de e-mail backend (AUTH-01)

**What**: `Auth/EmailVerificationController` (notice view, verify com rota signed + throttle, resend POST com throttle), grupo de rotas `auth` (`/verify-email`, `/email/verify/{id}/{hash}`, `/email/verification-notification`) e middleware `verified` registrado. Handler do link: marca verificado + auto-login + redirect `/funnel` (fallback: redirect `/` enquanto funnel não existe — ajustar em T17).
**Where**: `app/Http/Controllers/Auth/EmailVerificationController.php`, `routes/web.php`
**Depends on**: T4
**Reuses**: rotas assinadas do framework (`->name('verification.verify')`)
**Requirement**: AUTH-01

**Done when** (TDD):
- [ ] Feature tests: link válido verifica + loga + redirect; link inválido/expirado → 403; já verificado → redirect com status; unverified acessando rota `verified` → redirect notice
- [ ] Smoke: GET /verify-email → assertOk + assertInertia
- [ ] Rota resend com throttle (429 no segundo envio imediato)

**Tests**: feature
**Gate**: quick (`--filter=EmailVerification`)
**Commit**: `feat(auth): e-mail verification flow with signed links`

---

### T6: Login/logout backend (AUTH-02)

**What**: `LoginRequest` (com throttle lockout), `Auth/LoginController` (create view, store com `attempt` + regenerate session, destroy = logout + invalidate), rotas guest `login` e `logout` (POST) no grupo `auth`.
**Where**: `app/Http/Requests/LoginRequest.php`, `app/Http/Controllers/Auth/LoginController.php`, `routes/web.php`
**Depends on**: T4
**Reuses**: `Auth::attempt`, session regeneration
**Requirement**: AUTH-02

**Done when** (TDD):
- [ ] Feature tests: credenciais válidas → session + redirect; inválidas → erro genérico único (sem enumeração); lockout após N tentativas (429); logout invalida session
- [ ] Smoke: GET /login → assertOk + assertInertia

**Tests**: feature
**Gate**: quick (`--filter=Login`)
**Commit**: `feat(auth): login and logout with rate limiting`

---

### T7: Reset de senha backend (AUTH-03) [P]

**What**: `PasswordResetController` (`request`/`email`/`reset`/`update`), `PasswordResetLinkRequest` + `NewPasswordRequest`, rotas guest (`forgot-password`, `reset-password/{token}`), resposta genérica sempre (sem enumeração), invalidação de sessões após reset.
**Where**: `app/Http/Controllers/Auth/PasswordResetController.php`, `app/Http/Requests/`, `routes/web.php`
**Depends on**: T4
**Reuses**: `Password` broker nativo
**Requirement**: AUTH-03

**Done when** (TDD):
- [ ] Feature tests: e-mail cadastrado → token enviado (queue); e-mail inexistente → MESMA resposta de sucesso; reset com token válido troca senha + invalida sessions; token inválido → erro
- [ ] Smoke: GET /forgot-password → assertOk + assertInertia

**Tests**: feature
**Gate**: quick (`--filter=PasswordReset`)
**Commit**: `feat(auth): password reset via broker`

---

### T8: Página de Registro (frontend) [P]

**What**: `Pages/Auth/Register.tsx` em `GuestLayout` com `useForm()` (name/email/password/password_confirmation), erros por campo pt-BR, redirect pós-sucesso via backend. data-cy: `name-input`, `email-input`, `password-input`, `password-confirmation-input`, `submit-button`.
**Where**: `resources/js/Pages/Auth/Register.tsx`
**Depends on**: T4
**Reuses**: `GuestLayout`, primitivas shadcn (`Input`, `Label`, `Button`), `route()` (Ziggy)
**Requirement**: AUTH-01

**Done when**:
- [ ] Form submete via `form.post(route('register'))`
- [ ] Erros Inertia renderizados abaixo dos inputs
- [ ] data-cy presentes; UI pt-BR
- [ ] `npm run quality` passa

**Tests**: e2e (cena A2 parte 1 — ver co-location: spec completa em T13)
**Gate**: quick (`npm run quality` + build de types do Vite via `npm run build` se disponível)
**Commit**: `feat(auth): register page`

---

### T9: Página de Login (frontend) [P]

**What**: `Pages/Auth/Login.tsx` em `GuestLayout` com `useForm()` (email/password), erro genérico exibido, link para register/forgot. data-cy: `email-input`, `password-input`, `submit-button`, links `to-register-link`, `to-forgot-password-link`.
**Where**: `resources/js/Pages/Auth/Login.tsx`
**Depends on**: T6
**Reuses**: idem T8
**Requirement**: AUTH-02

**Done when**:
- [ ] Submete via `form.post(route('login'))`; erro genérico visível
- [ ] Redirect autenticado→app garantido no backend (T6)
- [ ] data-cy presentes; `npm run quality` passa

**Tests**: e2e (cena A4/A5 — spec completa em T13)
**Gate**: quick
**Commit**: `feat(auth): login page`

---

### T10: Tela de verificação (notice) [P]

**What**: `Pages/Auth/VerifyEmail.tsx` — notice "verifique seu e-mail" com `flash.status` pós-reenvio, botão reenviar (POST `verification.send`, disabled durante processing), link logout. data-cy: `resend-verification-button`, `status-message`, `logout-button` (guest).
**Where**: `resources/js/Pages/Auth/VerifyEmail.tsx`
**Depends on**: T5
**Reuses**: flash `status` do HandleInertiaRequests, `GuestLayout`
**Requirement**: AUTH-01 (AC-3)

**Done when**:
- [ ] Botão reenviar dispara e mostra status pt-BR (throttle no backend já cobre)
- [ ] data-cy presentes; `npm run quality` passa

**Tests**: e2e (cena A3 — spec completa em T13)
**Gate**: quick
**Commit**: `feat(auth): e-mail verification notice page`

---

### T11: Páginas de reset de senha (frontend) + E2E A9 [P]

**What**: `Pages/Auth/ForgotPassword.tsx` (form e-mail + resposta genérica via `flash.status`) e `Pages/Auth/ResetPassword.tsx` (token hidden + password/confirmation). data-cy: `email-input`, `submit-button`, `password-input`, `password-confirmation-input`. Criar `cypress/e2e/auth.cy.js` com a cena A9 (pedido → link via `waitForVerificationLink`-like polling de Mailpit → nova senha → login). Nota: os comandos A1–A8 exigem rotas do app (T13) — A9 é independente e entra aqui.
**Where**: `resources/js/Pages/Auth/ForgotPassword.tsx`, `Pages/Auth/ResetPassword.tsx`, `cypress/e2e/auth.cy.js` (bloco A9)
**Depends on**: T7, T8, T9
**Reuses**: padrão das páginas T8/T9, polling Mailpit dos commands
**Requirement**: AUTH-03

**Done when**:
- [ ] Fluxo completo de reset navegável
- [ ] Cena A9 passa: reset via Mailpit → login com nova senha
- [ ] `npm run quality` + `php artisan test` verdes

**Tests**: e2e (A9)
**Gate**: e2e (`npx cypress run --spec cypress/e2e/auth.cy.js` + full)
**Commit**: `feat(auth): password reset pages + e2e reset flow`

---

### T12: Contatos backend vertical (CNT-01/02/03)

**What**: Slice completa: `StoreContactRequest`/`UpdateContactRequest`, `ContactResource`, `ContactPolicy` (todas as ações comparam `user_id`; authorize falho → 404), `ContactService` (create/update/delete), `ContactController` resource (`index` com busca `search` por nome/email case-insensitive + paginação, `store`, `edit`, `update`, `destroy` — sem `show`), rotas no grupo `auth+verified` (`Route::resource('contacts', ...)` com binding por uuid).
**Where**: `app/Http/Requests/`, `app/Http/Resources/ContactResource.php`, `app/Policies/ContactPolicy.php`, `app/Services/ContactService.php`, `app/Http/Controllers/ContactController.php`, `routes/web.php`
**Depends on**: T1, T3
**Reuses**: padrões de Service/FormRequest/Policy do coding-patterns
**Requirement**: CNT-01, CNT-02, CNT-03

**Done when** (TDD):
- [ ] Feature tests: criar contato (persistido com user_id, resposta via Resource UUID); validações (name required, campos nullable); listar paginado ordenado por recente; busca filtra por nome e e-mail; busca NÃO traz contato de outro usuário; editar persiste; excluir soft-delete; **cross-user por UUID → 404** (CNT-03.3)
- [ ] Smoke: GET /contacts → assertOk + assertInertia

**Tests**: feature
**Gate**: quick (`--filter=Contact`)
**Commit**: `feat(contacts): contact CRUD backend with ownership policy`

---

### T13: Contatos frontend + E2E contacts + auth core (CNT + AUTH)

**What**: `Pages/Contacts/Index.tsx` (AuthenticatedLayout: tabela shadcn + busca com `router.reload({ only })` ou query Inertia, paginação, empty state com CTA) + `Components/Contacts/ContactForm.tsx` (Dialog create/edit) + confirmação de exclusão (AlertDialog). Todos os data-cy do inventário do design. **Criar `cypress/e2e/contacts.cy.js` (C1–C6)** e **`cypress/e2e/auth.cy.js` blocos A1–A5, A7, A8** (primeiro app route protegido agora existe). Cena A6 (logout) fica para T17.
**Where**: `resources/js/Pages/Contacts/Index.tsx`, `resources/js/Components/Contacts/`, `cypress/e2e/contacts.cy.js`, `cypress/e2e/auth.cy.js`
**Depends on**: T12, T8, T9, T10
**Reuses**: `AuthenticatedLayout`, Table/Dialog/AlertDialog shadcn, `useForm()`, `assertToast`, `selectCombobox` (n/a aqui), comandos `register`/`waitForVerificationLink`
**Requirement**: CNT-01/02/03, AUTH-01/02 (E2E)

**Done when**:
- [ ] Página lista contatos reais via props (ContactResource)
- [ ] Create/edit via dialog com erros por campo; delete com confirmação
- [ ] Empty state com CTA para primeiro contato
- [ ] data-cy: `search-input`, `new-contact-button`, `contact-table`, `contact-dialog`, `contact-*-input`, `submit-button`, `edit-contact-button`, `delete-contact-button`, `confirm-delete-button`
- [ ] Cenas C1–C6 e A1–A5/A7/A8 passam; smoke C1+A1 por página

**Tests**: e2e
**Gate**: e2e (`npx cypress run --spec cypress/e2e/contacts.cy.js,cypress/e2e/auth.cy.js` + full)
**Commit**: `feat(contacts): contacts page with dialogs + e2e coverage`

---

### T14: Funil backend vertical (PIPE-01/02/03)

**What**: `StoreOpportunityRequest`/`UpdateOpportunityRequest`/`MoveOpportunityRequest` (contato validado como do usuário), `OpportunityResource` (contact aninhado com `withTrashed`), `OpportunityPolicy` (404 em cross-user), `OpportunityService` (`create` stage=new; `moveTo` transacional recalcula `position` da coluna destino, seta/limpa `closed_at` em terminal e bloqueia sair de terminal), `OpportunityController` (`index` board via `scopeForBoard` agrupado por stage, `store`, `move` PATCH, `update`, `destroy`), rotas (`/funnel`, resource opportunities `only[store,update,destroy]`, `patch .../move`).
**Where**: `app/Http/Requests/`, `app/Http/Resources/OpportunityResource.php`, `app/Policies/OpportunityPolicy.php`, `app/Services/OpportunityService.php`, `app/Http/Controllers/OpportunityController.php`, `routes/web.php`
**Depends on**: T2, T3
**Reuses**: `OpportunityStage` (T2), padrões de T12
**Requirement**: PIPE-01, PIPE-02, PIPE-03, PIPE-04

**Done when** (TDD):
- [ ] Feature tests: criar oportunidade (stage new, ownership do contato validado — contato de outro usuário falha); board retorna agrupado por stage com contato aninhado (inclusive soft-deleted); **move** persiste stage+position (ordem após 2 movimentos); entrar em won/lost seta `closed_at`; mover card terminal de volta → falha; valor decimal válido/inválido; cross-user → 404
- [ ] Smoke: GET /funnel → assertOk + assertInertia

**Tests**: feature
**Gate**: quick (`--filter=Opportunity`)
**Commit**: `feat(funnel): opportunity board backend with stage movement`

---

### T15: Funil frontend — board com dragula (PIPE-02)

**What**: Instalar `dragula` (+ types — verificar `@types/dragula`; se inexistente, declarar `d.ts` local). `Pages/Funnel/Index.tsx` (AuthenticatedLayout, board 5 colunas dos props) + `Components/Funnel/FunnelBoard.tsx` (estado local otimista, `useEffect` init dragula por coluna, drop → validar destino (não-terminal de origem terminal) → `router.patch(route('opportunities.move', ...), { stage, position }, { preserveState: true })` com rollback `onError` + toast de erro) + `StageColumn.tsx` (coluna + empty state) + `OpportunityCard.tsx` (título, contato, valor BRL formatado, `closed_at` quando terminal). data-cy do inventário (`funnel-board`, `column-*`, `opportunity-card-*`).
**Where**: `resources/js/Pages/Funnel/Index.tsx`, `resources/js/Components/Funnel/`, `resources/js/lib/format-currency.ts` (se inexistente), `package.json` (dragula)
**Depends on**: T14, T13 (shell/páginas prontas para navegar)
**Reuses**: `AuthenticatedLayout`, `assertToast` (E2E), tokens do design-system (status colors: emerald ganho / rose perdido)
**Requirement**: PIPE-02

**Done when**:
- [ ] Drag entre colunas com dragula; card move otimistamente
- [ ] PATCH persiste; refresh mostra posição correta
- [ ] Falha de rede → rollback + toast (comportamento testável via intercept)
- [ ] Card em coluna terminal não sai (drag bloqueado na UI + validado no backend T14)
- [ ] data-cy presentes; `npm run quality` passa

**Tests**: e2e (cenas F4/F5 do spec — co-locadas em T16 pois exigem dialog/form do F2 para setup)
**Gate**: quick (`npm run quality`)
**Commit**: `feat(funnel): kanban board with dragula and optimistic stage movement`

---

### T16: Form de oportunidade + E2E funnel (PIPE-01/03/04)

**What**: `Components/Funnel/OpportunityForm.tsx` (Dialog create/edit: título, Radix combobox de contatos do usuário via `selectCombobox`, valor BRL opcional) + botão excluir com AlertDialog no card. Criar `cypress/e2e/funnel.cy.js` com F1–F7 (setup cria contato+oportunidade via UI; F4 intercepta rota `opportunities.move` com `@alias` antes do reload; F5 força 500 → rollback + `assertToast`; F6 terminal).
**Where**: `resources/js/Components/Funnel/OpportunityForm.tsx`, `resources/js/Pages/Funnel/Index.tsx` (integração), `cypress/e2e/funnel.cy.js`
**Depends on**: T15
**Reuses**: Dialog/AlertDialog/Select shadcn, `selectCombobox`, `assertToast`, `ContactResource` props
**Requirement**: PIPE-01, PIPE-02 (E2E), PIPE-03, PIPE-04

**Done when**:
- [ ] Criar oportunidade via dialog → card nasce em "Novo"
- [ ] Editar (PIPE-04) persiste; excluir com confirmação
- [ ] F1–F7 passam (incl. smoke F1 do board e rollback F5)

**Tests**: e2e
**Gate**: e2e (`npx cypress run --spec cypress/e2e/funnel.cy.js` + full)
**Commit**: `feat(funnel): opportunity form dialog + e2e funnel coverage`

---

### T17: Integração do shell (sidebar, logout, raiz) + A6

**What**: Adicionar NavItems "Funil" (`/funnel`, KanbanSquare) e "Contatos" (`/contacts`, Users) ao `AppSidebar`; botão "Sair" no `AppHeader` (POST `logout`); `GET /` → redirect (`auth` → `funnel.index`, guest → `login`); **remover `Pages/Home.tsx`** e atualizar `HomeTest.php`/`home.cy.js` para refletir o redirect (smoke passa a ser por página real). Completar `auth.cy.js` com A6 (logout a partir do app).
**Where**: `resources/js/Components/AppSidebar.tsx`, `Components/AppHeader.tsx`, `routes/web.php`, `resources/js/Pages/Home.tsx` (delete), `tests/Feature/HomeTest.php`, `cypress/e2e/home.cy.js`, `cypress/e2e/auth.cy.js` (A6)
**Depends on**: T15
**Reuses**: `DynamicIcon`, estrutura de `NavItem[]`/`NavSection` existente, `data-cy="logout-button"`
**Requirement**: AUTH-02 (AC-3/4), infra

**Done when**:
- [ ] Nav ativa/função `isActive` funciona para as 2 rotas
- [ ] `/` autenticado → funil; guest → login
- [ ] Home removida sem referências quebradas; smokes atualizados e passando
- [ ] A6 passa (logout → `/login`, rota de volta bloqueada)

**Tests**: e2e (A6) + feature (smoke do redirect)
**Gate**: e2e (`cypress run --spec cypress/e2e/auth.cy.js` + full)
**Commit**: `feat(shell): sidebar navigation, header logout and root redirect`

---

### T18: Jornada crítica E2E + gates finais

**What**: Criar `cypress/e2e/jornada.cy.js` com J1 (registro único por run → verificação Mailpit → contato → oportunidade → drag até Ganho). Rodar suite completa de gates e atualizar STATE/tasks/traceability.
**Where**: `cypress/e2e/jornada.cy.js`, `.specs/features/fase-1/tasks.md` (status), `.specs/project/STATE.md`
**Depends on**: T16, T17
**Reuses**: todos os commands existentes; dados únicos `e2e-${Date.now()}@example.com`
**Requirement**: todos (validação ponta a ponta)

**Done when**:
- [ ] J1 passa completo sem depender de outro teste
- [ ] Suite Cypress inteira (`cypress run`) verde: 22 cenários + smokes
- [ ] `php artisan test` verde (feature tests de AUTH/CNT/PIPE sem deletions silenciosas)
- [ ] `composer quality` + `npm run quality` verdes
- [ ] `coverage:check` passa vs baseline
- [ ] Traceability da spec: 10/10 requisitos → Verified

**Tests**: e2e (J1)
**Gate**: e2e (suite completa)
**Commit**: `test(e2e): critical journey coverage for fase 1`

---

## Parallel Execution Map

```
Phase 1:   T1 ──→ T2        (T3 [P] independente)
Phase 2:   T4 ──→ T5        (após T4: T6, T7 [P])
Phase 3:   T8 [P] · T9 [P] · T10 [P]  (pós T4/T6/T5)  →  T11 [P]
Phase 4:   T12 ──→ T13
Phase 5:   T14 ──→ T15 ──→ T16
Phase 6:   T17 ──→ T18
```

Tasks `[P]` executáveis em paralelo (sub-agente cada): T3 · T6+T7 · T8/T9/T10 · T11.

---

## Validation

### Granularity Check

| Task | Escopo | Status |
|---|---|---|
| T1, T2 | 1 entidade (migration+model+factory coesos) | ✅ |
| T3 | 1 conceito (shared user) | ✅ |
| T4–T7 | 1 endpoint/fluxo de auth cada | ✅ |
| T8–T11 | 1 página cada | ✅ |
| T12, T14 | vertical slice de 1 domínio (requests+resource+policy+service+controller de 1 entidade) | ✅ coeso |
| T13, T15, T16 | página + componentes de 1 domínio | ✅ coeso |
| T17, T18 | 1 integração / 1 spec final | ✅ |

### Diagram-Definition Cross-Check

| Task | Depends on (body) | Diagram mostra | Status |
|---|---|---|---|
| T1 | None | raiz | ✅ |
| T2 | T1 | T1→T2 | ✅ |
| T3 | None | paralelo | ✅ |
| T4 | T3 | — (T3 implícito como base de T4) | ⚠️ seta T3→T4 omitida por clareza; adicionada na leitura | ✅ |
| T5 | T4 | T4→T5 | ✅ |
| T6 | T4 | T4→T6 | ✅ |
| T7 | T4 | T4→T7 | ✅ |
| T8 | T4 | T4→T8 | ✅ |
| T9 | T6 | T6→T9 | ✅ |
| T10 | T5 | T5→T10 | ✅ |
| T11 | T7,T8,T9 | T7/T8/T9→T11 | ✅ |
| T12 | T1,T3 | T1/T3→T12 | ✅ |
| T13 | T12,T8,T9,T10 | →T13 | ✅ |
| T14 | T2,T3 | T2/T3→T14 | ✅ |
| T15 | T14,T13 | T14→T15, T13→T15 | ✅ |
| T16 | T15 | T15→T16 | ✅ |
| T17 | T15 | T15→T17 | ✅ |
| T18 | T16,T17 | T16/T17→T18 | ✅ |

### Test Co-location Validation

| Task | Camada criada | Matriz exige | Task diz | Status |
|---|---|---|---|---|
| T1, T2 | schema/models | none (validados via T12/T14) | none | ✅ |
| T3 | controller/middleware | feature | feature | ✅ |
| T4–T7 | controllers/routes | feature | feature | ✅ |
| T8–T10 | pages | e2e (diferida p/ T13 — merge forward por dependência de rotas do app) | e2e-in-T13 | ✅ documentado |
| T11, T13, T16 | pages + e2e | e2e | e2e | ✅ |
| T12, T14 | controllers/services | feature | feature | ✅ |
| T15 | components | e2e (co-locado em T16 — setup exige form do F2) | e2e-in-T16 | ✅ documentado |
| T17 | shell/routes | feature + e2e | ambos | ✅ |
| T18 | spec e2e | e2e | e2e | ✅ |

> Diferimentos documentados (T8–T10→T13, T15→T16) seguem a regra **merge forward** da referência: os cenários E2E só se tornam executáveis quando as rotas/páginas dependentes existem — nenhum task produz código não-verificável.
