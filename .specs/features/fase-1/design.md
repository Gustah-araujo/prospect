# Fase 1 — MVP Fundacional Design

**Spec**: `.specs/features/fase-1/spec.md`
**Status**: Draft

---

## Architecture Overview

Monolito Laravel + Inertia puro, sem API REST separada. Auth construída com primitivos nativos do `laravel/framework` (Auth facade, `MustVerifyEmail`, Password broker, URLs assinadas) — nenhum starter kit/package. Todo domínio nasce já multi-conta: `user_id` em toda tabela de negócio + Policy por model. Mutações via Inertia (`useForm()` para formulários, `router.patch` com `preserveState` para o drag-and-drop).

```mermaid
graph TD
    subgraph Browser
        P[Pages Inertia<br/>Auth / Contacts / Funnel]
    end
    subgraph Laravel
        R[routes/web.php<br/>guest: auth · app: auth+verified]
        C[Controllers<br/>Auth* · ContactController · OpportunityController]
        FQ[FormRequests<br/>Store/Update per action]
        S[Services<br/>ContactService · OpportunityService]
        POL[Policies<br/>ContactPolicy · OpportunityPolicy]
        RES[ApiResources<br/>User · Contact · Opportunity]
        Q[(Queue worker<br/>e-mails de verificação/reset)]
        DB[(MariaDB)]
    end
    P -->|Inertia visit / useForm / router.patch| R
    R --> C
    C --> FQ --> S --> DB
    C -.-> POL
    C --> RES --> P
    S -.->|notifications ShouldQueue| Q -->|Mailpit SMTP| P
```

### Fluxo de autenticação (registro → verificação → login)

```mermaid
sequenceDiagram
    actor V as Visitante
    participant Reg as RegisterController
    participant U as User (MustVerifyEmail)
    participant Q as Queue
    participant M as Mailpit
    participant B as Browser

    V->>Reg: POST /register (nome, email, senha)
    Reg->>Reg: RegisterRequest valida (email unique)
    Reg->>U: cria User (HasUuids, email_verified_at = null)
    Reg->>Q: sendEmailVerificationNotification()
    Q->>M: VerifyEmail (link assinado, exp 60min)
    Reg-->>B: login automático + redirect /verify-email (notice)
    B->>M: usuário abre o e-mail
    B->>Reg: GET /email/verify/{id}/{hash} (signed)
    Reg->>U: marca email_verified_at, auto-login
    Reg-->>B: redirect /funnel
    Note over B,Reg: link reutilizado → 403 (already verified → redirect com status)
```

### Fluxo de drag-and-drop no funil (PIPE-02.4 rollback)

