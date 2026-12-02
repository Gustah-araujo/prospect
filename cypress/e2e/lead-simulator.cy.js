// Cypress runs on the host machine against the app served by wdocker
// (prospect.localhost), never inside the PHP container (no Xvfb/browser).
// Keep a queue worker alive (`php artisan queue:listen`) so Mailpit receives
// the verification emails processed by the queue.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

describe('Lead simulator — smoke', () => {
    it('renders the v2 page without crashing', () => {
        const email = uniqueEmail();

        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);
            cy.completeAgentConfig();
        });

        cy.visit('/testing/simulador-lead');
        cy.url().should('match', /\/testing\/simulador-lead$/);
        cy.get('main').should('exist');
        cy.get('[data-cy="sim-sidebar"]').should('exist');
        cy.get('[data-cy="sim-new-button"]').should('exist');
    });
});
