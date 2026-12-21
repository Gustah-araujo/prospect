// Theme preference E2E: the spatial shell exposes a light/dark/system
// switch that applies instantly and persists on the user record.

const uniqueEmail = () => `e2e-theme-${Date.now()}@example.com`;

function loginVerifiedUser() {
    const email = uniqueEmail();
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        // Strip the absolute APP_URL origin so the visit goes through the
        // same baseURL (the local proxy cannot rely on DNS for `.localhost`).
        const path = link.replace(/^https?:\/\/[^/]+/, '');
        cy.visit(path);
        cy.url().should('match', /\/onboarding/);
    });
}

describe('Tema — claro/escuro/sistema', () => {
    it('aplica o tema escuro e persiste após recarregar', () => {
        loginVerifiedUser();

        cy.document().its('documentElement').should('not.have.class', 'dark');

        cy.get('[data-cy="app-breadcrumb"]')
            .should('be.visible')
            .and('contain.text', 'Onboarding');

        cy.get('[data-cy="theme-toggle"]').should('be.visible').click();
        cy.get('[data-cy="theme-option-dark"]').click();
        cy.document().its('documentElement').should('have.class', 'dark');

        cy.reload();
        cy.document().its('documentElement').should('have.class', 'dark');
    });

    it('volta ao tema claro e mantém a preferência', () => {
        loginVerifiedUser();

        cy.get('[data-cy="theme-toggle"]').click();
        cy.get('[data-cy="theme-option-dark"]').click();
        cy.document().its('documentElement').should('have.class', 'dark');

        // The preference POST redirects back — settle on a fresh document
        // before interacting with the toggle again.
        cy.reload();
        cy.document().its('documentElement').should('have.class', 'dark');

        cy.get('[data-cy="theme-toggle"]').click();
        cy.get('[data-cy="theme-option-light"]').click();
        cy.document()
            .its('documentElement')
            .should('not.have.class', 'dark');

        cy.reload();
        cy.document()
            .its('documentElement')
            .should('not.have.class', 'dark');
    });

    it('exibe a tab bar móvel abaixo de lg', () => {
        loginVerifiedUser();

        cy.viewport(390, 844);
        cy.get('[data-cy="mobile-tab-funnel"]').should('be.visible');
        cy.get('[data-cy="app-sidebar"]').should('not.be.visible');
    });
});
