// Notifications E2E: smoke for the notifications page (LEAD-04). The
// full content flow (bell badge, mark-read) is covered by leads.cy.js L6 —
// this spec only proves the page renders with seeded content.
//
// Each test registers its own user with a unique e-mail — no shared
// state between tests.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

describe('Notifications — smoke (LEAD-04)', () => {
    it('renders the notifications page with a seeded notification', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link, { failOnStatusCode: false });
            cy.url().should('match', /\/onboarding/);

            // Seed one database notification through the testing route so
            // the page has content to render (CSRF comes from the
            // currently open page's meta tag).
            cy.seedNotifications(1, 'Notificação de teste');

            cy.visit('/notificacoes');
            cy.url().should('match', /\/notificacoes/);

            cy.get('main').should('exist');
            cy.contains('h1', 'Notificações').should('be.visible');
            cy.get('[data-cy="notification-item"]').should(
                'contain',
                'Notificação de teste',
            );
            cy.get('[data-cy="notification-read-button"]').should(
                'be.visible',
            );

            // Clean up the seeded rows — defensive: the user is unique
            // per run, but the skill convention clears notifications
            // after notification specs.
            cy.clearNotifications();
        });
    });
});
