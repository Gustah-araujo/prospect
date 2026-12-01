// Onboarding E2E (ONB-01/02/03 — specs O1, O4, O5). The served app runs
// with AI_ONBOARDING_FAKE=true, so every assistant turn comes from the
// deterministic ScriptedOnboardingAgent — zero LLM calls, replies stable
// across runs and across HTTP requests (each request re-resolves the
// state from the persisted config).
//
// Each test registers its own user with a unique e-mail — no shared
// state between tests. T8 (post-login redirects to /onboarding) is NOT
// in scope here: every visit is direct, no redirect magic needed.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and end
 * up logged in (the signed link verifies + redirects to the funnel).
 */
const registerVerified = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/funnel/);
    });
};

describe('Onboarding — smoke (ONB-01, spec O1)', () => {
    it('renders the chat page without crashing', () => {
        const email = uniqueEmail();
        registerVerified(email);

        cy.visit('/onboarding');
        cy.url().should('match', /\/onboarding/);

        cy.get('main').should('exist');
        cy.contains('h1', 'Onboarding').should('be.visible');
        cy.get('[data-cy="onboarding-message-input"]').should('be.visible');
        cy.get('[data-cy="submit-button"]').should('be.visible');
        // Pulável: the skip link to the app is part of the landmark set.
        cy.get('[data-cy="onboarding-skip"]')
            .should('be.visible')
            .and('contain', 'Explorar o sistema primeiro');
    });
});

describe('Onboarding — retomada (ONB-01.5, spec O4)', () => {
    it('keeps the transcript across logout and login', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // First visit: one scripted turn lands in the stored conversation.
        cy.visit('/onboarding');
        cy.get('[data-cy="onboarding-message-input"]').type('oi');
        cy.get('[data-cy="submit-button"]').click();

        // The scripted reply appears (greeting state asks the profession)
        // and the user's own message renders as a bubble.
        cy.get('[data-cy="chat-message-assistant"]').should(
            'contain',
            'profissão',
        );
        cy.get('[data-cy="chat-message-user"]').should('contain', 'oi');

        // Interrupt mid-chat: logout, login again, come back directly.
        cy.get('[data-cy="logout-button"]').click();
        cy.url().should('match', /\/login$/);

        cy.login(email);
        cy.visit('/onboarding');

        // The transcript survived: same bubbles, nothing lost.
        cy.get('[data-cy="chat-message-user"]').should('contain', 'oi');
        cy.get('[data-cy="chat-message-assistant"]').should(
            'contain',
            'profissão',
        );
    });
});

describe('Onboarding — refazer (ONB-03, spec O5)', () => {
    it('restarts from Settings with a fresh transcript and the app stays accessible', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // A completed config (simulating a finished onboarding) — after
        // this the "Refazer onboarding" CTA in Settings is enabled.
        cy.completeAgentConfig();

        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes/);

        cy.get('[data-cy="restart-onboarding-button"]')
            .should('be.enabled')
            .click();

        // The chat opens fresh: empty transcript (a new conversation
        // starts on the next turn) with the completion state visible.
        cy.url().should('match', /\/onboarding/);
        cy.get('[data-cy="onboarding-complete"]')
            .should('be.visible')
            .and('contain', 'Onboarding concluído!');
        cy.get('[data-cy="onboarding-complete-cta"]').should('be.visible');
        cy.get('[data-cy="chat-message-user"]').should('not.exist');

        // Não-bloqueante (ONB-03 AC-1): the app remains navigable while
        // the chat is open — no lock, no forced flow.
        cy.get('[data-cy="nav-funnel"]').click();
        cy.url().should('match', /\/funnel/);
        cy.get('main').should('exist');
    });
});
