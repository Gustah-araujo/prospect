# Testing

## Tipos

- **Feature (PHPUnit)** — únicos testes unit/feature; SQLite in-memory. Um teste por critério de aceite da spec.
- **Smoke (PHPUnit)** — 1 por rota GET: assertOk + assertInertia.
- **E2E (Cypress)** — jornadas críticas + 1 smoke por página principal ("renders without crash").

## Infra

- `php artisan test` — SQLite in-memory, sem servidor
- Cypress: comandos prontos `register` e verificação de e-mail via Mailpit (cypress/support/commands.js) — aguardando rotas de auth
- `coverage:check` — gate de cobertura vs `coverage-baseline.json`

## Gates

- `composer quality` — Pint format check + PHPMD (app/) + PHPStan
- `npm run quality` — ESLint complexity + Prettier check
- Auto-fix: `composer format`, `npm run format`, `npm run lint:fix`
- CI: .github/workflows/quality-gate.yml (jobs granulares por verificação)
- Desenvolvimento roda nativo (artisan serve); PHP/Composer apenas no container wdocker do host (`docker exec -w /var/www/html/prospect wdocker-phpXX-1 ...`) — host não tem PHP.
