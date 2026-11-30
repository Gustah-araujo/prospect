---
name: e2e-testing
description: E2E testing conventions for this project (Cypress 15 + Laravel/Inertia). Use when writing or editing Cypress specs, custom commands, fixtures, seeding endpoints, or adding data-cy attributes to components. Triggers on cypress/e2e, .cy.js files, cy.* commands, E2E tests, data-cy selectors, or Mailpit test helpers.
---

# E2E Testing Patterns

Conventions for Cypress E2E tests in this project. Curated from the
[e2e-testing-patterns](https://github.com/wshobson/agents/tree/main/plugins/developer-essentials/skills/e2e-testing-patterns)
and
[testing-strategy](https://github.com/claude-code-community-ireland/claude-code-resources/tree/main/plugins/vibeworks-library/skills/testing-strategy)
skills, adapted to this stack (Cypress-only, plain JS, Laravel + Inertia).

## What to Test with E2E (and What Not To)

E2E tests are expensive and slow. Reserve them for what only a real browser can prove.

**Test with E2E:**
- Critical user journeys (the 3–5 things the product must do)
- Authentication flows (register, login, email verification)
- Multi-page interactions and Inertia SPA navigation
- Complex UI interactions (comboboxes, dialogs, drag-and-drop)

**Do NOT test with E2E** (covered by PHPUnit feature tests):
- Validation rules, business logic, edge cases
- API contracts and authorization policies
- Anything asserted faster and more reliably at HTTP level

This project has **no unit tests by convention** — the test layers are
PHPUnit feature tests (HTTP level, `php artisan test`, SQLite in-memory) and
Cypress E2E. E2E specs pair with the feature tests of the same acceptance
criteria; never duplicate at both layers what a feature test already covers.

## Infra Status

Some E2E infrastructure is ready but waiting for app routes. Check this table
before using a command — don't build a spec on a 404.

| Helper | Status | Needs |
|--------|--------|-------|
| `assertToast` | ✅ usable now | nothing |
| `selectCombobox` | ✅ usable now | nothing |
| `seedNotifications`, `clearNotifications` | ⏳ waiting | global `/testing/notifications` endpoint (build together with the notifications feature) |
| `register`, `getVerificationLink`, `waitForVerificationLink` | ⏳ waiting | `/register` route + auth pages + email verification |

This project does **not** have workspaces. Never reintroduce workspace-scoped
URLs (`/w/{uuid}/...`) in commands or specs.

## Selectors

`data-cy="kebab-case"` is the single standard selector. Name by element role,
not by test intent: `data-cy="name-input"`, `data-cy="submit-button"`,
`data-cy="account-card"`.

```js
// ❌ Bad — brittle to styling and DOM structure
cy.get('.btn.btn-primary').click();
cy.get('div > form > div:nth-child(2) > input').type('text');

// ✅ Good — stable attribute
cy.get('[data-cy="email-input"]').type('user@example.com');

// ✅ Acceptable fallbacks (in this order)
cy.get('[data-cy="name-input"]');
cy.contains('button', 'Salvar');              // visible text
cy.get('main');                                // stable structural landmark (smoke tests)
```

**Sanctioned exceptions** (do not add `data-cy` to these):
- `meta[name="csrf-token"]` — framework meta tag, used by request helpers
- `[data-radix-popper-content-wrapper]` and other internal Radix hooks — library internals
- `header` / `main` landmarks in smoke tests

Every interactive component written in `resources/js/` that an E2E test must
reach gets a `data-cy` attribute. Add it when creating the component, not when
writing the test.

## Structure and Naming

```
cypress/
├── e2e/
│   └── <domain>.cy.js        # one spec file per page or user flow
├── fixtures/                  # static test data (prefer factories instead)
└── support/
    ├── commands.js            # custom commands (typed via JSDoc)
    └── e2e.js                 # global setup (uncaught exception filters)
```

- `describe` = page or flow name; `it` reads as a specification:

```js
describe('Login', () => {
    it('redirects to the dashboard after a successful login', () => { ... });
    it('shows an error for invalid credentials', () => { ... });
});
```

- **Smoke test per main page** (mandatory): every main page gets one smoke
  test asserting the page renders without crashing (`assertOk` parity with
  PHPUnit smoke tests). Keep it minimal — landmarks only.
- Specs are JS (not TS), 4-space indent, comments in English.

## Waiting Strategies

Never use fixed timeouts as synchronization. All waits must target a condition.

```js
// ❌ Bad — flaky by construction
cy.wait(3000);

// ✅ Good — wait on observable state
cy.url().should('match', /\/dashboard/);
cy.get('[data-cy="save-button"]').should('be.disabled');
cy.wait('@saveRequest');                      // after cy.intercept(...).as(...)
```

**Proven anti-flakiness patterns in this codebase — reuse them, don't reinvent:**

1. **Mailpit polling** (`waitForVerificationLink`): poll with
   `failOnStatusCode: false` inside recursive `cy.then()` chaining so retries
   stay in Cypress's command queue. Never `cy.request` once and assume the
   email arrived.
2. **Toast assertion** (`assertToast`): check the `win.__toastBuffer` first
   (toasts dispatched before the listener attaches), then listen on the
   `toast` window event. Handles the Inertia SPA race where the event fires
   before Cypress can register a listener.
3. **Radix combobox** (`selectCombobox`): after clicking an option, wait for
   `[data-radix-popper-content-wrapper]` to unmount — Radix restores focus to
   the trigger when the popover closes, and a following `.type()` loses
   keystrokes if the popover is still mounted.
4. **ResizeObserver noise**: benign Radix errors are suppressed globally in
   `support/e2e.js`. Add new suppressions there, never inside specs.

## Custom Commands

- One command per reusable concept; page logic never inline in specs.
- Chain `cy.request()`-based seeding helpers (see below); keep UI-driven
  setup only when the flow itself is the subject of the test.
- Keep JSDoc on non-obvious commands explaining *why*, not *what*.

**Seeding via testing endpoints** — backend may expose `/testing/*` routes
(guarded so they only exist in non-production) for data setup that would be
slow or impossible through the UI. Pattern:

```js
Cypress.Commands.add('seedNotifications', (count = 3, title = null) => {
    return cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy.request({
            method: 'POST',
            url: '/testing/notifications',
            headers: { 'X-CSRF-TOKEN': meta.attr('content') },
            body: { count, title },
        });
    });
});
```

Rules for `/testing/*` endpoints: POST/DELETE only, CSRF token from the page
meta tag, never persist secrets, and mirror them with PHPUnit feature tests.

## Test Data

- **Unique values per run** to avoid cross-test contamination:
  `e2e-${Date.now()}@example.com`.
- Factories over shared fixtures: sensible defaults + explicit overrides;
  only set fields the assertions care about.
- Tests are independent: each one creates its own data and never depends on
  state left by another spec.
- Clean up session-scoped or persistent side effects when the app accumulates
  them (e.g., `clearNotifications` after notification specs).

## Anti-Patterns

| Anti-pattern | Why it hurts | Do instead |
|---|---|---|
| Fixed `cy.wait(n)` | Flaky both ways (too short fails, too long is slow) | Assert a condition |
| Test depends on another test | Fails alone, passes in suite order | Create own data per test |
| Shared mutable state | Order-dependent failures | Factories with unique values |
| Testing implementation details | Breaks on refactor, proves nothing | Assert user-visible behavior |
| No assertion | Test passes without verifying | Every `it` asserts something |
| E2E for validation/edge cases | Slow, duplicative | PHPUnit feature test |
| Selecting by CSS class / nth-child | Breaks on styling changes | `data-cy` |
| Skipping a failing spec | Hides real bugs | Fix or delete the test |
