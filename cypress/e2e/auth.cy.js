describe('Password reset', () => {
    // Full AUTH-03 journey (spec A9): request a reset link from the app,
    // consume it from the queued e-mail, set a new password and log in
    // with it. Independent per run — unique e-mail, no shared state.
    it('resets the password via e-mail and logs in with the new one', () => {
        const email = `e2e-${Date.now()}@example.com`;
        const oldPassword = 'password123';
        const newPassword = 'newPassword456';

        // Register creates the user (e-mail verification is not required
        // for the password broker — the user row is all it needs).
        cy.register(email);

        // Registration logs the user in and lands on /verify-email. Guest
        // routes redirect authenticated users, so log out first.
        cy.get('[data-cy="logout-button"]').click();
        cy.url().should('match', /\/login$/);

        // Ask for a reset link through the login page.
        cy.get('[data-cy="to-forgot-password-link"]').click();
        cy.url().should('match', /\/forgot-password$/);
        cy.get('[data-cy="email-input"]').type(email);
        cy.get('[data-cy="submit-button"]').click();

        // Generic success answer — never confirms whether the e-mail exists.
        cy.get('[data-cy="status-message"]').should('be.visible');

        // Poll Mailpit until the queued reset e-mail arrives, open the link.
        cy.waitForPasswordResetLink(email).then((link) => {
            cy.visit(link);
        });

        cy.url().should('match', /\/reset-password\//);
        cy.get('[data-cy="email-input"]').should('have.value', email);
        cy.get('[data-cy="password-input"]').type(newPassword);
        cy.get('[data-cy="password-confirmation-input"]').type(newPassword);
        cy.get('[data-cy="submit-button"]').click();

        // Broker success redirects back to the login page with a flash.
        cy.url().should('match', /\/login$/);
        cy.contains('Sua senha foi redefinida com sucesso').should(
            'be.visible',
        );

        // The old password must no longer authenticate.
        cy.get('[data-cy="email-input"]').type(email);
        cy.get('[data-cy="password-input"]').type(oldPassword);
        cy.get('[data-cy="submit-button"]').click();
        cy.get('[data-cy="login-error"]').should('be.visible');

        // The new password does authenticate. A UI submit would send the
        // browser into the (still missing) /funnel route, so prove the
        // credentials via a direct request instead: a valid login answers
        // 302 to the intended URL, an invalid one back to /login.
        cy.get('meta[name="csrf-token"]').then((meta) => {
            cy.request({
                method: 'POST',
                url: '/login',
                followRedirect: false,
                headers: { 'X-CSRF-TOKEN': meta.attr('content') },
                form: true,
                body: { email, password: newPassword },
            }).then((resp) => {
                expect(resp.status).to.eq(302);
                expect(resp.headers.location).to.include('/funnel');
            });
        });
    });
});
