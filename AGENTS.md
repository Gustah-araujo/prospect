# Prospect — Agent Instructions

## First: Load Coding Patterns

**Always load the skill `coding-patterns` before writing any code** for this project. It contains the full convention reference including ApiResource rules, TypeScript strict mode, FormRequests, Policies, folder structure, and anti-patterns.

For visual work (layouts, components, styling), **also load `design-system`** — it covers color tokens, typography, layout architecture, and component patterns.

For Cypress E2E work (specs, commands, `data-cy` attributes, seeding endpoints), **also load `e2e-testing`** — it covers selector conventions, anti-flakiness patterns, and the current status of E2E infrastructure.

## Environment

- Development runs natively (PHP built-in server). `php artisan test` roda no PostgreSQL `prospect_test` da stack Jarvis (o CI também usa PostgreSQL). Production uses `docker-compose.prod.yml`

## Stack

| Layer | Tech |
|-------|------|
| Backend | Laravel 13.x, PHP 8.3+, PostgreSQL |
| Frontend | React 19, InertiaJS 2.x, TypeScript (strict), shadcn/ui |
| Testing | PHPUnit (feature tests), Cypress (E2E) |

## TDD-First

**All design and implementation is TDD-first.** Tests are written BEFORE the implementation code:
- **Feature tests (PHPUnit)**: one test per acceptance criteria from the spec
- **E2E tests (Cypress)**: critical user journeys
- Design documents define test structure alongside component structure — what gets tested, not just what gets built
- Every task includes its corresponding test requirements and gate commands

## Key Conventions (non-obvious)

- **UUIDs** for all route model binding and frontend IDs — no auto-increment in URLs
- **ApiResource mandatory** — every controller response passes through a Resource; nested models must be Resources too
- **FormRequests** per action (`StoreXRequest`, `UpdateXRequest`) — not inline validation
- **Service classes** for business logic — not in controllers or models
- **Inertia pure** — shared data (user, status, flash) in `HandleInertiaRequests`, rest via controller props, mutations via `useForm()`
- **Domain-based folders** for Pages/Components; shared hooks in `hooks/`, shared utils in `lib/`
- **shadcn/ui primitives** in `components/ui/` — never modify manually, install via `npx shadcn@latest add`
- **Feature tests only** (PHPUnit) — no unit tests; Cypress for E2E
- **Smoke tests mandatory** — one PHPUnit smoke test per GET route (assertOk + assertInertia) and one Cypress smoke test per main page (renders without crash); catches "white screen" regressions that feature tests miss
- **Quality gate** — `composer quality` (Pint format check + PHPMD complexity on `app/` + PHPStan) and `npm run quality` (ESLint complexity + Prettier check). AI agents MUST run these before marking a task complete. Auto-fix via `composer format` and `npm run format` / `npm run lint:fix`.
- **`data-cy` selectors** for E2E — the single standard (`data-cy="name-input"`, `data-cy="submit-button"`); add the attribute when creating components, not when writing tests; sanctioned exceptions in the `e2e-testing` skill
- **No workspaces in this project** — never reintroduce workspace-scoped routes (`/w/{uuid}/...`) in app code or E2E helpers
- **Auth routes pending** — `/login` and `/register` do not exist yet; the `register`/Mailpit Cypress commands are ready and waiting for them
- **UI in pt-BR, codebase in English**

## Background Logging

All background activity is logged as structured JSON Lines on the dedicated
`background` channel (`config/logging.php`; `LOG_BACKGROUND_LEVEL`,
`LOG_BACKGROUND_DAYS`). Use `App\Support\BackgroundLogger` — never `Log::` directly
for background activity — and never log raw arguments, prompts or personal data
(sensitive keys are redacted automatically).

| Event | Emitted by | Key fields |
|---|---|---|
| `job.started` / `job.finished` / `job.failed` / `job.timed_out` | `LogJobLifecycle` (queue events) | `job`, `job_id`, `queue`, `run_type`, `run_id`, `duration_ms`, `error` |
| `command.started` / `command.finished` | `LogCommandLifecycle` | `command`, `exit_code` |
| `schedule.started` / `finished` / `failed` / `skipped` | `LogScheduledTaskLifecycle` | `command`, `runtime_ms` |
| `webhook.evolution.received` | `WebhookController` | `event`, `instance`, `bytes` (never the payload body) |
| `ai.turn.completed` / `ai.turn.failed` | `LogAiAgentTurn` | `agent`, `provider`, `model`, `usage.*`, `cost_usd`, `run_id` |
| `ai.tool.called` / `ai.tool.failed` | `LogAiToolCall` | `tool`, `duration_ms`, `status` (never `arguments`) |

Token/cost totals are also accumulated on the run-like rows:
`prospect_runs`, `lead_enrichment_runs`, `whatsapp_conversations` and
`lead_simulations` (`tokens_in`, `tokens_out`, `cache_read_tokens`,
`cache_write_tokens`, `reasoning_tokens`, `turn_count`, `cost_usd`,
`last_turn_at`). Rates live in `config/ai.php` (`pricing`, per 1M tokens).

`background_stderr` mirrors the same JSON to `php://stderr`, which the Docker
`json-file` driver captures — point a collector (Alloy/Vector/Fluent Bit) at it
to ingest into OpenObserve later. The log files rotate daily under
`storage/logs/background-*.log`.

## Pull Requests

- **All PRs opened by AI agents MUST be created as DRAFT** — unless it is the final version fully ready to be merged. This ensures no PR is accidentally merged before human review.

## Development Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan serve      # http://localhost:8000
npm run dev            # Vite hot reload
php artisan test       # PostgreSQL prospect_test (stack Jarvis)
```

Para criar o banco de testes da stack Jarvis (uma vez):

```bash
docker exec postgres createdb -U evolution prospect_test
```

Production deployment uses `docker-compose.prod.yml`.
