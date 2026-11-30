// Auth E2E (spec A1–A5, A7, A8 + A9 password reset).
//
// A6 (logout from the app shell) lands with T17 — not implemented here.
// Each test registers its own user with a unique e-mail
// (`e2e-${Date.now()}@example.com`), no shared state between tests.
//
// KNOWN INTERIM BEHAVIOR (TODO(funnel), resolved in T14/T17): the
// verification redirect and the post-login redirect target /funnel, which
// does not exist yet and answers 404. Those tests fall back to /contacts —
// the first protected route — to prove the session started.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

describe('Auth — smoke', () => {
    it('renders the register and login pages without crashing', () => {
        cy.visit('/register');
        cy.get('main').should('exist');
        cy.get('[data-cy="submit-button"]').should('be.visible');

        cy.visit('/login');
        cy.get('main').should('exist');
        cy.get('[data-cy="submit-button"]').should('be.visible');
    });
});

describe('Auth — registration + verification (AUTH-01)', () => {
    it('registers an account, verifies the e-mail via Mailpit and enters the app', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            // TODO(funnel): assert the funnel page directly after T14 —
            // the verification redirect targets /funnel (currently 404).
            cy.visit(link, { failOnStatusCode: false });

            // Verified + logged in: the first protected route must render
            // instead of bouncing back to /login or /verify-email.
            cy.visit('/contacts');
            cy.url().should('match', /\/contacts$/);
            cy.get('main').should('exist');
            cy.get('[data-cy="new-contact-button"]').should('be.visible');
        });
    });

    it('sends an unverified user to the verification notice', () => {
        const email = uniqueEmail();
        cy.register(email); // creates the account, unverified

        // Session via cy.request — a UI-submit session does not survive a
        // document visit on Electron (Set-Cookie from XHR responses never
        // reaches the proxy jar; see the `login` command).
        cy.login(email);
        cy.visit('/contacts');
        cy.url().should('match', /\/verify-email$/);
        cy.get('[data-cy="resend-verification-button"]').should('be.visible');
    });
});

describe('Auth — login (AUTH-02)', () => {
    it('logs in with valid credentials and reaches the app', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            // TODO(funnel): assert the funnel page directly after T14.
            cy.visit(link, { failOnStatusCode: false }); // verifies + logs in
        });

        // Log out via request to exercise the login flow itself. The session
        // lives in the shared jar (document visit), so this works without
        // the UI (the app shell logout button lands in T17 / A6).
        cy.request('/verify-email').then((resp) => {
            const match = String(resp.body).match(
                /name="csrf-token" content="([^"]+)"/,
            );
            expect(match, 'csrf token found in /verify-email html').to.be.ok;
            cy.request({
                method: 'POST',
                url: '/logout',
                followRedirect: false,
                headers: { 'X-CSRF-TOKEN': match[1] },
            });
        });

        cy.visit('/login');
        cy.intercept('POST', '/login').as('loginPost');
        cy.get('[data-cy="email-input"]').type(email);
        cy.get('[data-cy="password-input"]').type('password123');
        cy.get('[data-cy="submit-button"]').click();

        // TODO(funnel): assert the funnel page directly after T14. The
        // backend answers a valid login with a redirect to the intended
        // /funnel route (currently a non-Inertia 404), and Inertia falls
        // back to a full page reload of the form URL — so the observable
        // assertion is the redirect response itself. A failed attempt would
        // instead re-render the login form (never redirecting to /funnel).
        cy.wait('@loginPost').its('response').then((resp) => {
            expect(resp.statusCode).to.eq(302);
            expect(resp.headers.location).to.include('/funnel');
        });
    });

    it('shows a generic error for invalid login credentials', () => {
        cy.visit('/login');
        cy.get('[data-cy="email-input"]').type(uniqueEmail());
        cy.get('[data-cy="password-input"]').type('wrong-password');
        cy.get('[data-cy="submit-button"]').click();

        cy.get('[data-cy="login-error"]').should('be.visible');
    });
});

describe('Auth — route protection (AUTH-02)', () => {
    it('redirects an anonymous visitor from an app route to the login page', () => {
        cy.visit('/contacts');
        cy.url().should('match', /\/login$/);
    });

    it('redirects an authenticated user away from /login to the app', () => {
        const email = uniqueEmail();
        cy.register(email); // creates the account

        // Session via cy.request (see the `login` command).
        cy.login(email);

        cy.visit('/login');
        // Observed behavior: the guest middleware falls back to
        // route('home') (no 'dashboard' route exists), so authenticated
        // users land on '/' — currently the Home shell, not a 404.
        // TODO(funnel)/T17: '/' will redirect to /funnel once T17 ships.
        cy.url().should('match', /\/$/);
        cy.get('main').should('exist');
    });
});

describe('Password reset', () => {
    // Full AUTH-03 journey (spec A9): request a reset link from the app,
    // consume it from the queued e-mail, set a new password and log in
    // with it. Independent per run — unique e-mail, no shared state.
    it('resets the password via e-mail and logs in with the new one', () => {
        const email = uniqueEmail();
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
