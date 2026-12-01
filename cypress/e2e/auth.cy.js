// Auth E2E (spec A1–A8 + A9 password reset).
//
// Each test registers its own user with a unique e-mail
// (`e2e-${Date.now()}@example.com`), no shared state between tests.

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
            // The signed link verifies the e-mail and logs the user
            // in — T8 lands a pending-config user on /onboarding.
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);

            // "Enters the app" (T8 setup): complete the config through
            // the testing route so the app landing is the funnel.
            cy.completeAgentConfig();
            cy.visit('/funnel');
            cy.url().should('match', /\/funnel/);
            cy.get('main').should('exist');
            cy.get('[data-cy="new-opportunity-button"]').should('be.visible');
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
            // Verifies + logs in → /onboarding (T8 pending landing).
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);

            // The UI login below asserts the /funnel landing — only
            // complete users keep it (T8): open the config gate first.
            cy.completeAgentConfig();
        });

        // Log out via request to exercise the login flow itself.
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
        cy.get('[data-cy="email-input"]').type(email);
        cy.get('[data-cy="password-input"]').type('password123');
        cy.get('[data-cy="submit-button"]').click();

        // A valid login starts the session and lands the user on the
        // funnel board; an invalid one would stay on /login with an error.
        cy.url().should('match', /\/funnel/);
        cy.get('main').should('exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.visible');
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
        cy.register(email); // creates the account (still unverified)

        // Session via cy.request (see the `login` command).
        cy.login(email);

        cy.visit('/login');
        // Real behavior: the guest middleware falls back to route('home')
        // (no 'dashboard' route exists) → '/' → the root redirect resolves
        // the user state — unverified here, so the verification notice.
        cy.url().should('match', /\/verify-email$/);
        cy.get('[data-cy="resend-verification-button"]').should('be.visible');
    });
});

describe('Auth — logout (AUTH-02 AC-3)', () => {
    it('logs out from the app shell and lands on the login page', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link); // verifies + logs in → /onboarding (T8)
        });
        // The funnel landing is reached explicitly for pending users.
        cy.visit('/funnel');
        cy.url().should('match', /\/funnel/);

        cy.get('[data-cy="logout-button"]').should('be.visible').click();
        cy.url().should('match', /\/login$/);

        // The session is invalidated: an app route bounces back to login.
        cy.visit('/contacts');
        cy.url().should('match', /\/login$/);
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

        // Verify the account first (consume the queued verification e-mail):
        // the login after the reset must land on the funnel, which is
        // guarded by the `verified` middleware.
        cy.waitForVerificationLink(email).then((link) => {
            // Verifies + logs in → /onboarding (T8 pending landing).
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);

            // The login with the new password at the end of this spec
            // asserts the /funnel landing — only complete users keep it
            // (T8): open the config gate first.
            cy.completeAgentConfig();
        });

        // Log out to reach the guest login page and ask for a reset link.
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

        // The new password does authenticate — the login lands on the
        // funnel board. (The failed attempt with the old password above
        // already proved invalid credentials re-render the login form.)
        cy.get('[data-cy="email-input"]').clear().type(email);
        cy.get('[data-cy="password-input"]').clear().type(newPassword);
        cy.get('[data-cy="submit-button"]').click();

        cy.url().should('match', /\/funnel/);
        cy.get('main').should('exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.visible');
    });
});