```mermaid
sequenceDiagram
    actor U as Usuário
    participant K as FunnelBoard (estado local)
    participant I as router.patch
    participant C as OpportunityController@move
    participant S as OpportunityService

    U->>K: solta card na coluna X
    K->>K: move card otimistamente (estado local)
    K->>I: PATCH /opportunities/{uuid}/move {stage, position}
    I->>C: request autenticado
    C->>S: moveTo(Opportunity, stage, position)
    alt sucesso
        S-->>C: persistido (stage + position + closed_at se terminal)
        C-->>K: 200 (preserveState, sem reload)
    else falha (validação/500/offline)
        I-->>K: onError
        K->>K: reverte à coluna original + toast de erro
    end
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
|---|---|---|
| `AuthenticatedLayout` | `resources/js/Layouts/AuthenticatedLayout.tsx` | wrapper de todas as telas do app (contatos, funil) |
| `GuestLayout` | `resources/js/Layouts/GuestLayout.tsx` | wrapper de register/login/forgot/reset/verify-email |
| `AppSidebar` | `resources/js/Components/AppSidebar.tsx` | adicionar itens "Funil" e "Contatos" em `NavItem[]` |
| `HandleInertiaRequests` | `app/Http/Middleware/` | shared `auth.user` (UserResource), `status`, `flash` — já pronto |
| `App/Support/Toast` + `use-flash-toasts` | `app/Support/`, `hooks/` | feedback de sucesso/erro (assertToast no E2E) |
| Primitivas shadcn (~20) | `Components/ui/` | dialog, form inputs, select, table, card, alert-dialog (confirmação) |
| Comandos Cypress `register`/Mailpit | `cypress/support/commands.js` | habilitar assim que as rotas existirem |
| `DynamicIcon` | `Components/DynamicIcon.tsx` | ícones dos itens de nav |

### Integration Points

| System | Integration Method |
|---|---|
| Queue worker (prod) | notifications de verificação/reset via `ShouldQueue` (validar comportamento built-in na implementação — ver Tech Decisions TD5) |
| Mailpit | SMTP padrão do `.env` — sem mudança |
| Ziggy | `route()` em todos os links/redirects do frontend |
| MariaDB/SQLite | migrations únicas — sem diferença dev/teste |

---

## Components

### Backend

#### `app/Http/Controllers/Auth/*`
- **Purpose**: ciclo de auth completo com views Inertia
- **Location**: `app/Http/Controllers/Auth/`
- **Controllers** (action controllers — exceção consciente à convenção de resource controllers; auth não é CRUD):
  - `RegisterController` — `create` (view), `store` (RegisterRequest → cria user → evento → auto-login → redirect `/verify-email`)
  - `LoginController` — `create` (view), `store` (LoginRequest com `ensureIsNotRateLimited`, `attempt`), `destroy` (logout → invalidação de sessão)
  - `PasswordResetController` — `request` (view), `email` (Password::sendResetLink, resposta genérica), `reset` (view com token), `update` (NewPasswordRequest → broker reset → invalidate sessions)
  - `EmailVerificationController` — `notice` (view), `verify` (rota signed `verify` do framework), `resend` (POST, rate-limited)
- **Dependencies**: `Auth`, `Password` broker, events, `LoginRequest` (com lockout por rate limit)
- **Reuses**: `GuestLayout`, flash `status` do HandleInertiaRequests

#### `app/Http/Controllers/ContactController`
- **Purpose**: resource controller completo (index/show/store/create/edit/update/destroy) para contatos
- **Interfaces**: `index(): InertiaResponse` (props: `contacts` paginado + filtro `search`), `store(StoreContactRequest): RedirectResponse`, `update(UpdateContactRequest): RedirectResponse`, `destroy(Contact): RedirectResponse` (Policy `delete`)
- **Dependencies**: `ContactService`, `ContactResource`, policies
- **Reuses**: padrão de resource controller do `coding-patterns`

#### `app/Http/Controllers/OpportunityController`
- **Purpose**: resource controller de oportunidades + ação extra `move` para o Kanban
- **Interfaces**:
  - `index(): InertiaResponse` — board completo: `opportunities` agrupados por stage (com `contact` eager-loaded via `withTrashed`)
  - `store(StoreOpportunityRequest): RedirectResponse` — nasce em `stage = new`
  - `move(MoveOpportunityRequest, Opportunity): RedirectResponse` — `preserveState`, retorno JSON-like via Inertia parcial (sem reload)
  - `update`, `destroy` — padrão, com Policy
- **Dependencies**: `OpportunityService`, `OpportunityResource`
- **Reuses**: `ContactResource` (nested — regra de Resource aninhado)

#### `app/Enums/OpportunityStage`
- **Purpose**: estágios fixos do funil (decisão D3)
- **Location**: `app/Enums/OpportunityStage.php`
- **Interface**: `enum OpportunityStage: string { New, Contacted, Proposal, Won, Lost }` + `isTerminal(): bool` (`Won`, `Lost`), `label(): string` (pt-BR para UI)
- **Reuses**: padrão de enums do `coding-patterns`

#### `app/Services/ContactService` / `app/Services/OpportunityService`
- **Purpose**: regra de negócio fora de controllers/models
- **Interfaces**:
  - `ContactService::create(User, array): Contact` · `update(Contact, array): Contact` · `delete(Contact): void` (soft delete)
  - `OpportunityService::create(User, array): Opportunity` · `moveTo(Opportunity, OpportunityStage, int): Opportunity` (recalcula `position` da coluna destino em transação; seta `closed_at` ao entrar em estágio terminal e limpa ao sair) · `update` · `delete`
- **Dependencies**: `DB` (transactions), enums
- **Reuses**: padrão de Services do `coding-patterns`

#### Policies: `app/Policies/ContactPolicy`, `app/Policies/OpportunityPolicy`
- **Purpose**: isolamento multi-conta (D1) — toda ação compara `model->user_id === $user->id`
- **Nota**: `viewAny` não precisa de policy (queries já são escopadas por `auth()->user()->contacts()`); cross-user direto por UUID → 404 (`authorize` falho → `abort(404)` sem leak — edge case da spec)
- **Reuses**: padrão de Policies do `coding-patterns`

#### FormRequests
| Request | Ação | Regras principais |
|---|---|---|
| `RegisterRequest` | registro | `name required max:255`, `email required email unique:users`, `password required confirmed min:8` |
| `LoginRequest` | login | `email required`, `password required` (+ throttle lockout) |
| `PasswordResetLinkRequest` / `NewPasswordRequest` | reset | padrão do broker (`email`, `token` + `password confirmed`) |
| `StoreContactRequest` / `UpdateContactRequest` | contatos | `name required max:255`; `email/phone/company` nullable (`max:255`); `notes` nullable string |
| `StoreOpportunityRequest` / `UpdateOpportunityRequest` | oportunidades | `title required max:255`, `contact_id required exists:contacts,id` (validado como contato do usuário), `value nullable numeric min:0 max:9999999999.99` |
| `MoveOpportunityRequest` | mover card | `stage required in enum`, `position required integer min:0` |

#### Resources: `UserResource`, `ContactResource`, `OpportunityResource`
- `OpportunityResource` contém `contact: ContactResource` (regra de aninhamento); `value: (float)`, `closed_at`, `stage` (string do enum), `position`
- Página do funil recebe `OpportunityResource` com contato; soft-deleted contact ainda resolve nome (via `withTrashed`)

#### Rotas (`routes/web.php`)
```php
// Guest
Route::middleware('guest')->group(fn () => [
    Route::get('/register', [RegisterController::class, 'create'])->name('register'),
    Route::post('/register', [RegisterController::class, 'store']),
    Route::get('/login', [LoginController::class, 'create'])->name('login'),
    Route::post('/login', [LoginController::class, 'store']),
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request'),
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email'),
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset'),
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update'),
]);

// Auth (não verificado incluído)
Route::middleware('auth')->group(fn () => [
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice'),
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify'),
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')->name('verification.send'),
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout'),
]);

// App (auth + verified)
Route::middleware(['auth', 'verified'])->group(fn () => [
    Route::get('/', fn () => redirect()->route('funnel.index'))->name('home'),
    Route::resource('contacts', ContactController::class)->except(['show'])->parameter('contact', 'uuid'),
    Route::get('/funnel', [OpportunityController::class, 'index'])->name('funnel.index'),
    Route::resource('opportunities', OpportunityController::class)->only(['store', 'update', 'destroy']),
    Route::patch('/opportunities/{opportunity}/move', [OpportunityController::class, 'move'])->name('opportunities.move'),
]);
```
- `Route::redirect` raiz: autenticado → `/funnel`; guest → `/login` (substitui a `Home` atual)

### Frontend

#### `Pages/Auth/{Register,Login,ForgotPassword,ResetPassword,VerifyEmail}.tsx`
- **Purpose**: telas de auth em `GuestLayout`, UI pt-BR, `useForm()` com erros por campo
- **Reuses**: `GuestLayout`, primitivas shadcn (`Input`, `Label`, `Button`), flash `status` para notice de verificação
- **data-cy**: `name-input`, `email-input`, `password-input`, `password-confirmation-input`, `submit-button`, `resend-verification-button`, `logout-button`

#### `Pages/Contacts/Index.tsx`
- **Purpose**: listagem + busca + CRUD via Dialogs (sem páginas separadas de create/edit)
- **Componentes**: `Components/Contacts/ContactForm.tsx` (Dialog: create/edit), `ContactRow`/tabela shadcn, `AlertDialog` para exclusão
- **data-cy**: `search-input`, `new-contact-button`, `contact-table`, `contact-row-{id}`?, `contact-dialog`, `contact-name-input`, `contact-email-input`, `contact-phone-input`, `contact-company-input`, `contact-notes-input`, `submit-button`, `edit-contact-button`, `delete-contact-button`, `confirm-delete-button`
- **Reuses**: `AuthenticatedLayout`, Table, Dialog, AlertDialog, `useForm()`

#### `Pages/Funnel/Index.tsx`
- **Purpose**: Kanban 5 colunas com drag-and-drop
- **Componentes**:
  - `Components/Funnel/FunnelBoard.tsx` — estado local das colunas (fonte da verdade otimista), callback de drop
  - `Components/Funnel/OpportunityCard.tsx` — título, contato, valor BRL (`lib/format-currency`), timestamp de fechamento quando terminal
  - `Components/Funnel/OpportunityForm.tsx` — Dialog create/edit (Radix combobox para contato via `selectCombobox`)
  - `Components/Funnel/StageColumn.tsx` — coluna + drop zone + empty state
- **DnD**: HTML5 Drag and Drop nativo (`draggable`, `onDragStart/onDrop`) — sem lib externa; 5 colunas fixas, sem libs desnecessárias para escopo pequeno
- **Movimentação**: `router.patch(route('opportunities.move'), { stage, position }, { preserveState: true })`; estado local atualizado otimisticamente antes; `onError` → reverter + toast (E2E F5)
- **data-cy**: `funnel-board`, `column-new`, `column-contacted`, `column-proposal`, `column-won`, `column-lost`, `opportunity-card-{uuid}`, `new-opportunity-button`, `opportunity-dialog`, `opportunity-title-input`, `opportunity-contact-select`, `opportunity-value-input`, `submit-button`, `card-delete-button`, `confirm-delete-button`

#### Ajustes no shell
- `AppSidebar.tsx`: `NavItem[]` ganha **Funil** (`/funnel`, ícone KanbanSquare) e **Contatos** (`/contacts`, ícone Users) — única seção "Vendas"
- `Pages/Home.tsx` → removida (raiz vira redirect para `funnel.index`)

---

## Data Models

```mermaid
erDiagram
    USERS ||--o{ CONTACTS : owns
    USERS ||--o{ OPPORTUNITIES : owns
    CONTACTS ||--o{ OPPORTUNITIES : "has"

    USERS {
        bigint id PK "auto-increment (padrão Laravel — nunca exposto em rotas do app)"
        string name
        string email UK
        timestamp email_verified_at "obrigatório p/ entrar no app"
        string password
        timestamps timestamps "existente"
    }

    CONTACTS {
        char36 id PK "UUID (HasUuids)"
        bigint user_id FK "isolamento multi-conta (cascade)"
        string name "obrigatório, index"
        string email nullable "index"
        string phone nullable
        string company nullable
        text notes nullable
        softDeletes deleted_at "edge case: oportunidades permanecem"
        timestamps timestamps
    }

    OPPORTUNITIES {
        char36 id PK "UUID (HasUuids)"
        bigint user_id FK "isolamento multi-conta (cascade)"
        char36 contact_id FK "not null, restrictOnDelete"
        string title "obrigatório"
        string stage "enum: new|contacted|proposal|won|lost, index"
        decimal value "nullable 12,2 — BRL"
        int position "ordem na coluna, index (user_id+stage)"
        timestamp closed_at "null = aberta; setada em won/lost"
        softDeletes deleted_at
        timestamps timestamps
    }
```

### Contact (`app/Models/Contact.php`)
```typescript
interface Contact {
  id: string            // UUID
  user_id: string
  name: string
  email: string | null
  phone: string | null
  company: string | null
  notes: string | null
  created_at: string    // ISO
}
```
**Relationships**: `belongsTo(User)`, `hasMany(Opportunity)`. `use HasUuids; use SoftDeletes;`

### Opportunity (`app/Models/Opportunity.php`)
```typescript
type OpportunityStage = 'new' | 'contacted' | 'proposal' | 'won' | 'lost'

interface Opportunity {
  id: string
  user_id: string
  contact_id: string
  title: string
  stage: OpportunityStage
  value: number | null
  position: number
  closed_at: string | null
  created_at: string
  contact: Contact       // ContactResource aninhado (incl. soft-deleted)
}
```
**Relationships**: `belongsTo(User)`, `belongsTo(Contact)` (lookups de nome usam `withTrashed`). `use HasUuids; use SoftDeletes;`
**Scopes/consts**: `scopeForBoard(User)` — eager-load contact + ordena por `stage, position`.
**Migration**: índices em `user_id`, `contact_id`, `stage`, e composto `(user_id, stage, position)` para ordenação do board.

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
|---|---|---|
| E-mail duplicado no registro | `RegisterRequest` (`unique:users`) | erro pt-BR no campo, formulário preservado |
| Login com credenciais inválidas | mensagem genérica única | "Credenciais inválidas." (sem enumeração) |
| Rate limit de login | `LoginRequest` lockout | aviso de tentativas + tempo restante |
| Rota app sem verificar e-mail | middleware `verified` | redirect `/verify-email` com notice + botão reenviar (throttled) |
| Cross-user por UUID | Policy falha → `abort(404)` | 404, sem leak de existência |
| Drag sem persistir (500/offline) | `onError` do `router.patch` | rollback otimista + toast de erro (E2E F5) |
| Card em coluna terminal | `isTerminal()` bloqueia drag de saída na UI **e** no `moveTo` | card ancorado em Ganho/Perdido |
| Contato soft-deleted com oportunidades | `withTrashed` no eager-load | card segue mostrando o nome |
| Falha de validação em dialogs | erros Inertia por campo (`form.errors`) | texto vermelho sob o input |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
|---|---|---|
| TD1 — Auth sem package | Primitivos nativos do framework (Auth, broker, signed URLs), controllers próprios | Composer não tem Breeze/Fortify/Sanctum; starter kits do Laravel são projetos novos inteiros — invasivos p/ projeto existente; escopo é pequeno e o controle total evita conflito com as convenções (Inertia puro, GuestLayout já existente) |
| TD2 — Formulários como Dialog | Create/edit de contato e oportunidade em Dialogs na própria página | Menos navegação, UX rápida p/ CRM de uso diário; menos páginas = menos smoke tests |
| TD3 — DnD com dragula | Dragula (`dragula` npm) para o Kanban | Biblioteca minimalista (~15kb) focada em drag-and-drop entre listas; indicação visual de drop zone e gestão de drag handles gratuitas — menos edge cases de UX do que HTML5 nativo |
| TD4 — Persistência do drag | `router.patch` + `preserveState` + estado local otimista | Inertia puro (sem axios/fetch direto); reload completo após cada drag mataria a UX |
| TD5 — E-mails em queue | Notifications via queue (worker já existe em prod) | **Resolvido em T4** (verificação no vendor do Laravel 13): o built-in `Illuminate\Auth\Notifications\VerifyEmail` **não** implementa `ShouldQueue` e o `NotificationSender::send()` só enfileira notificações que implementam essa interface — ou seja, o envio nativo é **síncrono**. O listener `Illuminate\Auth\Listeners\SendEmailVerificationNotification` é auto-registrado pelo framework para o evento `Registered` (confirmado via `php artisan event:list`). Solução: `App\Notifications\VerifyEmail` estende o built-in e implementa `ShouldQueue` (sem nome de queue — usa a default, processada por `queue:listen` em dev e pelo worker em prod); o `User` sobrescreve `sendEmailVerificationNotification()` para usar essa versão queueable. Reset de senha (T7) deve seguir o mesmo padrão |
| TD6 — `position` por coluna | Campo `position` recalculado no `moveTo` (transação) | Persistência de ordem do card após drag (F4); índice composto `(user_id, stage, position)` |
| TD7 — Soft deletes em ambos | `SoftDeletes` em `contacts` e `opportunities` | Edge case da spec (contato deletado não apaga oportunidades); exclusão reversível |
| TD8 — Raiz como redirect | `/` redireciona (auth → funil, guest → login) | `Home.tsx` é shell vazio sem propósito; funil é a tela inicial do produto |
| TD9 — user_id bigint | `users.id` permanece bigint (padrão Laravel); FKs `user_id` nas entidades de negócio são `foreignId` | Descoberto em T1: a migration `users` existente usa `$table->id()`. A convenção de UUID aplica-se a **entidades de negócio** (contacts/opportunities, expostos em rotas/URLs); o id do user nunca aparece em URL de app (verificação usa `{id}/{hash}` assinado padrão do framework) |

---

## Success Criteria (design-level)

- [ ] Toda rota tem FormRequest + Service + Resource (ou é redirect/view de auth)
- [ ] Nenhum model de negócio sem `user_id` + Policy
- [ ] Todos os `data-cy` do inventário existem nos componentes criados
- [ ] Diagramas refletem exatamente migrations e rotas implementadas
