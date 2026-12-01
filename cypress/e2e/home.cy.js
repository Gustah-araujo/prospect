// Root redirect E2E (TD8): `/` sends each visitor state to its target.
// Smoke coverage per real page lives in funnel.cy.js / contacts.cy.js —
// this spec only asserts the routing decision.
//
// Each test registers its own user with a unique e-mail, no shared state.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

describe('Home — root redirect', () => {
    it('redirects guests to the login page from the root', () => {
        cy.visit('/');

        cy.url().should('match', /\/login$/);
        cy.get('main').should('exist');
    });

    it('redirects an unverified user to the verification notice', () => {
        cy.register(uniqueEmail()); // creates the account, unverified + logged in

        cy.visit('/');

        cy.url().should('match', /\/verify-email$/);
        cy.get('[data-cy="resend-verification-button"]').should('be.visible');
    });

    it('redirects verified users to the funnel', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            // Verifies + logs in → /onboarding (T8 pending landing).
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);

            // The root redirect below only targets the funnel for
            // complete users (T8) — open the config gate first, then
            // land on the funnel explicitly.
            cy.completeAgentConfig();
            cy.visit('/funnel');
        });
        cy.url().should('match', /\/funnel/);

        cy.visit('/');

        cy.url().should('match', /\/funnel/);
        cy.get('main').should('exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.visible');
    });
});
